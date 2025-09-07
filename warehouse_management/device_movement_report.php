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

// فلترة البيانات
$search_laptop_id = $_GET['laptop_id'] ?? '';
$search_serial = $_GET['serial_number'] ?? '';
$date_from = $_GET['date_from'] ?? '';
$date_to = $_GET['date_to'] ?? '';
$warehouse_filter = $_GET['warehouse_id'] ?? '';
$status_filter = $_GET['status'] ?? '';

// بناء الاستعلام
$where_conditions = [];
$params = [];

if ($search_laptop_id) {
    $where_conditions[] = "dmh.laptop_id = ?";
    $params[] = $search_laptop_id;
}

if ($search_serial) {
    $where_conditions[] = "dmh.serial_number LIKE ?";
    $params[] = "%$search_serial%";
}

if ($date_from) {
    $where_conditions[] = "dmh.transfer_date >= ?";
    $params[] = $date_from;
}

if ($date_to) {
    $where_conditions[] = "dmh.transfer_date <= ?";
    $params[] = $date_to . ' 23:59:59';
}

if ($warehouse_filter) {
    $where_conditions[] = "(dmh.from_warehouse = (SELECT warehouse_name FROM warehouses WHERE warehouse_id = ?) OR dmh.to_warehouse = (SELECT warehouse_name FROM warehouses WHERE warehouse_id = ?))";
    $params[] = $warehouse_filter;
    $params[] = $warehouse_filter;
}

if ($status_filter) {
    $where_conditions[] = "dmh.transfer_status = ?";
    $params[] = $status_filter;
}

$where_clause = '';
if (!empty($where_conditions)) {
    $where_clause = 'WHERE ' . implode(' AND ', $where_conditions);
}

// جلب البيانات
$query = "
    SELECT dmh.*
    FROM device_movement_history dmh
    $where_clause
    ORDER BY dmh.transfer_date DESC
    LIMIT 500
";

$stmt = $pdo->prepare($query);
$stmt->execute($params);
$movements = $stmt->fetchAll(PDO::FETCH_ASSOC);

