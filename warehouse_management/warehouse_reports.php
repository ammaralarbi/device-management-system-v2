<?php
session_start();
require '../db.php';

// الحماية والصلاحيات
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$user_id = $_SESSION['user_id'];
$user_permissions = $_SESSION['permissions'];

// جلب الإحصائيات العامة
$general_stats = $pdo->query("
    SELECT 
        COUNT(DISTINCT w.warehouse_id) as total_warehouses,
        COUNT(DISTINCT b.branch_id) as total_branches,
        COUNT(DISTINCT bl.laptop_id) as total_devices,
        COUNT(DISTINCT wt.transfer_id) as total_transfers
    FROM warehouses w
    LEFT JOIN branches b ON w.branch_id = b.branch_id
    LEFT JOIN broken_laptops bl ON b.branch_name = bl.branch_name AND bl.status != 'deleted'
    LEFT JOIN warehouse_transfers wt ON bl.laptop_id = wt.laptop_id
")->fetch(PDO::FETCH_ASSOC);

// إحصائيات حسب نوع المخزن
$warehouse_type_stats = $pdo->query("
    SELECT 
        w.warehouse_type,
        COUNT(w.warehouse_id) as warehouse_count,
        COUNT(bl.laptop_id) as device_count
    FROM warehouses w
    LEFT JOIN branches b ON w.branch_id = b.branch_id
    LEFT JOIN broken_laptops bl ON b.branch_name = bl.branch_name AND bl.status != 'deleted'
    GROUP BY w.warehouse_type
")->fetchAll(PDO::FETCH_ASSOC);

// إحصائيات التحويلات
$transfer_stats = $pdo->query("
    SELECT 
        transfer_status,
        COUNT(*) as count,
        DATE(transfer_date) as transfer_date
    FROM warehouse_transfers
    GROUP BY transfer_status, DATE(transfer_date)
    ORDER BY transfer_date DESC
    LIMIT 30
")->fetchAll(PDO::FETCH_ASSOC);

// إحصائيات الفروع
$branch_stats = $pdo->query("
    SELECT 
        b.branch_name,
        COUNT(DISTINCT w.warehouse_id) as warehouses_count,
        COUNT(bl.laptop_id) as devices_count,
        COUNT(DISTINCT wt.transfer_id) as transfers_count
    FROM branches b
    LEFT JOIN warehouses w ON b.branch_id = w.branch_id
    LEFT JOIN broken_laptops bl ON b.branch_name = bl.branch_name AND bl.status != 'deleted'
    LEFT JOIN warehouse_transfers wt ON bl.laptop_id = wt.laptop_id
    GROUP BY b.branch_id, b.branch_name
    ORDER BY devices_count DESC
")->fetchAll(PDO::FETCH_ASSOC);

// أكثر المخازن نشاطاً
$active_warehouses = $pdo->query("
    SELECT 
        w.warehouse_name,
        w.warehouse_type,
        b.branch_name,
        COUNT(wt.transfer_id) as transfer_count,
        COUNT(bl.laptop_id) as device_count
    FROM warehouses w
    LEFT JOIN branches b ON w.branch_id = b.branch_id
    LEFT JOIN warehouse_transfers wt ON (w.warehouse_id = wt.from_warehouse_id OR w.warehouse_id = wt.to_warehouse_id)
    LEFT JOIN broken_laptops bl ON b.branch_name = bl.branch_name AND bl.status != 'deleted'
    GROUP BY w.warehouse_id
    ORDER BY transfer_count DESC
    LIMIT 10
")->fetchAll(PDO::FETCH_ASSOC);

// التحويلات الأخيرة
$recent_transfers = $pdo->query("
    SELECT 
        wt.*,
        w1.warehouse_name as from_warehouse_name,
        w2.warehouse_name as to_warehouse_name,
        b1.branch_name as from_branch_name,
        b2.branch_name as to_branch_name,
        CONCAT(bl.item_number, ' - ', bl.serial_number) as device_info,
        u1.username as transfer_user_name,
        u2.username as receive_user_name
    FROM warehouse_transfers wt
    JOIN warehouses w1 ON wt.from_warehouse_id = w1.warehouse_id
    JOIN warehouses w2 ON wt.to_warehouse_id = w2.warehouse_id
    JOIN branches b1 ON w1.branch_id = b1.branch_id
    JOIN branches b2 ON w2.branch_id = b2.branch_id
    JOIN broken_laptops bl ON wt.laptop_id = bl.laptop_id
    JOIN users u1 ON wt.transfer_user_id = u1.user_id
    LEFT JOIN users u2 ON wt.receive_user_id = u2.user_id
    ORDER BY wt.transfer_date DESC
    LIMIT 20
")->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تقارير وإحصائيات المخازن</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700&display=swap" rel="stylesheet">
    <style>body { font-family: 'Cairo', sans-serif; }</style>
</head>
<body class="bg-gray-50">

<div class="container mx-auto p-4 sm:p-6 lg:p-8">
    
    <!-- Header -->
    <div class="flex justify-between items-center mb-8">
        <div>
            <h1 class="text-3xl font-bold text-gray-800">تقارير وإحصائيات المخازن</h1>
            <p class="text-gray-600">نظرة شاملة على أداء المخازن والتحويلات</p>
        </div>
        <div class="flex items-center gap-4">
            <button onclick="exportReport()" class="px-6 py-3 bg-green-600 text-white font-semibold rounded-lg shadow-md hover:bg-green-700">
                تصدير التقرير
            </button>
            <button onclick="printReport()" class="px-6 py-3 bg-blue-600 text-white font-semibold rounded-lg shadow-md hover:bg-blue-700">
                طباعة التقرير
            </button>
            <a href="warehouse_index.php" class="text-sm text-blue-600 hover:underline">العودة لإدارة المخازن</a>
        </div>
    </div>

    <!-- General Statistics -->
    <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-8">
        <div class="bg-white rounded-xl shadow-md p-6 border-l-4 border-blue-500">
            <div class="flex items-center">
                <div class="p-3 bg-blue-100 rounded-full">
                    <svg class="w-8 h-8 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"></path>
                    </svg>
                </div>
                <div class="mr-4">
                    <p class="text-2xl font-bold text-gray-800"><?= $general_stats['total_warehouses'] ?></p>
                    <p class="text-gray-600">إجمالي المخازن</p>
                </div>
            </div>
        </div>

        <div class="bg-white rounded-xl shadow-md p-6 border-l-4 border-green-500">
            <div class="flex items-center">
                <div class="p-3 bg-green-100 rounded-full">
                    <svg class="w-8 h-8 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"></path>
                    </svg>
                </div>
                <div class="mr-4">
                    <p class="text-2xl font-bold text-gray-800"><?= $general_stats['total_branches'] ?></p>
                    <p class="text-gray-600">إجمالي الفروع</p>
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
                    <p class="text-2xl font-bold text-gray-800"><?= $general_stats['total_devices'] ?></p>
                    <p class="text-gray-600">إجمالي الأجهزة</p>
                </div>
            </div>
        </div>

        <div class="bg-white rounded-xl shadow-md p-6 border-l-4 border-purple-500">
            <div class="flex items-center">
                <div class="p-3 bg-purple-100 rounded-full">
                    <svg class="w-8 h-8 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"></path>
                    </svg>
                </div>
                <div class="mr-4">
                    <p class="text-2xl font-bold text-gray-800"><?= $general_stats['total_transfers'] ?></p>
                    <p class="text-gray-600">إجمالي التحويلات</p>
                </div>
            </div>
        </div>
    </div>

    <!-- Charts Row -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-8 mb-8">
        <!-- Warehouse Types Chart -->
        <div class="bg-white rounded-xl shadow-md p-6">
            <h3 class="text-xl font-semibold text-gray-800 mb-4">توزيع المخازن حسب النوع</h3>
            <canvas id="warehouseTypesChart" width="400" height="200"></canvas>
        </div>

        <!-- Transfer Status Chart -->
        <div class="bg-white rounded-xl shadow-md p-6">
            <h3 class="text-xl font-semibold text-gray-800 mb-4">حالة التحويلات</h3>
            <canvas id="transferStatusChart" width="400" height="200"></canvas>
        </div>
    </div>

    <!-- Branch Statistics -->
    <div class="bg-white rounded-xl shadow-md p-6 mb-8">
        <h3 class="text-xl font-semibold text-gray-800 mb-4">إحصائيات الفروع</h3>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">الفرع</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">عدد المخازن</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">عدد الأجهزة</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">عدد التحويلات</th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200">
                    <?php foreach ($branch_stats as $branch): ?>
                    <tr>
                        <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900">
                            <?= htmlspecialchars($branch['branch_name']) ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                            <?= $branch['warehouses_count'] ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                            <?= $branch['devices_count'] ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                            <?= $branch['transfers_count'] ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Active Warehouses -->
    <div class="bg-white rounded-xl shadow-md p-6 mb-8">
        <h3 class="text-xl font-semibold text-gray-800 mb-4">أكثر المخازن نشاطاً</h3>
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
            <?php foreach ($active_warehouses as $warehouse): ?>
            <div class="bg-gray-50 rounded-lg p-4">
                <div class="flex justify-between items-start mb-2">
                    <h4 class="font-semibold text-gray-800"><?= htmlspecialchars($warehouse['warehouse_name']) ?></h4>
                    <span class="px-2 py-1 text-xs font-semibold rounded-full bg-blue-100 text-blue-700">
                        <?= getWarehouseTypeText($warehouse['warehouse_type']) ?>
                    </span>
                </div>
                <p class="text-sm text-gray-600 mb-2"><?= htmlspecialchars($warehouse['branch_name']) ?></p>
                <div class="flex justify-between text-sm">
                    <span class="text-gray-500">التحويلات: <?= $warehouse['transfer_count'] ?></span>
                    <span class="text-gray-500">الأجهزة: <?= $warehouse['device_count'] ?></span>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Recent Transfers -->
    <div class="bg-white rounded-xl shadow-md p-6">
        <h3 class="text-xl font-semibold text-gray-800 mb-4">آخر التحويلات</h3>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">الجهاز</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">من</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">إلى</th>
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
                            <br><small class="text-gray-400"><?= htmlspecialchars($transfer['from_branch_name']) ?></small>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                            <?= htmlspecialchars($transfer['to_warehouse_name']) ?>
                            <br><small class="text-gray-400"><?= htmlspecialchars($transfer['to_branch_name']) ?></small>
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
</div>

<script>
// Warehouse Types Chart
const warehouseTypesData = <?= json_encode($warehouse_type_stats) ?>;
const warehouseTypesCtx = document.getElementById('warehouseTypesChart').getContext('2d');
new Chart(warehouseTypesCtx, {
    type: 'doughnut',
    data: {
        labels: warehouseTypesData.map(item => getWarehouseTypeText(item.warehouse_type)),
        datasets: [{
            data: warehouseTypesData.map(item => item.warehouse_count),
            backgroundColor: ['#3B82F6', '#10B981', '#F59E0B'],
            borderWidth: 2,
            borderColor: '#fff'
        }]
    },
    options: {
        responsive: true,
        plugins: {
            legend: {
                position: 'bottom'
            }
        }
    }
});

// Transfer Status Chart
const transferStatusData = <?= json_encode($transfer_stats) ?>;
const statusCounts = {};
transferStatusData.forEach(item => {
    if (!statusCounts[item.transfer_status]) {
        statusCounts[item.transfer_status] = 0;
    }
    statusCounts[item.transfer_status] += parseInt(item.count);
});

const transferStatusCtx = document.getElementById('transferStatusChart').getContext('2d');
new Chart(transferStatusCtx, {
    type: 'pie',
    data: {
        labels: Object.keys(statusCounts).map(status => getTransferStatusText(status)),
        datasets: [{
            data: Object.values(statusCounts),
            backgroundColor: ['#FBB040', '#3B82F6', '#10B981', '#EF4444'],
            borderWidth: 2,
            borderColor: '#fff'
        }]
    },
    options: {
        responsive: true,
        plugins: {
            legend: {
                position: 'bottom'
            }
        }
    }
});

function getWarehouseTypeText(type) {
    const types = {
        'repair': 'إصلاح',
        'sales': 'مبيعات',
        'scrap': 'تشليح'
    };
    return types[type] || type;
}

function getTransferStatusText(status) {
    const statuses = {
        'pending': 'في الانتظار',
        'in_transit': 'في الطريق',
        'received': 'تم الاستلام',
        'cancelled': 'ملغي'
    };
    return statuses[status] || status;
}

function exportReport() {
    // تصدير التقرير كـ CSV أو Excel
    alert('سيتم إضافة ميزة التصدير قريباً');
}

function printReport() {
    window.print();
}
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
