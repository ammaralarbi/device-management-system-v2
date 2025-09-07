<?php
// ========================================================================
// حاسبة العمولات
// ========================================================================
session_start();
require '../db.php';

// التحقق من صلاحيات المستخدم
if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit;
}

if (!in_array($_SESSION['permissions'], ['admin', 'manager', 'accountant'])) {
    die("ليس لديك صلاحية للوصول إلى حاسبة العمولات.");
}

// جلب بيانات الموظفين والأداء
try {
    // إحصائيات الموظفين
    $employee_performance_stmt = $pdo->query("
        SELECT u.user_id, u.username, u.permissions,
               COUNT(DISTINCT o.operation_id) as total_operations,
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
        GROUP BY u.user_id, u.username, u.permissions
        ORDER BY total_costs DESC
    ");
    $employee_performance = $employee_performance_stmt->fetchAll(PDO::FETCH_ASSOC);

    // إجمالي التكاليف للمقارنة
    $total_system_costs_stmt = $pdo->query("SELECT SUM(total_cost) as total FROM repair_costs");
    $total_system_costs = $total_system_costs_stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;

} catch (Exception $e) {
    error_log("Commission Calculator Error: " . $e->getMessage());
    $employee_performance = [];
    $total_system_costs = 0;
}

// إعدادات العمولات (يمكن جعلها قابلة للتعديل)
$commission_settings = [
    'base_percentage' => 5, // 5% من التكلفة الإجمالية
    'bonus_threshold' => 1000, // مكافأة إضافية عند تجاوز $1000
    'bonus_percentage' => 2, // 2% إضافية
    'quality_bonus' => 10, // $10 لكل فاتورة معتمدة
    'efficiency_bonus' => 5, // $5 لكل أمر شغل
];
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>حاسبة العمولات</title>
    
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js" defer></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700&display=swap" rel="stylesheet">
    
    <style>
        body { font-family: 'Cairo', sans-serif; }
        [x-cloak] { display: none !important; }
    </style>
</head>
<body class="bg-gray-100">

<div class="container mx-auto p-4 sm:p-6 lg:p-8" x-data="commissionCalculator()">
    
    <!-- رأس الصفحة -->
    <div class="flex justify-between items-center mb-8">
        <div>
            <h1 class="text-3xl font-bold text-gray-800">حاسبة العمولات</h1>
            <p class="text-gray-600 mt-2">حساب عمولات الموظفين بناءً على الأداء</p>
        </div>
        <div class="flex gap-4">
            <a href="index.php" class="px-4 py-2 bg-gray-600 text-white rounded-lg hover:bg-gray-700">
                الرئيسية
            </a>
            <button @click="exportCommissions()" class="px-4 py-2 bg-green-600 text-white rounded-lg hover:bg-green-700">
                تصدير العمولات
            </button>
        </div>
    </div>

    <!-- إعدادات العمولات -->
    <div class="bg-white p-6 rounded-xl shadow-lg mb-8">
        <h2 class="text-xl font-semibold text-gray-800 mb-4">إعدادات العمولات</h2>
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-2">النسبة الأساسية (%)</label>
                <input type="number" x-model="settings.base_percentage" step="0.1" min="0" max="100"
                       class="w-full p-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-2">حد المكافأة ($)</label>
                <input type="number" x-model="settings.bonus_threshold" step="10" min="0"
                       class="w-full p-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-2">نسبة المكافأة (%)</label>
                <input type="number" x-model="settings.bonus_percentage" step="0.1" min="0" max="100"
                       class="w-full p-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-2">مكافأة الجودة ($)</label>
                <input type="number" x-model="settings.quality_bonus" step="1" min="0"
                       class="w-full p-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
            </div>
        </div>
        <div class="mt-4">
            <button @click="calculateAllCommissions()" class="px-6 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">
                إعادة حساب العمولات
            </button>
        </div>
    </div>

    <!-- ملخص العمولات -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-8">
        <div class="bg-white p-6 rounded-xl shadow-lg border-l-4 border-blue-500">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm font-medium text-gray-600">إجمالي العمولات</p>
                    <p class="text-2xl font-bold text-blue-600" x-text="'$' + totalCommissions.toFixed(2)"></p>
                </div>
                <div class="bg-blue-100 p-3 rounded-full">
                    <svg class="w-6 h-6 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1"></path>
                    </svg>
                </div>
            </div>
        </div>

        <div class="bg-white p-6 rounded-xl shadow-lg border-l-4 border-green-500">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm font-medium text-gray-600">متوسط العمولة</p>
                    <p class="text-2xl font-bold text-green-600" x-text="'$' + averageCommission.toFixed(2)"></p>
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
                    <p class="text-sm font-medium text-gray-600">أعلى عمولة</p>
                    <p class="text-2xl font-bold text-orange-600" x-text="'$' + highestCommission.toFixed(2)"></p>
                </div>
                <div class="bg-orange-100 p-3 rounded-full">
                    <svg class="w-6 h-6 text-orange-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"></path>
                    </svg>
                </div>
            </div>
        </div>
    </div>

    <!-- جدول العمولات -->
    <div class="bg-white rounded-xl shadow-lg overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-200">
            <h2 class="text-xl font-semibold text-gray-800">تفاصيل العمولات</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">الموظف</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">أوامر الشغل</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">إجمالي التكاليف</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">الفواتير المعتمدة</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">العمولة الأساسية</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">المكافآت</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">إجمالي العمولة</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">النسبة المئوية</th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200">
                    <?php foreach ($employee_performance as $employee): ?>
                    <tr class="hover:bg-gray-50" x-data="employeeCommission(<?= htmlspecialchars(json_encode($employee)) ?>)">
                        <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900">
                            <?= htmlspecialchars($employee['username']) ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                            <?= $employee['work_orders'] ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                            $<?= number_format($employee['total_costs'] ?? 0, 2) ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                            <?= $employee['approved_invoices'] ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm font-semibold text-blue-600" x-text="'$' + baseCommission.toFixed(2)">
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm font-semibold text-green-600" x-text="'$' + totalBonuses.toFixed(2)">
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm font-bold text-purple-600" x-text="'$' + totalCommission.toFixed(2)">
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900" x-text="percentageOfTotal.toFixed(1) + '%'">
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- تفاصيل حساب العمولة -->
    <div class="mt-8 bg-white p-6 rounded-xl shadow-lg">
        <h2 class="text-xl font-semibold text-gray-800 mb-4">كيفية حساب العمولات</h2>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <div>
                <h3 class="text-lg font-medium text-gray-700 mb-3">العمولة الأساسية</h3>
                <ul class="space-y-2 text-sm text-gray-600">
                    <li>• النسبة الأساسية: <span class="font-semibold" x-text="settings.base_percentage + '%'"></span> من إجمالي التكاليف</li>
                    <li>• تطبق على جميع أوامر الشغل المنجزة</li>
                    <li>• تحسب بناءً على التكلفة الإجمالية لكل أمر شغل</li>
                </ul>
            </div>
            <div>
                <h3 class="text-lg font-medium text-gray-700 mb-3">المكافآت الإضافية</h3>
                <ul class="space-y-2 text-sm text-gray-600">
                    <li>• مكافأة الأداء: <span class="font-semibold" x-text="settings.bonus_percentage + '%'"></span> إضافية عند تجاوز <span class="font-semibold" x-text="'$' + settings.bonus_threshold"></span></li>
                    <li>• مكافأة الجودة: <span class="font-semibold" x-text="'$' + settings.quality_bonus"></span> لكل فاتورة معتمدة</li>
                    <li>• مكافأة الكفاءة: <span class="font-semibold">$5</span> لكل أمر شغل مكتمل</li>
                </ul>
            </div>
        </div>
    </div>

</div>

<script>
document.addEventListener('alpine:init', () => {
    Alpine.data('commissionCalculator', () => ({
        settings: {
            base_percentage: <?= $commission_settings['base_percentage'] ?>,
            bonus_threshold: <?= $commission_settings['bonus_threshold'] ?>,
            bonus_percentage: <?= $commission_settings['bonus_percentage'] ?>,
            quality_bonus: <?= $commission_settings['quality_bonus'] ?>,
            efficiency_bonus: 5
        },
        totalCommissions: 0,
        averageCommission: 0,
        highestCommission: 0,

        init() {
            this.calculateAllCommissions();
        },

        calculateAllCommissions() {
            // إعادة حساب جميع العمولات عند تغيير الإعدادات
            this.$nextTick(() => {
                this.updateSummary();
            });
        },

        updateSummary() {
            // حساب الإحصائيات الإجمالية
            const rows = document.querySelectorAll('tbody tr');
            let total = 0;
            let max = 0;
            
            rows.forEach(row => {
                const commissionElement = row.querySelector('[x-text*="totalCommission"]');
                if (commissionElement) {
                    const commissionText = commissionElement.textContent;
                    const commission = parseFloat(commissionText.replace('$', ''));
                    total += commission;
                    max = Math.max(max, commission);
                }
            });
            
            this.totalCommissions = total;
            this.averageCommission = rows.length > 0 ? total / rows.length : 0;
            this.highestCommission = max;
        },

        exportCommissions() {
            Swal.fire('تصدير العمولات', 'وظيفة التصدير قيد التطوير', 'info');
        }
    }));

    // دالة حساب عمولة الموظف الواحد
    Alpine.data('employeeCommission', (employee) => ({
        employee: employee,
        baseCommission: 0,
        performanceBonus: 0,
        qualityBonus: 0,
        efficiencyBonus: 0,
        totalBonuses: 0,
        totalCommission: 0,
        percentageOfTotal: 0,

        init() {
            this.calculateCommission();
        },

        calculateCommission() {
            const totalCosts = parseFloat(this.employee.total_costs) || 0;
            const workOrders = parseInt(this.employee.work_orders) || 0;
            const approvedInvoices = parseInt(this.employee.approved_invoices) || 0;
            
            // العمولة الأساسية
            this.baseCommission = totalCosts * (Alpine.store('commissionCalculator')?.settings?.base_percentage || 5) / 100;
            
            // مكافأة الأداء (عند تجاوز الحد)
            const bonusThreshold = Alpine.store('commissionCalculator')?.settings?.bonus_threshold || 1000;
            if (totalCosts > bonusThreshold) {
                this.performanceBonus = totalCosts * (Alpine.store('commissionCalculator')?.settings?.bonus_percentage || 2) / 100;
            }
            
            // مكافأة الجودة
            this.qualityBonus = approvedInvoices * (Alpine.store('commissionCalculator')?.settings?.quality_bonus || 10);
            
            // مكافأة الكفاءة
            this.efficiencyBonus = workOrders * 5;
            
            // إجمالي المكافآت
            this.totalBonuses = this.performanceBonus + this.qualityBonus + this.efficiencyBonus;
            
            // إجمالي العمولة
            this.totalCommission = this.baseCommission + this.totalBonuses;
            
            // النسبة المئوية من إجمالي النظام
            const systemTotal = <?= $total_system_costs ?>;
            this.percentageOfTotal = systemTotal > 0 ? (totalCosts / systemTotal) * 100 : 0;
        }
    }));
});
</script>

</body>
</html>