// جلب إحصائيات سريعة
$stats_query = $pdo->query("
    SELECT 
        COUNT(*) as total_transfers,
        COUNT(CASE WHEN transfer_status = 'received' THEN 1 END) as completed_transfers,
        COUNT(CASE WHEN transfer_status = 'in_transit' THEN 1 END) as pending_transfers,
        AVG(days_in_transit) as avg_days_transit
    FROM device_movement_history
    WHERE transfer_date >= DATE_SUB(NOW(), INTERVAL 30 DAY)
");
$stats = $stats_query->fetch(PDO::FETCH_ASSOC);

// جلب المخازن للفلترة
$warehouses_query = $pdo->query("SELECT warehouse_id, warehouse_name, branch_name FROM warehouses w JOIN branches b ON w.branch_id = b.branch_id WHERE w.status = 'active' ORDER BY b.branch_name, w.warehouse_name");
$warehouses = $warehouses_query->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تقرير حركة الأجهزة - نظام المخازن</title>
    
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js" defer></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700&display=swap" rel="stylesheet">
    
    <style>
        body { font-family: 'Cairo', sans-serif; }
        [x-cloak] { display: none !important; }
        .status-received { @apply bg-green-100 text-green-800; }
        .status-in_transit { @apply bg-yellow-100 text-yellow-800; }
        .status-cancelled { @apply bg-red-100 text-red-800; }
    </style>
</head>
<body class="bg-gray-50">

<div class="container mx-auto p-4 sm:p-6 lg:p-8">
    
    <!-- Header -->
    <div class="flex justify-between items-center mb-6">
        <div>
            <h1 class="text-3xl font-bold text-gray-800">تقرير حركة الأجهزة</h1>
            <p class="text-gray-500">تتبع شامل لحركة الأجهزة بين المخازن</p>
        </div>
        <div class="flex gap-2">
            <a href="warehouse_index.php" class="text-blue-600 hover:underline">العودة للمخازن</a>
            <span class="text-gray-300">|</span>
            <a href="warehouse_receive_transfers.php" class="text-orange-600 hover:underline">استلام التحويلات</a>
        </div>
    </div>

    <!-- Stats Cards -->
    <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-6">
        <div class="bg-white rounded-lg shadow p-4">
            <div class="flex items-center">
                <div class="p-2 bg-blue-100 rounded-lg">
                    <svg class="w-6 h-6 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"></path>
                    </svg>
                </div>
                <div class="mr-4">
                    <p class="text-sm font-medium text-gray-500">إجمالي التحويلات</p>
                    <p class="text-2xl font-bold text-gray-900"><?= number_format($stats['total_transfers']) ?></p>
                </div>
            </div>
        </div>
        
        <div class="bg-white rounded-lg shadow p-4">
            <div class="flex items-center">
                <div class="p-2 bg-green-100 rounded-lg">
                    <svg class="w-6 h-6 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                    </svg>
                </div>
                <div class="mr-4">
                    <p class="text-sm font-medium text-gray-500">مكتملة</p>
                    <p class="text-2xl font-bold text-gray-900"><?= number_format($stats['completed_transfers']) ?></p>
                </div>
            </div>
        </div>
        
        <div class="bg-white rounded-lg shadow p-4">
            <div class="flex items-center">
                <div class="p-2 bg-yellow-100 rounded-lg">
                    <svg class="w-6 h-6 text-yellow-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                    </svg>
                </div>
                <div class="mr-4">
                    <p class="text-sm font-medium text-gray-500">معلقة</p>
                    <p class="text-2xl font-bold text-gray-900"><?= number_format($stats['pending_transfers']) ?></p>
                </div>
            </div>
        </div>
        
        <div class="bg-white rounded-lg shadow p-4">
            <div class="flex items-center">
                <div class="p-2 bg-purple-100 rounded-lg">
                    <svg class="w-6 h-6 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"></path>
                    </svg>
                </div>
                <div class="mr-4">
                    <p class="text-sm font-medium text-gray-500">متوسط أيام النقل</p>
                    <p class="text-2xl font-bold text-gray-900"><?= number_format($stats['avg_days_transit'], 1) ?></p>
                </div>
            </div>
        </div>
    </div>

    <!-- Filters -->
    <div class="bg-white rounded-lg shadow-md p-6 mb-6">
        <h3 class="text-lg font-semibold mb-4">فلترة النتائج</h3>
        
        <form method="GET" class="grid grid-cols-1 md:grid-cols-3 lg:grid-cols-6 gap-4">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">رقم المذكرة</label>
                <input type="number" name="laptop_id" value="<?= htmlspecialchars($search_laptop_id) ?>" 
                       class="w-full p-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
            </div>
            
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">الرقم التسلسلي</label>
                <input type="text" name="serial_number" value="<?= htmlspecialchars($search_serial) ?>" 
                       class="w-full p-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
            </div>
            
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">من تاريخ</label>
                <input type="date" name="date_from" value="<?= htmlspecialchars($date_from) ?>" 
                       class="w-full p-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
            </div>
            
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">إلى تاريخ</label>
                <input type="date" name="date_to" value="<?= htmlspecialchars($date_to) ?>" 
                       class="w-full p-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
            </div>
            
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">المخزن</label>
                <select name="warehouse_id" class="w-full p-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                    <option value="">جميع المخازن</option>
                    <?php foreach ($warehouses as $warehouse): ?>
                        <option value="<?= $warehouse['warehouse_id'] ?>" <?= $warehouse_filter == $warehouse['warehouse_id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($warehouse['warehouse_name']) ?> - <?= htmlspecialchars($warehouse['branch_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">الحالة</label>
                <select name="status" class="w-full p-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                    <option value="">جميع الحالات</option>
                    <option value="received" <?= $status_filter == 'received' ? 'selected' : '' ?>>مستلم</option>
                    <option value="in_transit" <?= $status_filter == 'in_transit' ? 'selected' : '' ?>>في النقل</option>
                    <option value="cancelled" <?= $status_filter == 'cancelled' ? 'selected' : '' ?>>ملغي</option>
                </select>
            </div>
            
            <div class="md:col-span-3 lg:col-span-6 flex gap-2">
                <button type="submit" class="px-4 py-2 bg-blue-500 text-white rounded-lg hover:bg-blue-600">
                    تطبيق الفلتر
                </button>
                <a href="device_movement_report.php" class="px-4 py-2 bg-gray-300 text-gray-700 rounded-lg hover:bg-gray-400">
                    إزالة الفلتر
                </a>
            </div>
        </form>
    </div>

    <!-- Results Table -->
    <div class="bg-white rounded-lg shadow-md overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-200">
            <h3 class="text-lg font-semibold">سجل حركة الأجهزة (<?= count($movements) ?> حركة)</h3>
        </div>
        
        <?php if (empty($movements)): ?>
        <div class="p-8 text-center">
            <p class="text-gray-500">لا توجد حركات تحويل تطابق المعايير المحددة</p>
        </div>
        <?php else: ?>
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">رقم المذكرة</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">رقم الصنف</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">الرقم التسلسلي</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">رقم التحويل المحاسبي</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">من مخزن</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">إلى مخزن</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">تاريخ التحويل</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">تاريخ الاستلام</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">الحالة</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">أيام النقل</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    <?php foreach ($movements as $movement): ?>
                    <tr class="hover:bg-gray-50">
                        <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900">
                            <?= $movement['laptop_id'] ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                            <?= htmlspecialchars($movement['item_number'] ?: 'غير محدد') ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                            <?= htmlspecialchars($movement['serial_number'] ?: 'غير محدد') ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                            <span class="font-mono bg-blue-100 text-blue-800 px-2 py-1 rounded text-xs">
                                <?= htmlspecialchars($movement['accounting_transfer_number']) ?>
                            </span>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                            <?= htmlspecialchars($movement['from_warehouse']) ?>
                            <div class="text-xs text-gray-400"><?= htmlspecialchars($movement['from_branch']) ?></div>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                            <?= htmlspecialchars($movement['to_warehouse']) ?>
                            <div class="text-xs text-gray-400"><?= htmlspecialchars($movement['to_branch']) ?></div>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                            <?= date('Y-m-d H:i', strtotime($movement['transfer_date'])) ?>
                            <div class="text-xs text-gray-400"><?= htmlspecialchars($movement['transferred_by']) ?></div>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                            <?= $movement['receive_date'] ? date('Y-m-d H:i', strtotime($movement['receive_date'])) : '-' ?>
                            <?php if ($movement['received_by']): ?>
                                <div class="text-xs text-gray-400"><?= htmlspecialchars($movement['received_by']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            <span class="status-<?= $movement['transfer_status'] ?> px-2 py-1 text-xs font-semibold rounded-full">
                                <?php
                                switch($movement['transfer_status']) {
                                    case 'received': echo 'مستلم'; break;
                                    case 'in_transit': echo 'في النقل'; break;
                                    case 'cancelled': echo 'ملغي'; break;
                                    default: echo $movement['transfer_status'];
                                }
                                ?>
                            </span>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                            <?= $movement['days_in_transit'] ?> يوم
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>

</div>

</body>
</html>
