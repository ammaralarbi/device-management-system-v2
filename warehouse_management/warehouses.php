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

$user_permissions = $_SESSION['permissions'];
if (!in_array($user_permissions, ['admin', 'manager'])) {
    header("Location: index.php?error=access_denied");
    exit;
}

// =================================================================================
// جلب البيانات
// =================================================================================
// جلب جميع المخازن مع عدد الأجهزة الحالية
$warehouses_query = $pdo->query("
    SELECT w.*, b.branch_name,
           COUNT(bl.laptop_id) as current_devices
    FROM warehouses w 
    LEFT JOIN branches b ON w.branch_id = b.branch_id
    LEFT JOIN broken_laptops bl ON b.branch_name = bl.branch_name AND bl.status != 'deleted'
    GROUP BY w.warehouse_id
    ORDER BY w.warehouse_type, w.warehouse_name
");
$warehouses = $warehouses_query->fetchAll(PDO::FETCH_ASSOC);

// جلب المستخدمين المؤهلين ليكونوا مديري مخازن
$managers_query = $pdo->query("
    SELECT user_id, username, permissions
    FROM users 
    WHERE permissions IN ('admin', 'manager', 'storekeeper')
    ORDER BY username
");
$managers = $managers_query->fetchAll(PDO::FETCH_ASSOC);

// جلب إحصائيات المخازن
$stats_query = $pdo->query("
    SELECT 
        COUNT(*) as total_warehouses,
        SUM(CASE WHEN w.status = 'active' THEN 1 ELSE 0 END) as active_warehouses,
        SUM(CASE WHEN bl.laptop_id IS NOT NULL THEN 1 ELSE 0 END) as total_inventory
    FROM warehouses w
    LEFT JOIN broken_laptops bl ON EXISTS (
        SELECT 1 FROM branches b 
        WHERE b.branch_id = w.branch_id 
        AND b.branch_name = bl.branch_name 
        AND bl.status != 'deleted'
    )
");
$stats = $stats_query->fetch(PDO::FETCH_ASSOC);

// جلب إحصائيات حسب نوع المخزن
$type_stats_query = $pdo->query("
    SELECT 
        w.warehouse_type,
        COUNT(*) as warehouse_count,
        SUM(CASE WHEN bl.laptop_id IS NOT NULL THEN 1 ELSE 0 END) as device_count
    FROM warehouses w
    LEFT JOIN broken_laptops bl ON EXISTS (
        SELECT 1 FROM branches b 
        WHERE b.branch_id = w.branch_id 
        AND b.branch_name = bl.branch_name 
        AND bl.status != 'deleted'
    )
    GROUP BY w.warehouse_type
");
$type_stats = $type_stats_query->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>إدارة المخازن</title>
    
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js" defer></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700&display=swap" rel="stylesheet">
    
    <style>
        body { font-family: 'Cairo', sans-serif; }
        [x-cloak] { display: none !important; }
        .warehouse-card { transition: transform 0.2s, box-shadow 0.2s; }
        .warehouse-card:hover { transform: translateY(-2px); box-shadow: 0 10px 25px rgba(0,0,0,0.1); }
    </style>
</head>
<body class="bg-gray-50" x-data="warehousesPage()">

<div class="container mx-auto p-4 sm:p-6 lg:p-8">
    
    <!-- Header -->
    <div class="flex justify-between items-center mb-8">
        <div>
            <h1 class="text-3xl font-bold text-gray-800">إدارة المخازن</h1>
            <p class="text-gray-600">إدارة المخازن والتحويلات بينها</p>
        </div>
        <div class="flex items-center gap-4">
            <button @click="openCreateWarehouseModal()" class="px-6 py-3 bg-blue-600 text-white font-semibold rounded-lg shadow-md hover:bg-blue-700 flex items-center gap-2">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"></path>
                </svg>
                <span>إضافة مخزن جديد</span>
            </button>
            <a href="warehouse_transfers.php" class="px-6 py-3 bg-green-600 text-white font-semibold rounded-lg shadow-md hover:bg-green-700 flex items-center gap-2">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"></path>
                </svg>
                <span>التحويلات بين المخازن</span>
            </a>
            <a href="warehouse_branches.php" class="px-6 py-3 bg-purple-600 text-white font-semibold rounded-lg shadow-md hover:bg-purple-700 flex items-center gap-2">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"></path>
                </svg>
                <span>إدارة الفروع</span>
            </a>
            <a href="warehouse_index.php" class="text-sm text-blue-600 hover:underline">العودة لإدارة المخازن</a>
            <a href="../index.php" class="text-sm text-gray-600 hover:underline">العودة للرئيسية العامة</a>
        </div>
    </div>

    <!-- Search and Filter Bar -->
    <div class="bg-white rounded-xl shadow-md p-6 mb-8">
        <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
            <!-- Search -->
            <div class="relative">
                <input type="text" id="searchInput" placeholder="البحث في المخازن..." 
                       class="w-full px-4 py-2 pr-10 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                <svg class="w-5 h-5 absolute left-3 top-1/2 -translate-y-1/2 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z"></path>
                </svg>
            </div>
            
            <!-- Filter by Type -->
            <select id="typeFilter" class="px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                <option value="">جميع الأنواع</option>
                <option value="repair">مخزن إصلاح</option>
                <option value="sales">مخزن مبيعات</option>
                <option value="scrap">مخزن تشليح</option>
            </select>
            
            <!-- Filter by Status -->
            <select id="statusFilter" class="px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                <option value="">جميع الحالات</option>
                <option value="active">نشط</option>
                <option value="inactive">غير نشط</option>
            </select>
            
            <!-- Export Button -->
            <button onclick="exportWarehouses()" class="px-4 py-2 bg-yellow-600 text-white font-semibold rounded-lg hover:bg-yellow-700 flex items-center justify-center gap-2">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                </svg>
                <span>تصدير</span>
            </button>
        </div>
    </div>

    <!-- Statistics Cards -->
    <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-8">
        <div class="bg-white rounded-xl shadow-md p-6 border-l-4 border-blue-500">
            <div class="flex items-center">
                <div class="p-3 bg-blue-100 rounded-full">
                    <svg class="w-8 h-8 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"></path>
                    </svg>
                </div>
                <div class="mr-4">
                    <p class="text-2xl font-bold text-gray-800"><?= $stats['total_warehouses'] ?></p>
                    <p class="text-gray-600">إجمالي المخازن</p>
                </div>
            </div>
        </div>

        <div class="bg-white rounded-xl shadow-md p-6 border-l-4 border-green-500">
            <div class="flex items-center">
                <div class="p-3 bg-green-100 rounded-full">
                    <svg class="w-8 h-8 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                    </svg>
                </div>
                <div class="mr-4">
                    <p class="text-2xl font-bold text-gray-800"><?= $stats['active_warehouses'] ?></p>
                    <p class="text-gray-600">المخازن النشطة</p>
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
                    <p class="text-2xl font-bold text-gray-800"><?= $stats['total_inventory'] ?: 0 ?></p>
                    <p class="text-gray-600">إجمالي المخزون</p>
                </div>
            </div>
        </div>

        <div class="bg-white rounded-xl shadow-md p-6 border-l-4 border-purple-500">
            <div class="flex items-center">
                <div class="p-3 bg-purple-100 rounded-full">
                    <svg class="w-8 h-8 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"></path>
                    </svg>
                </div>
                <div class="mr-4">
                    <p class="text-2xl font-bold text-gray-800"><?= count($type_stats) ?></p>
                    <p class="text-gray-600">أنواع المخازن</p>
                </div>
            </div>
        </div>
    </div>

    <!-- Advanced Statistics -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-8">
        <div class="bg-white rounded-xl shadow-md p-6">
            <h3 class="text-lg font-semibold text-gray-800 mb-4">توزيع المخازن حسب الفروع</h3>
            <div class="space-y-3">
                <?php
                $branch_stats = $pdo->query("
                    SELECT b.branch_name, COUNT(w.warehouse_id) as warehouse_count
                    FROM branches b
                    LEFT JOIN warehouses w ON b.branch_id = w.branch_id
                    GROUP BY b.branch_id, b.branch_name
                    ORDER BY warehouse_count DESC
                ")->fetchAll(PDO::FETCH_ASSOC);
                
                foreach ($branch_stats as $branch): ?>
                <div class="flex justify-between items-center">
                    <span class="text-gray-600"><?= htmlspecialchars($branch['branch_name']) ?></span>
                    <span class="font-semibold text-blue-600"><?= $branch['warehouse_count'] ?></span>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        
        <div class="bg-white rounded-xl shadow-md p-6">
            <h3 class="text-lg font-semibold text-gray-800 mb-4">إحصائيات سريعة</h3>
            <div class="space-y-3">
                <div class="flex justify-between items-center">
                    <span class="text-gray-600">متوسط الأجهزة لكل مخزن</span>
                    <span class="font-semibold text-green-600">
                        <?= $stats['total_warehouses'] > 0 ? round($stats['total_inventory'] / $stats['total_warehouses'], 1) : 0 ?>
                    </span>
                </div>
                <div class="flex justify-between items-center">
                    <span class="text-gray-600">نسبة المخازن النشطة</span>
                    <span class="font-semibold text-purple-600">
                        <?= $stats['total_warehouses'] > 0 ? round(($stats['active_warehouses'] / $stats['total_warehouses']) * 100, 1) : 0 ?>%
                    </span>
                </div>
                <div class="flex justify-between items-center">
                    <span class="text-gray-600">أكبر مخزن</span>
                    <span class="font-semibold text-orange-600">
                        <?php
                        $max_warehouse = $pdo->query("
                            SELECT w.warehouse_name, COUNT(bl.laptop_id) as device_count
                            FROM warehouses w
                            LEFT JOIN broken_laptops bl ON EXISTS (
                                SELECT 1 FROM branches b 
                                WHERE b.branch_id = w.branch_id 
                                AND b.branch_name = bl.branch_name 
                                AND bl.status != 'deleted'
                            )
                            GROUP BY w.warehouse_id, w.warehouse_name
                            ORDER BY device_count DESC
                            LIMIT 1
                        ")->fetch(PDO::FETCH_ASSOC);
                        echo $max_warehouse ? $max_warehouse['device_count'] : 0;
                        ?>
                    </span>
                </div>
            </div>
        </div>
        
        <div class="bg-white rounded-xl shadow-md p-6">
            <h3 class="text-lg font-semibold text-gray-800 mb-4">آخر التحديثات</h3>
            <div class="space-y-3">
                <?php
                $recent_updates = $pdo->query("
                    SELECT w.warehouse_name, w.updated_at
                    FROM warehouses w
                    WHERE w.updated_at IS NOT NULL
                    ORDER BY w.updated_at DESC
                    LIMIT 5
                ")->fetchAll(PDO::FETCH_ASSOC);
                
                foreach ($recent_updates as $update): ?>
                <div class="flex justify-between items-center text-sm">
                    <span class="text-gray-600"><?= htmlspecialchars($update['warehouse_name']) ?></span>
                    <span class="text-gray-500"><?= date('Y/m/d', strtotime($update['updated_at'])) ?></span>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <!-- Type Statistics -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-8">
        <?php foreach ($type_stats as $type_stat): ?>
        <div class="bg-white rounded-xl shadow-md p-6">
            <div class="flex items-center justify-between">
                <div>
                    <h3 class="text-lg font-semibold text-gray-800"><?= getWarehouseTypeText($type_stat['warehouse_type']) ?></h3>
                    <p class="text-2xl font-bold text-blue-600"><?= $type_stat['warehouse_count'] ?></p>
                </div>
                <div class="text-right">
                    <p class="text-sm text-gray-600">مخازن</p>
                    <p class="text-lg font-semibold text-green-600"><?= $type_stat['device_count'] ?></p>
                    <p class="text-xs text-gray-500">جهاز</p>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <!-- Warehouses Grid -->
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
        <?php foreach ($warehouses as $warehouse): ?>
        <div class="warehouse-card bg-white rounded-xl shadow-md p-6 border-t-4" 
             style="border-top-color: <?= getWarehouseTypeColor($warehouse['warehouse_type']) ?>">
            
            <!-- Header -->
            <div class="flex justify-between items-start mb-4">
                <div>
                    <h3 class="text-lg font-semibold text-gray-800"><?= htmlspecialchars($warehouse['warehouse_name']) ?></h3>
                    <p class="text-sm text-gray-500"><?= htmlspecialchars($warehouse['warehouse_number']) ?></p>
                </div>
                <div class="flex items-center gap-2">
                    <span class="px-2 py-1 text-xs font-semibold rounded-full" 
                          style="background-color: <?= getWarehouseTypeBgColor($warehouse['warehouse_type']) ?>; color: <?= getWarehouseTypeTextColor($warehouse['warehouse_type']) ?>">
                        <?= getWarehouseTypeText($warehouse['warehouse_type']) ?>
                    </span>
                    <span class="px-2 py-1 text-xs font-semibold rounded-full" 
                          class="<?= $warehouse['status'] === 'active' ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700' ?>">
                        <?= $warehouse['status'] === 'active' ? 'نشط' : 'غير نشط' ?>
                    </span>
                </div>
            </div>

            <!-- Details -->
            <div class="space-y-3 mb-4">
                <div class="flex items-center text-sm text-gray-600">
                    <svg class="w-4 h-4 ml-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"></path>
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"></path>
                    </svg>
                    <span><?= htmlspecialchars($warehouse['location'] ?: 'غير محدد') ?></span>
                </div>
                
                <div class="flex items-center text-sm text-gray-600">
                    <svg class="w-4 h-4 ml-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path>
                    </svg>
                    <span><?= htmlspecialchars($warehouse['manager_name'] ?: 'غير محدد') ?></span>
                </div>

                <div class="flex items-center text-sm text-gray-600">
                    <svg class="w-4 h-4 ml-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17.25v1.007a3 3 0 01-.879 2.122L7.5 21h9l-1.621-.621A3 3 0 0115 18.257V17.25m6-12V15a2.25 2.25 0 01-2.25 2.25H5.25A2.25 2.25 0 013 15V5.25A2.25 2.25 0 015.25 3h13.5A2.25 2.25 0 0121 5.25z"></path>
                    </svg>
                    <span><?= $warehouse['current_devices'] ?> جهاز</span>
                </div>

                <div class="flex items-center text-sm text-gray-600">
                    <svg class="w-4 h-4 ml-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"></path>
                    </svg>
                    <span><?= htmlspecialchars($warehouse['branch_name']) ?></span>
                </div>
            </div>

            <!-- Actions -->
            <div class="flex items-center gap-2 pt-4 border-t border-gray-200">
                <button onclick="editWarehouse(<?= $warehouse['warehouse_id'] ?>)" class="flex-1 px-3 py-2 text-sm bg-blue-100 text-blue-700 rounded-lg hover:bg-blue-200">
                    تعديل
                </button>
                <button onclick="viewWarehouseDetails(<?= $warehouse['warehouse_id'] ?>)" class="flex-1 px-3 py-2 text-sm bg-green-100 text-green-700 rounded-lg hover:bg-green-200">
                    تفاصيل
                </button>
                <button onclick="deleteWarehouse(<?= $warehouse['warehouse_id'] ?>)" class="px-3 py-2 text-sm bg-red-100 text-red-700 rounded-lg hover:bg-red-200">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path>
                    </svg>
                </button>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <!-- Empty State -->
    <?php if (empty($warehouses)): ?>
    <div class="text-center py-16">
        <svg class="mx-auto h-12 w-12 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"></path>
        </svg>
        <h3 class="mt-2 text-sm font-medium text-gray-900">لا توجد مخازن</h3>
        <p class="mt-1 text-sm text-gray-500">ابدأ بإنشاء مخزن جديد لإدارة المخزون.</p>
        <div class="mt-6">
            <button onclick="openCreateWarehouseModal()" class="inline-flex items-center px-4 py-2 border border-transparent shadow-sm text-sm font-medium rounded-md text-white bg-blue-600 hover:bg-blue-700">
                <svg class="w-5 h-5 ml-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"></path>
                </svg>
                إضافة مخزن جديد
            </button>
        </div>
    </div>
    <?php endif; ?>
</div>

<script>
function openCreateWarehouseModal() {
    // جلب الفروع المتاحة
    fetch('warehouse_api.php?action=get_branches')
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                showCreateWarehouseModal(data.branches);
            } else {
                Swal.fire('خطأ', data.error || 'حدث خطأ أثناء جلب البيانات', 'error');
            }
        })
        .catch(error => {
            console.error('Error:', error);
            Swal.fire('خطأ', 'حدث خطأ أثناء تحميل البيانات', 'error');
        });
}

function showCreateWarehouseModal(branches) {
    Swal.fire({
        title: 'إضافة مخزن جديد',
        html: `
            <div class="text-right">
                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 mb-2">رقم المخزن</label>
                    <input type="number" id="warehouse_number" class="w-full px-3 py-2 border border-gray-300 rounded-md" placeholder="رقم المخزن (مثل: 165)" required>
                </div>
                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 mb-2">اسم المخزن</label>
                    <input type="text" id="warehouse_name" class="w-full px-3 py-2 border border-gray-300 rounded-md" placeholder="اسم المخزن" required>
                </div>
                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 mb-2">نوع المخزن</label>
                    <select id="warehouse_type" class="w-full px-3 py-2 border border-gray-300 rounded-md" required>
                        <option value="">اختر نوع المخزن</option>
                        <option value="repair">مخزن إصلاح</option>
                        <option value="sales">مخزن مبيعات</option>
                        <option value="scrap">مخزن تشليح</option>
                    </select>
                </div>
                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 mb-2">الفرع</label>
                    <select id="branch_id" class="w-full px-3 py-2 border border-gray-300 rounded-md" required>
                        <option value="">اختر الفرع</option>
                        ${branches.map(branch => 
                            `<option value="${branch.branch_id}">${branch.branch_name}</option>`
                        ).join('')}
                    </select>
                </div>
                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 mb-2">اسم مدير المخزن</label>
                    <input type="text" id="manager_name" class="w-full px-3 py-2 border border-gray-300 rounded-md" placeholder="اسم مدير المخزن">
                </div>
                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 mb-2">الموقع</label>
                    <input type="text" id="location" class="w-full px-3 py-2 border border-gray-300 rounded-md" placeholder="موقع المخزن">
                </div>
            </div>
        `,
        showCancelButton: true,
        confirmButtonText: 'إضافة المخزن',
        cancelButtonText: 'إلغاء',
        preConfirm: () => {
            const warehouse_number = document.getElementById('warehouse_number').value;
            const warehouse_name = document.getElementById('warehouse_name').value;
            const warehouse_type = document.getElementById('warehouse_type').value;
            const branch_id = document.getElementById('branch_id').value;
            const manager_name = document.getElementById('manager_name').value;
            const location = document.getElementById('location').value;
            
            if (!warehouse_number || !warehouse_name || !warehouse_type || !branch_id) {
                Swal.showValidationMessage('جميع الحقول الأساسية مطلوبة');
                return false;
            }
            
            return { warehouse_number, warehouse_name, warehouse_type, branch_id, manager_name, location };
        }
    }).then((result) => {
        if (result.isConfirmed) {
            createWarehouse(result.value);
        }
    });
}

function createWarehouse(data) {
    const formData = new FormData();
    formData.append('action', 'create_warehouse');
    formData.append('warehouse_number', data.warehouse_number);
    formData.append('warehouse_name', data.warehouse_name);
    formData.append('warehouse_type', data.warehouse_type);
    formData.append('branch_id', data.branch_id);
    formData.append('manager_name', data.manager_name);
    formData.append('location', data.location);
    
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
        Swal.fire('خطأ', 'حدث خطأ أثناء إنشاء المخزن', 'error');
    });
}

function editWarehouse(warehouseId) {
    // جلب بيانات المخزن الحالية
    fetch(`warehouse_api.php?action=get_warehouse_details&warehouse_id=${warehouseId}`)
        .then(response => response.json())
        .then(result => {
            if (result.success) {
                const warehouse = result.warehouse;
                const branches = result.branches;
                
                Swal.fire({
                    title: 'تعديل المخزن',
                    html: `
                        <div class="text-right">
                            <div class="mb-4">
                                <label class="block text-sm font-medium text-gray-700 mb-2">رقم المخزن</label>
                                <input type="number" id="warehouse_number" class="w-full px-3 py-2 border border-gray-300 rounded-md" value="${warehouse.warehouse_number}" required>
                            </div>
                            <div class="mb-4">
                                <label class="block text-sm font-medium text-gray-700 mb-2">اسم المخزن</label>
                                <input type="text" id="warehouse_name" class="w-full px-3 py-2 border border-gray-300 rounded-md" value="${warehouse.warehouse_name}" required>
                            </div>
                            <div class="mb-4">
                                <label class="block text-sm font-medium text-gray-700 mb-2">نوع المخزن</label>
                                <select id="warehouse_type" class="w-full px-3 py-2 border border-gray-300 rounded-md" required>
                                    <option value="repair" ${warehouse.warehouse_type === 'repair' ? 'selected' : ''}>مخزن إصلاح</option>
                                    <option value="sales" ${warehouse.warehouse_type === 'sales' ? 'selected' : ''}>مخزن مبيعات</option>
                                    <option value="scrap" ${warehouse.warehouse_type === 'scrap' ? 'selected' : ''}>مخزن تشليح</option>
                                </select>
                            </div>
                            <div class="mb-4">
                                <label class="block text-sm font-medium text-gray-700 mb-2">الفرع</label>
                                <select id="branch_id" class="w-full px-3 py-2 border border-gray-300 rounded-md" required>
                                    ${branches.map(branch => 
                                        `<option value="${branch.branch_id}" ${branch.branch_id == warehouse.branch_id ? 'selected' : ''}>${branch.branch_name}</option>`
                                    ).join('')}
                                </select>
                            </div>
                            <div class="mb-4">
                                <label class="block text-sm font-medium text-gray-700 mb-2">اسم مدير المخزن</label>
                                <input type="text" id="manager_name" class="w-full px-3 py-2 border border-gray-300 rounded-md" value="${warehouse.manager_name || ''}">
                            </div>
                            <div class="mb-4">
                                <label class="block text-sm font-medium text-gray-700 mb-2">الموقع</label>
                                <input type="text" id="location" class="w-full px-3 py-2 border border-gray-300 rounded-md" value="${warehouse.location || ''}">
                            </div>
                            <div class="mb-4">
                                <label class="block text-sm font-medium text-gray-700 mb-2">الحالة</label>
                                <select id="status" class="w-full px-3 py-2 border border-gray-300 rounded-md">
                                    <option value="active" ${warehouse.status === 'active' ? 'selected' : ''}>نشط</option>
                                    <option value="inactive" ${warehouse.status === 'inactive' ? 'selected' : ''}>غير نشط</option>
                                </select>
                            </div>
                        </div>
                    `,
                    showCancelButton: true,
                    confirmButtonText: 'حفظ التغييرات',
                    cancelButtonText: 'إلغاء',
                    preConfirm: () => {
                        const warehouse_number = document.getElementById('warehouse_number').value;
                        const warehouse_name = document.getElementById('warehouse_name').value;
                        const warehouse_type = document.getElementById('warehouse_type').value;
                        const branch_id = document.getElementById('branch_id').value;
                        const manager_name = document.getElementById('manager_name').value;
                        const location = document.getElementById('location').value;
                        const status = document.getElementById('status').value;
                        
                        if (!warehouse_number || !warehouse_name || !warehouse_type || !branch_id) {
                            Swal.showValidationMessage('جميع الحقول الأساسية مطلوبة');
                            return false;
                        }
                        
                        return { warehouse_number, warehouse_name, warehouse_type, branch_id, manager_name, location, status };
                    }
                }).then((result) => {
                    if (result.isConfirmed) {
                        updateWarehouse(warehouseId, result.value);
                    }
                });
            } else {
                Swal.fire('خطأ', result.error, 'error');
            }
        });
}

function updateWarehouse(warehouseId, data) {
    const formData = new FormData();
    formData.append('action', 'update_warehouse');
    formData.append('warehouse_id', warehouseId);
    formData.append('warehouse_number', data.warehouse_number);
    formData.append('warehouse_name', data.warehouse_name);
    formData.append('warehouse_type', data.warehouse_type);
    formData.append('branch_id', data.branch_id);
    formData.append('manager_name', data.manager_name);
    formData.append('location', data.location);
    formData.append('status', data.status);
    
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
        Swal.fire('خطأ', 'حدث خطأ أثناء تحديث المخزن', 'error');
    });
}

