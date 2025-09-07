<?php
session_start();
require '../db.php';

// الحماية والصلاحيات
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$user_permissions = $_SESSION['permissions'];
if (!in_array($user_permissions, ['admin'])) {
    header("Location: index.php?error=access_denied");
    exit;
}

// معالجة الفلاتر
$date_from = $_GET['date_from'] ?? date('Y-m-d', strtotime('-7 days'));
$date_to = $_GET['date_to'] ?? date('Y-m-d');
$action_type = $_GET['action_type'] ?? '';
$user_filter = $_GET['user_filter'] ?? '';

// بناء استعلام السجلات
$where_conditions = [];
$params = [];

if ($date_from) {
    $where_conditions[] = "DATE(wtl.action_date) >= ?";
    $params[] = $date_from;
}

if ($date_to) {
    $where_conditions[] = "DATE(wtl.action_date) <= ?";
    $params[] = $date_to;
}

if ($action_type) {
    $where_conditions[] = "wtl.action_type = ?";
    $params[] = $action_type;
}

if ($user_filter) {
    $where_conditions[] = "u.username LIKE ?";
    $params[] = "%$user_filter%";
}

$where_clause = !empty($where_conditions) ? 'WHERE ' . implode(' AND ', $where_conditions) : '';

// جلب سجلات التحويلات
$logs_query = $pdo->prepare("
    SELECT wtl.*, u.username, 
           wt.transfer_id,
           w1.warehouse_name as from_warehouse_name,
           w2.warehouse_name as to_warehouse_name,
           CONCAT(bl.item_number, ' - ', bl.serial_number) as device_info
    FROM warehouse_transfer_logs wtl
    JOIN users u ON wtl.user_id = u.user_id
    LEFT JOIN warehouse_transfers wt ON wtl.transfer_id = wt.transfer_id
    LEFT JOIN warehouses w1 ON wt.from_warehouse_id = w1.warehouse_id
    LEFT JOIN warehouses w2 ON wt.to_warehouse_id = w2.warehouse_id
    LEFT JOIN broken_laptops bl ON wt.laptop_id = bl.laptop_id
    $where_clause
    ORDER BY wtl.action_date DESC
    LIMIT 1000
");

$logs_query->execute($params);
$logs = $logs_query->fetchAll(PDO::FETCH_ASSOC);

// إحصائيات سريعة
$stats_query = $pdo->prepare("
    SELECT 
        action_type,
        COUNT(*) as count,
        DATE(action_date) as log_date
    FROM warehouse_transfer_logs wtl
    JOIN users u ON wtl.user_id = u.user_id
    $where_clause
    GROUP BY action_type, DATE(action_date)
    ORDER BY log_date DESC
");

$stats_query->execute($params);
$stats = $stats_query->fetchAll(PDO::FETCH_ASSOC);

// جلب المستخدمين للفلتر
$users_query = $pdo->query("
    SELECT DISTINCT u.username
    FROM users u
    JOIN warehouse_transfer_logs wtl ON u.user_id = wtl.user_id
    ORDER BY u.username
");
$users_for_filter = $users_query->fetchAll(PDO::FETCH_ASSOC);

// معلومات النظام
$system_info = [
    'php_version' => phpversion(),
    'server_software' => $_SERVER['SERVER_SOFTWARE'] ?? 'غير محدد',
    'db_version' => $pdo->query("SELECT VERSION()")->fetchColumn(),
    'total_transfers' => $pdo->query("SELECT COUNT(*) FROM warehouse_transfers")->fetchColumn(),
    'total_warehouses' => $pdo->query("SELECT COUNT(*) FROM warehouses")->fetchColumn(),
    'total_users' => $pdo->query("SELECT COUNT(*) FROM users")->fetchColumn(),
    'disk_space' => function_exists('disk_free_space') ? formatBytes(disk_free_space('.')) : 'غير متاح'
];
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>إعدادات النظام وسجلات العمليات</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700&display=swap" rel="stylesheet">
    <style>body { font-family: 'Cairo', sans-serif; }</style>
</head>
<body class="bg-gray-50">

<div class="container mx-auto p-4 sm:p-6 lg:p-8">
    
    <!-- Header -->
    <div class="flex justify-between items-center mb-8">
        <div>
            <h1 class="text-3xl font-bold text-gray-800">إعدادات النظام وسجلات العمليات</h1>
            <p class="text-gray-600">مراقبة النظام وسجلات جميع العمليات</p>
        </div>
        <div class="flex items-center gap-4">
            <button onclick="exportLogs()" class="px-6 py-3 bg-green-600 text-white font-semibold rounded-lg shadow-md hover:bg-green-700">
                تصدير السجلات
            </button>
            <button onclick="clearOldLogs()" class="px-6 py-3 bg-red-600 text-white font-semibold rounded-lg shadow-md hover:bg-red-700">
                تنظيف السجلات القديمة
            </button>
            <a href="warehouse_index.php" class="text-sm text-blue-600 hover:underline">العودة لإدارة المخازن</a>
        </div>
    </div>

    <!-- Tabs -->
    <div class="mb-8">
        <div class="border-b border-gray-200">
            <nav class="-mb-px flex space-x-8" aria-label="Tabs">
                <button onclick="showTab('logs')" class="tab-button border-b-2 border-blue-500 py-2 px-1 text-sm font-medium text-blue-600" id="logs-tab">
                    سجلات العمليات
                </button>
                <button onclick="showTab('system')" class="tab-button border-b-2 border-transparent py-2 px-1 text-sm font-medium text-gray-500 hover:text-gray-700 hover:border-gray-300" id="system-tab">
                    معلومات النظام
                </button>
                <button onclick="showTab('stats')" class="tab-button border-b-2 border-transparent py-2 px-1 text-sm font-medium text-gray-500 hover:text-gray-700 hover:border-gray-300" id="stats-tab">
                    إحصائيات العمليات
                </button>
            </nav>
        </div>
    </div>

    <!-- Logs Tab -->
    <div id="logs-content" class="tab-content">
        <!-- Filters -->
        <div class="bg-white rounded-xl shadow-md p-6 mb-6">
            <h3 class="text-lg font-semibold text-gray-800 mb-4">فلترة السجلات</h3>
            <form method="GET" class="grid grid-cols-1 md:grid-cols-5 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">من تاريخ</label>
                    <input type="date" name="date_from" value="<?= htmlspecialchars($date_from) ?>" class="w-full px-3 py-2 border border-gray-300 rounded-md">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">إلى تاريخ</label>
                    <input type="date" name="date_to" value="<?= htmlspecialchars($date_to) ?>" class="w-full px-3 py-2 border border-gray-300 rounded-md">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">نوع العملية</label>
                    <select name="action_type" class="w-full px-3 py-2 border border-gray-300 rounded-md">
                        <option value="">جميع العمليات</option>
                        <option value="created" <?= $action_type === 'created' ? 'selected' : '' ?>>إنشاء</option>
                        <option value="updated" <?= $action_type === 'updated' ? 'selected' : '' ?>>تحديث</option>
                        <option value="received" <?= $action_type === 'received' ? 'selected' : '' ?>>استلام</option>
                        <option value="cancelled" <?= $action_type === 'cancelled' ? 'selected' : '' ?>>إلغاء</option>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">المستخدم</label>
                    <input type="text" name="user_filter" value="<?= htmlspecialchars($user_filter) ?>" placeholder="اسم المستخدم" class="w-full px-3 py-2 border border-gray-300 rounded-md">
                </div>
                <div class="flex items-end">
                    <button type="submit" class="w-full px-4 py-2 bg-blue-600 text-white rounded-md hover:bg-blue-700">
                        فلترة
                    </button>
                </div>
            </form>
        </div>

        <!-- Logs Table -->
        <div class="bg-white rounded-xl shadow-md p-6">
            <h3 class="text-lg font-semibold text-gray-800 mb-4">سجل العمليات (<?= count($logs) ?> عملية)</h3>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">التاريخ والوقت</th>
                            <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">نوع العملية</th>
                            <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">المستخدم</th>
                            <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">الجهاز</th>
                            <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">التحويل</th>
                            <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">الملاحظات</th>
                            <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">التفاصيل</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <?php foreach ($logs as $log): ?>
                        <tr>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                                <?= date('Y-m-d H:i:s', strtotime($log['action_date'])) ?>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full <?= getActionTypeClass($log['action_type']) ?>">
                                    <?= getActionTypeText($log['action_type']) ?>
                                </span>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                <?= htmlspecialchars($log['username']) ?>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                <?= htmlspecialchars($log['device_info'] ?: 'غير محدد') ?>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                <?php if ($log['from_warehouse_name'] && $log['to_warehouse_name']): ?>
                                    <?= htmlspecialchars($log['from_warehouse_name']) ?> → <?= htmlspecialchars($log['to_warehouse_name']) ?>
                                <?php else: ?>
                                    #<?= $log['transfer_id'] ?>
                                <?php endif; ?>
                            </td>
                            <td class="px-6 py-4 text-sm text-gray-500 max-w-xs truncate">
                                <?= htmlspecialchars($log['notes'] ?: 'لا توجد ملاحظات') ?>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                <button onclick="viewLogDetails(<?= $log['log_id'] ?>)" class="text-blue-600 hover:text-blue-900">
                                    عرض التفاصيل
                                </button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- System Info Tab -->
    <div id="system-content" class="tab-content hidden">
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <!-- System Information -->
            <div class="bg-white rounded-xl shadow-md p-6">
                <h3 class="text-lg font-semibold text-gray-800 mb-4">معلومات النظام</h3>
                <div class="space-y-3">
                    <div class="flex justify-between">
                        <span class="text-gray-600">إصدار PHP:</span>
                        <span class="font-medium"><?= $system_info['php_version'] ?></span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-600">خادم الويب:</span>
                        <span class="font-medium"><?= $system_info['server_software'] ?></span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-600">إصدار قاعدة البيانات:</span>
                        <span class="font-medium"><?= $system_info['db_version'] ?></span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-600">المساحة المتاحة:</span>
                        <span class="font-medium"><?= $system_info['disk_space'] ?></span>
                    </div>
                </div>
            </div>

            <!-- Database Statistics -->
            <div class="bg-white rounded-xl shadow-md p-6">
                <h3 class="text-lg font-semibold text-gray-800 mb-4">إحصائيات قاعدة البيانات</h3>
                <div class="space-y-3">
                    <div class="flex justify-between">
                        <span class="text-gray-600">إجمالي التحويلات:</span>
                        <span class="font-medium"><?= number_format($system_info['total_transfers']) ?></span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-600">إجمالي المخازن:</span>
                        <span class="font-medium"><?= number_format($system_info['total_warehouses']) ?></span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-600">إجمالي المستخدمين:</span>
                        <span class="font-medium"><?= number_format($system_info['total_users']) ?></span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-600">سجلات العمليات:</span>
                        <span class="font-medium"><?= number_format(count($logs)) ?></span>
                    </div>
                </div>
            </div>

            <!-- System Actions -->
            <div class="bg-white rounded-xl shadow-md p-6">
                <h3 class="text-lg font-semibold text-gray-800 mb-4">إجراءات النظام</h3>
                <div class="space-y-3">
                    <button onclick="backupDatabase()" class="w-full px-4 py-2 bg-green-600 text-white rounded-lg hover:bg-green-700">
                        نسخ احتياطي لقاعدة البيانات
                    </button>
                    <button onclick="optimizeDatabase()" class="w-full px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">
                        تحسين قاعدة البيانات
                    </button>
                    <button onclick="clearCache()" class="w-full px-4 py-2 bg-yellow-600 text-white rounded-lg hover:bg-yellow-700">
                        مسح ذاكرة التخزين المؤقت
                    </button>
                    <button onclick="checkSystemHealth()" class="w-full px-4 py-2 bg-purple-600 text-white rounded-lg hover:bg-purple-700">
                        فحص صحة النظام
                    </button>
                </div>
            </div>

            <!-- Security Settings -->
            <div class="bg-white rounded-xl shadow-md p-6">
                <h3 class="text-lg font-semibold text-gray-800 mb-4">إعدادات الأمان</h3>
                <div class="space-y-3">
                    <div class="flex justify-between items-center">
                        <span class="text-gray-600">مدة انتهاء الجلسة:</span>
                        <select class="px-3 py-1 border border-gray-300 rounded">
                            <option>30 دقيقة</option>
                            <option>1 ساعة</option>
                            <option>4 ساعات</option>
                            <option>8 ساعات</option>
                        </select>
                    </div>
                    <div class="flex justify-between items-center">
                        <span class="text-gray-600">تسجيل العمليات:</span>
                        <label class="flex items-center">
                            <input type="checkbox" checked class="form-checkbox">
                            <span class="mr-2">مفعل</span>
                        </label>
                    </div>
                    <div class="flex justify-between items-center">
                        <span class="text-gray-600">التحقق المزدوج:</span>
                        <label class="flex items-center">
                            <input type="checkbox" class="form-checkbox">
                            <span class="mr-2">غير مفعل</span>
                        </label>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Statistics Tab -->
    <div id="stats-content" class="tab-content hidden">
        <div class="bg-white rounded-xl shadow-md p-6">
            <h3 class="text-lg font-semibold text-gray-800 mb-4">إحصائيات العمليات</h3>
            <canvas id="operationsChart" width="400" height="200"></canvas>
        </div>
    </div>
</div>

<script>
const logs = <?= json_encode($logs, JSON_UNESCAPED_UNICODE) ?>;
const stats = <?= json_encode($stats, JSON_UNESCAPED_UNICODE) ?>;

function showTab(tabName) {
    // Hide all tab contents
    const tabContents = document.querySelectorAll('.tab-content');
    tabContents.forEach(content => content.classList.add('hidden'));
    
    // Remove active state from all tab buttons
    const tabButtons = document.querySelectorAll('.tab-button');
    tabButtons.forEach(button => {
        button.classList.remove('border-blue-500', 'text-blue-600');
        button.classList.add('border-transparent', 'text-gray-500');
    });
    
    // Show selected tab content
    document.getElementById(tabName + '-content').classList.remove('hidden');
    
    // Activate selected tab button
    document.getElementById(tabName + '-tab').classList.remove('border-transparent', 'text-gray-500');
    document.getElementById(tabName + '-tab').classList.add('border-blue-500', 'text-blue-600');
    
    // Initialize chart if stats tab is selected
    if (tabName === 'stats') {
        setTimeout(initializeChart, 100);
    }
}

function initializeChart() {
    const ctx = document.getElementById('operationsChart').getContext('2d');
    
    // Group stats by action type
    const actionCounts = {};
    stats.forEach(stat => {
        if (!actionCounts[stat.action_type]) {
            actionCounts[stat.action_type] = 0;
        }
        actionCounts[stat.action_type] += parseInt(stat.count);
    });
    
    new Chart(ctx, {
        type: 'doughnut',
        data: {
            labels: Object.keys(actionCounts).map(type => getActionTypeText(type)),
            datasets: [{
                data: Object.values(actionCounts),
                backgroundColor: ['#3B82F6', '#10B981', '#F59E0B', '#EF4444'],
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
}

function viewLogDetails(logId) {
    const log = logs.find(l => l.log_id == logId);
    if (!log) return;
    
    let oldValues = '';
    let newValues = '';
    
    try {
        if (log.old_values) {
            const oldData = JSON.parse(log.old_values);
            oldValues = Object.keys(oldData).map(key => `${key}: ${oldData[key]}`).join('<br>');
        }
        if (log.new_values) {
            const newData = JSON.parse(log.new_values);
            newValues = Object.keys(newData).map(key => `${key}: ${newData[key]}`).join('<br>');
        }
    } catch (e) {
        oldValues = log.old_values || 'لا توجد بيانات';
        newValues = log.new_values || 'لا توجد بيانات';
    }
    
    Swal.fire({
        title: `تفاصيل العملية #${log.log_id}`,
        html: `
            <div class="text-right text-sm">
                <p><strong>نوع العملية:</strong> ${getActionTypeText(log.action_type)}</p>
                <p><strong>المستخدم:</strong> ${log.username}</p>
                <p><strong>التاريخ:</strong> ${new Date(log.action_date).toLocaleString('ar-SA')}</p>
                <p><strong>الملاحظات:</strong> ${log.notes || 'لا توجد ملاحظات'}</p>
                ${oldValues ? `<div class="mt-4"><strong>القيم القديمة:</strong><br>${oldValues}</div>` : ''}
                ${newValues ? `<div class="mt-4"><strong>القيم الجديدة:</strong><br>${newValues}</div>` : ''}
            </div>
        `,
        confirmButtonText: 'إغلاق'
    });
}

function exportLogs() {
    Swal.fire('قريباً', 'سيتم إضافة ميزة تصدير السجلات قريباً', 'info');
}

function clearOldLogs() {
    Swal.fire({
        title: 'تنظيف السجلات القديمة',
        text: 'هل تريد حذف السجلات الأقدم من 30 يوم؟',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'نعم، نظف!',
        cancelButtonText: 'إلغاء'
    }).then((result) => {
        if (result.isConfirmed) {
            Swal.fire('قريباً', 'سيتم إضافة هذه الميزة قريباً', 'info');
        }
    });
}

function backupDatabase() {
    Swal.fire('قريباً', 'سيتم إضافة ميزة النسخ الاحتياطي قريباً', 'info');
}

function optimizeDatabase() {
    Swal.fire('قريباً', 'سيتم إضافة ميزة تحسين قاعدة البيانات قريباً', 'info');
}

function clearCache() {
    Swal.fire('قريباً', 'سيتم إضافة ميزة مسح ذاكرة التخزين المؤقت قريباً', 'info');
}

function checkSystemHealth() {
    Swal.fire('قريباً', 'سيتم إضافة ميزة فحص صحة النظام قريباً', 'info');
}

function getActionTypeText(type) {
    const types = {
        'created': 'إنشاء',
        'updated': 'تحديث',
        'received': 'استلام',
        'cancelled': 'إلغاء'
    };
    return types[type] || type;
}
</script>

</body>
</html>

<?php
function getActionTypeText($type) {
    $types = [
        'created' => 'إنشاء',
        'updated' => 'تحديث',
        'received' => 'استلام',
        'cancelled' => 'إلغاء'
    ];
    return $types[$type] ?? $type;
}

function getActionTypeClass($type) {
    $classes = [
        'created' => 'bg-blue-100 text-blue-800',
        'updated' => 'bg-yellow-100 text-yellow-800',
        'received' => 'bg-green-100 text-green-800',
        'cancelled' => 'bg-red-100 text-red-800'
    ];
    return $classes[$type] ?? 'bg-gray-100 text-gray-800';
}

function formatBytes($bytes, $precision = 2) {
    $units = ['B', 'KB', 'MB', 'GB', 'TB'];
    
    for ($i = 0; $bytes > 1024 && $i < count($units) - 1; $i++) {
        $bytes /= 1024;
    }
    
    return round($bytes, $precision) . ' ' . $units[$i];
}
?>
