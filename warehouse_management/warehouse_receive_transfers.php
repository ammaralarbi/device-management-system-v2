<?php
session_start();
require '../db.php';

// التحقق من الصلاحيات
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$user_id = $_SESSION['user_id'];
$username = $_SESSION['username'];
$user_permissions = $_SESSION['permissions'];

// جلب التحويلات المعلقة للمستخدم
$pending_transfers_query = $pdo->prepare("
    SELECT 
        wt.accounting_transfer_number,
        wt.transfer_date,
        wt.to_warehouse_id,
        w.warehouse_name as to_warehouse,
        b.branch_name as to_branch,
        u.username as transferred_by,
        COUNT(wt.laptop_id) as devices_count,
        GROUP_CONCAT(DISTINCT bl.item_number ORDER BY bl.item_number SEPARATOR ', ') as item_numbers,
        GROUP_CONCAT(DISTINCT bl.serial_number ORDER BY bl.serial_number SEPARATOR ', ') as serial_numbers
    FROM warehouse_transfers wt
    JOIN warehouses w ON wt.to_warehouse_id = w.warehouse_id
    JOIN branches b ON w.branch_id = b.branch_id
    JOIN broken_laptops bl ON wt.laptop_id = bl.laptop_id
    JOIN users u ON wt.transfer_user_id = u.user_id
    JOIN warehouse_permissions wp ON wt.to_warehouse_id = wp.warehouse_id
    WHERE wp.user_id = ? 
    AND wp.permission_type IN ('transfer_to', 'both')
    AND wp.status = 'active'
    AND wt.is_received = 0
    AND wt.transfer_status = 'in_transit'
    GROUP BY wt.accounting_transfer_number, wt.to_warehouse_id
    ORDER BY wt.transfer_date ASC
");
$pending_transfers_query->execute([$user_id]);
$pending_transfers = $pending_transfers_query->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>استلام التحويلات - نظام المخازن</title>
    
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js" defer></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="warehouse_navigation.css">
    
    <style>
        body { font-family: 'Cairo', sans-serif; }
        [x-cloak] { display: none !important; }
        .transfer-card { transition: all 0.3s ease; }
        .transfer-card:hover { transform: translateY(-2px); }
    </style>
</head>
<body class="bg-gray-50">

<!-- Navigation Menu -->
<nav class="bg-white shadow-lg border-b-4 border-blue-600 sticky top-0 z-40">
    <div class="container mx-auto px-4">
        <div class="flex justify-between items-center py-4">
            <!-- Logo/Brand -->
            <div class="flex items-center space-x-4 space-x-reverse">
                <div class="w-10 h-10 bg-blue-600 rounded-lg flex items-center justify-center">
                    <svg class="w-6 h-6 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"></path>
                    </svg>
                </div>
                <div>
                    <h1 class="text-xl font-bold text-gray-800">نظام المخازن</h1>
                    <p class="text-sm text-gray-500">شركة المازن</p>
                </div>
            </div>

            <!-- Desktop Menu -->
            <div class="hidden md:flex items-center space-x-6 space-x-reverse">
                <a href="warehouse_index.php" class="nav-link text-gray-600 hover:text-blue-600 transition-colors">الرئيسية</a>
                <a href="warehouse_management.php" class="nav-link text-gray-600 hover:text-blue-600 transition-colors">إدارة المخازن</a>
                <a href="warehouse_branches.php" class="nav-link text-gray-600 hover:text-blue-600 transition-colors">إدارة الفروع</a>
                <a href="warehouse_permissions.php" class="nav-link text-gray-600 hover:text-blue-600 transition-colors">إدارة الصلاحيات</a>
                <a href="warehouse_transfers.php" class="nav-link text-gray-600 hover:text-blue-600 transition-colors">التحويلات</a>
                <a href="warehouse_accounting_transfers.php" class="nav-link text-gray-600 hover:text-blue-600 transition-colors">التحويل المحاسبي</a>
                <a href="warehouse_receive_transfers.php" class="nav-link text-blue-600 font-semibold border-b-2 border-blue-600 pb-2">استلام التحويلات</a>
                <a href="warehouse_reports.php" class="nav-link text-gray-600 hover:text-blue-600 transition-colors">التقارير</a>
                <a href="warehouse_time_reports.php" class="nav-link text-gray-600 hover:text-blue-600 transition-colors">تقارير الأوقات</a>
                <a href="device_movement_report.php" class="nav-link text-gray-600 hover:text-blue-600 transition-colors">تقرير الحركة</a>
                <a href="warehouse_system_logs.php" class="nav-link text-gray-600 hover:text-blue-600 transition-colors">سجلات النظام</a>
            </div>

            <!-- Mobile Menu Button -->
            <div class="md:hidden">
                <button id="mobile-menu-button" class="text-gray-600 hover:text-blue-600 focus:outline-none">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
                    </svg>
                </button>
            </div>
        </div>

        <!-- Mobile Menu -->
        <div id="mobile-menu" class="md:hidden hidden pb-4">
            <div class="grid grid-cols-2 gap-2 text-sm">
                <a href="warehouse_index.php" class="block px-3 py-2 text-gray-600 hover:text-blue-600 hover:bg-gray-50 rounded-lg">الرئيسية</a>
                <a href="warehouse_management.php" class="block px-3 py-2 text-gray-600 hover:text-blue-600 hover:bg-gray-50 rounded-lg">إدارة المخازن</a>
                <a href="warehouse_branches.php" class="block px-3 py-2 text-gray-600 hover:text-blue-600 hover:bg-gray-50 rounded-lg">إدارة الفروع</a>
                <a href="warehouse_permissions.php" class="block px-3 py-2 text-gray-600 hover:text-blue-600 hover:bg-gray-50 rounded-lg">إدارة الصلاحيات</a>
                <a href="warehouse_transfers.php" class="block px-3 py-2 text-gray-600 hover:text-blue-600 hover:bg-gray-50 rounded-lg">التحويلات</a>
                <a href="warehouse_accounting_transfers.php" class="block px-3 py-2 text-gray-600 hover:text-blue-600 hover:bg-gray-50 rounded-lg">التحويل المحاسبي</a>
                <a href="warehouse_receive_transfers.php" class="block px-3 py-2 text-blue-600 font-semibold bg-blue-50 rounded-lg">استلام التحويلات</a>
                <a href="warehouse_reports.php" class="block px-3 py-2 text-gray-600 hover:text-blue-600 hover:bg-gray-50 rounded-lg">التقارير</a>
                <a href="warehouse_time_reports.php" class="block px-3 py-2 text-gray-600 hover:text-blue-600 hover:bg-gray-50 rounded-lg">تقارير الأوقات</a>
                <a href="device_movement_report.php" class="block px-3 py-2 text-gray-600 hover:text-blue-600 hover:bg-gray-50 rounded-lg">تقرير الحركة</a>
                <a href="warehouse_system_logs.php" class="block px-3 py-2 text-gray-600 hover:text-blue-600 hover:bg-gray-50 rounded-lg">سجلات النظام</a>
            </div>
        </div>
    </div>
</nav>

<div class="container mx-auto p-4 sm:p-6 lg:p-8" x-data="receiveTransfersPage()">
    
    <!-- Header -->
    <div class="flex justify-between items-center mb-6">
        <div>
            <h1 class="text-3xl font-bold text-gray-800">استلام التحويلات</h1>
            <p class="text-gray-500">مرحباً <?= htmlspecialchars($username) ?> - التحويلات المعلقة لمخازنك</p>
        </div>
        <div class="flex gap-2">
            <a href="warehouse_index.php" class="text-blue-600 hover:underline">العودة للمخازن</a>
            <span class="text-gray-300">|</span>
            <a href="device_movement_report.php" class="text-green-600 hover:underline">تقرير الحركة</a>
        </div>
    </div>

    <?php if (empty($pending_transfers)): ?>
    <!-- No Pending Transfers -->
    <div class="bg-white rounded-xl shadow-md p-8 text-center">
        <div class="w-16 h-16 mx-auto mb-4 bg-green-100 rounded-full flex items-center justify-center">
            <svg class="w-8 h-8 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
            </svg>
        </div>
        <h3 class="text-xl font-semibold text-gray-800 mb-2">لا توجد تحويلات معلقة</h3>
        <p class="text-gray-500">جميع التحويلات تم استلامها بنجاح</p>
        
        <!-- معلومات إضافية -->
        <div class="mt-6 p-4 bg-blue-50 rounded-lg">
            <h4 class="font-semibold text-blue-800 mb-2">معلومات مهمة:</h4>
            <ul class="text-sm text-blue-700 text-right space-y-1">
                <li>• يمكنك استلام التحويلات من المخازن التي لديك صلاحيات فيها</li>
                <li>• التحويلات المعلقة هي التي لم يتم استلامها بعد</li>
                <li>• تأكد من وجود تحويلات في حالة "في النقل"</li>
                <li>• يمكنك إنشاء تحويلات جديدة من صفحة "التحويلات"</li>
            </ul>
        </div>
        
        <!-- روابط مفيدة -->
        <div class="mt-6 flex justify-center gap-4">
            <a href="warehouse_accounting_transfers.php" class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors">
                إنشاء تحويل جديد
            </a>
            <a href="warehouse_accounting_transfers.php" class="px-4 py-2 bg-green-600 text-white rounded-lg hover:bg-green-700 transition-colors">
                التحويل المحاسبي
            </a>
        </div>
    </div>
    <?php else: ?>
    
    <!-- Pending Transfers -->
    <div class="space-y-6">
        <?php foreach ($pending_transfers as $transfer): ?>
        <div class="transfer-card bg-white rounded-xl shadow-lg border-r-4 border-orange-500">
            <div class="p-6">
                <!-- Transfer Header -->
                <div class="flex justify-between items-start mb-4">
                    <div>
                        <h3 class="text-xl font-bold text-gray-800">
                            تحويل محاسبي رقم: <?= htmlspecialchars($transfer['accounting_transfer_number']) ?>
                        </h3>
                        <p class="text-gray-600">
                            من: <?= htmlspecialchars($transfer['transferred_by']) ?> | 
                            إلى: <?= htmlspecialchars($transfer['to_warehouse']) ?> (<?= htmlspecialchars($transfer['to_branch']) ?>)
                        </p>
                        <p class="text-sm text-gray-500">
                            تاريخ التحويل: <?= date('Y-m-d H:i', strtotime($transfer['transfer_date'])) ?>
                        </p>
                    </div>
                    <div class="flex gap-2">
                        <button @click="viewTransferDetails('<?= $transfer['accounting_transfer_number'] ?>', <?= $transfer['to_warehouse_id'] ?>)"
                                class="px-4 py-2 bg-blue-500 text-white rounded-lg hover:bg-blue-600">
                            عرض التفاصيل
                        </button>
                        <button @click="receiveTransfer('<?= $transfer['accounting_transfer_number'] ?>', <?= $transfer['to_warehouse_id'] ?>)"
                                class="px-4 py-2 bg-green-500 text-white rounded-lg hover:bg-green-600">
                            استلام
                        </button>
                        <button @click="editTransfer('<?= $transfer['accounting_transfer_number'] ?>', <?= $transfer['to_warehouse_id'] ?>)"
                                class="px-4 py-2 bg-yellow-500 text-white rounded-lg hover:bg-yellow-600">
                            طلب تعديل
                        </button>
                    </div>
                </div>
                
                <!-- Transfer Summary -->
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-4">
                    <div class="bg-blue-50 p-4 rounded-lg">
                        <h4 class="font-semibold text-blue-800">عدد الأجهزة</h4>
                        <p class="text-2xl font-bold text-blue-600"><?= $transfer['devices_count'] ?></p>
                    </div>
                    <div class="bg-green-50 p-4 rounded-lg">
                        <h4 class="font-semibold text-green-800">أرقام الأصناف</h4>
                        <p class="text-sm text-green-600 truncate" title="<?= htmlspecialchars($transfer['item_numbers']) ?>">
                            <?= htmlspecialchars($transfer['item_numbers']) ?>
                        </p>
                    </div>
                    <div class="bg-purple-50 p-4 rounded-lg">
                        <h4 class="font-semibold text-purple-800">الأرقام التسلسلية</h4>
                        <p class="text-sm text-purple-600 truncate" title="<?= htmlspecialchars($transfer['serial_numbers']) ?>">
                            <?= htmlspecialchars($transfer['serial_numbers']) ?>
                        </p>
                    </div>
                </div>
                
                <!-- Days Pending -->
                <?php 
                $days_pending = floor((time() - strtotime($transfer['transfer_date'])) / (60 * 60 * 24));
                $urgency_class = $days_pending > 7 ? 'bg-red-100 text-red-800' : ($days_pending > 3 ? 'bg-yellow-100 text-yellow-800' : 'bg-green-100 text-green-800');
                ?>
                <div class="<?= $urgency_class ?> px-3 py-1 rounded-full text-sm font-semibold inline-block">
                    معلق منذ <?= $days_pending ?> يوم
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
    
    <!-- Transfer Details Modal -->
    <div x-show="showDetailsModal" x-cloak class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50">
        <div class="bg-white rounded-xl p-6 max-w-4xl w-full mx-4 max-h-[90vh] overflow-y-auto">
            <div class="flex justify-between items-center mb-4">
                <h3 class="text-xl font-bold">تفاصيل التحويل</h3>
                <button @click="showDetailsModal = false" class="text-gray-500 hover:text-gray-700">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                    </svg>
                </button>
            </div>
            
            <div id="transfer-details-content">
                <!-- سيتم ملؤها بـ JavaScript -->
            </div>
        </div>
    </div>

</div>

<script>
document.addEventListener('alpine:init', () => {
    Alpine.data('receiveTransfersPage', () => ({
        showDetailsModal: false,
        
        async viewTransferDetails(transferNumber, warehouseId) {
            try {
                // جلب تفاصيل التحويل مباشرة من قاعدة البيانات
                const response = await fetch('warehouse_api.php?action=get_transfer_devices', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: `accounting_transfer_number=${transferNumber}&to_warehouse_id=${warehouseId}`
                });
                
                const data = await response.json();
                
                if (data.success) {
                    let html = `
                        <div class="space-y-6">
                            <!-- معلومات التحويل -->
                            <div class="bg-blue-50 p-4 rounded-lg border-r-4 border-blue-500">
                                <h4 class="font-semibold text-blue-800 mb-3 text-lg">معلومات التحويل</h4>
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                    <div>
                                        <p class="text-sm text-gray-600">رقم التحويل المحاسبي</p>
                                        <p class="font-semibold text-blue-900">${transferNumber}</p>
                                    </div>
                                    <div>
                                        <p class="text-sm text-gray-600">تاريخ التحويل</p>
                                        <p class="font-semibold text-blue-900">${data.transfer_date}</p>
                                    </div>
                                    <div>
                                        <p class="text-sm text-gray-600">المُرسل</p>
                                        <p class="font-semibold text-blue-900">${data.transferred_by}</p>
                                    </div>
                                    <div>
                                        <p class="text-sm text-gray-600">المخزن المستلم</p>
                                        <p class="font-semibold text-blue-900">${data.to_warehouse}</p>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- قائمة الأجهزة -->
                            <div>
                                <h4 class="font-semibold text-gray-800 mb-4 text-lg">الأجهزة المحولة (${data.devices.length} جهاز)</h4>
                                <div class="bg-white border rounded-lg overflow-hidden">
                                    <div class="overflow-x-auto">
                                        <table class="w-full text-sm">
                                            <thead class="bg-gray-100">
                                                <tr>
                                                    <th class="p-3 text-right text-gray-700 font-semibold">رقم المذكرة</th>
                                                    <th class="p-3 text-right text-gray-700 font-semibold">رقم الصنف</th>
                                                    <th class="p-3 text-right text-gray-700 font-semibold">الرقم التسلسلي</th>
                                                    <th class="p-3 text-right text-gray-700 font-semibold">المواصفات</th>
                                                    <th class="p-3 text-right text-gray-700 font-semibold">الحالة</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                    `;
                    
                    data.devices.forEach((device, index) => {
                        const rowClass = index % 2 === 0 ? 'bg-white' : 'bg-gray-50';
                        html += `
                            <tr class="${rowClass} hover:bg-blue-50 transition-colors">
                                <td class="p-3 text-gray-900 font-medium">${device.laptop_id}</td>
                                <td class="p-3 text-gray-700">${device.item_number || 'غير محدد'}</td>
                                <td class="p-3 text-gray-700">${device.serial_number || 'غير محدد'}</td>
                                <td class="p-3 text-gray-700 max-w-xs">
                                    <div class="truncate" title="${device.specs || 'غير محدد'}">
                                        ${device.specs || 'غير محدد'}
                                    </div>
                                </td>
                                <td class="p-3">
                                    <span class="px-2 py-1 text-xs font-semibold rounded-full bg-yellow-100 text-yellow-800">
                                        في النقل
                                    </span>
                                </td>
                            </tr>
                        `;
                    });
                    
                    html += `
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- ملخص التحويل -->
                            <div class="bg-green-50 p-4 rounded-lg border-r-4 border-green-500">
                                <h4 class="font-semibold text-green-800 mb-2">ملخص التحويل</h4>
                                <div class="grid grid-cols-1 md:grid-cols-3 gap-4 text-sm">
                                    <div>
                                        <span class="text-gray-600">إجمالي الأجهزة:</span>
                                        <span class="font-semibold text-green-900 ml-2">${data.devices.length}</span>
                                    </div>
                                    <div>
                                        <span class="text-gray-600">حالة التحويل:</span>
                                        <span class="font-semibold text-green-900 ml-2">في النقل</span>
                                    </div>
                                    <div>
                                        <span class="text-gray-600">تاريخ الإرسال:</span>
                                        <span class="font-semibold text-green-900 ml-2">${data.transfer_date}</span>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- تنبيه مهم -->
                            <div class="bg-orange-50 p-4 rounded-lg border-r-4 border-orange-500">
                                <div class="flex items-start space-x-3 space-x-reverse">
                                    <svg class="w-6 h-6 text-orange-600 mt-1 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-2.5L13.732 4c-.77-.833-1.964-.833-2.732 0L3.732 16.5c-.77.833.192 2.5 1.732 2.5z"></path>
                                    </svg>
                                    <div>
                                        <h5 class="font-semibold text-orange-800">تنبيه مهم</h5>
                                        <p class="text-sm text-orange-700 mt-1">
                                            تأكد من مراجعة جميع الأجهزة قبل تأكيد الاستلام. 
                                            لا يمكن استلام جزء من التحويل - يجب استلام جميع الأجهزة معاً.
                                        </p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    `;
                    
                    document.getElementById('transfer-details-content').innerHTML = html;
                    this.showDetailsModal = true;
                } else {
                    Swal.fire('خطأ', data.message || 'فشل في جلب تفاصيل التحويل', 'error');
                }
            } catch (error) {
                console.error('Error:', error);
                Swal.fire('خطأ', 'حدث خطأ في الاتصال بالخادم', 'error');
            }
        },
        
        async receiveTransfer(transferNumber, warehouseId) {
            // عرض تفاصيل التحويل أولاً
            try {
                const response = await fetch('warehouse_api.php?action=get_transfer_devices', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: `accounting_transfer_number=${transferNumber}&to_warehouse_id=${warehouseId}`
                });
                
                const data = await response.json();
                
                if (data.success) {
                    // عرض تأكيد الاستلام مع تفاصيل الأجهزة
                    const result = await Swal.fire({
                        title: 'تأكيد استلام التحويل',
                        html: `
                            <div class="text-right">
                                <div class="mb-4 p-3 bg-blue-50 rounded-lg">
                                    <p class="font-semibold text-blue-800">معلومات التحويل</p>
                                    <p class="text-sm text-blue-700">رقم التحويل: <strong>${transferNumber}</strong></p>
                                    <p class="text-sm text-blue-700">عدد الأجهزة: <strong>${data.devices.length}</strong></p>
                                    <p class="text-sm text-blue-700">المُرسل: <strong>${data.transferred_by}</strong></p>
                                </div>
                                
                                <div class="mb-4 p-3 bg-yellow-50 rounded-lg">
                                    <p class="font-semibold text-yellow-800">تنبيه مهم</p>
                                    <p class="text-sm text-yellow-700">
                                        • سيتم استلام جميع الأجهزة معاً<br>
                                        • لا يمكن استلام جزء من التحويل<br>
                                        • تأكد من مراجعة جميع الأجهزة
                                    </p>
                                </div>
                                
                                <div class="p-3 bg-green-50 rounded-lg">
                                    <p class="font-semibold text-green-800">هل أنت متأكد من الاستلام؟</p>
                                </div>
                            </div>
                        `,
                        icon: 'question',
                        showCancelButton: true,
                        confirmButtonText: 'نعم، استلام جميع الأجهزة',
                        cancelButtonText: 'إلغاء',
                        confirmButtonColor: '#10B981',
                        width: '500px'
                    });
                    
                    if (result.isConfirmed) {
                        await this.processReceipt(transferNumber, warehouseId);
                    }
                } else {
                    Swal.fire('خطأ', data.message || 'فشل في جلب تفاصيل التحويل', 'error');
                }
            } catch (error) {
                console.error('Error:', error);
                Swal.fire('خطأ', 'حدث خطأ في الاتصال بالخادم', 'error');
            }
        },
        
                async processReceipt(transferNumber, warehouseId) {
            try {
                const response = await fetch('warehouse_api.php?action=receive_bulk_transfer', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: `accounting_transfer_number=${transferNumber}&to_warehouse_id=${warehouseId}`
                });
                
                const data = await response.json();
                
                if (data.success) {
                    await Swal.fire({
                        icon: 'success',
                        title: 'تم الاستلام بنجاح! 🎉',
                        html: `
                            <div class="text-center">
                                <div class="w-16 h-16 mx-auto mb-4 bg-green-100 rounded-full flex items-center justify-center">
                                    <svg class="w-8 h-8 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                    </svg>
                                </div>
                                <p class="text-lg font-semibold text-gray-800 mb-2">تم استلام التحويل بنجاح</p>
                                <p class="text-gray-600 mb-4">تم استلام <strong>${data.devices_count}</strong> جهاز</p>
                                <div class="bg-blue-50 p-3 rounded-lg">
                                    <p class="text-sm text-blue-700">سيتم تحديث الصفحة تلقائياً...</p>
                                </div>
                            </div>
                        `,
                        timer: 3000,
                        showConfirmButton: false
                    });
                    location.reload();
                } else {
                    Swal.fire('خطأ', data.message || 'فشل في استلام التحويل', 'error');
                }
            } catch (error) {
                console.error('Error:', error);
                Swal.fire('خطأ', 'حدث خطأ في الاتصال بالخادم', 'error');
            }
        },
        
        async editTransfer(transferNumber, warehouseId) {
            const result = await Swal.fire({
                title: 'طلب تعديل التحويل',
                html: `سبب طلب التعديل للتحويل رقم: <strong>${transferNumber}</strong>`,
                input: 'textarea',
                inputPlaceholder: 'اكتب سبب طلب التعديل...',
                showCancelButton: true,
                confirmButtonText: 'إرسال طلب التعديل',
                cancelButtonText: 'إلغاء',
                inputValidator: (value) => {
                    if (!value) return 'يرجى كتابة سبب طلب التعديل';
                }
            });
            
            if (result.isConfirmed) {
                try {
                    const response = await fetch('warehouse_api.php?action=request_transfer_edit', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                        body: `accounting_transfer_number=${transferNumber}&to_warehouse_id=${warehouseId}&edit_reason=${encodeURIComponent(result.value)}`
                    });
                    
                    const data = await response.json();
                    
                    if (data.success) {
                        Swal.fire('تم الإرسال', 'تم إرسال طلب التعديل للمُرسل', 'success');
                    } else {
                        Swal.fire('خطأ', data.message || 'فشل في إرسال طلب التعديل', 'error');
                    }
                } catch (error) {
                    console.error('Error:', error);
                    Swal.fire('خطأ', 'حدث خطأ في الاتصال بالخادم', 'error');
                }
            }
        }
    }));
});

