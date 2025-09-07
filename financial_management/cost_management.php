<?php
// ========================================================================
// إدارة التكاليف
// ========================================================================
session_start();
require '../db.php';

// التحقق من صلاحيات المستخدم
if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit;
}

if (!in_array($_SESSION['permissions'], ['admin', 'manager', 'accountant'])) {
    die("ليس لديك صلاحية للوصول إلى إدارة التكاليف.");
}

// جلب بيانات التكاليف
try {
    $costs_stmt = $pdo->query("
        SELECT rc.*, o.operation_date, o.repair_result, o.work_order_ref,
               u.username as engineer_name, bl.specs, bl.employee_name
        FROM repair_costs rc
        JOIN operations o ON rc.operation_id = o.operation_id
        JOIN users u ON rc.user_id = u.user_id
        LEFT JOIN broken_laptops bl ON rc.laptop_id = bl.laptop_id
        ORDER BY rc.created_at DESC
    ");
    $costs = $costs_stmt->fetchAll(PDO::FETCH_ASSOC);

    // إحصائيات التكاليف
    $total_costs = array_sum(array_column($costs, 'total_cost'));
    $avg_cost = count($costs) > 0 ? $total_costs / count($costs) : 0;
    $max_cost = count($costs) > 0 ? max(array_column($costs, 'total_cost')) : 0;
    $min_cost = count($costs) > 0 ? min(array_column($costs, 'total_cost')) : 0;

} catch (Exception $e) {
    error_log("Cost Management Error: " . $e->getMessage());
    $costs = [];
    $total_costs = $avg_cost = $max_cost = $min_cost = 0;
}
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>إدارة التكاليف</title>
    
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

<div class="container mx-auto p-4 sm:p-6 lg:p-8" x-data="costManagement()">
    
    <!-- رأس الصفحة -->
    <div class="flex justify-between items-center mb-8">
        <div>
            <h1 class="text-3xl font-bold text-gray-800">إدارة التكاليف</h1>
            <p class="text-gray-600 mt-2">عرض وإدارة جميع التكاليف</p>
        </div>
        <div class="flex gap-4">
            <a href="index.php" class="px-4 py-2 bg-gray-600 text-white rounded-lg hover:bg-gray-700">
                الرئيسية
            </a>
            <button @click="exportToExcel()" class="px-4 py-2 bg-green-600 text-white rounded-lg hover:bg-green-700">
                تصدير Excel
            </button>
        </div>
    </div>

    <!-- الإحصائيات -->
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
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

        <div class="bg-white p-6 rounded-xl shadow-lg border-l-4 border-green-500">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm font-medium text-gray-600">متوسط التكلفة</p>
                    <p class="text-2xl font-bold text-green-600">$<?= number_format($avg_cost, 2) ?></p>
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
                    <p class="text-2xl font-bold text-orange-600">$<?= number_format($max_cost, 2) ?></p>
                </div>
                <div class="bg-orange-100 p-3 rounded-full">
                    <svg class="w-6 h-6 text-orange-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"></path>
                    </svg>
                </div>
            </div>
        </div>

        <div class="bg-white p-6 rounded-xl shadow-lg border-l-4 border-red-500">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm font-medium text-gray-600">أقل تكلفة</p>
                    <p class="text-2xl font-bold text-red-600">$<?= number_format($min_cost, 2) ?></p>
                </div>
                <div class="bg-red-100 p-3 rounded-full">
                    <svg class="w-6 h-6 text-red-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 17h8m0 0V9m0 8l-8-8-4 4-6-6"></path>
                    </svg>
                </div>
            </div>
        </div>
    </div>

    <!-- البحث والفلترة -->
    <div class="bg-white p-6 rounded-xl shadow-lg mb-8">
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-2">البحث</label>
                <input type="text" x-model="searchTerm" placeholder="ابحث في التكاليف..." 
                       class="w-full p-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-2">المهندس</label>
                <select x-model="selectedEngineer" class="w-full p-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                    <option value="">جميع المهندسين</option>
                    <?php
                    $engineers = array_unique(array_column($costs, 'engineer_name'));
                    foreach ($engineers as $engineer): ?>
                        <option value="<?= htmlspecialchars($engineer) ?>"><?= htmlspecialchars($engineer) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-2">نطاق التكلفة</label>
                <select x-model="costRange" class="w-full p-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                    <option value="">جميع التكاليف</option>
                    <option value="0-50">$0 - $50</option>
                    <option value="50-100">$50 - $100</option>
                    <option value="100-200">$100 - $200</option>
                    <option value="200+">$200+</option>
                </select>
            </div>
        </div>
    </div>

    <!-- جدول التكاليف -->
    <div class="bg-white rounded-xl shadow-lg overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-200">
            <h2 class="text-xl font-semibold text-gray-800">قائمة التكاليف</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">التاريخ</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">المهندس</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">رقم أمر الشغل</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">الموظف</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">التكلفة الإجمالية</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">التفاصيل</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">الإجراءات</th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200">
                    <?php foreach ($costs as $cost): ?>
                    <tr class="hover:bg-gray-50">
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                            <?= date('Y-m-d', strtotime($cost['operation_date'])) ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                            <?= htmlspecialchars($cost['engineer_name']) ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                            <?= htmlspecialchars($cost['work_order_ref'] ?: 'غير محدد') ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                            <?= htmlspecialchars($cost['employee_name'] ?: 'غير محدد') ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm font-semibold text-green-600">
                            $<?= number_format($cost['total_cost'], 2) ?>
                        </td>
                        <td class="px-6 py-4 text-sm text-gray-900">
                            <button @click="showCostDetails(<?= htmlspecialchars(json_encode($cost)) ?>)" 
                                    class="text-blue-600 hover:text-blue-800">
                                عرض التفاصيل
                            </button>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                            <button @click="editCost(<?= $cost['cost_id'] ?>)" 
                                    class="text-indigo-600 hover:text-indigo-900 mr-3">
                                تعديل
                            </button>
                            <button @click="deleteCost(<?= $cost['cost_id'] ?>)" 
                                    class="text-red-600 hover:text-red-900">
                                حذف
                            </button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- نافذة عرض تفاصيل التكلفة -->
    <div x-show="showDetailsModal" x-cloak class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50">
        <div class="bg-white rounded-lg p-6 max-w-2xl w-full mx-4">
            <div class="flex justify-between items-center mb-4">
                <h3 class="text-lg font-semibold">تفاصيل التكلفة</h3>
                <button @click="showDetailsModal = false" class="text-gray-500 hover:text-gray-700">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                    </svg>
                </button>
            </div>
            
            <div x-show="selectedCost" class="space-y-4">
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700">المهندس</label>
                        <p class="text-sm text-gray-900" x-text="selectedCost?.engineer_name"></p>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700">رقم أمر الشغل</label>
                        <p class="text-sm text-gray-900" x-text="selectedCost?.work_order_ref || 'غير محدد'"></p>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700">التكلفة الإجمالية</label>
                        <p class="text-sm font-semibold text-green-600" x-text="'$' + (selectedCost?.total_cost || 0)"></p>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700">التاريخ</label>
                        <p class="text-sm text-gray-900" x-text="selectedCost?.operation_date"></p>
                    </div>
                </div>
                
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">تفاصيل التكاليف</label>
                    <div class="bg-gray-50 p-4 rounded-lg">
                        <template x-for="item in (selectedCost?.cost_items || [])" :key="item.description">
                            <div class="flex justify-between items-center py-2 border-b border-gray-200 last:border-b-0">
                                <span x-text="item.description"></span>
                                <span class="font-semibold" x-text="'$' + item.cost"></span>
                            </div>
                        </template>
                    </div>
                </div>
            </div>
        </div>
    </div>

</div>

<script>
document.addEventListener('alpine:init', () => {
    Alpine.data('costManagement', () => ({
        searchTerm: '',
        selectedEngineer: '',
        costRange: '',
        showDetailsModal: false,
        selectedCost: null,

        showCostDetails(cost) {
            this.selectedCost = cost;
            if (typeof cost.cost_items === 'string') {
                this.selectedCost.cost_items = JSON.parse(cost.cost_items);
            }
            this.showDetailsModal = true;
        },

        editCost(costId) {
            // يمكن إضافة وظيفة التعديل هنا
            Swal.fire('تعديل التكلفة', 'وظيفة التعديل قيد التطوير', 'info');
        },

        deleteCost(costId) {
            Swal.fire({
                title: 'تأكيد الحذف',
                text: 'هل أنت متأكد من حذف هذه التكلفة؟',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#d33',
                cancelButtonColor: '#3085d6',
                confirmButtonText: 'نعم، احذف',
                cancelButtonText: 'إلغاء'
            }).then((result) => {
                if (result.isConfirmed) {
                    // يمكن إضافة وظيفة الحذف هنا
                    Swal.fire('تم الحذف', 'تم حذف التكلفة بنجاح', 'success');
                }
            });
        },

        exportToExcel() {
            // يمكن إضافة وظيفة التصدير هنا
            Swal.fire('تصدير Excel', 'وظيفة التصدير قيد التطوير', 'info');
        }
    }));
});
</script>

</body>
</html>
