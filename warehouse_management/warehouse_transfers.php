<?php
session_start();
require '../db.php';

// =================================================================================
// الحماية والصلاحيات
// =================================================================================
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$user_id = $_SESSION['user_id'];
$user_permissions = $_SESSION['permissions'];

// =================================================================================
// معالجة عرض تفاصيل التحويل من الإشعار
// =================================================================================
$selected_transfer_id = $_GET['transfer_id'] ?? null;
$selected_transfer_details = null;

if ($selected_transfer_id) {
    // جلب تفاصيل التحويل المحدد
    $transfer_details_query = $pdo->prepare("
        SELECT wt.*, 
               w1.warehouse_name as from_warehouse_name,
               w1.warehouse_number as from_warehouse_number,
               w2.warehouse_name as to_warehouse_name,
               w2.warehouse_number as to_warehouse_number,
               bl.item_number, bl.serial_number, bl.specs, bl.employee_name,
               u1.username as transfer_user_name,
               u2.username as receive_user_name,
               b1.branch_name as from_branch_name,
               b2.branch_name as to_branch_name
        FROM warehouse_transfers wt
        JOIN warehouses w1 ON wt.from_warehouse_id = w1.warehouse_id
        JOIN warehouses w2 ON wt.to_warehouse_id = w2.warehouse_id
        JOIN branches b1 ON w1.branch_id = b1.branch_id
        JOIN branches b2 ON w2.branch_id = b2.branch_id
        JOIN broken_laptops bl ON wt.laptop_id = bl.laptop_id
        JOIN users u1 ON wt.transfer_user_id = u1.user_id
        LEFT JOIN users u2 ON wt.receive_user_id = u2.user_id
        WHERE wt.transfer_id = ?
    ");
    $transfer_details_query->execute([$selected_transfer_id]);
    $selected_transfer_details = $transfer_details_query->fetch(PDO::FETCH_ASSOC);
}

// =================================================================================
// جلب البيانات
// =================================================================================
// جلب المخازن التي يمكن للمستخدم التحويل منها
$from_warehouses_query = $pdo->prepare("
    SELECT DISTINCT w.*, b.branch_name
    FROM warehouses w
    JOIN branches b ON w.branch_id = b.branch_id
    JOIN warehouse_permissions wp ON w.warehouse_id = wp.warehouse_id
    WHERE wp.user_id = ? AND wp.permission_type IN ('transfer_from', 'both') AND wp.status = 'active'
    ORDER BY w.warehouse_name
");
$from_warehouses_query->execute([$user_id]);
$from_warehouses = $from_warehouses_query->fetchAll(PDO::FETCH_ASSOC);

// جلب المخازن التي يمكن للمستخدم التحويل إليها
$to_warehouses_query = $pdo->prepare("
    SELECT DISTINCT w.*, b.branch_name
    FROM warehouses w
    JOIN branches b ON w.branch_id = b.branch_id
    JOIN warehouse_permissions wp ON w.warehouse_id = wp.warehouse_id
    WHERE wp.user_id = ? AND wp.permission_type IN ('transfer_to', 'both') AND wp.status = 'active'
    ORDER BY w.warehouse_name
");
$to_warehouses_query->execute([$user_id]);
$to_warehouses = $to_warehouses_query->fetchAll(PDO::FETCH_ASSOC);

// جلب التحويلات الصادرة (من المخازن التي يمكن التحويل منها)
$outgoing_transfers_query = $pdo->prepare("
    SELECT wt.*, 
           w1.warehouse_name as from_warehouse_name,
           w2.warehouse_name as to_warehouse_name,
           CONCAT(bl.item_number, ' - ', bl.serial_number) as device_info,
           bl.serial_number,
           u1.username as transfer_user_name,
           u2.username as receive_user_name
    FROM warehouse_transfers wt
    JOIN warehouses w1 ON wt.from_warehouse_id = w1.warehouse_id
    JOIN warehouses w2 ON wt.to_warehouse_id = w2.warehouse_id
    JOIN broken_laptops bl ON wt.laptop_id = bl.laptop_id
    JOIN users u1 ON wt.transfer_user_id = u1.user_id
    LEFT JOIN users u2 ON wt.receive_user_id = u2.user_id
    WHERE wt.transfer_user_id = ? AND wt.transfer_status IN ('pending', 'in_transit')
    ORDER BY wt.transfer_date DESC
");
$outgoing_transfers_query->execute([$user_id]);
$outgoing_transfers = $outgoing_transfers_query->fetchAll(PDO::FETCH_ASSOC);

// جلب التحويلات الواردة (إلى المخازن التي يمكن استلامها)
$incoming_transfers_query = $pdo->prepare("
    SELECT wt.*, 
           w1.warehouse_name as from_warehouse_name,
           w2.warehouse_name as to_warehouse_name,
           CONCAT(bl.item_number, ' - ', bl.serial_number) as device_info,
           bl.serial_number,
           u1.username as transfer_user_name,
           u2.username as receive_user_name
    FROM warehouse_transfers wt
    JOIN warehouses w1 ON wt.from_warehouse_id = w1.warehouse_id
    JOIN warehouses w2 ON wt.to_warehouse_id = w2.warehouse_id
    JOIN broken_laptops bl ON wt.laptop_id = bl.laptop_id
    JOIN users u1 ON wt.transfer_user_id = u1.user_id
    LEFT JOIN users u2 ON wt.receive_user_id = u2.user_id
    WHERE wt.to_warehouse_id IN (
        SELECT warehouse_id FROM warehouse_permissions 
        WHERE user_id = ? AND permission_type IN ('transfer_to', 'both') AND status = 'active'
    ) AND wt.transfer_status = 'in_transit'
    ORDER BY wt.transfer_date DESC
");
$incoming_transfers_query->execute([$user_id]);
$incoming_transfers = $incoming_transfers_query->fetchAll(PDO::FETCH_ASSOC);

// جلب الأجهزة المتاحة للتحويل (في المخازن التي يمكن التحويل منها)
$available_devices_query = $pdo->prepare("
    SELECT bl.*, w.warehouse_name
    FROM broken_laptops bl
    JOIN warehouses w ON EXISTS (
        SELECT 1 FROM branches b 
        WHERE b.branch_id = w.branch_id 
        AND b.branch_name = bl.branch_name
    )
    JOIN warehouse_permissions wp ON w.warehouse_id = wp.warehouse_id
    WHERE wp.user_id = ? AND wp.permission_type IN ('transfer_from', 'both') 
    AND wp.status = 'active' AND bl.status != 'deleted'
    AND bl.laptop_id NOT IN (
        SELECT laptop_id FROM warehouse_transfers 
        WHERE transfer_status IN ('pending', 'in_transit')
    )
    ORDER BY bl.item_number
");
$available_devices_query->execute([$user_id]);
$available_devices = $available_devices_query->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>التحويلات بين المخازن</title>
    
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="warehouse_navigation.css">
    
    <style>
        body { font-family: 'Cairo', sans-serif; }
        .transfer-card { transition: transform 0.2s, box-shadow 0.2s; }
        .transfer-card:hover { transform: translateY(-2px); box-shadow: 0 10px 25px rgba(0,0,0,0.1); }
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
                <a href="warehouse_transfers.php" class="nav-link text-blue-600 font-semibold border-b-2 border-blue-600 pb-2">التحويلات</a>
                <a href="warehouse_accounting_transfers.php" class="nav-link text-gray-600 hover:text-blue-600 transition-colors">التحويل المحاسبي</a>
                <a href="warehouse_receive_transfers.php" class="nav-link text-gray-600 hover:text-blue-600 transition-colors">استلام التحويلات</a>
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
                <a href="warehouse_transfers.php" class="block px-3 py-2 text-blue-600 font-semibold bg-blue-50 rounded-lg">التحويلات</a>
                <a href="warehouse_accounting_transfers.php" class="block px-3 py-2 text-gray-600 hover:text-blue-600 hover:bg-gray-50 rounded-lg">التحويل المحاسبي</a>
                <a href="warehouse_receive_transfers.php" class="block px-3 py-2 text-gray-600 hover:text-blue-600 hover:bg-gray-50 rounded-lg">استلام التحويلات</a>
                <a href="warehouse_reports.php" class="block px-3 py-2 text-gray-600 hover:text-blue-600 hover:bg-gray-50 rounded-lg">التقارير</a>
                <a href="warehouse_time_reports.php" class="block px-3 py-2 text-gray-600 hover:text-blue-600 hover:bg-gray-50 rounded-lg">تقارير الأوقات</a>
                <a href="device_movement_report.php" class="block px-3 py-2 text-gray-600 hover:text-blue-600 hover:bg-gray-50 rounded-lg">تقرير الحركة</a>
                <a href="warehouse_system_logs.php" class="block px-3 py-2 text-gray-600 hover:text-blue-600 hover:bg-gray-50 rounded-lg">سجلات النظام</a>
            </div>
        </div>
    </div>
</nav>

<div class="container mx-auto p-4 sm:p-6 lg:p-8">
    
    <!-- Header -->
    <div class="flex justify-between items-center mb-8">
        <div>
            <h1 class="text-3xl font-bold text-gray-800">التحويلات بين المخازن</h1>
            <p class="text-gray-600">إدارة التحويلات والاستلام بين المخازن</p>
        </div>
        <div class="flex items-center gap-4">
        <a href="warehouse_accounting_transfers.php" class="px-6 py-3 bg-green-600 text-white font-semibold rounded-lg shadow-md hover:bg-green-700 flex items-center gap-2">
        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"></path>
                </svg>
                <span>إنشاء تحويل جديد</span>
            </button>
            <a href="warehouses.php" class="px-6 py-3 bg-green-600 text-white font-semibold rounded-lg shadow-md hover:bg-green-700 flex items-center gap-2">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"></path>
                </svg>
                <span>إدارة المخازن</span>
            </a>
            <a href="index.php" class="text-sm text-blue-600 hover:underline">العودة للرئيسية</a>
        </div>
    </div>

    <!-- عرض تفاصيل التحويل المحدد من الإشعار -->
    <?php if ($selected_transfer_details): ?>
    <div class="bg-white rounded-xl shadow-lg p-6 mb-8 border-r-4 border-blue-500">
        <div class="flex justify-between items-start mb-4">
            <h2 class="text-xl font-bold text-gray-800">تفاصيل التحويل #<?= $selected_transfer_details['transfer_id'] ?></h2>
            <span class="px-3 py-1 rounded-full text-sm font-medium 
                <?= $selected_transfer_details['transfer_status'] === 'pending' ? 'bg-yellow-100 text-yellow-800' : 
                    ($selected_transfer_details['transfer_status'] === 'in_transit' ? 'bg-blue-100 text-blue-800' : 
                    'bg-green-100 text-green-800') ?>">
                <?= $selected_transfer_details['transfer_status'] === 'pending' ? 'في الانتظار' : 
                    ($selected_transfer_details['transfer_status'] === 'in_transit' ? 'قيد النقل' : 'مكتمل') ?>
            </span>
        </div>
        
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <!-- معلومات الجهاز -->
            <div class="bg-gray-50 p-4 rounded-lg">
                <h3 class="font-semibold text-gray-800 mb-3">معلومات الجهاز</h3>
                <div class="space-y-2 text-sm">
                    <div class="flex justify-between">
                        <span class="text-gray-600">رقم الجهاز:</span>
                        <span class="font-medium">#<?= $selected_transfer_details['laptop_id'] ?></span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-600">رقم الصنف:</span>
                        <span class="font-medium"><?= htmlspecialchars($selected_transfer_details['item_number'] ?? 'غير محدد') ?></span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-600">الرقم التسلسلي:</span>
                        <span class="font-medium"><?= htmlspecialchars($selected_transfer_details['serial_number'] ?? 'غير محدد') ?></span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-600">المواصفات:</span>
                        <span class="font-medium"><?= htmlspecialchars($selected_transfer_details['specs'] ?? 'غير محدد') ?></span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-600">اسم الموظف:</span>
                        <span class="font-medium"><?= htmlspecialchars($selected_transfer_details['employee_name'] ?? 'غير محدد') ?></span>
                    </div>
                </div>
            </div>

            <!-- معلومات التحويل -->
            <div class="bg-gray-50 p-4 rounded-lg">
                <h3 class="font-semibold text-gray-800 mb-3">معلومات التحويل</h3>
                <div class="space-y-2 text-sm">
                    <div class="flex justify-between">
                        <span class="text-gray-600">من مخزن:</span>
                        <span class="font-medium"><?= htmlspecialchars($selected_transfer_details['from_branch_name']) ?> - <?= htmlspecialchars($selected_transfer_details['from_warehouse_name']) ?></span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-600">رقم المخزن المرسل:</span>
                        <span class="font-medium"><?= htmlspecialchars($selected_transfer_details['from_warehouse_number'] ?? 'غير محدد') ?></span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-600">إلى مخزن:</span>
                        <span class="font-medium"><?= htmlspecialchars($selected_transfer_details['to_branch_name']) ?> - <?= htmlspecialchars($selected_transfer_details['to_warehouse_name']) ?></span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-600">رقم المخزن المستقبل:</span>
                        <span class="font-medium"><?= htmlspecialchars($selected_transfer_details['to_warehouse_number'] ?? 'غير محدد') ?></span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-600">تاريخ التحويل:</span>
                        <span class="font-medium"><?= date('Y-m-d', strtotime($selected_transfer_details['transfer_date'])) ?></span>
                    </div>
                </div>
            </div>
        </div>

        <!-- معلومات إضافية -->
        <div class="mt-6 bg-gray-50 p-4 rounded-lg">
            <h3 class="font-semibold text-gray-800 mb-3">معلومات إضافية</h3>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4 text-sm">
                <div class="flex justify-between">
                    <span class="text-gray-600">المستخدم المرسل:</span>
                    <span class="font-medium"><?= htmlspecialchars($selected_transfer_details['transfer_user_name']) ?></span>
                </div>
                <?php if ($selected_transfer_details['receive_user_name']): ?>
                <div class="flex justify-between">
                    <span class="text-gray-600">المستخدم المستلم:</span>
                    <span class="font-medium"><?= htmlspecialchars($selected_transfer_details['receive_user_name']) ?></span>
                </div>
                <?php endif; ?>
                <?php if ($selected_transfer_details['accounting_transfer_number']): ?>
                <div class="flex justify-between">
                    <span class="text-gray-600">رقم التحويل المحاسبي:</span>
                    <span class="font-medium"><?= htmlspecialchars($selected_transfer_details['accounting_transfer_number']) ?></span>
                </div>
                <?php endif; ?>
            </div>
            
            <?php if ($selected_transfer_details['notes']): ?>
            <div class="mt-4">
                <span class="text-gray-600 text-sm">ملاحظات:</span>
                <p class="text-gray-800 mt-1"><?= htmlspecialchars($selected_transfer_details['notes']) ?></p>
            </div>
            <?php endif; ?>
        </div>

        <!-- أزرار الإجراءات -->
        <div class="mt-6 flex gap-4">
            <a href="?transfer_id=<?= $selected_transfer_details['transfer_id'] ?>" 
               class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors">
                تحديث الصفحة
            </a>
            <a href="warehouse_transfers.php" 
               class="px-4 py-2 bg-gray-500 text-white rounded-lg hover:bg-gray-600 transition-colors">
                عرض جميع التحويلات
            </a>
        </div>
    </div>
    <?php endif; ?>

    <!-- Statistics Cards -->
    <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-8">
        <div class="bg-white rounded-xl shadow-md p-6 border-l-4 border-blue-500">
            <div class="flex items-center">
                <div class="p-3 bg-blue-100 rounded-full">
                    <svg class="w-8 h-8 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"></path>
                    </svg>
                </div>
                <div class="mr-4">
                    <p class="text-2xl font-bold text-gray-800"><?= count($outgoing_transfers) ?></p>
                    <p class="text-gray-600">التحويلات الصادرة</p>
                </div>
            </div>
        </div>

        <div class="bg-white rounded-xl shadow-md p-6 border-l-4 border-green-500">
            <div class="flex items-center">
                <div class="p-3 bg-green-100 rounded-full">
                    <svg class="w-8 h-8 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"></path>
                    </svg>
                </div>
                <div class="mr-4">
                    <p class="text-2xl font-bold text-gray-800"><?= count($incoming_transfers) ?></p>
                    <p class="text-gray-600">التحويلات الواردة</p>
                </div>
            </div>
        </div>

        <div class="bg-white rounded-xl shadow-md p-6 border-l-4 border-yellow-500">
            <div class="flex items-center">
                <div class="p-3 bg-yellow-100 rounded-full">
                    <svg class="w-8 h-8 text-yellow-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17.25v1.007a3 3 0 01-.879 2.122L7.5 21h9l-1.621-.621A3 3 0 0115 18.257V17.25m6-12V15a2.25 2.25 0 01-2.25 2.25H5.25A2.25 2.25 0 013 15V5.25A2.25 2.25 0 015.25 3h13.5A2.25 2.25 0 0121 5.25z"></path>
                    </svg>
                </div>
                <div class="mr-4">
                    <p class="text-2xl font-bold text-gray-800"><?= count($available_devices) ?></p>
                    <p class="text-gray-600">الأجهزة المتاحة</p>
                </div>
            </div>
        </div>

        <div class="bg-white rounded-xl shadow-md p-6 border-l-4 border-purple-500">
            <div class="flex items-center">
                <div class="p-3 bg-purple-100 rounded-full">
                    <svg class="w-8 h-8 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"></path>
                    </svg>
                </div>
                <div class="mr-4">
                    <p class="text-2xl font-bold text-gray-800"><?= count($from_warehouses) ?></p>
                    <p class="text-gray-600">المخازن المتاحة</p>
                </div>
            </div>
        </div>
    </div>

    <!-- Tabs -->
    <div class="mb-8">
        <div class="border-b border-gray-200">
            <nav class="-mb-px flex space-x-8" aria-label="Tabs">
                <button onclick="showTab('outgoing')" class="tab-button border-b-2 border-blue-500 py-2 px-1 text-sm font-medium text-blue-600" id="outgoing-tab">
                    التحويلات الصادرة (<?= count($outgoing_transfers) ?>)
                </button>
                <button onclick="showTab('incoming')" class="tab-button border-b-2 border-transparent py-2 px-1 text-sm font-medium text-gray-500 hover:text-gray-700 hover:border-gray-300" id="incoming-tab">
                    التحويلات الواردة (<?= count($incoming_transfers) ?>)
                </button>
            </nav>
        </div>
    </div>

    <!-- Outgoing Transfers Tab -->
    <div id="outgoing-content" class="tab-content">
        <?php if (empty($outgoing_transfers)): ?>
        <div class="text-center py-16">
            <svg class="mx-auto h-12 w-12 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"></path>
            </svg>
            <h3 class="mt-2 text-sm font-medium text-gray-900">لا توجد تحويلات صادرة</h3>
            <p class="mt-1 text-sm text-gray-500">ابدأ بإنشاء تحويل جديد.</p>
        </div>
        <?php else: ?>
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <?php foreach ($outgoing_transfers as $transfer): ?>
            <div class="transfer-card bg-white rounded-xl shadow-md p-6 border-l-4 border-blue-500">
                <div class="flex justify-between items-start mb-4">
                    <div>
                        <h3 class="text-lg font-semibold text-gray-800"><?= htmlspecialchars($transfer['device_info']) ?></h3>
                        <p class="text-sm text-gray-500"><?= htmlspecialchars($transfer['serial_number']) ?></p>
                    </div>
                    <span class="px-3 py-1 text-xs font-semibold rounded-full 
                          <?= $transfer['transfer_status'] === 'pending' ? 'bg-yellow-100 text-yellow-700' : 'bg-blue-100 text-blue-700' ?>">
                        <?= getTransferStatusText($transfer['transfer_status']) ?>
                    </span>
                </div>

                <div class="space-y-3 mb-4">
                    <div class="flex items-center text-sm text-gray-600">
                        <svg class="w-4 h-4 ml-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"></path>
                        </svg>
                        <span>من: <?= htmlspecialchars($transfer['from_warehouse_name']) ?></span>
                    </div>
                    
                    <div class="flex items-center text-sm text-gray-600">
                        <svg class="w-4 h-4 ml-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"></path>
                        </svg>
                        <span>إلى: <?= htmlspecialchars($transfer['to_warehouse_name']) ?></span>
                    </div>

                    <div class="flex items-center text-sm text-gray-600">
                        <svg class="w-4 h-4 ml-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                        </svg>
                        <span>تاريخ التحويل: <?= date('Y-m-d H:i', strtotime($transfer['transfer_date'])) ?></span>
                    </div>

                    <?php if ($transfer['accounting_transfer_number']): ?>
                    <div class="flex items-center text-sm text-gray-600">
                        <svg class="w-4 h-4 ml-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                        </svg>
                        <span>رقم التحويل المحاسبي: <?= htmlspecialchars($transfer['accounting_transfer_number']) ?></span>
                    </div>
                    <?php endif; ?>
                </div>

                <div class="flex items-center gap-2 pt-4 border-t border-gray-200">
                    <?php if ($transfer['transfer_status'] === 'pending'): ?>
                    <button onclick="openEditTransferModal(<?= $transfer['transfer_id'] ?>)" class="flex-1 px-3 py-2 text-sm bg-yellow-100 text-yellow-700 rounded-lg hover:bg-yellow-200">
                        تعديل
                    </button>
                    <?php endif; ?>
                    <button onclick="cancelTransfer(<?= $transfer['transfer_id'] ?>)" class="flex-1 px-3 py-2 text-sm bg-red-100 text-red-700 rounded-lg hover:bg-red-200">
                        إلغاء التحويل
                    </button>
                    <button onclick="viewTransferDetails(<?= $transfer['transfer_id'] ?>)" class="flex-1 px-3 py-2 text-sm bg-blue-100 text-blue-700 rounded-lg hover:bg-blue-200">
                        تفاصيل
                    </button>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>

    <!-- Incoming Transfers Tab -->
    <div id="incoming-content" class="tab-content hidden">
        <?php if (empty($incoming_transfers)): ?>
        <div class="text-center py-16">
            <svg class="mx-auto h-12 w-12 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"></path>
            </svg>
            <h3 class="mt-2 text-sm font-medium text-gray-900">لا توجد تحويلات واردة</h3>
            <p class="mt-1 text-sm text-gray-500">جميع التحويلات تم استلامها أو لا توجد تحويلات جديدة.</p>
        </div>
        <?php else: ?>
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <?php foreach ($incoming_transfers as $transfer): ?>
            <div class="transfer-card bg-white rounded-xl shadow-md p-6 border-l-4 border-green-500">
                <div class="flex justify-between items-start mb-4">
                    <div>
                        <h3 class="text-lg font-semibold text-gray-800"><?= htmlspecialchars($transfer['device_info']) ?></h3>
                        <p class="text-sm text-gray-500"><?= htmlspecialchars($transfer['serial_number']) ?></p>
                    </div>
                    <span class="px-3 py-1 text-xs font-semibold rounded-full bg-blue-100 text-blue-700">
                        في الطريق
                    </span>
                </div>

                <div class="space-y-3 mb-4">
                    <div class="flex items-center text-sm text-gray-600">
                        <svg class="w-4 h-4 ml-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"></path>
                        </svg>
                        <span>من: <?= htmlspecialchars($transfer['from_warehouse_name']) ?></span>
                    </div>
                    
                    <div class="flex items-center text-sm text-gray-600">
                        <svg class="w-4 h-4 ml-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"></path>
                        </svg>
                        <span>إلى: <?= htmlspecialchars($transfer['to_warehouse_name']) ?></span>
                    </div>

                    <div class="flex items-center text-sm text-gray-600">
                        <svg class="w-4 h-4 ml-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                        </svg>
                        <span>تاريخ التحويل: <?= date('Y-m-d H:i', strtotime($transfer['transfer_date'])) ?></span>
                    </div>

                    <div class="flex items-center text-sm text-gray-600">
                        <svg class="w-4 h-4 ml-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path>
                        </svg>
                        <span>المحول: <?= htmlspecialchars($transfer['transfer_user_name']) ?></span>
                    </div>
                </div>

                <div class="flex items-center gap-2 pt-4 border-t border-gray-200">
                    <button onclick="confirmReceipt(<?= $transfer['transfer_id'] ?>)" class="flex-1 px-3 py-2 text-sm bg-green-100 text-green-700 rounded-lg hover:bg-green-200">
                        تأكيد الاستلام
                    </button>
                    <button onclick="viewTransferDetails(<?= $transfer['transfer_id'] ?>)" class="flex-1 px-3 py-2 text-sm bg-blue-100 text-blue-700 rounded-lg hover:bg-blue-200">
                        تفاصيل
                    </button>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- Modal تعديل التحويل -->
<div id="editTransferModal" class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50 hidden">
    <div class="bg-white rounded-xl p-6 max-w-2xl w-full mx-4 max-h-[90vh] overflow-y-auto">
        <div class="flex justify-between items-center mb-6">
            <h3 class="text-xl font-bold text-gray-800">تعديل التحويل</h3>
            <button onclick="document.getElementById('editTransferModal').classList.add('hidden')" 
                    class="text-gray-500 hover:text-gray-700">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                </svg>
            </button>
        </div>
        
        <form id="editTransferForm" class="space-y-6">
            <input type="hidden" id="edit_transfer_id" name="transfer_id">
            <input type="hidden" id="edit_laptop_id" name="laptop_id">
            
            <!-- معلومات الجهاز -->
            <div class="bg-blue-50 p-4 rounded-lg">
                <h4 class="font-semibold text-blue-800 mb-2">معلومات الجهاز</h4>
                <p id="edit_device_info" class="text-blue-700"></p>
            </div>
            
            <!-- معلومات المخازن -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div class="bg-gray-50 p-4 rounded-lg">
                    <h4 class="font-semibold text-gray-800 mb-2">المخزن المصدر</h4>
                    <p id="edit_from_warehouse_info" class="text-gray-700"></p>
                    <input type="hidden" id="edit_from_warehouse_id" name="from_warehouse_id">
                </div>
                
                <div class="bg-gray-50 p-4 rounded-lg">
                    <h4 class="font-semibold text-gray-800 mb-2">المخزن المستلم</h4>
                    <p id="edit_to_warehouse_info" class="text-gray-700"></p>
                    <input type="hidden" id="edit_to_warehouse_id" name="to_warehouse_id">
                </div>
            </div>
            
            <!-- رقم التحويل المحاسبي -->
            <div>
                <label for="edit_accounting_transfer_number" class="block text-sm font-medium text-gray-700 mb-2">
                    رقم التحويل المحاسبي
                </label>
                <input type="text" id="edit_accounting_transfer_number" name="accounting_transfer_number"
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                       placeholder="أدخل رقم التحويل المحاسبي">
            </div>
            
            <!-- الملاحظات -->
            <div>
                <label for="edit_notes" class="block text-sm font-medium text-gray-700 mb-2">
                    الملاحظات
                </label>
                <textarea id="edit_notes" name="notes" rows="3"
                          class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                          placeholder="أدخل ملاحظات إضافية"></textarea>
            </div>
            
            <!-- أزرار الإجراءات -->
            <div class="flex justify-end gap-3 pt-4 border-t">
                <button type="button" onclick="document.getElementById('editTransferModal').classList.add('hidden')"
                        class="px-4 py-2 text-gray-600 bg-gray-100 rounded-lg hover:bg-gray-200 transition-colors">
                    إلغاء
                </button>
                <button type="button" onclick="saveTransferEdit()"
                        class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors">
                    حفظ التعديلات
                </button>
            </div>
        </form>
    </div>
</div>

<script>
// المتغيرات العامة
let fromWarehouses = <?= json_encode($from_warehouses, JSON_UNESCAPED_UNICODE) ?>;
let toWarehouses = <?= json_encode($to_warehouses, JSON_UNESCAPED_UNICODE) ?>;
let availableDevices = <?= json_encode($available_devices, JSON_UNESCAPED_UNICODE) ?>;

function showTab(tabName) {
    // Hide all tab contents
    const tabContents = document.querySelectorAll('.tab-content');
    tabContents.forEach(content => content.classList.add('hidden'));
    
    // Remove active state from all tab buttons
    const tabButtons = document.querySelectorAll('.tab-button');
    tabButtons.forEach(button => {
        button.classList.remove('border-blue-500', 'text-blue-600');
        button.classList.add('border-transparent', 'text-gray-500');
    });
    
    // Show selected tab content
    document.getElementById(tabName + '-content').classList.remove('hidden');
    
    // Activate selected tab button
    document.getElementById(tabName + '-tab').classList.remove('border-transparent', 'text-gray-500');
    document.getElementById(tabName + '-tab').classList.add('border-blue-500', 'text-blue-600');
}

function openCreateTransferModal() {
    // جلب المخازن المتاحة
    fetch('warehouse_api.php?action=get_warehouse_stats')
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                showCreateTransferModal();
            } else {
                Swal.fire('خطأ', data.error, 'error');
            }
        })
        .catch(error => {
            console.error('Error:', error);
            Swal.fire('خطأ', 'حدث خطأ أثناء تحميل البيانات', 'error');
        });
}

function showCreateTransferModal() {
    Swal.fire({
        title: 'إنشاء تحويل جديد',
        html: `
            <div class="text-right">
                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 mb-2">الجهاز</label>
                    <div class="flex gap-2">
                        <select id="laptop_id" class="flex-1 px-3 py-2 border border-gray-300 rounded-md">
                            <option value="">اختر الجهاز</option>
                            ${availableDevices.map(device => 
                                `<option value="${device.laptop_id}">${device.item_number} - ${device.serial_number}</option>`
                            ).join('')}
                        </select>
                        <button type="button" onclick="openBarcodeScanner()" class="px-3 py-2 bg-blue-600 text-white rounded-md hover:bg-blue-700">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm12 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z"></path>
                            </svg>
                        </button>
                    </div>
                    <input type="text" id="barcode_input" class="w-full px-3 py-2 border border-gray-300 rounded-md mt-2" placeholder="أو امسح الباركود هنا..." style="display:none;">
                </div>
                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 mb-2">من مخزن</label>
                    <select id="from_warehouse_id" class="w-full px-3 py-2 border border-gray-300 rounded-md">
                        <option value="">اختر المخزن المصدر</option>
                        ${fromWarehouses.map(warehouse => 
                            `<option value="${warehouse.warehouse_id}">${warehouse.warehouse_name}</option>`
                        ).join('')}
                    </select>
                </div>
                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 mb-2">إلى مخزن</label>
                    <select id="to_warehouse_id" class="w-full px-3 py-2 border border-gray-300 rounded-md">
                        <option value="">اختر المخزن المقصد</option>
                        ${toWarehouses.map(warehouse => 
                            `<option value="${warehouse.warehouse_id}">${warehouse.warehouse_name}</option>`
                        ).join('')}
                    </select>
                </div>
                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 mb-2">رقم التحويل المحاسبي (اختياري)</label>
                    <input type="text" id="accounting_transfer_number" class="w-full px-3 py-2 border border-gray-300 rounded-md" placeholder="رقم التحويل">
                </div>
                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 mb-2">ملاحظات (اختياري)</label>
                    <textarea id="notes" class="w-full px-3 py-2 border border-gray-300 rounded-md" rows="3" placeholder="ملاحظات إضافية"></textarea>
                </div>
            </div>
        `,
        showCancelButton: true,
        confirmButtonText: 'إنشاء التحويل',
        cancelButtonText: 'إلغاء',
        preConfirm: () => {
            const laptop_id = document.getElementById('laptop_id').value;
            const from_warehouse_id = document.getElementById('from_warehouse_id').value;
            const to_warehouse_id = document.getElementById('to_warehouse_id').value;
            const accounting_transfer_number = document.getElementById('accounting_transfer_number').value;
            const notes = document.getElementById('notes').value;
            
            if (!laptop_id || !from_warehouse_id || !to_warehouse_id) {
                Swal.showValidationMessage('جميع الحقول مطلوبة');
                return false;
            }
            
            return { laptop_id, from_warehouse_id, to_warehouse_id, accounting_transfer_number, notes };
        }
    }).then((result) => {
        if (result.isConfirmed) {
            createTransfer(result.value);
        }
    });
}

function createTransfer(data) {
    const formData = new FormData();
    formData.append('action', 'create_transfer');
    formData.append('laptop_id', data.laptop_id);
    formData.append('from_warehouse_id', data.from_warehouse_id);
    formData.append('to_warehouse_id', data.to_warehouse_id);
    formData.append('accounting_transfer_number', data.accounting_transfer_number);
    formData.append('notes', data.notes);
    
    fetch('warehouse_api.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            Swal.fire('نجح', data.message, 'success');
            setTimeout(() => location.reload(), 1500);
        } else {
            Swal.fire('خطأ', data.error, 'error');
        }
    })
    .catch(error => {
        console.error('Error:', error);
        Swal.fire('خطأ', 'حدث خطأ أثناء إنشاء التحويل', 'error');
    });
}

function cancelTransfer(transferId) {
    Swal.fire({
        title: 'هل أنت متأكد؟',
        text: 'سيتم إلغاء التحويل نهائياً',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'نعم، ألغِ!',
        cancelButtonText: 'إلغاء'
    }).then((result) => {
        if (result.isConfirmed) {
            const formData = new FormData();
            formData.append('action', 'cancel_transfer');
            formData.append('transfer_id', transferId);
            
            fetch('warehouse_api.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    Swal.fire('نجح', data.message, 'success');
                    setTimeout(() => location.reload(), 1500);
                } else {
                    Swal.fire('خطأ', data.error, 'error');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                Swal.fire('خطأ', 'حدث خطأ أثناء إلغاء التحويل', 'error');
            });
        }
    });
}

