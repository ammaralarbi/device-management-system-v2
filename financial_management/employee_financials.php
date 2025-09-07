<?php
// ========================================================================
// إدارة الموظفين المالية
// ========================================================================
session_start();
require '../db.php';

// التحقق من صلاحيات المستخدم
if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit;
}

if (!in_array($_SESSION['permissions'], ['admin', 'manager', 'accountant'])) {
    die("ليس لديك صلاحية للوصول إلى إدارة الموظفين المالية.");
}

// جلب بيانات الموظفين المالية
try {
    $employee_financials_stmt = $pdo->query("
        SELECT 
            u.user_id, u.username, u.permissions, u.created_at as join_date,
            COUNT(DISTINCT o.operation_id) as total_operations,
            COUNT(DISTINCT CASE WHEN o.repair_result = 'امر شغل' THEN o.operation_id END) as work_orders,
            COUNT(DISTINCT CASE WHEN o.repair_result = 'إنشاء فاتورة' THEN o.operation_id END) as invoices_created,
            COUNT(DISTINCT CASE WHEN o.repair_result = 'اعتماد فاتورة' THEN o.operation_id END) as invoices_approved,
            SUM(rc.total_cost) as total_costs,
            AVG(rc.total_cost) as avg_cost_per_work,
            COUNT(DISTINCT CASE WHEN i.status = 'approved' THEN i.invoice_id END) as approved_invoices,
            SUM(i.total_amount) as total_invoice_amount,
            SUM(i.approved_amount) as total_approved_amount,
            MAX(o.operation_date) as last_activity
        FROM users u
        LEFT JOIN operations o ON u.user_id = o.user_id
        LEFT JOIN repair_costs rc ON o.operation_id = rc.operation_id
        LEFT JOIN invoices i ON u.user_id = i.created_by_user_id
        WHERE u.permissions IN ('engineer', 'manager', 'admin')
        GROUP BY u.user_id, u.username, u.permissions, u.created_at
        ORDER BY total_costs DESC
    ");
    $employee_financials = $employee_financials_stmt->fetchAll(PDO::FETCH_ASSOC);

    // إحصائيات عامة
    $total_employees = count($employee_financials);
    $total_system_costs = array_sum(array_column($employee_financials, 'total_costs'));
    $total_system_invoices = array_sum(array_column($employee_financials, 'total_invoice_amount'));
    $avg_cost_per_employee = $total_employees > 0 ? $total_system_costs / $total_employees : 0;

} catch (Exception $e) {
    error_log("Employee Financials Error: " . $e->getMessage());
    $employee_financials = [];
    $total_employees = $total_system_costs = $total_system_invoices = $avg_cost_per_employee = 0;
}
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>إدارة الموظفين المالية</title>
    
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js" defer></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700&display=swap" rel="stylesheet">
    
    <style>
        body { font-family: 'Cairo', sans-serif; }
        [x-cloak] { display: none !important; }
        .permission-engineer { @apply bg-blue-100 text-blue-800; }
        .permission-manager { @apply bg-green-100 text-green-800; }
        .permission-admin { @apply bg-purple-100 text-purple-800; }
    </style>
</head>
<body class="bg-gray-100">

<div class="container mx-auto p-4 sm:p-6 lg:p-8" x-data="employeeFinancials()">
    
    <!-- رأس الصفحة -->
    <div class="flex justify-between items-center mb-8">
        <div>
            <h1 class="text-3xl font-bold text-gray-800">إدارة الموظفين المالية</h1>
            <p class="text-gray-600 mt-2">عرض وإدارة البيانات المالية للموظفين</p>
        </div>
        <div class="flex gap-4">
            <a href="index.php" class="px-4 py-2 bg-gray-600 text-white rounded-lg hover:bg-gray-700">
                الرئيسية
            </a>
            <button @click="exportEmployeeData()" class="px-4 py-2 bg-green-600 text-white rounded-lg hover:bg-green-700">
                تصدير البيانات
            </button>
        </div>
    </div>

    <!-- الإحصائيات العامة -->
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
        <div class="bg-white p-6 rounded-xl shadow-lg border-l-4 border-blue-500">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm font-medium text-gray-600">إجمالي الموظفين</p>
                    <p class="text-2xl font-bold text-blue-600"><?= $total_employees ?></p>
                </div>
                <div class="bg-blue-100 p-3 rounded-full">
                    <svg class="w-6 h-6 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197m13.5-9a2.5 2.5 0 11-5 0 2.5 2.5 0 015 0z"></path>
                    </svg>
                </div>
            </div>
        </div>

        <div class="bg-white p-6 rounded-xl shadow-lg border-l-4 border-green-500">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm font-medium text-gray-600">إجمالي التكاليف</p>
                    <p class="text-2xl font-bold text-green-600">$<?= number_format($total_system_costs, 2) ?></p>
                </div>
                <div class="bg-green-100 p-3 rounded-full">
                    <svg class="w-6 h-6 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1"></path>
                    </svg>
                </div>
            </div>
        </div>

        <div class="bg-white p-6 rounded-xl shadow-lg border-l-4 border-orange-500">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm font-medium text-gray-600">إجمالي الفواتير</p>
                    <p class="text-2xl font-bold text-orange-600">$<?= number_format($total_system_invoices, 2) ?></p>
                </div>
                <div class="bg-orange-100 p-3 rounded-full">
                    <svg class="w-6 h-6 text-orange-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                    </svg>
                </div>
            </div>
        </div>

        <div class="bg-white p-6 rounded-xl shadow-lg border-l-4 border-purple-500">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm font-medium text-gray-600">متوسط التكلفة</p>
                    <p class="text-2xl font-bold text-purple-600">$<?= number_format($avg_cost_per_employee, 2) ?></p>
                </div>
                <div class="bg-purple-100 p-3 rounded-full">
                    <svg class="w-6 h-6 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"></path>
                    </svg>
                </div>
            </div>
        </div>
    </div>

    <!-- البحث والفلترة -->
    <div class="bg-white p-6 rounded-xl shadow-lg mb-8">
        <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-2">البحث</label>
                <input type="text" x-model="searchTerm" placeholder="ابحث في الموظفين..." 
                       class="w-full p-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-2">الصلاحية</label>
                <select x-model="selectedPermission" class="w-full p-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                    <option value="">جميع الصلاحيات</option>
                    <option value="engineer">مهندس</option>
                    <option value="manager">مدير</option>
                    <option value="admin">مدير عام</option>
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-2">نطاق التكلفة</label>
                <select x-model="costRange" class="w-full p-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                    <option value="">جميع التكاليف</option>
                    <option value="0-1000">$0 - $1,000</option>
                    <option value="1000-5000">$1,000 - $5,000</option>
                    <option value="5000-10000">$5,000 - $10,000</option>
                    <option value="10000+">$10,000+</option>
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-2">ترتيب حسب</label>
                <select x-model="sortBy" class="w-full p-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                    <option value="total_costs">إجمالي التكاليف</option>
                    <option value="work_orders">أوامر الشغل</option>
                    <option value="invoices_created">الفواتير المنشأة</option>
                    <option value="username">اسم الموظف</option>
                </select>
            </div>
        </div>
    </div>

    <!-- جدول الموظفين -->
    <div class="bg-white rounded-xl shadow-lg overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-200">
            <h2 class="text-xl font-semibold text-gray-800">البيانات المالية للموظفين</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">الموظف</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">الصلاحية</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">تاريخ الانضمام</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">العمليات</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">أوامر الشغل</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">الفواتير</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">إجمالي التكاليف</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">متوسط التكلفة</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">النسبة المئوية</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">الإجراءات</th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200">
                    <?php foreach ($employee_financials as $employee): ?>
                    <tr class="hover:bg-gray-50">
                        <td class="px-6 py-4 whitespace-nowrap">
                            <div class="flex items-center">
                                <div class="flex-shrink-0 h-10 w-10">
                                    <div class="h-10 w-10 rounded-full bg-gray-300 flex items-center justify-center">
                                        <span class="text-sm font-medium text-gray-700">
                                            <?= strtoupper(substr($employee['username'], 0, 2)) ?>
                                        </span>
                                    </div>
                                </div>
                                <div class="mr-4">
                                    <div class="text-sm font-medium text-gray-900"><?= htmlspecialchars($employee['username']) ?></div>
                                    <div class="text-sm text-gray-500">ID: <?= $employee['user_id'] ?></div>
                                </div>
                            </div>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            <span class="px-2 py-1 text-xs font-semibold rounded-full permission-<?= $employee['permissions'] ?>">
                                <?php
                                $permission_text = [
                                    'engineer' => 'مهندس',
                                    'manager' => 'مدير',
                                    'admin' => 'مدير عام'
                                ];
                                echo $permission_text[$employee['permissions']] ?? $employee['permissions'];
                                ?>
                            </span>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                            <?= date('Y-m-d', strtotime($employee['join_date'])) ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                            <?= $employee['total_operations'] ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                            <?= $employee['work_orders'] ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                            <div class="text-sm">
                                <div>منشأة: <?= $employee['invoices_created'] ?></div>
                                <div>معتمدة: <?= $employee['approved_invoices'] ?></div>
                            </div>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm font-semibold text-green-600">
                            $<?= number_format($employee['total_costs'] ?? 0, 2) ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                            $<?= number_format($employee['avg_cost_per_work'] ?? 0, 2) ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                            <?php 
                            $percentage = $total_system_costs > 0 ? (($employee['total_costs'] ?? 0) / $total_system_costs) * 100 : 0;
                            echo number_format($percentage, 1) . '%';
                            ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                            <button @click="viewEmployeeDetails(<?= htmlspecialchars(json_encode($employee)) ?>)" 
                                    class="text-blue-600 hover:text-blue-800 mr-3">
                                عرض
                            </button>
                            <button @click="editEmployeeFinancials(<?= $employee['user_id'] ?>)" 
                                    class="text-indigo-600 hover:text-indigo-900">
                                تعديل
                            </button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- نافذة عرض تفاصيل الموظف -->
    <div x-show="showDetailsModal" x-cloak class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50">
        <div class="bg-white rounded-lg p-6 max-w-4xl w-full mx-4 max-h-[90vh] overflow-y-auto">
            <div class="flex justify-between items-center mb-4">
                <h3 class="text-lg font-semibold">تفاصيل الموظف المالية</h3>
                <button @click="showDetailsModal = false" class="text-gray-500 hover:text-gray-700">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                    </svg>
                </button>
            </div>
            
            <div x-show="selectedEmployee" class="space-y-6">
                <!-- معلومات الموظف -->
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700">اسم الموظف</label>
                        <p class="text-sm text-gray-900" x-text="selectedEmployee?.username"></p>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700">الصلاحية</label>
                        <p class="text-sm text-gray-900" x-text="selectedEmployee?.permissions"></p>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700">تاريخ الانضمام</label>
                        <p class="text-sm text-gray-900" x-text="selectedEmployee?.join_date"></p>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700">آخر نشاط</label>
                        <p class="text-sm text-gray-900" x-text="selectedEmployee?.last_activity || 'لا يوجد'"></p>
                    </div>
                </div>
                
                <!-- الإحصائيات المالية -->
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700">إجمالي العمليات</label>
                        <p class="text-sm font-semibold text-blue-600" x-text="selectedEmployee?.total_operations"></p>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700">أوامر الشغل</label>
                        <p class="text-sm font-semibold text-green-600" x-text="selectedEmployee?.work_orders"></p>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700">الفواتير المنشأة</label>
                        <p class="text-sm font-semibold text-purple-600" x-text="selectedEmployee?.invoices_created"></p>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700">الفواتير المعتمدة</label>
                        <p class="text-sm font-semibold text-emerald-600" x-text="selectedEmployee?.approved_invoices"></p>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700">إجمالي التكاليف</label>
                        <p class="text-sm font-semibold text-orange-600" x-text="'$' + (selectedEmployee?.total_costs || 0)"></p>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700">متوسط التكلفة</label>
                        <p class="text-sm font-semibold text-red-600" x-text="'$' + (selectedEmployee?.avg_cost_per_work || 0)"></p>
                    </div>
                </div>
            </div>
        </div>
    </div>

</div>

<script>
document.addEventListener('alpine:init', () => {
    Alpine.data('employeeFinancials', () => ({
        searchTerm: '',
        selectedPermission: '',
        costRange: '',
        sortBy: 'total_costs',
        showDetailsModal: false,
        selectedEmployee: null,

        viewEmployeeDetails(employee) {
            this.selectedEmployee = employee;
            this.showDetailsModal = true;
        },

        editEmployeeFinancials(userId) {
            Swal.fire('تعديل البيانات المالية', 'وظيفة التعديل قيد التطوير', 'info');
        },

        exportEmployeeData() {
            Swal.fire('تصدير البيانات', 'وظيفة التصدير قيد التطوير', 'info');
        }
    }));
});
</script>

</body>
</html>
