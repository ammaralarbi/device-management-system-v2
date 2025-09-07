<?php
// ========================================================================
// التقارير المالية
// ========================================================================
session_start();
require '../db.php';

// التحقق من صلاحيات المستخدم
if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit;
}

if (!in_array($_SESSION['permissions'], ['admin', 'manager', 'accountant'])) {
    die("ليس لديك صلاحية للوصول إلى التقارير المالية.");
}

// جلب البيانات للإحصائيات
try {
    // إحصائيات التكاليف الشهرية
    $monthly_costs_stmt = $pdo->query("
        SELECT 
            DATE_FORMAT(rc.created_at, '%Y-%m') as month,
            COUNT(*) as work_orders_count,
            SUM(rc.total_cost) as total_cost,
            AVG(rc.total_cost) as avg_cost
        FROM repair_costs rc
        WHERE rc.created_at >= DATE_SUB(NOW(), INTERVAL 12 MONTH)
        GROUP BY DATE_FORMAT(rc.created_at, '%Y-%m')
        ORDER BY month DESC
    ");
    $monthly_costs = $monthly_costs_stmt->fetchAll(PDO::FETCH_ASSOC);

    // إحصائيات الفواتير الشهرية
    $monthly_invoices_stmt = $pdo->query("
        SELECT 
            DATE_FORMAT(i.created_at, '%Y-%m') as month,
            COUNT(*) as invoices_count,
            SUM(i.total_amount) as total_amount,
            SUM(i.approved_amount) as approved_amount,
            COUNT(CASE WHEN i.status = 'approved' THEN 1 END) as approved_count,
            COUNT(CASE WHEN i.status = 'pending' THEN 1 END) as pending_count
        FROM invoices i
        WHERE i.created_at >= DATE_SUB(NOW(), INTERVAL 12 MONTH)
        GROUP BY DATE_FORMAT(i.created_at, '%Y-%m')
        ORDER BY month DESC
    ");
    $monthly_invoices = $monthly_invoices_stmt->fetchAll(PDO::FETCH_ASSOC);

    // إحصائيات الموظفين
    $employee_stats_stmt = $pdo->query("
        SELECT 
            u.username,
            COUNT(DISTINCT o.operation_id) as operations_count,
            COUNT(DISTINCT CASE WHEN o.repair_result = 'امر شغل' THEN o.operation_id END) as work_orders,
            COUNT(DISTINCT CASE WHEN o.repair_result = 'إنشاء فاتورة' THEN o.operation_id END) as invoices_created,
            SUM(rc.total_cost) as total_costs,
            AVG(rc.total_cost) as avg_cost_per_work,
            COUNT(DISTINCT CASE WHEN i.status = 'approved' THEN i.invoice_id END) as approved_invoices
        FROM users u
        LEFT JOIN operations o ON u.user_id = o.user_id
        LEFT JOIN repair_costs rc ON o.operation_id = rc.operation_id
        LEFT JOIN invoices i ON u.user_id = i.created_by_user_id
        WHERE u.permissions IN ('engineer', 'manager', 'admin')
        GROUP BY u.user_id, u.username
        ORDER BY total_costs DESC
    ");
    $employee_stats = $employee_stats_stmt->fetchAll(PDO::FETCH_ASSOC);

    // إحصائيات الأجهزة
    $device_stats_stmt = $pdo->query("
        SELECT 
            bl.specs,
            COUNT(DISTINCT o.operation_id) as operations_count,
            SUM(rc.total_cost) as total_cost,
            AVG(rc.total_cost) as avg_cost
        FROM broken_laptops bl
        LEFT JOIN operations o ON bl.laptop_id = o.laptop_id
        LEFT JOIN repair_costs rc ON o.operation_id = rc.operation_id
        GROUP BY bl.specs
        HAVING operations_count > 0
        ORDER BY total_cost DESC
        LIMIT 10
    ");
    $device_stats = $device_stats_stmt->fetchAll(PDO::FETCH_ASSOC);

    // إحصائيات عامة
    $general_stats_stmt = $pdo->query("
        SELECT 
            (SELECT COUNT(*) FROM broken_laptops) as total_devices,
            (SELECT COUNT(*) FROM operations) as total_operations,
            (SELECT COUNT(*) FROM repair_costs) as total_work_orders,
            (SELECT COUNT(*) FROM invoices) as total_invoices,
            (SELECT SUM(total_cost) FROM repair_costs) as total_costs,
            (SELECT SUM(total_amount) FROM invoices) as total_invoice_amount,
            (SELECT SUM(approved_amount) FROM invoices WHERE status = 'approved') as approved_amount
    ");
    $general_stats = $general_stats_stmt->fetch(PDO::FETCH_ASSOC);

} catch (Exception $e) {
    error_log("Financial Reports Error: " . $e->getMessage());
    $monthly_costs = $monthly_invoices = $employee_stats = $device_stats = [];
    $general_stats = [
        'total_devices' => 0, 'total_operations' => 0, 'total_work_orders' => 0,
        'total_invoices' => 0, 'total_costs' => 0, 'total_invoice_amount' => 0, 'approved_amount' => 0
    ];
}
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>التقارير المالية</title>
    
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

<div class="container mx-auto p-4 sm:p-6 lg:p-8" x-data="financialReports()">
    
    <!-- رأس الصفحة -->
    <div class="flex justify-between items-center mb-8">
        <div>
            <h1 class="text-3xl font-bold text-gray-800">التقارير المالية</h1>
            <p class="text-gray-600 mt-2">تقارير شاملة عن الوضع المالي للنظام</p>
        </div>
        <div class="flex gap-4">
            <a href="index.php" class="px-4 py-2 bg-gray-600 text-white rounded-lg hover:bg-gray-700">
                الرئيسية
            </a>
            <button @click="exportReport()" class="px-4 py-2 bg-green-600 text-white rounded-lg hover:bg-green-700">
                تصدير التقرير
            </button>
        </div>
    </div>

    <!-- الإحصائيات العامة -->
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
        <div class="bg-white p-6 rounded-xl shadow-lg border-l-4 border-blue-500">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm font-medium text-gray-600">إجمالي الأجهزة</p>
                    <p class="text-2xl font-bold text-blue-600"><?= $general_stats['total_devices'] ?></p>
                </div>
                <div class="bg-blue-100 p-3 rounded-full">
                    <svg class="w-6 h-6 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 3v2m6-2v2M9 19v2m6-2v2M5 9H3m2 6H3m18-6h-2m2 6h-2M7 19h10a2 2 0 002-2V7a2 2 0 00-2-2H7a2 2 0 00-2 2v10a2 2 0 002 2zM9 9h6v6H9V9z"></path>
                    </svg>
                </div>
            </div>
        </div>

        <div class="bg-white p-6 rounded-xl shadow-lg border-l-4 border-green-500">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm font-medium text-gray-600">إجمالي العمليات</p>
                    <p class="text-2xl font-bold text-green-600"><?= $general_stats['total_operations'] ?></p>
                </div>
                <div class="bg-green-100 p-3 rounded-full">
                    <svg class="w-6 h-6 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v10a2 2 0 002 2h8a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"></path>
                    </svg>
                </div>
            </div>
        </div>

        <div class="bg-white p-6 rounded-xl shadow-lg border-l-4 border-orange-500">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm font-medium text-gray-600">إجمالي التكاليف</p>
                    <p class="text-2xl font-bold text-orange-600">$<?= number_format($general_stats['total_costs'], 2) ?></p>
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
                    <p class="text-sm font-medium text-gray-600">المبلغ المعتمد</p>
                    <p class="text-2xl font-bold text-purple-600">$<?= number_format($general_stats['approved_amount'], 2) ?></p>
                </div>
                <div class="bg-purple-100 p-3 rounded-full">
                    <svg class="w-6 h-6 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                    </svg>
                </div>
            </div>
        </div>
    </div>

    <!-- الرسوم البيانية -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-8 mb-8">
        <!-- رسم التكاليف الشهرية -->
        <div class="bg-white p-6 rounded-xl shadow-lg">
            <h2 class="text-xl font-semibold text-gray-800 mb-4">التكاليف الشهرية</h2>
            <canvas id="monthlyCostsChart" width="400" height="200"></canvas>
        </div>

        <!-- رسم الفواتير الشهرية -->
        <div class="bg-white p-6 rounded-xl shadow-lg">
            <h2 class="text-xl font-semibold text-gray-800 mb-4">الفواتير الشهرية</h2>
            <canvas id="monthlyInvoicesChart" width="400" height="200"></canvas>
        </div>
    </div>

    <!-- تقرير الموظفين -->
    <div class="bg-white rounded-xl shadow-lg overflow-hidden mb-8">
        <div class="px-6 py-4 border-b border-gray-200">
            <h2 class="text-xl font-semibold text-gray-800">تقرير أداء الموظفين</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">الموظف</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">العمليات</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">أوامر الشغل</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">الفواتير المنشأة</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">الفواتير المعتمدة</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">إجمالي التكاليف</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">متوسط التكلفة</th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200">
                    <?php foreach ($employee_stats as $employee): ?>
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
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                            <?= $employee['approved_invoices'] ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm font-semibold text-green-600">
                            $<?= number_format($employee['total_costs'] ?? 0, 2) ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                            $<?= number_format($employee['avg_cost_per_work'] ?? 0, 2) ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- تقرير الأجهزة -->
    <div class="bg-white rounded-xl shadow-lg overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-200">
            <h2 class="text-xl font-semibold text-gray-800">تقرير تكاليف الأجهزة</h2>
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
                    <?php foreach ($device_stats as $device): ?>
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
                            $percentage = $general_stats['total_costs'] > 0 ? (($device['total_cost'] ?? 0) / $general_stats['total_costs']) * 100 : 0;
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
    Alpine.data('financialReports', () => ({
        init() {
            this.initCharts();
        },

        initCharts() {
            // رسم التكاليف الشهرية
            const monthlyCostsCtx = document.getElementById('monthlyCostsChart').getContext('2d');
            new Chart(monthlyCostsCtx, {
                type: 'line',
                data: {
                    labels: <?= json_encode(array_column($monthly_costs, 'month')) ?>,
                    datasets: [{
                        label: 'التكاليف الشهرية',
                        data: <?= json_encode(array_column($monthly_costs, 'total_cost')) ?>,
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

            // رسم الفواتير الشهرية
            const monthlyInvoicesCtx = document.getElementById('monthlyInvoicesChart').getContext('2d');
            new Chart(monthlyInvoicesCtx, {
                type: 'bar',
                data: {
                    labels: <?= json_encode(array_column($monthly_invoices, 'month')) ?>,
                    datasets: [{
                        label: 'إجمالي الفواتير',
                        data: <?= json_encode(array_column($monthly_invoices, 'total_amount')) ?>,
                        backgroundColor: 'rgba(16, 185, 129, 0.8)',
                        borderColor: 'rgb(16, 185, 129)',
                        borderWidth: 1
                    }, {
                        label: 'المبلغ المعتمد',
                        data: <?= json_encode(array_column($monthly_invoices, 'approved_amount')) ?>,
                        backgroundColor: 'rgba(59, 130, 246, 0.8)',
                        borderColor: 'rgb(59, 130, 246)',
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

        exportReport() {
            Swal.fire('تصدير التقرير', 'وظيفة التصدير قيد التطوير', 'info');
        }
    }));
});
</script>

</body>
</html>