function confirmReceipt(transferId) {
    Swal.fire({
        title: 'تأكيد الاستلام',
        text: 'هل تريد تأكيد استلام الجهاز؟',
        icon: 'question',
        showCancelButton: true,
        confirmButtonText: 'نعم، استلم!',
        cancelButtonText: 'إلغاء'
    }).then((result) => {
        if (result.isConfirmed) {
            const formData = new FormData();
            formData.append('action', 'confirm_receipt');
            formData.append('transfer_id', transferId);
            
            fetch('warehouse_api.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    Swal.fire('نجح', data.message, 'success');
                    setTimeout(() => location.reload(), 1500);
                } else {
                    Swal.fire('خطأ', data.error, 'error');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                Swal.fire('خطأ', 'حدث خطأ أثناء تأكيد الاستلام', 'error');
            });
        }
    });
}

function viewTransferDetails(transferId) {
    fetch(`warehouse_api.php?action=get_transfer_details&transfer_id=${transferId}`)
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                const transfer = data.transfer;
                Swal.fire({
                    title: `تفاصيل التحويل #${transfer.transfer_id}`,
                    html: `
                        <div class="text-right text-sm">
                            <div class="grid grid-cols-2 gap-4">
                                <div>
                                    <p><strong>الجهاز:</strong> ${transfer.device_info}</p>
                                    <p><strong>الرقم التسلسلي:</strong> ${transfer.serial_number}</p>
                                    <p><strong>من مخزن:</strong> ${transfer.from_warehouse_name}</p>
                                    <p><strong>إلى مخزن:</strong> ${transfer.to_warehouse_name}</p>
                                </div>
                                <div>
                                    <p><strong>المحول:</strong> ${transfer.transfer_user_name}</p>
                                    <p><strong>تاريخ التحويل:</strong> ${new Date(transfer.transfer_date).toLocaleString('ar-SA')}</p>
                                    <p><strong>الحالة:</strong> ${getTransferStatusText(transfer.transfer_status)}</p>
                                    ${transfer.accounting_transfer_number ? `<p><strong>رقم التحويل المحاسبي:</strong> ${transfer.accounting_transfer_number}</p>` : ''}
                                </div>
                            </div>
                            ${transfer.notes ? `<div class="mt-4"><strong>ملاحظات:</strong> ${transfer.notes}</div>` : ''}
                            ${transfer.is_received ? `<div class="mt-4"><strong>تم الاستلام بواسطة:</strong> ${transfer.receive_user_name || 'غير محدد'}</div>` : ''}
                            ${transfer.receive_date ? `<div class="mt-2"><strong>تاريخ الاستلام:</strong> ${new Date(transfer.receive_date).toLocaleString('ar-SA')}</div>` : ''}
                        </div>
                    `,
                    confirmButtonText: 'إغلاق'
                });
            } else {
                Swal.fire('خطأ', data.error, 'error');
            }
        })
        .catch(error => {
            console.error('Error:', error);
            Swal.fire('خطأ', 'حدث خطأ أثناء جلب التفاصيل', 'error');
        });
}

