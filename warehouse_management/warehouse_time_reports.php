<?php
session_start();
require '../db.php';

// الحماية والصلاحيات
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$user_permissions = $_SESSION['permissions'];
if (!in_array($user_permissions, ['admin', 'manager'])) {
    header("Location: index.php?error=access_denied");
    exit;
}

$user_id = $_SESSION['user_id'];

// جلب الفروع للفلتر
$branches_query = $pdo->query("SELECT branch_id, branch_name FROM branches ORDER BY branch_name");
$branches = $branches_query->fetchAll(PDO::FETCH_ASSOC);

// جلب المخازن للفلتر
$warehouses_query = $pdo->query("
    SELECT w.warehouse_id, w.warehouse_name, b.branch_name
    FROM warehouses w
    JOIN branches b ON w.branch_id = b.branch_id
    WHERE w.status = 'active'
    ORDER BY b.branch_name, w.warehouse_name
");
$warehouses = $warehouses_query->fetchAll(PDO::FETCH_ASSOC);

?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تقارير الأوقات والمدد - نظام إدارة المخازن</title>
    
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js" defer></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="warehouse_mobile_styles.css">
    
    <style>
        body { font-family: 'Cairo', sans-serif; }
        [x-cloak] { display: none !important; }
        .chart-container { position: relative; height: 400px; }
        .loading { 
            display: flex; 
            justify-content: center; 
            align-items: center; 
            height: 200px; 
        }
        .spinner {
            border: 4px solid #f3f3f3;
            border-top: 4px solid #3498db;
            border-radius: 50%;
            width: 40px;
            height: 40px;
            animation: spin 1s linear infinite;
        }
        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
    </style>
</head>
<body class="bg-gray-50">

<div class="container mx-auto p-4 sm:p-6 lg:p-8" x-data="timeReportsPage()">
    
    <!-- Header -->
    <div class="flex justify-between items-center mb-6">
        <div>
            <h1 class="text-3xl font-bold text-gray-800">تقارير الأوقات والمدد</h1>
            <p class="text-gray-600">تقارير مفصلة عن أوقات بقاء الأجهزة في المخازن والتحويلات المعلقة</p>
        </div>
        <a href="warehouse_reports.php" class="text-blue-600 hover:underline">العودة للتقارير</a>
    </div>

    <!-- فلاتر التقرير -->
    <div class="bg-white rounded-xl shadow-lg p-6 mb-8">
        <h2 class="text-xl font-bold mb-4 border-b pb-2">فلاتر التقرير</h2>
        <div class="grid grid-cols-1 md:grid-cols-4 gap-6">
            <div>
                <label for="branch_filter" class="block text-sm font-medium text-gray-700 mb-2">الفرع</label>
                <select id="branch_filter" x-model="filters.branch_id" @change="loadReport()" 
                        class="w-full p-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                    <option value="">جميع الفروع</option>
                    <?php foreach ($branches as $branch): ?>
                        <option value="<?= $branch['branch_id'] ?>">
                            <?= htmlspecialchars($branch['branch_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="warehouse_filter" class="block text-sm font-medium text-gray-700 mb-2">المخزن</label>
                <select id="warehouse_filter" x-model="filters.warehouse_id" @change="loadReport()" 
                        class="w-full p-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                    <option value="">جميع المخازن</option>
                    <?php foreach ($warehouses as $warehouse): ?>
                        <option value="<?= $warehouse['warehouse_id'] ?>">
                            <?= htmlspecialchars($warehouse['branch_name']) ?> - <?= htmlspecialchars($warehouse['warehouse_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="status_filter" class="block text-sm font-medium text-gray-700 mb-2">حالة الجهاز</label>
                <select id="status_filter" x-model="filters.status" @change="loadReport()" 
                        class="w-full p-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                    <option value="">جميع الحالات</option>
                    <option value="entered">تم الإدخال</option>
                    <option value="in_repair">قيد الإصلاح</option>
                    <option value="pending_transfer">معلق التحويل</option>
                    <option value="locked">مغلق</option>
                </select>
            </div>
            <div class="flex items-end">
                <button @click="exportReport()" class="w-full px-4 py-3 bg-green-600 text-white rounded-lg hover:bg-green-700 transition-colors">
                    تصدير Excel
                </button>
            </div>
        </div>
    </div>

    <!-- إحصائيات سريعة -->
    <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-8">
        <div class="bg-white rounded-xl shadow-md p-6 text-center">
            <div class="text-3xl font-bold text-blue-600" x-text="stats.total_devices || 0"></div>
            <div class="text-sm text-gray-600">إجمالي الأجهزة</div>
        </div>
        <div class="bg-white rounded-xl shadow-md p-6 text-center">
            <div class="text-3xl font-bold text-orange-600" x-text="stats.pending_transfers || 0"></div>
            <div class="text-sm text-gray-600">تحويلات معلقة</div>
        </div>
        <div class="bg-white rounded-xl shadow-md p-6 text-center">
            <div class="text-3xl font-bold text-green-600" x-text="stats.avg_time_days || 0"></div>
            <div class="text-sm text-gray-600">متوسط المدة (يوم)</div>
        </div>
        <div class="bg-white rounded-xl shadow-md p-6 text-center">
            <div class="text-3xl font-bold text-red-600" x-text="stats.overdue_devices || 0"></div>
            <div class="text-sm text-gray-600">أجهزة متأخرة (>30 يوم)</div>
        </div>
    </div>

    <!-- الرسوم البيانية -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-8 mb-8">
        <!-- رسم بياني لتوزيع الأوقات -->
        <div class="bg-white rounded-xl shadow-lg p-6">
            <h3 class="text-xl font-bold mb-4">توزيع أوقات البقاء في المخازن</h3>
            <div class="chart-container">
                <canvas id="timeDistributionChart"></canvas>
            </div>
        </div>

        <!-- رسم بياني للمخازن الأكثر ازدحاماً -->
        <div class="bg-white rounded-xl shadow-lg p-6">
            <h3 class="text-xl font-bold mb-4">المخازن الأكثر ازدحاماً</h3>
            <div class="chart-container">
                <canvas id="warehouseBusyChart"></canvas>
            </div>
        </div>
    </div>

    <!-- جدول تفصيلي -->
    <div class="bg-white rounded-xl shadow-lg p-6">
        <div class="flex justify-between items-center mb-4">
            <h3 class="text-xl font-bold">تقرير تفصيلي للأجهزة</h3>
            <div class="flex items-center gap-2">
                <span class="text-sm text-gray-600" x-text="`${reportData.length} جهاز`"></span>
                <button @click="refreshReport()" class="px-3 py-1 bg-blue-600 text-white rounded-lg hover:bg-blue-700 text-sm">
                    تحديث
                </button>
            </div>
        </div>

        <!-- Loading -->
        <div x-show="isLoading" class="loading">
            <div class="spinner"></div>
        </div>

        <!-- الجدول -->
        <div x-show="!isLoading" class="overflow-x-auto">
            <table class="w-full text-right">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="p-3 text-sm font-semibold text-gray-600">رقم الجهاز</th>
                        <th class="p-3 text-sm font-semibold text-gray-600">المواصفات</th>
                        <th class="p-3 text-sm font-semibold text-gray-600">المخزن الحالي</th>
                        <th class="p-3 text-sm font-semibold text-gray-600">تاريخ الدخول</th>
                        <th class="p-3 text-sm font-semibold text-gray-600">المدة (أيام)</th>
                        <th class="p-3 text-sm font-semibold text-gray-600">الحالة</th>
                        <th class="p-3 text-sm font-semibold text-gray-600">التحويلات المعلقة</th>
                    </tr>
                </thead>
                <tbody>
                    <template x-for="device in reportData" :key="device.laptop_id">
                        <tr class="border-b hover:bg-gray-50" :class="device.is_overdue ? 'bg-red-50' : ''">
                            <td class="p-3 font-bold text-blue-600" x-text="'#' + device.laptop_id"></td>
                            <td class="p-3" x-text="device.specs || 'غير محدد'"></td>
                            <td class="p-3">
                                <div x-text="device.current_warehouse"></div>
                                <div class="text-xs text-gray-500" x-text="device.branch_name"></div>
                            </td>
                            <td class="p-3 text-sm" x-text="device.entry_date"></td>
                            <td class="p-3">
                                <span class="font-bold" :class="device.is_overdue ? 'text-red-600' : 'text-gray-800'" 
                                      x-text="device.days_in_warehouse"></span>
                            </td>
                            <td class="p-3">
                                <span class="px-2 py-1 text-xs font-semibold rounded-full"
                                      :class="getStatusClass(device.status)"
                                      x-text="getStatusText(device.status)"></span>
                            </td>
                            <td class="p-3">
                                <span x-show="device.pending_transfers > 0" 
                                      class="px-2 py-1 bg-orange-100 text-orange-700 text-xs rounded-full"
                                      x-text="device.pending_transfers + ' معلق'"></span>
                                <span x-show="device.pending_transfers == 0" class="text-gray-400 text-xs">لا يوجد</span>
                            </td>
                        </tr>
                    </template>
                </tbody>
            </table>

            <!-- رسالة عدم وجود بيانات -->
            <div x-show="reportData.length === 0 && !isLoading" class="text-center py-8 text-gray-500">
                <svg class="w-16 h-16 mx-auto mb-4 text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                </svg>
                <p>لا توجد بيانات للعرض</p>
            </div>
        </div>
    </div>

</div>

<script>
document.addEventListener('alpine:init', () => {
    Alpine.data('timeReportsPage', () => ({
        isLoading: false,
        filters: {
            branch_id: '',
            warehouse_id: '',
            status: ''
        },
        reportData: [],
        stats: {},
        timeDistributionChart: null,
        warehouseBusyChart: null,

        init() {
            this.loadReport();
        },

        async loadReport() {
            this.isLoading = true;
            try {
                const params = new URLSearchParams();
                if (this.filters.branch_id) params.append('branch_id', this.filters.branch_id);
                if (this.filters.warehouse_id) params.append('warehouse_id', this.filters.warehouse_id);
                if (this.filters.status) params.append('status', this.filters.status);

                const response = await fetch(`warehouse_api.php?action=get_time_report&${params}`);
                const data = await response.json();

                if (data.success) {
                    this.reportData = data.devices || [];
                    this.stats = data.stats || {};
                    this.updateCharts(data.charts || {});
                } else {
                    console.error('خطأ في تحميل التقرير:', data.error);
                }
            } catch (error) {
                console.error('خطأ في الشبكة:', error);
            } finally {
                this.isLoading = false;
            }
        },

        refreshReport() {
            this.loadReport();
        },

        updateCharts(chartsData) {
            // رسم بياني لتوزيع الأوقات
            if (this.timeDistributionChart) {
                this.timeDistributionChart.destroy();
            }
            
            const ctx1 = document.getElementById('timeDistributionChart').getContext('2d');
            this.timeDistributionChart = new Chart(ctx1, {
                type: 'doughnut',
                data: {
                    labels: ['أقل من أسبوع', 'أسبوع - شهر', 'شهر - 3 أشهر', 'أكثر من 3 أشهر'],
                    datasets: [{
                        data: [
                            chartsData.time_distribution?.week || 0,
                            chartsData.time_distribution?.month || 0,
                            chartsData.time_distribution?.quarter || 0,
                            chartsData.time_distribution?.over_quarter || 0
                        ],
                        backgroundColor: ['#10B981', '#F59E0B', '#F97316', '#EF4444'],
                        borderWidth: 2
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { position: 'bottom' }
                    }
                }
            });

            // رسم بياني للمخازن
            if (this.warehouseBusyChart) {
                this.warehouseBusyChart.destroy();
            }

            const ctx2 = document.getElementById('warehouseBusyChart').getContext('2d');
            this.warehouseBusyChart = new Chart(ctx2, {
                type: 'bar',
                data: {
                    labels: chartsData.warehouse_busy?.labels || [],
                    datasets: [{
                        label: 'عدد الأجهزة',
                        data: chartsData.warehouse_busy?.data || [],
                        backgroundColor: '#3B82F6',
                        borderColor: '#1D4ED8',
                        borderWidth: 1
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { display: false }
                    },
                    scales: {
                        y: { beginAtZero: true }
                    }
                }
            });
        },

        getStatusText(status) {
            const statusMap = {
                'entered': 'تم الإدخال',
                'in_repair': 'قيد الإصلاح',
                'pending_transfer': 'معلق التحويل',
                'locked': 'مغلق'
            };
            return statusMap[status] || status;
        },

        getStatusClass(status) {
            const classMap = {
                'entered': 'bg-gray-100 text-gray-700',
                'in_repair': 'bg-blue-100 text-blue-700',
                'pending_transfer': 'bg-orange-100 text-orange-700',
                'locked': 'bg-green-100 text-green-700'
            };
            return classMap[status] || 'bg-gray-100 text-gray-700';
        },

        async exportReport() {
            try {
                const params = new URLSearchParams();
                if (this.filters.branch_id) params.append('branch_id', this.filters.branch_id);
                if (this.filters.warehouse_id) params.append('warehouse_id', this.filters.warehouse_id);
                if (this.filters.status) params.append('status', this.filters.status);
                params.append('export', 'excel');

                const response = await fetch(`warehouse_api.php?action=get_time_report&${params}`);
                const blob = await response.blob();
                
                const url = window.URL.createObjectURL(blob);
                const a = document.createElement('a');
                a.href = url;
                a.download = `warehouse_time_report_${new Date().toISOString().split('T')[0]}.xlsx`;
                document.body.appendChild(a);
                a.click();
                window.URL.revokeObjectURL(url);
                document.body.removeChild(a);
            } catch (error) {
                console.error('خطأ في التصدير:', error);
                alert('حدث خطأ أثناء تصدير التقرير');
            }
        }
    }));
});
</script>

</body>
</html>
