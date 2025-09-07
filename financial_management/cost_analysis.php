<?php
// ========================================================================
// تحليل التكاليف
// ========================================================================
session_start();
require '../db.php';

// التحقق من صلاحيات المستخدم
if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit;
}

if (!in_array($_SESSION['permissions'], ['admin', 'manager', 'accountant'])) {
    die("ليس لديك صلاحية للوصول إلى تحليل التكاليف.");
}

// جلب البيانات للتحليل
try {
    // تحليل التكاليف حسب المهندس
    $engineer_analysis_stmt = $pdo->query("
        SELECT 
            u.username as engineer_name,
            COUNT(rc.cost_id) as work_orders_count,
            SUM(rc.total_cost) as total_cost,
            AVG(rc.total_cost) as avg_cost,
            MIN(rc.total_cost) as min_cost,
            MAX(rc.total_cost) as max_cost,
            STDDEV(rc.total_cost) as cost_std_dev
        FROM repair_costs rc
        JOIN users u ON rc.user_id = u.user_id
        GROUP BY u.user_id, u.username
        ORDER BY total_cost DESC
    ");
    $engineer_analysis = $engineer_analysis_stmt->fetchAll(PDO::FETCH_ASSOC);

    // تحليل التكاليف حسب الشهر
    $monthly_analysis_stmt = $pdo->query("
        SELECT 
            DATE_FORMAT(rc.created_at, '%Y-%m') as month,
            COUNT(rc.cost_id) as work_orders_count,
            SUM(rc.total_cost) as total_cost,
            AVG(rc.total_cost) as avg_cost,
            MIN(rc.total_cost) as min_cost,
            MAX(rc.total_cost) as max_cost
        FROM repair_costs rc
        WHERE rc.created_at >= DATE_SUB(NOW(), INTERVAL 12 MONTH)
        GROUP BY DATE_FORMAT(rc.created_at, '%Y-%m')
        ORDER BY month DESC
    ");
    $monthly_analysis = $monthly_analysis_stmt->fetchAll(PDO::FETCH_ASSOC);

    // تحليل التكاليف حسب نوع الجهاز
    $device_analysis_stmt = $pdo->query("
        SELECT 
            bl.specs,
            COUNT(rc.cost_id) as work_orders_count,
            SUM(rc.total_cost) as total_cost,
            AVG(rc.total_cost) as avg_cost,
            MIN(rc.total_cost) as min_cost,
            MAX(rc.total_cost) as max_cost
        FROM repair_costs rc
        JOIN operations o ON rc.operation_id = o.operation_id
        JOIN broken_laptops bl ON o.laptop_id = bl.laptop_id
        GROUP BY bl.specs
        HAVING work_orders_count > 0
        ORDER BY total_cost DESC
        LIMIT 15
    ");
    $device_analysis = $device_analysis_stmt->fetchAll(PDO::FETCH_ASSOC);

    // إحصائيات عامة
    $general_stats_stmt = $pdo->query("
        SELECT 
            COUNT(*) as total_work_orders,
            SUM(total_cost) as total_cost,
            AVG(total_cost) as avg_cost,
            MIN(total_cost) as min_cost,
            MAX(total_cost) as max_cost,
            STDDEV(total_cost) as cost_std_dev,
            COUNT(DISTINCT user_id) as unique_engineers
        FROM repair_costs
    ");
    $general_stats = $general_stats_stmt->fetch(PDO::FETCH_ASSOC);

    // تحليل التوزيع
    $cost_distribution_stmt = $pdo->query("
        SELECT 
            CASE 
                WHEN total_cost < 50 THEN 'أقل من $50'
                WHEN total_cost BETWEEN 50 AND 100 THEN '$50 - $100'
                WHEN total_cost BETWEEN 100 AND 200 THEN '$100 - $200'
                WHEN total_cost BETWEEN 200 AND 500 THEN '$200 - $500'
                WHEN total_cost > 500 THEN 'أكثر من $500'
            END as cost_range,
            COUNT(*) as count,
            ROUND(COUNT(*) * 100.0 / (SELECT COUNT(*) FROM repair_costs), 2) as percentage
        FROM repair_costs
        GROUP BY 
            CASE 
                WHEN total_cost < 50 THEN 'أقل من $50'
                WHEN total_cost BETWEEN 50 AND 100 THEN '$50 - $100'
                WHEN total_cost BETWEEN 100 AND 200 THEN '$100 - $200'
                WHEN total_cost BETWEEN 200 AND 500 THEN '$200 - $500'
                WHEN total_cost > 500 THEN 'أكثر من $500'
            END
        ORDER BY MIN(total_cost)
    ");
    $cost_distribution = $cost_distribution_stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (Exception $e) {
    error_log("Cost Analysis Error: " . $e->getMessage());
    $engineer_analysis = $monthly_analysis = $device_analysis = $cost_distribution = [];
    $general_stats = [
        'total_work_orders' => 0, 'total_cost' => 0, 'avg_cost' => 0,
        'min_cost' => 0, 'max_cost' => 0, 'cost_std_dev' => 0, 'unique_engineers' => 0
    ];
}
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تحليل التكاليف</title>
    
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js" defer></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700&display=swap" rel="stylesheet">
    
    <style>
        body { font-family: 'Cairo', sans-serif; }
        [x-cloak] { display: none !important; }
    </style>
</head>
<body class="bg-gray-100">

<div class="container mx-auto p-4 sm:p-6 lg:p-8" x-data="costAnalysis()">
    
    <!-- رأس الصفحة -->
    <div class="flex justify-between items-center mb-8">
        <div>
            <h1 class="text-3xl font-bold text-gray-800">تحليل التكاليف</h1>
            <p class="text-gray-600 mt-2">تحليل وإحصائيات شاملة للتكاليف</p>
        </div>
        <div class="flex gap-4">
            <a href="index.php" class="px-4 py-2 bg-gray-600 text-white rounded-lg hover:bg-gray-700">
                الرئيسية
            </a>
            <button @click="exportAnalysis()" class="px-4 py-2 bg-green-600 text-white rounded-lg hover:bg-green-700">
                تصدير التحليل
            </button>
        </div>
    </div>

    <!-- الإحصائيات العامة -->
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
        <div class="bg-white p-6 rounded-xl shadow-lg border-l-4 border-blue-500">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm font-medium text-gray-600">إجمالي أوامر الشغل</p>
                    <p class="text-2xl font-bold text-blue-600"><?= $general_stats['total_work_orders'] ?></p>
                </div>
                <div class="bg-blue-100 p-3 rounded-full">
                    <svg class="w-6 h-6 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v10a2 2 0 002 2h8a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"></path>
                    </svg>
                </div>
            </div>
        </div>

        <div class="bg-white p-6 rounded-xl shadow-lg border-l-4 border-green-500">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm font-medium text-gray-600">متوسط التكلفة</p>
                    <p class="text-2xl font-bold text-green-600">$<?= number_format($general_stats['avg_cost'], 2) ?></p>
                </div>
                <div class="bg-green-100 p-3 rounded-full">
                    <svg class="w-6 h-6 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"></path>
                    </svg>
                </div>
            </div>
        </div>

        <div class="bg-white p-6 rounded-xl shadow-lg border-l-4 border-orange-500">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm font-medium text-gray-600">أعلى تكلفة</p>
                    <p class="text-2xl font-bold text-orange-600">$<?= number_format($general_stats['max_cost'], 2) ?></p>
                </div>
                <div class="bg-orange-100 p-3 rounded-full">
                    <svg class="w-6 h-6 text-orange-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"></path>
                    </svg>
                </div>
            </div>
        </div>

        <div class="bg-white p-6 rounded-xl shadow-lg border-l-4 border-purple-500">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm font-medium text-gray-600">الانحراف المعياري</p>
                    <p class="text-2xl font-bold text-purple-600">$<?= number_format($general_stats['cost_std_dev'], 2) ?></p>
                </div>
                <div class="bg-purple-100 p-3 rounded-full">
                    <svg class="w-6 h-6 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"></path>
                    </svg>
                </div>
            </div>
        </div>
    </div>

    <!-- الرسوم البيانية -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-8 mb-8">
        <!-- رسم التوزيع -->
        <div class="bg-white p-6 rounded-xl shadow-lg">
            <h2 class="text-xl font-semibold text-gray-800 mb-4">توزيع التكاليف</h2>
            <canvas id="costDistributionChart" width="400" height="200"></canvas>
        </div>

        <!-- رسم التكاليف الشهرية -->
        <div class="bg-white p-6 rounded-xl shadow-lg">
            <h2 class="text-xl font-semibold text-gray-800 mb-4">التكاليف الشهرية</h2>
            <canvas id="monthlyCostsChart" width="400" height="200"></canvas>
        </div>
    </div>

    <!-- تحليل المهندسين -->
    <div class="bg-white rounded-xl shadow-lg overflow-hidden mb-8">
        <div class="px-6 py-4 border-b border-gray-200">
            <h2 class="text-xl font-semibold text-gray-800">تحليل التكاليف حسب المهندس</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">المهندس</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">عدد أوامر الشغل</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">إجمالي التكلفة</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">متوسط التكلفة</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">أقل تكلفة</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">أعلى تكلفة</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">الانحراف المعياري</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">النسبة المئوية</th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200">
                    <?php foreach ($engineer_analysis as $engineer): ?>
                    <tr class="hover:bg-gray-50">
                        <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900">
                            <?= htmlspecialchars($engineer['engineer_name']) ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                            <?= $engineer['work_orders_count'] ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm font-semibold text-green-600">
                            $<?= number_format($engineer['total_cost'], 2) ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                            $<?= number_format($engineer['avg_cost'], 2) ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                            $<?= number_format($engineer['min_cost'], 2) ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                            $<?= number_format($engineer['max_cost'], 2) ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                            $<?= number_format($engineer['cost_std_dev'] ?? 0, 2) ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                            <?php 
                            $percentage = $general_stats['total_cost'] > 0 ? ($engineer['total_cost'] / $general_stats['total_cost']) * 100 : 0;
                            echo number_format($percentage, 1) . '%';
                            ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- تحليل الأجهزة -->
    <div class="bg-white rounded-xl shadow-lg overflow-hidden mb-8">
        <div class="px-6 py-4 border-b border-gray-200">
            <h2 class="text-xl font-semibold text-gray-800">تحليل التكاليف حسب نوع الجهاز</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">مواصفات الجهاز</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">عدد أوامر الشغل</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">إجمالي التكلفة</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">متوسط التكلفة</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">أقل تكلفة</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">أعلى تكلفة</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">النسبة المئوية</th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200">
                    <?php foreach ($device_analysis as $device): ?>
                    <tr class="hover:bg-gray-50">
                        <td class="px-6 py-4 text-sm text-gray-900">
                            <?= htmlspecialchars($device['specs']) ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                            <?= $device['work_orders_count'] ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm font-semibold text-green-600">
                            $<?= number_format($device['total_cost'], 2) ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                            $<?= number_format($device['avg_cost'], 2) ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                            $<?= number_format($device['min_cost'], 2) ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                            $<?= number_format($device['max_cost'], 2) ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                            <?php 
                            $percentage = $general_stats['total_cost'] > 0 ? ($device['total_cost'] / $general_stats['total_cost']) * 100 : 0;
                            echo number_format($percentage, 1) . '%';
                            ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- توزيع التكاليف -->
    <div class="bg-white rounded-xl shadow-lg overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-200">
            <h2 class="text-xl font-semibold text-gray-800">توزيع التكاليف حسب النطاق</h2>
        </div>
        <div class="p-6">
            <div class="space-y-4">
                <?php foreach ($cost_distribution as $range): ?>
                <div class="flex items-center justify-between">
                    <div class="flex-1">
                        <div class="flex justify-between items-center mb-1">
                            <span class="text-sm font-medium text-gray-700"><?= $range['cost_range'] ?></span>
                            <span class="text-sm text-gray-500"><?= $range['count'] ?> أمر شغل (<?= $range['percentage'] ?>%)</span>
                        </div>
                        <div class="w-full bg-gray-200 rounded-full h-2">
                            <div class="bg-blue-600 h-2 rounded-full" style="width: <?= $range['percentage'] ?>%"></div>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

</div>

<script>
document.addEventListener('alpine:init', () => {
    Alpine.data('costAnalysis', () => ({
        init() {
            this.initCharts();
        },

        initCharts() {
            // رسم توزيع التكاليف
            const distributionCtx = document.getElementById('costDistributionChart').getContext('2d');
            new Chart(distributionCtx, {
                type: 'doughnut',
                data: {
                    labels: <?= json_encode(array_column($cost_distribution, 'cost_range')) ?>,
                    datasets: [{
                        data: <?= json_encode(array_column($cost_distribution, 'count')) ?>,
                        backgroundColor: [
                            'rgba(59, 130, 246, 0.8)',
                            'rgba(16, 185, 129, 0.8)',
                            'rgba(245, 158, 11, 0.8)',
                            'rgba(239, 68, 68, 0.8)',
                            'rgba(139, 92, 246, 0.8)'
                        ],
                        borderColor: [
                            'rgb(59, 130, 246)',
                            'rgb(16, 185, 129)',
                            'rgb(245, 158, 11)',
                            'rgb(239, 68, 68)',
                            'rgb(139, 92, 246)'
                        ],
                        borderWidth: 2
                    }]
                },
                options: {
                    responsive: true,
                    plugins: {
                        legend: {
                            position: 'bottom',
                        }
                    }
                }
            });

            // رسم التكاليف الشهرية
            const monthlyCtx = document.getElementById('monthlyCostsChart').getContext('2d');
            new Chart(monthlyCtx, {
                type: 'line',
                data: {
                    labels: <?= json_encode(array_column($monthly_analysis, 'month')) ?>,
                    datasets: [{
                        label: 'إجمالي التكاليف',
                        data: <?= json_encode(array_column($monthly_analysis, 'total_cost')) ?>,
                        borderColor: 'rgb(59, 130, 246)',
                        backgroundColor: 'rgba(59, 130, 246, 0.1)',
                        tension: 0.1
                    }, {
                        label: 'متوسط التكلفة',
                        data: <?= json_encode(array_column($monthly_analysis, 'avg_cost')) ?>,
                        borderColor: 'rgb(16, 185, 129)',
                        backgroundColor: 'rgba(16, 185, 129, 0.1)',
                        tension: 0.1
                    }]
                },
                options: {
                    responsive: true,
                    plugins: {
                        legend: {
                            position: 'top',
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            ticks: {
                                callback: function(value) {
                                    return '$' + value.toFixed(2);
                                }
                            }
                        }
                    }
                }
            });
        },

        exportAnalysis() {
            Swal.fire('تصدير التحليل', 'وظيفة التصدير قيد التطوير', 'info');
        }
    }));
});
</script>

</body>
</html>