// وظائف مسح الباركود
function openBarcodeScanner() {
    const barcodeInput = document.getElementById('barcode_input');
    barcodeInput.style.display = barcodeInput.style.display === 'none' ? 'block' : 'none';
    
    if (barcodeInput.style.display === 'block') {
        barcodeInput.focus();
        barcodeInput.addEventListener('input', handleBarcodeInput);
    }
}

function handleBarcodeInput(event) {
    const barcode = event.target.value.trim();
    if (barcode.length > 5) { // افتراض أن الباركود أطول من 5 أحرف
        searchDeviceByBarcode(barcode);
    }
}

// =================================================================================
// دوال تعديل التحويل
// =================================================================================

/**
 * فتح نافذة تعديل التحويل
 */
function openEditTransferModal(transferId) {
    // جلب تفاصيل التحويل
    fetch(`warehouse_api.php?action=get_transfer_details&transfer_id=${transferId}`)
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                populateEditTransferForm(data.transfer);
                document.getElementById('editTransferModal').classList.remove('hidden');
            } else {
                Swal.fire('خطأ', data.error || 'فشل في جلب تفاصيل التحويل', 'error');
            }
        })
        .catch(error => {
            console.error('Error:', error);
            Swal.fire('خطأ', 'حدث خطأ في الاتصال بالخادم', 'error');
        });
}