function viewWarehouseDetails(warehouseId) {
    fetch(`warehouse_api.php?action=get_warehouse_details&warehouse_id=${warehouseId}`)
        .then(response => response.json())
        .then(result => {
            if (result.success) {
                const warehouse = result.warehouse;
                Swal.fire({
                    title: `تفاصيل المخزن: ${warehouse.warehouse_name}`,
                    html: `
                        <div class="text-right text-sm">
                            <div class="grid grid-cols-2 gap-4">
                                <div>
                                    <p><strong>رقم المخزن:</strong> ${warehouse.warehouse_number}</p>
                                    <p><strong>نوع المخزن:</strong> ${getWarehouseTypeText(warehouse.warehouse_type)}</p>
                                    <p><strong>الفرع:</strong> ${warehouse.branch_name}</p>
                                    <p><strong>المدير:</strong> ${warehouse.manager_name || 'غير محدد'}</p>
                                </div>
                                <div>
                                    <p><strong>الموقع:</strong> ${warehouse.location || 'غير محدد'}</p>
                                    <p><strong>الحالة:</strong> ${warehouse.status === 'active' ? 'نشط' : 'غير نشط'}</p>
                                    <p><strong>تاريخ الإنشاء:</strong> ${new Date(warehouse.created_at).toLocaleDateString('ar-SA')}</p>
                                    <p><strong>عدد الأجهزة:</strong> ${warehouse.current_devices || 0}</p>
                                </div>
                            </div>
                        </div>
                    `,
                    confirmButtonText: 'إغلاق'
                });
            } else {
                Swal.fire('خطأ', result.error, 'error');
            }
        });
}

