<?php
// ========================================================================
// الإدارة المالية الشاملة
// ========================================================================
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

session_start();
require '../db.php';

// التحقق من صلاحيات المستخدم
if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit;
}

// التحقق من صلاحيات الإدارة المالية
if (!in_array($_SESSION['permissions'], ['admin', 'manager', 'accountant'])) {
    die("ليس لديك صلاحية للوصول إلى الإدارة المالية.");
}

// جلب الإحصائيات المالية
try {
    // إجمالي التكاليف
    $total_costs_stmt = $pdo->query("SELECT SUM(total_cost) as total FROM repair_costs");
    $total_costs = $total_costs_stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;

    // إجمالي الفواتير
    $total_invoices_stmt = $pdo->query("SELECT SUM(total_amount) as total FROM invoices");
    $total_invoices = $total_invoices_stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;

    // عدد الفواتير المعتمدة
    $approved_invoices_stmt = $pdo->query("SELECT COUNT(*) as count FROM invoices WHERE status = 'approved'");
    $approved_invoices = $approved_invoices_stmt->fetch(PDO::FETCH_ASSOC)['count'] ?? 0;

    // عدد الفواتير المعلقة
    $pending_invoices_stmt = $pdo->query("SELECT COUNT(*) as count FROM invoices WHERE status = 'pending'");
    $pending_invoices = $pending_invoices_stmt->fetch(PDO::FETCH_ASSOC)['count'] ?? 0;

    // إحصائيات الموظفين
    $employee_stats_stmt = $pdo->query("
        SELECT u.user_id, u.username, 
               COUNT(DISTINCT o.operation_id) as operations_count,
               SUM(rc.total_cost) as total_costs,
               COUNT(DISTINCT i.invoice_id) as invoices_created
        FROM users u
        LEFT JOIN operations o ON u.user_id = o.user_id
        LEFT JOIN repair_costs rc ON o.operation_id = rc.operation_id
        LEFT JOIN invoices i ON u.user_id = i.created_by_user_id
        WHERE u.permissions IN ('engineer', 'manager', 'admin')
        GROUP BY u.user_id, u.username
        ORDER BY total_costs DESC
    ");
    $employee_stats = $employee_stats_stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (Exception $e) {
    error_log("Financial Management Error: " . $e->getMessage());
    $total_costs = $total_invoices = $approved_invoices = $pending_invoices = 0;
    $employee_stats = [];
}
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>الإدارة المالية الشاملة</title>
    
    <!-- تحميل المكتبات الخارجية -->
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

<div class="container mx-auto p-4 sm:p-6 lg:p-8" x-data="financialManagement()">
    
    <!-- رأس الصفحة -->
    <div class="flex justify-between items-center mb-8">
        <div>
            <h1 class="text-4xl font-bold text-gray-800">الإدارة المالية الشاملة</h1>
            <p class="text-gray-600 mt-2">نظام إدارة التكاليف والنسب والفواتير</p>
        </div>
        <div class="flex gap-4">
            <a href="../operations.php" class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">
                العمليات
            </a>
            <a href="../broken_laptops.php" class="px-4 py-2 bg-green-600 text-white rounded-lg hover:bg-green-700">
                الأجهزة
            </a>
        </div>
    </div>

    <!-- الإحصائيات الرئيسية -->
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
        <!-- إجمالي التكاليف -->
        <div class="bg-white p-6 rounded-xl shadow-lg border-l-4 border-blue-500">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm font-medium text-gray-600">إجمالي التكاليف</p>
                    <p class="text-2xl font-bold text-blue-600">$<?= number_format($total_costs, 2) ?></p>
                </div>
                <div class="bg-blue-100 p-3 rounded-full">
                    <svg class="w-6 h-6 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1"></path>
                    </svg>
                </div>
            </div>
        </div>

        <!-- إجمالي الفواتير -->
        <div class="bg-white p-6 rounded-xl shadow-lg border-l-4 border-green-500">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm font-medium text-gray-600">إجمالي الفواتير</p>
                    <p class="text-2xl font-bold text-green-600">$<?= number_format($total_invoices, 2) ?></p>
                </div>
                <div class="bg-green-100 p-3 rounded-full">
                    <svg class="w-6 h-6 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                    </svg>
                </div>
            </div>
        </div>

        <!-- الفواتير المعتمدة -->
        <div class="bg-white p-6 rounded-xl shadow-lg border-l-4 border-emerald-500">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm font-medium text-gray-600">الفواتير المعتمدة</p>
                    <p class="text-2xl font-bold text-emerald-600"><?= $approved_invoices ?></p>
                </div>
                <div class="bg-emerald-100 p-3 rounded-full">
                    <svg class="w-6 h-6 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                    </svg>
                </div>
            </div>
        </div>

        <!-- الفواتير المعلقة -->
        <div class="bg-white p-6 rounded-xl shadow-lg border-l-4 border-orange-500">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm font-medium text-gray-600">الفواتير المعلقة</p>
                    <p class="text-2xl font-bold text-orange-600"><?= $pending_invoices ?></p>
                </div>
                <div class="bg-orange-100 p-3 rounded-full">
                    <svg class="w-6 h-6 text-orange-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                    </svg>
                </div>
            </div>
        </div>
    </div>

    <!-- القوائم الرئيسية -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
        
        <!-- إدارة التكاليف -->
        <div class="bg-white p-6 rounded-xl shadow-lg">
            <h2 class="text-2xl font-bold text-gray-800 mb-6">إدارة التكاليف</h2>
            <div class="space-y-4">
                <a href="cost_management.php" class="block p-4 bg-blue-50 rounded-lg hover:bg-blue-100 transition-colors">
                    <div class="flex items-center justify-between">
                        <div>
                            <h3 class="font-semibold text-blue-800">تتبع التكاليف</h3>
                            <p class="text-sm text-blue-600">عرض وإدارة جميع التكاليف</p>
                        </div>
                        <svg class="w-5 h-5 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
                        </svg>
                    </div>
                </a>
                
                <a href="cost_analysis.php" class="block p-4 bg-green-50 rounded-lg hover:bg-green-100 transition-colors">
                    <div class="flex items-center justify-between">
                        <div>
                            <h3 class="font-semibold text-green-800">تحليل التكاليف</h3>
                            <p class="text-sm text-green-600">تحليل وإحصائيات التكاليف</p>
                        </div>
                        <svg class="w-5 h-5 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
                        </svg>
                    </div>
                </a>
            </div>
        </div>

        <!-- إدارة الفواتير -->
        <div class="bg-white p-6 rounded-xl shadow-lg">
            <h2 class="text-2xl font-bold text-gray-800 mb-6">إدارة الفواتير</h2>
            <div class="space-y-4">
                <a href="invoice_management.php" class="block p-4 bg-purple-50 rounded-lg hover:bg-purple-100 transition-colors">
                    <div class="flex items-center justify-between">
                        <div>
                            <h3 class="font-semibold text-purple-800">إدارة الفواتير</h3>
                            <p class="text-sm text-purple-600">عرض وإدارة جميع الفواتير</p>
                        </div>
                        <svg class="w-5 h-5 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
                        </svg>
                    </div>
                </a>
                
                <a href="invoice_approval.php" class="block p-4 bg-orange-50 rounded-lg hover:bg-orange-100 transition-colors">
                    <div class="flex items-center justify-between">
                        <div>
                            <h3 class="font-semibold text-orange-800">اعتماد الفواتير</h3>
                            <p class="text-sm text-orange-600">اعتماد ومراجعة الفواتير</p>
                        </div>
                        <svg class="w-5 h-5 text-orange-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
                        </svg>
                    </div>
                </a>
            </div>
        </div>

        <!-- إدارة الموظفين المالية -->
        <div class="bg-white p-6 rounded-xl shadow-lg">
            <h2 class="text-2xl font-bold text-gray-800 mb-6">الموظفين المالية</h2>
            <div class="space-y-4">
                <a href="employee_financials.php" class="block p-4 bg-indigo-50 rounded-lg hover:bg-indigo-100 transition-colors">
                    <div class="flex items-center justify-between">
                        <div>
                            <h3 class="font-semibold text-indigo-800">البيانات المالية</h3>
                            <p class="text-sm text-indigo-600">عرض بيانات الموظفين المالية</p>
                        </div>
                        <svg class="w-5 h-5 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
                        </svg>
                    </div>
                </a>
                
                <a href="commission_calculator.php" class="block p-4 bg-pink-50 rounded-lg hover:bg-pink-100 transition-colors">
                    <div class="flex items-center justify-between">
                        <div>
                            <h3 class="font-semibold text-pink-800">حاسبة العمولات</h3>
                            <p class="text-sm text-pink-600">حساب عمولات الموظفين</p>
                        </div>
                        <svg class="w-5 h-5 text-pink-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
                        </svg>
                    </div>
                </a>
            </div>
        </div>

        <!-- التقارير -->
        <div class="bg-white p-6 rounded-xl shadow-lg">
            <h2 class="text-2xl font-bold text-gray-800 mb-6">التقارير</h2>
            <div class="space-y-4">
                <a href="financial_reports.php" class="block p-4 bg-teal-50 rounded-lg hover:bg-teal-100 transition-colors">
                    <div class="flex items-center justify-between">
                        <div>
                            <h3 class="font-semibold text-teal-800">التقارير المالية</h3>
                            <p class="text-sm text-teal-600">تقارير شاملة عن الوضع المالي</p>
                        </div>
                        <svg class="w-5 h-5 text-teal-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
                        </svg>
                    </div>
                </a>
                
                <a href="monthly_reports.php" class="block p-4 bg-cyan-50 rounded-lg hover:bg-cyan-100 transition-colors">
                    <div class="flex items-center justify-between">
                        <div>
                            <h3 class="font-semibold text-cyan-800">التقارير الشهرية</h3>
                            <p class="text-sm text-cyan-600">تقارير شهرية مفصلة</p>
                        </div>
                        <svg class="w-5 h-5 text-cyan-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
                        </svg>
                    </div>
                </a>
            </div>
        </div>
    </div>

    <!-- إحصائيات الموظفين -->
    <div class="mt-8 bg-white p-6 rounded-xl shadow-lg">
        <h2 class="text-2xl font-bold text-gray-800 mb-6">إحصائيات الموظفين</h2>
        <div class="overflow-x-auto">
            <table class="w-full table-auto">
                <thead>
                    <tr class="bg-gray-50">
                        <th class="px-4 py-3 text-right text-sm font-medium text-gray-700">الموظف</th>
                        <th class="px-4 py-3 text-right text-sm font-medium text-gray-700">عدد العمليات</th>
                        <th class="px-4 py-3 text-right text-sm font-medium text-gray-700">إجمالي التكاليف</th>
                        <th class="px-4 py-3 text-right text-sm font-medium text-gray-700">الفواتير المنشأة</th>
                        <th class="px-4 py-3 text-right text-sm font-medium text-gray-700">النسبة المئوية</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    <?php foreach ($employee_stats as $employee): ?>
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-3 text-sm font-medium text-gray-900"><?= htmlspecialchars($employee['username']) ?></td>
                        <td class="px-4 py-3 text-sm text-gray-600"><?= $employee['operations_count'] ?></td>
                        <td class="px-4 py-3 text-sm text-gray-600">$<?= number_format($employee['total_costs'] ?? 0, 2) ?></td>
                        <td class="px-4 py-3 text-sm text-gray-600"><?= $employee['invoices_created'] ?></td>
                        <td class="px-4 py-3 text-sm text-gray-600">
                            <?php 
                            $percentage = $total_costs > 0 ? (($employee['total_costs'] ?? 0) / $total_costs) * 100 : 0;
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
    Alpine.data('financialManagement', () => ({
        // يمكن إضافة وظائف JavaScript هنا
    }));
});
</script>

</body>
</html>