/**
 * ملء نموذج تعديل التحويل
 */
function populateEditTransferForm(transfer) {
    document.getElementById('edit_transfer_id').value = transfer.transfer_id;
    document.getElementById('edit_laptop_id').value = transfer.laptop_id;
    document.getElementById('edit_from_warehouse_id').value = transfer.from_warehouse_id;
    document.getElementById('edit_to_warehouse_id').value = transfer.to_warehouse_id;
    document.getElementById('edit_accounting_transfer_number').value = transfer.accounting_transfer_number || '';
    document.getElementById('edit_notes').value = transfer.notes || '';
    
    // عرض معلومات الجهاز
    document.getElementById('edit_device_info').textContent = 
        `رقم الصنف: ${transfer.item_number || 'غير محدد'} | الرقم التسلسلي: ${transfer.serial_number || 'غير محدد'}`;
    
    // عرض معلومات المخازن
    document.getElementById('edit_from_warehouse_info').textContent = transfer.from_warehouse_name;
    document.getElementById('edit_to_warehouse_info').textContent = transfer.to_warehouse_name;
}

/**
 * حفظ تعديل التحويل
 */
async function saveTransferEdit() {
    const formData = new FormData(document.getElementById('editTransferForm'));
    formData.append('action', 'update_transfer');
    
    try {
        const response = await fetch('warehouse_api.php', {
            method: 'POST',
            body: formData
        });
        
        const data = await response.json();
        
        if (data.success) {
            Swal.fire({
                icon: 'success',
                title: 'تم التعديل بنجاح!',
                text: 'تم تحديث التحويل بنجاح',
                timer: 2000,
                showConfirmButton: false
            });
            
            // إغلاق النافذة وتحديث الصفحة
            document.getElementById('editTransferModal').classList.add('hidden');
            location.reload();
        } else {
            Swal.fire('خطأ', data.error || 'فشل في تحديث التحويل', 'error');
        }
    } catch (error) {
        console.error('Error:', error);
        Swal.fire('خطأ', 'حدث خطأ في الاتصال بالخادم', 'error');
    }
}