function deleteWarehouse(warehouseId) {
    Swal.fire({
        title: 'هل أنت متأكد؟',
        text: 'سيتم حذف المخزن نهائياً. لا يمكن التراجع عن هذا الإجراء!',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'نعم، احذف!',
        cancelButtonText: 'إلغاء',
        confirmButtonColor: '#d33',
        cancelButtonColor: '#3085d6'
    }).then((result) => {
        if (result.isConfirmed) {
            // إظهار مؤشر التحميل
            Swal.fire({
                title: 'جاري الحذف...',
                text: 'يرجى الانتظار',
                allowOutsideClick: false,
                didOpen: () => {
                    Swal.showLoading();
                }
            });
            
            // إرسال طلب الحذف
            const formData = new FormData();
            formData.append('action', 'delete_warehouse');
            formData.append('warehouse_id', warehouseId);
            
            fetch('warehouse_api.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    Swal.fire('تم الحذف!', data.message, 'success');
                    setTimeout(() => location.reload(), 1500);
                } else {
                    Swal.fire('خطأ!', data.error || 'فشل في حذف المخزن', 'error');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                Swal.fire('خطأ!', 'حدث خطأ أثناء حذف المخزن', 'error');
            });
        }
    });
}

// وظائف البحث والتصفية
function filterWarehouses() {
    const searchTerm = document.getElementById('searchInput').value.toLowerCase();
    const typeFilter = document.getElementById('typeFilter').value;
    const statusFilter = document.getElementById('statusFilter').value;
    
    const warehouseCards = document.querySelectorAll('.warehouse-card');
    
    warehouseCards.forEach(card => {
        const warehouseName = card.querySelector('h3').textContent.toLowerCase();
        const warehouseType = card.querySelector('[data-warehouse-type]')?.dataset.warehouseType || '';
        const warehouseStatus = card.querySelector('[data-warehouse-status]')?.dataset.warehouseStatus || '';
        
        let showCard = true;
        
        // فلترة حسب البحث
        if (searchTerm && !warehouseName.includes(searchTerm)) {
            showCard = false;
        }
        
        // فلترة حسب النوع
        if (typeFilter && warehouseType !== typeFilter) {
            showCard = false;
        }
        
        // فلترة حسب الحالة
        if (statusFilter && warehouseStatus !== statusFilter) {
            showCard = false;
        }
        
        card.style.display = showCard ? 'block' : 'none';
    });
    
    // تحديث عدد النتائج
    updateFilterResults();
}

