<?php
// ========================================================================
// اعتماد الفواتير
// ========================================================================
session_start();
require '../db.php';

// التحقق من صلاحيات المستخدم
if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit;
}

if (!in_array($_SESSION['permissions'], ['admin', 'manager', 'accountant'])) {
    die("ليس لديك صلاحية للوصول إلى اعتماد الفواتير.");
}

// معالجة طلبات الاعتماد
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    try {
        $pdo->beginTransaction();
        
        $invoice_id = $_POST['invoice_id'];
        $action = $_POST['action'];
        $approved_amount = $_POST['approved_amount'] ?? null;
        $approval_notes = $_POST['approval_notes'] ?? '';
        
        if ($action === 'approve') {
            $stmt = $pdo->prepare("
                UPDATE invoices 
                SET status = 'approved', 
                    approved_amount = ?, 
                    approved_by_user_id = ?, 
                    approved_at = NOW(),
                    approval_notes = ?
                WHERE invoice_id = ?
            ");
            $stmt->execute([$approved_amount, $_SESSION['user_id'], $approval_notes, $invoice_id]);
            
            // تسجيل في سجل الاعتماد
            $log_stmt = $pdo->prepare("
                INSERT INTO approval_logs (invoice_id, user_id, action, new_amount, notes)
                VALUES (?, ?, 'approved', ?, ?)
            ");
            $log_stmt->execute([$invoice_id, $_SESSION['user_id'], $approved_amount, $approval_notes]);
            
        } elseif ($action === 'reject') {
            $stmt = $pdo->prepare("
                UPDATE invoices 
                SET status = 'rejected', 
                    approved_by_user_id = ?, 
                    approved_at = NOW(),
                    approval_notes = ?
                WHERE invoice_id = ?
            ");
            $stmt->execute([$_SESSION['user_id'], $approval_notes, $invoice_id]);
            
            // تسجيل في سجل الاعتماد
            $log_stmt = $pdo->prepare("
                INSERT INTO approval_logs (invoice_id, user_id, action, new_amount, notes)
                VALUES (?, ?, 'rejected', 0, ?)
            ");
            $log_stmt->execute([$invoice_id, $_SESSION['user_id'], $approval_notes]);
        }
        
        $pdo->commit();
        echo json_encode(['success' => true, 'message' => 'تم ' . ($action === 'approve' ? 'اعتماد' : 'رفض') . ' الفاتورة بنجاح']);
        exit;
        
    } catch (Exception $e) {
        $pdo->rollBack();
        error_log("Invoice Approval Error: " . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'حدث خطأ في الخادم']);
        exit;
    }
}

// جلب الفواتير المعلقة
try {
    $pending_invoices_stmt = $pdo->query("
        SELECT i.*, 
               u1.username as created_by_name,
               bl.specs, bl.employee_name
        FROM invoices i
        LEFT JOIN users u1 ON i.created_by_user_id = u1.user_id
        LEFT JOIN broken_laptops bl ON i.laptop_id = bl.laptop_id
        WHERE i.status = 'pending'
        ORDER BY i.created_at ASC
    ");
    $pending_invoices = $pending_invoices_stmt->fetchAll(PDO::FETCH_ASSOC);

    // جلب سجل الاعتماد
    $approval_logs_stmt = $pdo->query("
        SELECT al.*, u.username, i.invoice_number
        FROM approval_logs al
        JOIN users u ON al.user_id = u.user_id
        JOIN invoices i ON al.invoice_id = i.invoice_id
        ORDER BY al.created_at DESC
        LIMIT 50
    ");
    $approval_logs = $approval_logs_stmt->fetchAll(PDO::FETCH_ASSOC);

    // إحصائيات الاعتماد
    $approval_stats_stmt = $pdo->query("
        SELECT 
            COUNT(CASE WHEN status = 'pending' THEN 1 END) as pending_count,
            COUNT(CASE WHEN status = 'approved' THEN 1 END) as approved_count,
            COUNT(CASE WHEN status = 'rejected' THEN 1 END) as rejected_count,
            SUM(CASE WHEN status = 'approved' THEN approved_amount ELSE 0 END) as total_approved_amount
        FROM invoices
    ");
    $approval_stats = $approval_stats_stmt->fetch(PDO::FETCH_ASSOC);

} catch (Exception $e) {
    error_log("Invoice Approval Page Error: " . $e->getMessage());
    $pending_invoices = $approval_logs = [];
    $approval_stats = [
        'pending_count' => 0, 'approved_count' => 0, 'rejected_count' => 0, 'total_approved_amount' => 0
    ];
}
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>اعتماد الفواتير</title>
    
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js" defer></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700&display=swap" rel="stylesheet">
    
    <style>
        body { font-family: 'Cairo', sans-serif; }
        [x-cloak] { display: none !important; }
    </style>
</head>
<body class="bg-gray-100">

<div class="container mx-auto p-4 sm:p-6 lg:p-8" x-data="invoiceApproval()">
    
    <!-- رأس الصفحة -->
    <div class="flex justify-between items-center mb-8">
        <div>
            <h1 class="text-3xl font-bold text-gray-800">اعتماد الفواتير</h1>
            <p class="text-gray-600 mt-2">مراجعة واعتماد الفواتير المعلقة</p>
        </div>
        <div class="flex gap-4">
            <a href="index.php" class="px-4 py-2 bg-gray-600 text-white rounded-lg hover:bg-gray-700">
                الرئيسية
            </a>
            <button @click="refreshData()" class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">
                تحديث البيانات
            </button>
        </div>
    </div>

    <!-- إحصائيات الاعتماد -->
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
        <div class="bg-white p-6 rounded-xl shadow-lg border-l-4 border-orange-500">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm font-medium text-gray-600">الفواتير المعلقة</p>
                    <p class="text-2xl font-bold text-orange-600"><?= $approval_stats['pending_count'] ?></p>
                </div>
                <div class="bg-orange-100 p-3 rounded-full">
                    <svg class="w-6 h-6 text-orange-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                    </svg>
                </div>
            </div>
        </div>

        <div class="bg-white p-6 rounded-xl shadow-lg border-l-4 border-green-500">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm font-medium text-gray-600">الفواتير المعتمدة</p>
                    <p class="text-2xl font-bold text-green-600"><?= $approval_stats['approved_count'] ?></p>
                </div>
                <div class="bg-green-100 p-3 rounded-full">
                    <svg class="w-6 h-6 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                    </svg>
                </div>
            </div>
        </div>

        <div class="bg-white p-6 rounded-xl shadow-lg border-l-4 border-red-500">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm font-medium text-gray-600">الفواتير المرفوضة</p>
                    <p class="text-2xl font-bold text-red-600"><?= $approval_stats['rejected_count'] ?></p>
                </div>
                <div class="bg-red-100 p-3 rounded-full">
                    <svg class="w-6 h-6 text-red-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                    </svg>
                </div>
            </div>
        </div>

        <div class="bg-white p-6 rounded-xl shadow-lg border-l-4 border-blue-500">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm font-medium text-gray-600">إجمالي المبلغ المعتمد</p>
                    <p class="text-2xl font-bold text-blue-600">$<?= number_format($approval_stats['total_approved_amount'], 2) ?></p>
                </div>
                <div class="bg-blue-100 p-3 rounded-full">
                    <svg class="w-6 h-6 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1"></path>
                    </svg>
                </div>
            </div>
        </div>
    </div>

    <!-- الفواتير المعلقة -->
    <div class="bg-white rounded-xl shadow-lg overflow-hidden mb-8">
        <div class="px-6 py-4 border-b border-gray-200">
            <h2 class="text-xl font-semibold text-gray-800">الفواتير المعلقة للمراجعة</h2>
        </div>
        <div class="p-6">
            <?php if (empty($pending_invoices)): ?>
            <div class="text-center py-8">
                <svg class="mx-auto h-12 w-12 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                </svg>
                <h3 class="mt-2 text-sm font-medium text-gray-900">لا توجد فواتير معلقة</h3>
                <p class="mt-1 text-sm text-gray-500">جميع الفواتير تم اعتمادها أو رفضها</p>
            </div>
            <?php else: ?>
            <div class="space-y-6">
                <?php foreach ($pending_invoices as $invoice): ?>
                <div class="border border-gray-200 rounded-lg p-6 hover:shadow-md transition-shadow">
                    <div class="flex justify-between items-start mb-4">
                        <div>
                            <h3 class="text-lg font-semibold text-gray-900">فاتورة رقم: <?= htmlspecialchars($invoice['invoice_number']) ?></h3>
                            <p class="text-sm text-gray-600">تاريخ الفاتورة: <?= date('Y-m-d', strtotime($invoice['invoice_date'])) ?></p>
                            <p class="text-sm text-gray-600">المنشئ: <?= htmlspecialchars($invoice['created_by_name']) ?></p>
                        </div>
                        <div class="text-right">
                            <p class="text-2xl font-bold text-green-600">$<?= number_format($invoice['total_amount'], 2) ?></p>
                            <p class="text-sm text-gray-500">المبلغ المطلوب</p>
                        </div>
                    </div>
                    
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">الموظف</label>
                            <p class="text-sm text-gray-900"><?= htmlspecialchars($invoice['employee_name'] ?: 'غير محدد') ?></p>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">مواصفات الجهاز</label>
                            <p class="text-sm text-gray-900"><?= htmlspecialchars($invoice['specs'] ?: 'غير محدد') ?></p>
                        </div>
                    </div>
                    
                    <div class="flex gap-4">
                        <button @click="approveInvoice(<?= htmlspecialchars(json_encode($invoice)) ?>)" 
                                class="px-4 py-2 bg-green-600 text-white rounded-lg hover:bg-green-700 flex items-center">
                            <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                            </svg>
                            اعتماد الفاتورة
                        </button>
                        <button @click="rejectInvoice(<?= htmlspecialchars(json_encode($invoice)) ?>)" 
                                class="px-4 py-2 bg-red-600 text-white rounded-lg hover:bg-red-700 flex items-center">
                            <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                            </svg>
                            رفض الفاتورة
                        </button>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- سجل الاعتماد -->
    <div class="bg-white rounded-xl shadow-lg overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-200">
            <h2 class="text-xl font-semibold text-gray-800">سجل الاعتماد</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">رقم الفاتورة</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">الإجراء</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">المبلغ الجديد</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">المعتمد</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">التاريخ</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">الملاحظات</th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200">
                    <?php foreach ($approval_logs as $log): ?>
                    <tr class="hover:bg-gray-50">
                        <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900">
                            <?= htmlspecialchars($log['invoice_number']) ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            <span class="px-2 py-1 text-xs font-semibold rounded-full <?= $log['action'] === 'approved' ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800' ?>">
                                <?= $log['action'] === 'approved' ? 'معتمد' : 'مرفوض' ?>
                            </span>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm font-semibold text-green-600">
                            $<?= number_format($log['new_amount'], 2) ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                            <?= htmlspecialchars($log['username']) ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                            <?= date('Y-m-d H:i', strtotime($log['created_at'])) ?>
                        </td>
                        <td class="px-6 py-4 text-sm text-gray-900">
                            <?= htmlspecialchars($log['notes'] ?: 'لا توجد ملاحظات') ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- نافذة الاعتماد -->
    <div x-show="showApprovalModal" x-cloak class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50">
        <div class="bg-white rounded-lg p-6 max-w-md w-full mx-4">
            <div class="flex justify-between items-center mb-4">
                <h3 class="text-lg font-semibold" x-text="approvalModal.title"></h3>
                <button @click="showApprovalModal = false" class="text-gray-500 hover:text-gray-700">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                    </svg>
                </button>
            </div>
            
            <form @submit.prevent="submitApproval()">
                <div class="space-y-4">
                    <div x-show="approvalModal.action === 'approve'">
                        <label class="block text-sm font-medium text-gray-700 mb-2">المبلغ المعتمد</label>
                        <input type="number" step="0.01" x-model="approvalModal.approved_amount" 
                               :placeholder="approvalModal.original_amount"
                               class="w-full p-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                    </div>
                    
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">ملاحظات الاعتماد</label>
                        <textarea x-model="approvalModal.notes" rows="3" 
                                  class="w-full p-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                                  placeholder="أدخل ملاحظات الاعتماد..."></textarea>
                    </div>
                </div>
                
                <div class="flex gap-4 mt-6">
                    <button type="submit" 
                            :class="approvalModal.action === 'approve' ? 'bg-green-600 hover:bg-green-700' : 'bg-red-600 hover:bg-red-700'"
                            class="flex-1 px-4 py-2 text-white rounded-lg">
                        <span x-text="approvalModal.action === 'approve' ? 'اعتماد' : 'رفض'"></span>
                    </button>
                    <button type="button" @click="showApprovalModal = false" 
                            class="px-4 py-2 bg-gray-600 text-white rounded-lg hover:bg-gray-700">
                        إلغاء
                    </button>
                </div>
            </form>
        </div>
    </div>

</div>

<script>
document.addEventListener('alpine:init', () => {
    Alpine.data('invoiceApproval', () => ({
        showApprovalModal: false,
        approvalModal: {
            title: '',
            action: '',
            invoice_id: null,
            original_amount: 0,
            approved_amount: 0,
            notes: ''
        },

        approveInvoice(invoice) {
            this.approvalModal = {
                title: 'اعتماد الفاتورة رقم: ' + invoice.invoice_number,
                action: 'approve',
                invoice_id: invoice.invoice_id,
                original_amount: invoice.total_amount,
                approved_amount: invoice.total_amount,
                notes: ''
            };
            this.showApprovalModal = true;
        },

        rejectInvoice(invoice) {
            this.approvalModal = {
                title: 'رفض الفاتورة رقم: ' + invoice.invoice_number,
                action: 'reject',
                invoice_id: invoice.invoice_id,
                original_amount: invoice.total_amount,
                approved_amount: 0,
                notes: ''
            };
            this.showApprovalModal = true;
        },

        async submitApproval() {
            try {
                const formData = new FormData();
                formData.append('action', this.approvalModal.action);
                formData.append('invoice_id', this.approvalModal.invoice_id);
                formData.append('approved_amount', this.approvalModal.approved_amount);
                formData.append('approval_notes', this.approvalModal.notes);

                const response = await fetch('', {
                    method: 'POST',
                    body: formData
                });

                const result = await response.json();
                
                if (result.success) {
                    Swal.fire('نجح', result.message, 'success').then(() => {
                        location.reload();
                    });
                } else {
                    Swal.fire('خطأ', result.message, 'error');
                }
            } catch (error) {
                console.error('Error:', error);
                Swal.fire('خطأ', 'حدث خطأ في الخادم', 'error');
            }
        },

        refreshData() {
            location.reload();
        }
    }));
});
</script>

</body>
</html>