/**
 * إلغاء التحويل
 */
async function cancelTransfer(transferId) {
    const result = await Swal.fire({
        title: 'تأكيد إلغاء التحويل',
        text: 'هل أنت متأكد من إلغاء هذا التحويل؟',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'نعم، إلغاء التحويل',
        cancelButtonText: 'إلغاء',
        confirmButtonColor: '#EF4444'
    });
    
    if (result.isConfirmed) {
        try {
            const response = await fetch('warehouse_api.php?action=cancel_transfer', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: `transfer_id=${transferId}`
            });
            
            const data = await response.json();
            
            if (data.success) {
                Swal.fire({
                    icon: 'success',
                    title: 'تم الإلغاء بنجاح!',
                    text: 'تم إلغاء التحويل بنجاح',
                    timer: 2000,
                    showConfirmButton: false
                });
                location.reload();
            } else {
                Swal.fire('خطأ', data.error || 'فشل في إلغاء التحويل', 'error');
            }
        } catch (error) {
            console.error('Error:', error);
            Swal.fire('خطأ', 'حدث خطأ في الاتصال بالخادم', 'error');
        }
    }
}

function searchDeviceByBarcode(barcode) {
    // البحث في الأجهزة المتاحة
    const device = availableDevices.find(d => 
        d.serial_number === barcode || 
        d.item_number === barcode ||
        d.barcode === barcode
    );
    
    if (device) {
        document.getElementById('laptop_id').value = device.laptop_id;
        document.getElementById('barcode_input').style.display = 'none';
        document.getElementById('barcode_input').value = '';
        
        // إشعار بالنجاح
        const successMsg = document.createElement('div');
        successMsg.className = 'text-green-600 text-sm mt-1';
        successMsg.textContent = `تم العثور على الجهاز: ${device.item_number}`;
        document.getElementById('barcode_input').parentNode.appendChild(successMsg);
        
        setTimeout(() => successMsg.remove(), 3000);
    } else {
        // إشعار بعدم العثور على الجهاز
        const errorMsg = document.createElement('div');
        errorMsg.className = 'text-red-600 text-sm mt-1';
        errorMsg.textContent = 'لم يتم العثور على الجهاز بهذا الباركود';
        document.getElementById('barcode_input').parentNode.appendChild(errorMsg);
        
        setTimeout(() => errorMsg.remove(), 3000);
    }
}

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

<?php
// Helper functions
function getTransferStatusText($status) {
    $statuses = [
        'pending' => 'في الانتظار',
        'in_transit' => 'في الطريق',
        'received' => 'تم الاستلام',
        'cancelled' => 'ملغي'
    ];
    return $statuses[$status] ?? $status;
}
?>