function updateFilterResults() {
    const visibleCards = document.querySelectorAll('.warehouse-card[style*="block"], .warehouse-card:not([style])');
    const totalCards = document.querySelectorAll('.warehouse-card').length;
    
    // إظهار رسالة إذا لم توجد نتائج
    const noResultsMsg = document.getElementById('noResultsMessage');
    if (visibleCards.length === 0) {
        if (!noResultsMsg) {
            const msg = document.createElement('div');
            msg.id = 'noResultsMessage';
            msg.className = 'text-center py-8 text-gray-500';
            msg.innerHTML = `
                <svg class="mx-auto h-12 w-12 text-gray-400 mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z"></path>
                </svg>
                <p>لا توجد نتائج تطابق معايير البحث</p>
            `;
            document.querySelector('.grid.grid-cols-1.md\\:grid-cols-2.lg\\:grid-cols-3.gap-6').appendChild(msg);
        }
    } else {
        if (noResultsMsg) {
            noResultsMsg.remove();
        }
    }
}

// وظيفة تصدير البيانات
function exportWarehouses() {
    const warehouses = [];
    const warehouseCards = document.querySelectorAll('.warehouse-card');
    
    warehouseCards.forEach(card => {
        if (card.style.display !== 'none') {
            const name = card.querySelector('h3').textContent;
            const number = card.querySelector('p:first-of-type').textContent;
            const type = card.querySelector('[data-warehouse-type]')?.dataset.warehouseType || '';
            const status = card.querySelector('[data-warehouse-status]')?.dataset.warehouseStatus || '';
            const devices = card.querySelector('.text-sm:contains("جهاز")')?.textContent || '0';
            
            warehouses.push({
                'اسم المخزن': name,
                'رقم المخزن': number,
                'النوع': type,
                'الحالة': status,
                'عدد الأجهزة': devices
            });
        }
    });
    
    // إنشاء ملف CSV
    let csvContent = "data:text/csv;charset=utf-8,";
    csvContent += Object.keys(warehouses[0]).join(',') + '\n';
    
    warehouses.forEach(warehouse => {
        csvContent += Object.values(warehouse).join(',') + '\n';
    });
    
    // تحميل الملف
    const encodedUri = encodeURI(csvContent);
    const link = document.createElement("a");
    link.setAttribute("href", encodedUri);
    link.setAttribute("download", "warehouses_export.csv");
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
    
    Swal.fire('تم التصدير!', 'تم تصدير بيانات المخازن بنجاح', 'success');
}

