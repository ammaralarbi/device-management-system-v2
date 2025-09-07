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
// جلب البيانات
// =================================================================================
// جلب إحصائيات سريعة
$quick_stats = $pdo->query("
    SELECT 
        COUNT(*) as total_warehouses,
        SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active_warehouses,
        COUNT(DISTINCT branch_id) as total_branches
    FROM warehouses
")->fetch(PDO::FETCH_ASSOC);

// جلب التحويلات المعلقة للمستخدم
$pending_transfers = $pdo->prepare("
    SELECT COUNT(*) as count
    FROM warehouse_transfers wt
    JOIN warehouse_permissions wp ON wt.from_warehouse_id = wp.warehouse_id
    WHERE wp.user_id = ? AND wt.transfer_status IN ('pending', 'in_transit')
");
$pending_transfers->execute([$user_id]);
$pending_count = $pending_transfers->fetch(PDO::FETCH_ASSOC)['count'];

// جلب التحويلات الواردة للمستخدم
$incoming_transfers = $pdo->prepare("
    SELECT COUNT(*) as count
    FROM warehouse_transfers wt
    JOIN warehouse_permissions wp ON wt.to_warehouse_id = wp.warehouse_id
    WHERE wp.user_id = ? AND wt.transfer_status = 'in_transit'
");
$incoming_transfers->execute([$user_id]);
$incoming_count = $incoming_transfers->fetch(PDO::FETCH_ASSOC)['count'];

// جلب آخر التحويلات
$recent_transfers = $pdo->query("
    SELECT wt.*, 
           w1.warehouse_name as from_warehouse_name,
           w2.warehouse_name as to_warehouse_name,
           CONCAT(bl.item_number, ' - ', bl.serial_number) as device_info,
           u.username as transfer_user_name
    FROM warehouse_transfers wt
    JOIN warehouses w1 ON wt.from_warehouse_id = w1.warehouse_id
    JOIN warehouses w2 ON wt.to_warehouse_id = w2.warehouse_id
    JOIN broken_laptops bl ON wt.laptop_id = bl.laptop_id
    JOIN users u ON wt.transfer_user_id = u.user_id
    ORDER BY wt.transfer_date DESC
    LIMIT 5
")->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>نظام إدارة المخازن - الصفحة الرئيسية</title>
    
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="warehouse_mobile_styles.css">
    <link rel="stylesheet" href="warehouse_navigation.css">
    
    <style>
        body { font-family: 'Cairo', sans-serif; }
        .card { transition: transform 0.2s, box-shadow 0.2s; }
        .card:hover { transform: translateY(-2px); box-shadow: 0 10px 25px rgba(0,0,0,0.1); }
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
                <a href="warehouse_index.php" class="nav-link text-blue-600 font-semibold border-b-2 border-blue-600 pb-2">الرئيسية</a>
                <a href="warehouse_management.php" class="nav-link text-gray-600 hover:text-blue-600 transition-colors">إدارة المخازن</a>
                <a href="warehouse_branches.php" class="nav-link text-gray-600 hover:text-blue-600 transition-colors">إدارة الفروع</a>
                <a href="warehouse_permissions.php" class="nav-link text-gray-600 hover:text-blue-600 transition-colors">إدارة الصلاحيات</a>
                <a href="warehouse_transfers.php" class="nav-link text-gray-600 hover:text-blue-600 transition-colors">التحويلات</a>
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
                <a href="warehouse_index.php" class="block px-3 py-2 text-blue-600 font-semibold bg-blue-50 rounded-lg">الرئيسية</a>
                <a href="warehouse_management.php" class="block px-3 py-2 text-gray-600 hover:text-blue-600 hover:bg-gray-50 rounded-lg">إدارة المخازن</a>
                <a href="warehouse_branches.php" class="block px-3 py-2 text-gray-600 hover:text-blue-600 hover:bg-gray-50 rounded-lg">إدارة الفروع</a>
                <a href="warehouse_permissions.php" class="block px-3 py-2 text-gray-600 hover:text-blue-600 hover:bg-gray-50 rounded-lg">إدارة الصلاحيات</a>
                <a href="warehouse_transfers.php" class="block px-3 py-2 text-gray-600 hover:text-blue-600 hover:bg-gray-50 rounded-lg">التحويلات</a>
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
    <div class="text-center mb-12">
        <h1 class="text-4xl font-bold text-gray-800 mb-4">نظام إدارة المخازن</h1>
        <p class="text-xl text-gray-600">مرحباً بك في نظام إدارة المخازن المتكامل</p>
        <p class="text-lg text-gray-500 mt-2">شركة المازن - إدارة المخازن والتحويلات</p>
    </div>

    <!-- Notifications -->
    <div id="notifications-container" class="fixed top-4 left-4 z-50 space-y-2"></div>

    <!-- Quick Stats -->
    <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-12 stats-mobile">
        <div class="card bg-white rounded-xl shadow-md p-6 border-l-4 border-blue-500">
            <div class="flex items-center">
                <div class="p-3 bg-blue-100 rounded-full">
                    <svg class="w-8 h-8 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"></path>
                    </svg>
                </div>
                <div class="mr-4">
                    <p class="text-2xl font-bold text-gray-800"><?= $quick_stats['total_warehouses'] ?></p>
                    <p class="text-gray-600">إجمالي المخازن</p>
                </div>
            </div>
        </div>

        <div class="card bg-white rounded-xl shadow-md p-6 border-l-4 border-green-500">
            <div class="flex items-center">
                <div class="p-3 bg-green-100 rounded-full">
                    <svg class="w-8 h-8 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                    </svg>
                </div>
                <div class="mr-4">
                    <p class="text-2xl font-bold text-gray-800"><?= $quick_stats['active_warehouses'] ?></p>
                    <p class="text-gray-600">المخازن النشطة</p>
                </div>
            </div>
        </div>

        <div class="card bg-white rounded-xl shadow-md p-6 border-l-4 border-yellow-500">
            <div class="flex items-center">
                <div class="p-3 bg-yellow-100 rounded-full">
                    <svg class="w-8 h-8 text-yellow-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"></path>
                    </svg>
                </div>
                <div class="mr-4">
                    <p class="text-2xl font-bold text-gray-800"><?= $quick_stats['total_branches'] ?></p>
                    <p class="text-gray-600">إجمالي الفروع</p>
                </div>
            </div>
        </div>

        <div class="card bg-white rounded-xl shadow-md p-6 border-l-4 border-purple-500">
            <div class="flex items-center">
                <div class="p-3 bg-purple-100 rounded-full">
                    <svg class="w-8 h-8 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"></path>
                    </svg>
                </div>
                <div class="mr-4">
                    <p class="text-2xl font-bold text-gray-800"><?= $pending_count + $incoming_count ?></p>
                    <p class="text-gray-600">التحويلات المعلقة</p>
                </div>
            </div>
        </div>
    </div>

    <!-- Main Navigation -->
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-8 mb-12 grid-mobile">
        
        <!-- إدارة المخازن -->
        <div class="card bg-white rounded-xl shadow-md p-8 text-center">
            <div class="w-16 h-16 bg-blue-100 rounded-full flex items-center justify-center mx-auto mb-4">
                <svg class="w-8 h-8 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"></path>
                </svg>
            </div>
            <h3 class="text-xl font-semibold text-gray-800 mb-2">إدارة المخازن</h3>
            <p class="text-gray-600 mb-6">إدارة المخازن والفروع والصلاحيات</p>
            <div class="space-y-3">
                <a href="warehouses.php" class="block w-full px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors">
                    عرض المخازن
                </a>
                <a href="warehouse_management.php" class="block w-full px-4 py-2 bg-blue-100 text-blue-700 rounded-lg hover:bg-blue-200 transition-colors">
                    الإدارة المتقدمة
                </a>
                <a href="warehouse_branches.php" class="block w-full px-4 py-2 bg-blue-50 text-blue-600 rounded-lg hover:bg-blue-100 transition-colors">
                    إدارة الفروع
                </a>
            </div>
        </div>

        <!-- إدارة التحويلات -->
        <div class="card bg-white rounded-xl shadow-md p-8 text-center">
            <div class="w-16 h-16 bg-green-100 rounded-full flex items-center justify-center mx-auto mb-4">
                <svg class="w-8 h-8 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"></path>
                </svg>
            </div>
            <h3 class="text-xl font-semibold text-gray-800 mb-2">إدارة التحويلات</h3>
            <p class="text-gray-600 mb-6">إنشاء وإدارة التحويلات بين المخازن</p>
            <div class="space-y-3">
                <a href="warehouse_transfers.php" class="block w-full px-4 py-2 bg-green-600 text-white rounded-lg hover:bg-green-700 transition-colors">
                    عرض التحويلات
                </a>
                <a href="warehouse_accounting_transfers.php" class="block w-full px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors">
                    التحويل المحاسبي
                </a>
                <a href="warehouse_receive_transfers.php" class="block w-full px-4 py-2 bg-orange-600 text-white rounded-lg hover:bg-orange-700 transition-colors">
                    استلام التحويلات
                </a>
                <button onclick="openCreateTransferModal()" class="block w-full px-4 py-2 bg-green-100 text-green-700 rounded-lg hover:bg-green-200 transition-colors">
                    إنشاء تحويل جديد
                </button>
            </div>
        </div>

        <!-- التقارير والإحصائيات -->
        <div class="card bg-white rounded-xl shadow-md p-8 text-center">
            <div class="w-16 h-16 bg-purple-100 rounded-full flex items-center justify-center mx-auto mb-4">
                <svg class="w-8 h-8 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"></path>
                </svg>
            </div>
            <h3 class="text-xl font-semibold text-gray-800 mb-2">التقارير والإحصائيات</h3>
            <p class="text-gray-600 mb-6">عرض الإحصائيات والتقارير الشاملة</p>
            <div class="space-y-3">
                <a href="warehouse_reports.php" class="block w-full px-4 py-2 bg-purple-600 text-white rounded-lg hover:bg-purple-700 transition-colors">
                    عرض التقارير الشاملة
                </a>
                <a href="warehouse_time_reports.php" class="block w-full px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors">
                    تقارير الأوقات والمدد
                </a>
                <button onclick="showTransferStats()" class="block w-full px-4 py-2 bg-purple-100 text-purple-700 rounded-lg hover:bg-purple-200 transition-colors">
                    إحصائيات التحويلات
                </button>
            </div>
        </div>

        <!-- إدارة الصلاحيات -->
        <?php if (in_array($user_permissions, ['admin', 'manager'])): ?>
        <div class="card bg-white rounded-xl shadow-md p-8 text-center">
            <div class="w-16 h-16 bg-yellow-100 rounded-full flex items-center justify-center mx-auto mb-4">
                <svg class="w-8 h-8 text-yellow-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"></path>
                </svg>
            </div>
            <h3 class="text-xl font-semibold text-gray-800 mb-2">إدارة الصلاحيات</h3>
            <p class="text-gray-600 mb-6">إدارة صلاحيات الموظفين على المخازن</p>
            <div class="space-y-3">
                <a href="warehouse_permissions.php" class="block w-full px-4 py-2 bg-yellow-600 text-white rounded-lg hover:bg-yellow-700 transition-colors">
                    إدارة الصلاحيات
                </a>
                <button onclick="showUserPermissions()" class="block w-full px-4 py-2 bg-yellow-100 text-yellow-700 rounded-lg hover:bg-yellow-200 transition-colors">
                    عرض الصلاحيات
                </button>
            </div>
        </div>
        <?php endif; ?>

        <!-- إعدادات النظام -->
        <?php if (in_array($user_permissions, ['admin'])): ?>
        <div class="card bg-white rounded-xl shadow-md p-8 text-center">
            <div class="w-16 h-16 bg-red-100 rounded-full flex items-center justify-center mx-auto mb-4">
                <svg class="w-8 h-8 text-red-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"></path>
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                </svg>
            </div>
            <h3 class="text-xl font-semibold text-gray-800 mb-2">إعدادات النظام</h3>
            <p class="text-gray-600 mb-6">إعدادات متقدمة للنظام</p>
            <div class="space-y-3">
                <a href="warehouse_system_logs.php" class="block w-full px-4 py-2 bg-red-600 text-white rounded-lg hover:bg-red-700 transition-colors">
                    إعدادات النظام
                </a>
                <button onclick="showSystemLogs()" class="block w-full px-4 py-2 bg-red-100 text-red-700 rounded-lg hover:bg-red-200 transition-colors">
                    سجلات العمليات
                </button>
            </div>
        </div>
        <?php endif; ?>

        <!-- العودة للرئيسية -->
        <div class="card bg-white rounded-xl shadow-md p-8 text-center">
            <div class="w-16 h-16 bg-gray-100 rounded-full flex items-center justify-center mx-auto mb-4">
                <svg class="w-8 h-8 text-gray-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"></path>
                </svg>
            </div>
            <h3 class="text-xl font-semibold text-gray-800 mb-2">العودة للرئيسية</h3>
            <p class="text-gray-600 mb-6">العودة للصفحة الرئيسية للنظام</p>
            <a href="index.php" class="block w-full px-4 py-2 bg-gray-600 text-white rounded-lg hover:bg-gray-700 transition-colors">
                العودة للرئيسية
            </a>
        </div>
    </div>

    <!-- Recent Transfers -->
    <?php if (!empty($recent_transfers)): ?>
    <div class="bg-white rounded-xl shadow-md p-6">
        <h3 class="text-xl font-semibold text-gray-800 mb-4">آخر التحويلات</h3>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">الجهاز</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">من مخزن</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">إلى مخزن</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">المحول</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">التاريخ</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">الحالة</th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200">
                    <?php foreach ($recent_transfers as $transfer): ?>
                    <tr>
                                                 <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900">
                             <?= htmlspecialchars($transfer['device_info']) ?>
                         </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                            <?= htmlspecialchars($transfer['from_warehouse_name']) ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                            <?= htmlspecialchars($transfer['to_warehouse_name']) ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                            <?= htmlspecialchars($transfer['transfer_user_name']) ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                            <?= date('Y-m-d H:i', strtotime($transfer['transfer_date'])) ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            <span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full 
                                <?= getTransferStatusClass($transfer['transfer_status']) ?>">
                                <?= getTransferStatusText($transfer['transfer_status']) ?>
                            </span>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>
</div>

<script>
function openCreateTransferModal() {
    window.location.href = 'warehouse_transfers.php';
}

function showWarehouseStats() {
    window.location.href = 'warehouse_reports.php';
}

function showTransferStats() {
    window.location.href = 'warehouse_reports.php';
}

function showPermissionsManagement() {
    window.location.href = 'warehouse_permissions.php';
}

function showUserPermissions() {
    window.location.href = 'warehouse_permissions.php';
}

function showSystemSettings() {
    window.location.href = 'warehouse_system_logs.php';
}

function showSystemLogs() {
    window.location.href = 'warehouse_system_logs.php';
}

// نظام الإشعارات
function showNotification(message, type = 'info') {
    const container = document.getElementById('notifications-container');
    const notification = document.createElement('div');
    notification.className = `notification p-4 rounded-lg shadow-lg text-white transform transition-all duration-300 ${getNotificationClass(type)}`;
    notification.innerHTML = `
        <div class="flex items-center justify-between">
            <span>${message}</span>
            <button onclick="closeNotification(this)" class="mr-2 text-white hover:text-gray-200">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                </svg>
            </button>
        </div>
    `;
    
    container.appendChild(notification);
    
    // إزالة الإشعار تلقائياً بعد 5 ثوان
    setTimeout(() => {
        if (notification.parentNode) {
            notification.style.opacity = '0';
            notification.style.transform = 'translateX(-100%)';
            setTimeout(() => notification.remove(), 300);
        }
    }, 5000);
}

function closeNotification(button) {
    const notification = button.closest('.notification');
    notification.style.opacity = '0';
    notification.style.transform = 'translateX(-100%)';
    setTimeout(() => notification.remove(), 300);
}

function getNotificationClass(type) {
    const classes = {
        'success': 'bg-green-500',
        'error': 'bg-red-500',
        'warning': 'bg-yellow-500',
        'info': 'bg-blue-500'
    };
    return classes[type] || classes['info'];
}

// فحص التحويلات المعلقة كل 30 ثانية
setInterval(checkPendingTransfers, 30000);

function checkPendingTransfers() {
    fetch('warehouse_api.php?action=get_pending_notifications')
        .then(response => response.json())
        .then(data => {
            if (data.success && data.notifications.length > 0) {
                data.notifications.forEach(notification => {
                    showNotification(notification.message, notification.type);
                });
            }
        })
        .catch(error => console.error('خطأ في فحص الإشعارات:', error));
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
function getTransferStatusText($status) {
    $statuses = [
        'pending' => 'في الانتظار',
        'in_transit' => 'في الطريق',
        'received' => 'تم الاستلام',
        'cancelled' => 'ملغي'
    ];
    return $statuses[$status] ?? $status;
}

function getTransferStatusClass($status) {
    $classes = [
        'pending' => 'bg-yellow-100 text-yellow-800',
        'in_transit' => 'bg-blue-100 text-blue-800',
        'received' => 'bg-green-100 text-green-800',
        'cancelled' => 'bg-red-100 text-red-800'
    ];
    return $classes[$status] ?? 'bg-gray-100 text-gray-800';
}
?>
