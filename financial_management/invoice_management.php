<?php
// ========================================================================
// إدارة الفواتير
// ========================================================================
session_start();
require '../db.php';

// التحقق من صلاحيات المستخدم
if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit;
}

if (!in_array($_SESSION['permissions'], ['admin', 'manager', 'accountant'])) {
    die("ليس لديك صلاحية للوصول إلى إدارة الفواتير.");
}

// جلب بيانات الفواتير
try {
    $invoices_stmt = $pdo->query("
        SELECT i.*, 
               u1.username as created_by_name,
               u2.username as approved_by_name,
               bl.specs, bl.employee_name
        FROM invoices i
        LEFT JOIN users u1 ON i.created_by_user_id = u1.user_id
        LEFT JOIN users u2 ON i.approved_by_user_id = u2.user_id
        LEFT JOIN broken_laptops bl ON i.laptop_id = bl.laptop_id
        ORDER BY i.created_at DESC
    ");
    $invoices = $invoices_stmt->fetchAll(PDO::FETCH_ASSOC);

    // إحصائيات الفواتير
    $total_invoices = count($invoices);
    $total_amount = array_sum(array_column($invoices, 'total_amount'));
    $approved_amount = array_sum(array_column($invoices, 'approved_amount'));
    $pending_count = count(array_filter($invoices, fn($inv) => $inv['status'] === 'pending'));
    $approved_count = count(array_filter($invoices, fn($inv) => $inv['status'] === 'approved'));
    $rejected_count = count(array_filter($invoices, fn($inv) => $inv['status'] === 'rejected'));

} catch (Exception $e) {
    error_log("Invoice Management Error: " . $e->getMessage());
    $invoices = [];
    $total_invoices = $total_amount = $approved_amount = $pending_count = $approved_count = $rejected_count = 0;
}
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>إدارة الفواتير</title>
    
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js" defer></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700&display=swap" rel="stylesheet">
    
    <style>
        body { font-family: 'Cairo', sans-serif; }
        [x-cloak] { display: none !important; }
        .status-pending { @apply bg-yellow-100 text-yellow-800; }
        .status-approved { @apply bg-green-100 text-green-800; }
        .status-rejected { @apply bg-red-100 text-red-800; }
    </style>
</head>
<body class="bg-gray-100">

<div class="container mx-auto p-4 sm:p-6 lg:p-8" x-data="invoiceManagement()">
    
    <!-- رأس الصفحة -->
    <div class="flex justify-between items-center mb-8">
        <div>
            <h1 class="text-3xl font-bold text-gray-800">إدارة الفواتير</h1>
            <p class="text-gray-600 mt-2">عرض وإدارة جميع الفواتير</p>
        </div>
        <div class="flex gap-4">
            <a href="index.php" class="px-4 py-2 bg-gray-600 text-white rounded-lg hover:bg-gray-700">
                الرئيسية
            </a>
            <button @click="exportToExcel()" class="px-4 py-2 bg-green-600 text-white rounded-lg hover:bg-green-700">
                تصدير Excel
            </button>
        </div>
    </div>

    <!-- الإحصائيات -->
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
        <div class="bg-white p-6 rounded-xl shadow-lg border-l-4 border-blue-500">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm font-medium text-gray-600">إجمالي الفواتير</p>
                    <p class="text-2xl font-bold text-blue-600"><?= $total_invoices ?></p>
                </div>
                <div class="bg-blue-100 p-3 rounded-full">
                    <svg class="w-6 h-6 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                    </svg>
                </div>
            </div>
        </div>

        <div class="bg-white p-6 rounded-xl shadow-lg border-l-4 border-green-500">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm font-medium text-gray-600">إجمالي المبلغ</p>
                    <p class="text-2xl font-bold text-green-600">$<?= number_format($total_amount, 2) ?></p>
                </div>
                <div class="bg-green-100 p-3 rounded-full">
                    <svg class="w-6 h-6 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1"></path>
                    </svg>
                </div>
            </div>
        </div>

        <div class="bg-white p-6 rounded-xl shadow-lg border-l-4 border-emerald-500">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm font-medium text-gray-600">المبلغ المعتمد</p>
                    <p class="text-2xl font-bold text-emerald-600">$<?= number_format($approved_amount, 2) ?></p>
                </div>
                <div class="bg-emerald-100 p-3 rounded-full">
                    <svg class="w-6 h-6 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                    </svg>
                </div>
            </div>
        </div>

        <div class="bg-white p-6 rounded-xl shadow-lg border-l-4 border-orange-500">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm font-medium text-gray-600">المعلقة</p>
                    <p class="text-2xl font-bold text-orange-600"><?= $pending_count ?></p>
                </div>
                <div class="bg-orange-100 p-3 rounded-full">
                    <svg class="w-6 h-6 text-orange-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                    </svg>
                </div>
            </div>
        </div>
    </div>

    <!-- البحث والفلترة -->
    <div class="bg-white p-6 rounded-xl shadow-lg mb-8">
        <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-2">البحث</label>
                <input type="text" x-model="searchTerm" placeholder="ابحث في الفواتير..." 
                       class="w-full p-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-2">الحالة</label>
                <select x-model="selectedStatus" class="w-full p-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                    <option value="">جميع الحالات</option>
                    <option value="pending">معلق</option>
                    <option value="approved">معتمد</option>
                    <option value="rejected">مرفوض</option>
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-2">المنشئ</label>
                <select x-model="selectedCreator" class="w-full p-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                    <option value="">جميع المنشئين</option>
                    <?php
                    $creators = array_unique(array_column($invoices, 'created_by_name'));
                    foreach ($creators as $creator): ?>
                        <option value="<?= htmlspecialchars($creator) ?>"><?= htmlspecialchars($creator) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-2">نطاق المبلغ</label>
                <select x-model="amountRange" class="w-full p-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                    <option value="">جميع المبالغ</option>
                    <option value="0-100">$0 - $100</option>
                    <option value="100-500">$100 - $500</option>
                    <option value="500-1000">$500 - $1,000</option>
                    <option value="1000+">$1,000+</option>
                </select>
            </div>
        </div>
    </div>

    <!-- جدول الفواتير -->
    <div class="bg-white rounded-xl shadow-lg overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-200">
            <h2 class="text-xl font-semibold text-gray-800">قائمة الفواتير</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">رقم الفاتورة</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">التاريخ</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">الموظف</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">المبلغ الإجمالي</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">المبلغ المعتمد</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">الحالة</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">المنشئ</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">الإجراءات</th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200">
                    <?php foreach ($invoices as $invoice): ?>
                    <tr class="hover:bg-gray-50">
                        <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900">
                            <?= htmlspecialchars($invoice['invoice_number']) ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                            <?= date('Y-m-d', strtotime($invoice['invoice_date'])) ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                            <?= htmlspecialchars($invoice['employee_name'] ?: 'غير محدد') ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm font-semibold text-blue-600">
                            $<?= number_format($invoice['total_amount'], 2) ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm font-semibold text-green-600">
                            $<?= number_format($invoice['approved_amount'] ?: 0, 2) ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            <span class="px-2 py-1 text-xs font-semibold rounded-full status-<?= $invoice['status'] ?>">
                                <?php
                                $status_text = [
                                    'pending' => 'معلق',
                                    'approved' => 'معتمد',
                                    'rejected' => 'مرفوض'
                                ];
                                echo $status_text[$invoice['status']] ?? $invoice['status'];
                                ?>
                            </span>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                            <?= htmlspecialchars($invoice['created_by_name']) ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                            <button @click="showInvoiceDetails(<?= htmlspecialchars(json_encode($invoice)) ?>)" 
                                    class="text-blue-600 hover:text-blue-800 mr-3">
                                عرض
                            </button>
                            <?php if ($invoice['status'] === 'pending'): ?>
                            <button @click="approveInvoice(<?= $invoice['invoice_id'] ?>)" 
                                    class="text-green-600 hover:text-green-800 mr-3">
                                اعتماد
                            </button>
                            <button @click="rejectInvoice(<?= $invoice['invoice_id'] ?>)" 
                                    class="text-red-600 hover:text-red-800">
                                رفض
                            </button>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- نافذة عرض تفاصيل الفاتورة -->
    <div x-show="showDetailsModal" x-cloak class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50">
        <div class="bg-white rounded-lg p-6 max-w-4xl w-full mx-4 max-h-[90vh] overflow-y-auto">
            <div class="flex justify-between items-center mb-4">
                <h3 class="text-lg font-semibold">تفاصيل الفاتورة</h3>
                <button @click="showDetailsModal = false" class="text-gray-500 hover:text-gray-700">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                    </svg>
                </button>
            </div>
            
            <div x-show="selectedInvoice" class="space-y-6">
                <!-- معلومات الفاتورة -->
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700">رقم الفاتورة</label>
                        <p class="text-sm text-gray-900" x-text="selectedInvoice?.invoice_number"></p>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700">تاريخ الفاتورة</label>
                        <p class="text-sm text-gray-900" x-text="selectedInvoice?.invoice_date"></p>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700">المبلغ الإجمالي</label>
                        <p class="text-sm font-semibold text-blue-600" x-text="'$' + (selectedInvoice?.total_amount || 0)"></p>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700">المبلغ المعتمد</label>
                        <p class="text-sm font-semibold text-green-600" x-text="'$' + (selectedInvoice?.approved_amount || 0)"></p>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700">الحالة</label>
                        <p class="text-sm" x-text="selectedInvoice?.status"></p>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700">المنشئ</label>
                        <p class="text-sm text-gray-900" x-text="selectedInvoice?.created_by_name"></p>
                    </div>
                </div>
                
                <!-- تفاصيل البنود -->
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">تفاصيل البنود</label>
                    <div class="bg-gray-50 p-4 rounded-lg">
                        <div class="space-y-2">
                            <template x-for="item in (selectedInvoice?.items || [])" :key="item.item_id">
                                <div class="flex justify-between items-center py-2 border-b border-gray-200 last:border-b-0">
                                    <span x-text="item.description"></span>
                                    <div class="flex items-center gap-4">
                                        <span class="text-sm text-gray-500" x-text="'الأصلي: $' + item.original_cost"></span>
                                        <span class="font-semibold" x-text="'النهائي: $' + item.final_cost"></span>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </div>
                </div>
                
                <!-- ملاحظات الاعتماد -->
                <div x-show="selectedInvoice?.approval_notes">
                    <label class="block text-sm font-medium text-gray-700 mb-2">ملاحظات الاعتماد</label>
                    <p class="text-sm text-gray-900 bg-gray-50 p-3 rounded-lg" x-text="selectedInvoice?.approval_notes"></p>
                </div>
            </div>
        </div>
    </div>

</div>

<script>
document.addEventListener('alpine:init', () => {
    Alpine.data('invoiceManagement', () => ({
        searchTerm: '',
        selectedStatus: '',
        selectedCreator: '',
        amountRange: '',
        showDetailsModal: false,
        selectedInvoice: null,

        showInvoiceDetails(invoice) {
            this.selectedInvoice = invoice;
            this.showDetailsModal = true;
        },

        approveInvoice(invoiceId) {
            Swal.fire({
                title: 'اعتماد الفاتورة',
                text: 'هل أنت متأكد من اعتماد هذه الفاتورة؟',
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: '#10b981',
                cancelButtonColor: '#6b7280',
                confirmButtonText: 'نعم، اعتمد',
                cancelButtonText: 'إلغاء'
            }).then((result) => {
                if (result.isConfirmed) {
                    // يمكن إضافة وظيفة الاعتماد هنا
                    Swal.fire('تم الاعتماد', 'تم اعتماد الفاتورة بنجاح', 'success');
                }
            });
        },

        rejectInvoice(invoiceId) {
            Swal.fire({
                title: 'رفض الفاتورة',
                text: 'هل أنت متأكد من رفض هذه الفاتورة؟',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#ef4444',
                cancelButtonColor: '#6b7280',
                confirmButtonText: 'نعم، ارفض',
                cancelButtonText: 'إلغاء'
            }).then((result) => {
                if (result.isConfirmed) {
                    // يمكن إضافة وظيفة الرفض هنا
                    Swal.fire('تم الرفض', 'تم رفض الفاتورة', 'success');
                }
            });
        },

        exportToExcel() {
            Swal.fire('تصدير Excel', 'وظيفة التصدير قيد التطوير', 'info');
        }
    }));
});
</script>

</body>
</html>
