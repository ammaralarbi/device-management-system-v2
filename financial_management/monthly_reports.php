<?php
// ========================================================================
// التقارير الشهرية
// ========================================================================
session_start();
require '../db.php';

// التحقق من صلاحيات المستخدم
if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit;
}

if (!in_array($_SESSION['permissions'], ['admin', 'manager', 'accountant'])) {
    die("ليس لديك صلاحية للوصول إلى التقارير الشهرية.");
}

// تحديد الشهر المحدد
$selected_month = $_GET['month'] ?? date('Y-m');
$month_name = date('F Y', strtotime($selected_month . '-01'));

try {
    // إحصائيات الشهر المحدد
    $monthly_stats_stmt = $pdo->prepare("
        SELECT 
            COUNT(DISTINCT o.operation_id) as total_operations,
            COUNT(DISTINCT CASE WHEN o.repair_result = 'امر شغل' THEN o.operation_id END) as work_orders,
            COUNT(DISTINCT CASE WHEN o.repair_result = 'إنشاء فاتورة' THEN o.operation_id END) as invoices_created,
            COUNT(DISTINCT CASE WHEN o.repair_result = 'اعتماد فاتورة' THEN o.operation_id END) as invoices_approved,
            SUM(rc.total_cost) as total_costs,
            AVG(rc.total_cost) as avg_cost,
            SUM(i.total_amount) as total_invoice_amount,
            SUM(i.approved_amount) as total_approved_amount,
            COUNT(DISTINCT u.user_id) as active_engineers
        FROM operations o
        LEFT JOIN repair_costs rc ON o.operation_id = rc.operation_id
        LEFT JOIN invoices i ON o.operation_id = i.operation_id
        LEFT JOIN users u ON o.user_id = u.user_id
        WHERE DATE_FORMAT(o.operation_date, '%Y-%m') = ?
    ");
    $monthly_stats_stmt->execute([$selected_month]);
    $monthly_stats = $monthly_stats_stmt->fetch(PDO::FETCH_ASSOC);

    // إحصائيات الشهر السابق للمقارنة
    $prev_month = date('Y-m', strtotime($selected_month . '-01 -1 month'));
    $prev_month_stats_stmt = $pdo->prepare("
        SELECT 
            COUNT(DISTINCT o.operation_id) as total_operations,
            COUNT(DISTINCT CASE WHEN o.repair_result = 'امر شغل' THEN o.operation_id END) as work_orders,
            SUM(rc.total_cost) as total_costs,
            AVG(rc.total_cost) as avg_cost
        FROM operations o
        LEFT JOIN repair_costs rc ON o.operation_id = rc.operation_id
        WHERE DATE_FORMAT(o.operation_date, '%Y-%m') = ?
    ");
    $prev_month_stats_stmt->execute([$prev_month]);
    $prev_month_stats = $prev_month_stats_stmt->fetch(PDO::FETCH_ASSOC);

    // أداء الموظفين في الشهر
    $employee_performance_stmt = $pdo->prepare("
        SELECT 
            u.username,
            COUNT(DISTINCT o.operation_id) as operations_count,
            COUNT(DISTINCT CASE WHEN o.repair_result = 'امر شغل' THEN o.operation_id END) as work_orders,
            COUNT(DISTINCT CASE WHEN o.repair_result = 'إنشاء فاتورة' THEN o.operation_id END) as invoices_created,
            SUM(rc.total_cost) as total_costs,
            AVG(rc.total_cost) as avg_cost
        FROM users u
        LEFT JOIN operations o ON u.user_id = o.user_id
        LEFT JOIN repair_costs rc ON o.operation_id = rc.operation_id
        WHERE DATE_FORMAT(o.operation_date, '%Y-%m') = ?
        AND u.permissions IN ('engineer', 'manager', 'admin')
        GROUP BY u.user_id, u.username
        ORDER BY total_costs DESC
    ");
    $employee_performance_stmt->execute([$selected_month]);
    $employee_performance = $employee_performance_stmt->fetchAll(PDO::FETCH_ASSOC);

    // تحليل التكاليف اليومية
    $daily_costs_stmt = $pdo->prepare("
        SELECT 
            DATE(o.operation_date) as date,
            COUNT(DISTINCT o.operation_id) as operations_count,
            SUM(rc.total_cost) as daily_cost,
            AVG(rc.total_cost) as avg_cost
        FROM operations o
        LEFT JOIN repair_costs rc ON o.operation_id = rc.operation_id
        WHERE DATE_FORMAT(o.operation_date, '%Y-%m') = ?
        GROUP BY DATE(o.operation_date)
        ORDER BY date
    ");
    $daily_costs_stmt->execute([$selected_month]);
    $daily_costs = $daily_costs_stmt->fetchAll(PDO::FETCH_ASSOC);

    // تحليل الأجهزة
    $device_analysis_stmt = $pdo->prepare("
        SELECT 
            bl.specs,
            COUNT(DISTINCT o.operation_id) as operations_count,
            SUM(rc.total_cost) as total_cost,
            AVG(rc.total_cost) as avg_cost
        FROM operations o
        LEFT JOIN repair_costs rc ON o.operation_id = rc.operation_id
        LEFT JOIN broken_laptops bl ON o.laptop_id = bl.laptop_id
        WHERE DATE_FORMAT(o.operation_date, '%Y-%m') = ?
        GROUP BY bl.specs
        HAVING operations_count > 0
        ORDER BY total_cost DESC
        LIMIT 10
    ");
    $device_analysis_stmt->execute([$selected_month]);
    $device_analysis = $device_analysis_stmt->fetchAll(PDO::FETCH_ASSOC);

    // الشهور المتاحة
    $available_months_stmt = $pdo->query("
        SELECT DISTINCT DATE_FORMAT(operation_date, '%Y-%m') as month
        FROM operations
        ORDER BY month DESC
    ");
    $available_months = $available_months_stmt->fetchAll(PDO::FETCH_COLUMN);

} catch (Exception $e) {
    error_log("Monthly Reports Error: " . $e->getMessage());
    $monthly_stats = $prev_month_stats = [];
    $employee_performance = $daily_costs = $device_analysis = [];
    $available_months = [];
}

// حساب النسب المئوية للتغيير
function calculatePercentageChange($current, $previous) {
    if ($previous == 0) return $current > 0 ? 100 : 0;
    return round((($current - $previous) / $previous) * 100, 1);
}

$operations_change = calculatePercentageChange($monthly_stats['total_operations'] ?? 0, $prev_month_stats['total_operations'] ?? 0);
$work_orders_change = calculatePercentageChange($monthly_stats['work_orders'] ?? 0, $prev_month_stats['work_orders'] ?? 0);
$costs_change = calculatePercentageChange($monthly_stats['total_costs'] ?? 0, $prev_month_stats['total_costs'] ?? 0);
$avg_cost_change = calculatePercentageChange($monthly_stats['avg_cost'] ?? 0, $prev_month_stats['avg_cost'] ?? 0);
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>التقارير الشهرية - <?= $month_name ?></title>
    
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js" defer></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700&display=swap" rel="stylesheet">
    
    <style>
        body { font-family: 'Cairo', sans-serif; }
        [x-cloak] { display: none !important; }
        .positive-change { @apply text-green-600; }
        .negative-change { @apply text-red-600; }
    </style>
</head>
<body class="bg-gray-100">

<div class="container mx-auto p-4 sm:p-6 lg:p-8" x-data="monthlyReports()">
    
    <!-- رأس الصفحة -->
    <div class="flex justify-between items-center mb-8">
        <div>
            <h1 class="text-3xl font-bold text-gray-800">التقارير الشهرية</h1>
            <p class="text-gray-600 mt-2">تقرير مفصل لشهر <?= $month_name ?></p>
        </div>
        <div class="flex gap-4">
            <a href="index.php" class="px-4 py-2 bg-gray-600 text-white rounded-lg hover:bg-gray-700">
                الرئيسية
            </a>
            <select x-model="selectedMonth" @change="changeMonth()" 
                    class="px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                <?php foreach ($available_months as $month): ?>
                    <option value="<?= $month ?>" <?= $month === $selected_month ? 'selected' : '' ?>>
                        <?= date('F Y', strtotime($month . '-01')) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <button @click="exportReport()" class="px-4 py-2 bg-green-600 text-white rounded-lg hover:bg-green-700">
                تصدير التقرير
            </button>
        </div>
    </div>

    <!-- الإحصائيات الرئيسية -->
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
        <div class="bg-white p-6 rounded-xl shadow-lg border-l-4 border-blue-500">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm font-medium text-gray-600">إجمالي العمليات</p>
                    <p class="text-2xl font-bold text-blue-600"><?= $monthly_stats['total_operations'] ?? 0 ?></p>
                    <p class="text-xs <?= $operations_change >= 0 ? 'positive-change' : 'negative-change' ?>">
                        <?= $operations_change >= 0 ? '↗' : '↘' ?> <?= abs($operations_change) ?>% من الشهر السابق
                    </p>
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
                    <p class="text-sm font-medium text-gray-600">أوامر الشغل</p>
                    <p class="text-2xl font-bold text-green-600"><?= $monthly_stats['work_orders'] ?? 0 ?></p>
                    <p class="text-xs <?= $work_orders_change >= 0 ? 'positive-change' : 'negative-change' ?>">
                        <?= $work_orders_change >= 0 ? '↗' : '↘' ?> <?= abs($work_orders_change) ?>% من الشهر السابق
                    </p>
                </div>
                <div class="bg-green-100 p-3 rounded-full">
                    <svg class="w-6 h-6 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                    </svg>
                </div>
            </div>
        </div>

        <div class="bg-white p-6 rounded-xl shadow-lg border-l-4 border-orange-500">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm font-medium text-gray-600">إجمالي التكاليف</p>
                    <p class="text-2xl font-bold text-orange-600">$<?= number_format($monthly_stats['total_costs'] ?? 0, 2) ?></p>
                    <p class="text-xs <?= $costs_change >= 0 ? 'positive-change' : 'negative-change' ?>">
                        <?= $costs_change >= 0 ? '↗' : '↘' ?> <?= abs($costs_change) ?>% من الشهر السابق
                    </p>
                </div>
                <div class="bg-orange-100 p-3 rounded-full">
                    <svg class="w-6 h-6 text-orange-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1"></path>
                    </svg>
                </div>
            </div>
        </div>

        <div class="bg-white p-6 rounded-xl shadow-lg border-l-4 border-purple-500">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm font-medium text-gray-600">متوسط التكلفة</p>
                    <p class="text-2xl font-bold text-purple-600">$<?= number_format($monthly_stats['avg_cost'] ?? 0, 2) ?></p>
                    <p class="text-xs <?= $avg_cost_change >= 0 ? 'positive-change' : 'negative-change' ?>">
                        <?= $avg_cost_change >= 0 ? '↗' : '↘' ?> <?= abs($avg_cost_change) ?>% من الشهر السابق
                    </p>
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
        <!-- رسم التكاليف اليومية -->
        <div class="bg-white p-6 rounded-xl shadow-lg">
            <h2 class="text-xl font-semibold text-gray-800 mb-4">التكاليف اليومية</h2>
            <canvas id="dailyCostsChart" width="400" height="200"></canvas>
        </div>

        <!-- رسم أداء الموظفين -->
        <div class="bg-white p-6 rounded-xl shadow-lg">
            <h2 class="text-xl font-semibold text-gray-800 mb-4">أداء الموظفين</h2>
            <canvas id="employeePerformanceChart" width="400" height="200"></canvas>
        </div>
    </div>

    <!-- أداء الموظفين -->
    <div class="bg-white rounded-xl shadow-lg overflow-hidden mb-8">
        <div class="px-6 py-4 border-b border-gray-200">
            <h2 class="text-xl font-semibold text-gray-800">أداء الموظفين في الشهر</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">الموظف</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">العمليات</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">أوامر الشغل</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">الفواتير المنشأة</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">إجمالي التكاليف</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">متوسط التكلفة</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">النسبة المئوية</th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200">
                    <?php foreach ($employee_performance as $employee): ?>
                    <tr class="hover:bg-gray-50">
                        <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900">
                            <?= htmlspecialchars($employee['username']) ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                            <?= $employee['operations_count'] ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                            <?= $employee['work_orders'] ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                            <?= $employee['invoices_created'] ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm font-semibold text-green-600">
                            $<?= number_format($employee['total_costs'] ?? 0, 2) ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                            $<?= number_format($employee['avg_cost'] ?? 0, 2) ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                            <?php 
                            $percentage = $monthly_stats['total_costs'] > 0 ? (($employee['total_costs'] ?? 0) / $monthly_stats['total_costs']) * 100 : 0;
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
    <div class="bg-white rounded-xl shadow-lg overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-200">
            <h2 class="text-xl font-semibold text-gray-800">تحليل الأجهزة في الشهر</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">مواصفات الجهاز</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">عدد العمليات</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">إجمالي التكلفة</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">متوسط التكلفة</th>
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
                            <?= $device['operations_count'] ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm font-semibold text-green-600">
                            $<?= number_format($device['total_cost'] ?? 0, 2) ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                            $<?= number_format($device['avg_cost'] ?? 0, 2) ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                            <?php 
                            $percentage = $monthly_stats['total_costs'] > 0 ? (($device['total_cost'] ?? 0) / $monthly_stats['total_costs']) * 100 : 0;
                            echo number_format($percentage, 1) . '%';
                            ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

</div>

<script>
document.addEventListener('alpine:init', () => {
    Alpine.data('monthlyReports', () => ({
        selectedMonth: '<?= $selected_month ?>',

        init() {
            this.initCharts();
        },

        initCharts() {
            // رسم التكاليف اليومية
            const dailyCtx = document.getElementById('dailyCostsChart').getContext('2d');
            new Chart(dailyCtx, {
                type: 'line',
                data: {
                    labels: <?= json_encode(array_column($daily_costs, 'date')) ?>,
                    datasets: [{
                        label: 'التكلفة اليومية',
                        data: <?= json_encode(array_column($daily_costs, 'daily_cost')) ?>,
                        borderColor: 'rgb(59, 130, 246)',
                        backgroundColor: 'rgba(59, 130, 246, 0.1)',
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

            // رسم أداء الموظفين
            const employeeCtx = document.getElementById('employeePerformanceChart').getContext('2d');
            new Chart(employeeCtx, {
                type: 'bar',
                data: {
                    labels: <?= json_encode(array_column($employee_performance, 'username')) ?>,
                    datasets: [{
                        label: 'إجمالي التكاليف',
                        data: <?= json_encode(array_column($employee_performance, 'total_costs')) ?>,
                        backgroundColor: 'rgba(16, 185, 129, 0.8)',
                        borderColor: 'rgb(16, 185, 129)',
                        borderWidth: 1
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

        changeMonth() {
            window.location.href = '?month=' + this.selectedMonth;
        },

        exportReport() {
            Swal.fire('تصدير التقرير', 'وظيفة التصدير قيد التطوير', 'info');
        }
    }));
});
</script>

</body>
</html>