// إضافة مستمعي الأحداث
document.addEventListener('DOMContentLoaded', function() {
    // البحث المباشر
    const searchInput = document.getElementById('searchInput');
    if (searchInput) {
        searchInput.addEventListener('input', filterWarehouses);
    }
    
    // فلترة حسب النوع
    const typeFilter = document.getElementById('typeFilter');
    if (typeFilter) {
        typeFilter.addEventListener('change', filterWarehouses);
    }
    
    // فلترة حسب الحالة
    const statusFilter = document.getElementById('statusFilter');
    if (statusFilter) {
        statusFilter.addEventListener('change', filterWarehouses);
    }
    
    // إضافة data attributes للمخازن
    const warehouseCards = document.querySelectorAll('.warehouse-card');
    warehouseCards.forEach(card => {
        const typeElement = card.querySelector('.text-xs.font-semibold.rounded-full');
        const statusElement = card.querySelector('.text-xs.font-semibold.rounded-full:last-child');
        
        if (typeElement) {
            const typeText = typeElement.textContent;
            if (typeText.includes('إصلاح')) card.setAttribute('data-warehouse-type', 'repair');
            else if (typeText.includes('مبيعات')) card.setAttribute('data-warehouse-type', 'sales');
            else if (typeText.includes('تشليح')) card.setAttribute('data-warehouse-type', 'scrap');
        }
        
        if (statusElement) {
            const statusText = statusElement.textContent;
            if (statusText.includes('نشط')) card.setAttribute('data-warehouse-status', 'active');
            else if (statusText.includes('غير نشط')) card.setAttribute('data-warehouse-status', 'inactive');
        }
    });
});
</script>

</body>
</html>

<?php
// Helper functions
function getWarehouseTypeText($type) {
    $types = [
        'repair' => 'إصلاح',
        'sales' => 'مبيعات',
        'scrap' => 'تشليح'
    ];
    return $types[$type] ?? $type;
}

function getWarehouseTypeColor($type) {
    $colors = [
        'repair' => '#3B82F6', // blue
        'sales' => '#10B981', // green
        'scrap' => '#F59E0B'  // yellow
    ];
    return $colors[$type] ?? '#6B7280';
}

function getWarehouseTypeBgColor($type) {
    $colors = [
        'repair' => '#DBEAFE', // blue-100
        'sales' => '#D1FAE5', // green-100
        'scrap' => '#FEF3C7'  // yellow-100
    ];
    return $colors[$type] ?? '#F3F4F6';
}

function getWarehouseTypeTextColor($type) {
    $colors = [
        'repair' => '#1D4ED8', // blue-700
        'sales' => '#047857', // green-700
        'scrap' => '#B45309'  // yellow-700
    ];
    return $colors[$type] ?? '#374151';
}
?>