// القائمة المتحركة للهواتف
document.addEventListener('DOMContentLoaded', function() {
    const mobileMenuButton = document.getElementById('mobile-menu-button');
    const mobileMenu = document.getElementById('mobile-menu');
    const navMenu = document.querySelector('nav');
    
    if (mobileMenuButton && mobileMenu) {
        mobileMenuButton.addEventListener('click', function() {
            mobileMenu.classList.toggle('hidden');
        });
        
        // إغلاق القائمة عند النقر خارجها
        document.addEventListener('click', function(event) {
            if (!mobileMenuButton.contains(event.target) && !mobileMenu.contains(event.target)) {
                mobileMenu.classList.add('hidden');
            }
        });
    }
    
    // تأثير التمرير للقائمة
    if (navMenu) {
        window.addEventListener('scroll', function() {
            if (window.scrollY > 50) {
                navMenu.classList.add('scrolled');
            } else {
                navMenu.classList.remove('scrolled');
            }
        });
    }
    
    // تحديد الصفحة النشطة
    const currentPath = window.location.pathname;
    const navLinks = document.querySelectorAll('.nav-link');
    
    navLinks.forEach(link => {
        if (link.getAttribute('href') === currentPath.split('/').pop()) {
            link.classList.add('active');
        }
    });
});
</script>

</body>
</html>
