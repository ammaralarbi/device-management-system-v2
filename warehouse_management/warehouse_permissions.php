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

// جلب المستخدمين والصلاحيات
$users_query = $pdo->query("
    SELECT u.user_id, u.username, u.permissions, u.branch_name,
           COUNT(wp.permission_id) as warehouse_permissions_count
    FROM users u
    LEFT JOIN warehouse_permissions wp ON u.user_id = wp.user_id AND wp.status = 'active'
    WHERE u.permissions IN ('admin', 'manager', 'storekeeper', 'technician', 'sales', 'prep_engineer')
    GROUP BY u.user_id
    ORDER BY u.branch_name, u.username
");
$users = $users_query->fetchAll(PDO::FETCH_ASSOC);

// جلب المخازن
$warehouses_query = $pdo->query("
    SELECT w.*, b.branch_name
    FROM warehouses w
    LEFT JOIN branches b ON w.branch_id = b.branch_id
    WHERE w.status = 'active'
    ORDER BY b.branch_name, w.warehouse_name
");
$warehouses = $warehouses_query->fetchAll(PDO::FETCH_ASSOC);

// جلب جميع الصلاحيات الحالية
$permissions_query = $pdo->query("
    SELECT wp.*, u.username, w.warehouse_name, b.branch_name
    FROM warehouse_permissions wp
    JOIN users u ON wp.user_id = u.user_id
    JOIN warehouses w ON wp.warehouse_id = w.warehouse_id
    JOIN branches b ON w.branch_id = b.branch_id
    WHERE wp.status = 'active'
    ORDER BY u.username, b.branch_name, w.warehouse_name
");
$current_permissions = $permissions_query->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>إدارة صلاحيات المخازن</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700&display=swap" rel="stylesheet">
    <style>body { font-family: 'Cairo', sans-serif; }</style>
</head>
<body class="bg-gray-50">

<div class="container mx-auto p-4 sm:p-6 lg:p-8">
    
    <!-- Header -->
    <div class="flex justify-between items-center mb-8">
        <div>
            <h1 class="text-3xl font-bold text-gray-800">إدارة صلاحيات المخازن</h1>
            <p class="text-gray-600">إدارة صلاحيات المستخدمين للوصول إلى المخازن</p>
        </div>
        <div class="flex items-center gap-4">
            <button onclick="openAddPermissionModal()" class="px-6 py-3 bg-blue-600 text-white font-semibold rounded-lg shadow-md hover:bg-blue-700">
                إضافة صلاحية جديدة
            </button>
            <a href="warehouse_index.php" class="text-sm text-blue-600 hover:underline">العودة لإدارة المخازن</a>
        </div>
    </div>

    <!-- Statistics -->
    <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-8">
        <div class="bg-white rounded-xl shadow-md p-6 border-l-4 border-blue-500">
            <h3 class="text-lg font-semibold text-gray-800">إجمالي المستخدمين</h3>
            <p class="text-3xl font-bold text-blue-600"><?= count($users) ?></p>
        </div>
        <div class="bg-white rounded-xl shadow-md p-6 border-l-4 border-green-500">
            <h3 class="text-lg font-semibold text-gray-800">المخازن المتاحة</h3>
            <p class="text-3xl font-bold text-green-600"><?= count($warehouses) ?></p>
        </div>
        <div class="bg-white rounded-xl shadow-md p-6 border-l-4 border-yellow-500">
            <h3 class="text-lg font-semibold text-gray-800">الصلاحيات النشطة</h3>
            <p class="text-3xl font-bold text-yellow-600"><?= count($current_permissions) ?></p>
        </div>
        <div class="bg-white rounded-xl shadow-md p-6 border-l-4 border-purple-500">
            <h3 class="text-lg font-semibold text-gray-800">المستخدمين بصلاحيات</h3>
            <p class="text-3xl font-bold text-purple-600"><?= count(array_filter($users, fn($u) => $u['warehouse_permissions_count'] > 0)) ?></p>
        </div>
    </div>

    <!-- Tabs -->
    <div class="mb-8">
        <div class="border-b border-gray-200">
            <nav class="-mb-px flex space-x-8" aria-label="Tabs">
                <button onclick="showTab('users')" class="tab-button border-b-2 border-blue-500 py-2 px-1 text-sm font-medium text-blue-600" id="users-tab">
                    المستخدمين والصلاحيات
                </button>
                <button onclick="showTab('permissions')" class="tab-button border-b-2 border-transparent py-2 px-1 text-sm font-medium text-gray-500 hover:text-gray-700 hover:border-gray-300" id="permissions-tab">
                    جميع الصلاحيات
                </button>
            </nav>
        </div>
    </div>

    <!-- Users Tab -->
    <div id="users-content" class="tab-content">
        <div class="grid grid-cols-1 lg:grid-cols-2 xl:grid-cols-3 gap-6">
            <?php foreach ($users as $user): ?>
            <div class="bg-white rounded-xl shadow-md p-6">
                <div class="flex justify-between items-start mb-4">
                    <div>
                        <h3 class="text-lg font-semibold text-gray-800"><?= htmlspecialchars($user['username']) ?></h3>
                        <p class="text-sm text-gray-500"><?= getUserPermissionText($user['permissions']) ?></p>
                    </div>
                    <span class="px-3 py-1 text-xs font-semibold rounded-full bg-blue-100 text-blue-700">
                        <?= $user['warehouse_permissions_count'] ?> صلاحية
                    </span>
                </div>

                <div class="space-y-3">
                    <button onclick="viewUserPermissions(<?= $user['user_id'] ?>)" class="w-full px-4 py-2 text-sm bg-blue-100 text-blue-700 rounded-lg hover:bg-blue-200">
                        عرض الصلاحيات (<?= $user['warehouse_permissions_count'] ?>)
                    </button>
                    <button onclick="addUserPermission(<?= $user['user_id'] ?>)" class="w-full px-4 py-2 text-sm bg-green-100 text-green-700 rounded-lg hover:bg-green-200">
                        إضافة صلاحية جديدة
                    </button>
                    <?php if ($user['warehouse_permissions_count'] > 0): ?>
                    <button onclick="manageUserPermissions(<?= $user['user_id'] ?>)" class="w-full px-4 py-2 text-sm bg-yellow-100 text-yellow-700 rounded-lg hover:bg-yellow-200">
                        إدارة الصلاحيات
                    </button>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Permissions Tab -->
    <div id="permissions-content" class="tab-content hidden">
        <div class="bg-white rounded-xl shadow-md p-6">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">المستخدم</th>
                            <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">المخزن</th>
                            <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">الفرع</th>
                            <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">نوع الصلاحية</th>
                            <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">تاريخ الإنشاء</th>
                            <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">الإجراءات</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <?php foreach ($current_permissions as $permission): ?>
                        <tr>
                            <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900">
                                <?= htmlspecialchars($permission['username']) ?>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                <?= htmlspecialchars($permission['warehouse_name']) ?>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                <?= htmlspecialchars($permission['branch_name']) ?>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full <?= getPermissionTypeClass($permission['permission_type']) ?>">
                                    <?= getPermissionTypeText($permission['permission_type']) ?>
                                </span>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                <?= date('Y-m-d', strtotime($permission['created_at'])) ?>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                <button onclick="editPermission(<?= $permission['permission_id'] ?>)" class="text-blue-600 hover:text-blue-900 ml-3">تعديل</button>
                                <button onclick="deletePermission(<?= $permission['permission_id'] ?>)" class="text-red-600 hover:text-red-900">حذف</button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
const users = <?= json_encode($users, JSON_UNESCAPED_UNICODE) ?>;
const warehouses = <?= json_encode($warehouses, JSON_UNESCAPED_UNICODE) ?>;
const currentPermissions = <?= json_encode($current_permissions, JSON_UNESCAPED_UNICODE) ?>;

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
}

function openAddPermissionModal() {
    Swal.fire({
        title: 'إضافة صلاحية جديدة',
        html: `
            <div class="text-right">
                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 mb-2">المستخدم</label>
                    <select id="user_id" class="w-full px-3 py-2 border border-gray-300 rounded-md" required>
                        <option value="">اختر المستخدم</option>
                        ${users.map(user => 
                            `<option value="${user.user_id}">${user.username} (${getUserPermissionText(user.permissions)})</option>`
                        ).join('')}
                    </select>
                </div>
                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 mb-2">المخزن</label>
                    <select id="warehouse_id" class="w-full px-3 py-2 border border-gray-300 rounded-md" required>
                        <option value="">اختر المخزن</option>
                        ${warehouses.map(warehouse => 
                            `<option value="${warehouse.warehouse_id}">${warehouse.warehouse_name} - ${warehouse.branch_name}</option>`
                        ).join('')}
                    </select>
                </div>
                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 mb-2">نوع الصلاحية</label>
                    <select id="permission_type" class="w-full px-3 py-2 border border-gray-300 rounded-md" required>
                        <option value="">اختر نوع الصلاحية</option>
                        <option value="transfer_from">التحويل من المخزن فقط</option>
                        <option value="transfer_to">التحويل إلى المخزن فقط</option>
                        <option value="both">التحويل من وإلى المخزن</option>
                    </select>
                </div>
            </div>
        `,
        showCancelButton: true,
        confirmButtonText: 'إضافة الصلاحية',
        cancelButtonText: 'إلغاء',
        preConfirm: () => {
            const user_id = document.getElementById('user_id').value;
            const warehouse_id = document.getElementById('warehouse_id').value;
            const permission_type = document.getElementById('permission_type').value;
            
            if (!user_id || !warehouse_id || !permission_type) {
                Swal.showValidationMessage('جميع الحقول مطلوبة');
                return false;
            }
            
            return { user_id, warehouse_id, permission_type };
        }
    }).then((result) => {
        if (result.isConfirmed) {
            addPermission(result.value);
        }
    });
}

function addPermission(data) {
    const formData = new FormData();
    formData.append('action', 'add_permission');
    formData.append('user_id', data.user_id);
    formData.append('warehouse_id', data.warehouse_id);
    formData.append('permission_type', data.permission_type);
    
    fetch('warehouse_api.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            Swal.fire('نجح', data.message, 'success');
            setTimeout(() => location.reload(), 1500);
        } else {
            Swal.fire('خطأ', data.error, 'error');
        }
    })
    .catch(error => {
        console.error('Error:', error);
        Swal.fire('خطأ', 'حدث خطأ أثناء إضافة الصلاحية', 'error');
    });
}

function viewUserPermissions(userId) {
    const userPermissions = currentPermissions.filter(p => p.user_id == userId);
    const user = users.find(u => u.user_id == userId);
    
    if (userPermissions.length === 0) {
        Swal.fire('تنبيه', 'هذا المستخدم ليس لديه صلاحيات على أي مخزن', 'info');
        return;
    }
    
    const permissionsHtml = userPermissions.map(p => `
        <div class="border-b border-gray-200 py-2">
            <p><strong>المخزن:</strong> ${p.warehouse_name}</p>
            <p><strong>الفرع:</strong> ${p.branch_name}</p>
            <p><strong>النوع:</strong> ${getPermissionTypeText(p.permission_type)}</p>
        </div>
    `).join('');
    
    Swal.fire({
        title: `صلاحيات المستخدم: ${user.username}`,
        html: `<div class="text-right text-sm max-h-96 overflow-y-auto">${permissionsHtml}</div>`,
        confirmButtonText: 'إغلاق'
    });
}

function addUserPermission(userId) {
    const user = users.find(u => u.user_id == userId);
    
    Swal.fire({
        title: `إضافة صلاحية للمستخدم: ${user.username}`,
        html: `
            <div class="text-right">
                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 mb-2">المخزن</label>
                    <select id="warehouse_id" class="w-full px-3 py-2 border border-gray-300 rounded-md" required>
                        <option value="">اختر المخزن</option>
                        ${warehouses.map(warehouse => 
                            `<option value="${warehouse.warehouse_id}">${warehouse.warehouse_name} - ${warehouse.branch_name}</option>`
                        ).join('')}
                    </select>
                </div>
                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 mb-2">نوع الصلاحية</label>
                    <select id="permission_type" class="w-full px-3 py-2 border border-gray-300 rounded-md" required>
                        <option value="">اختر نوع الصلاحية</option>
                        <option value="transfer_from">التحويل من المخزن فقط</option>
                        <option value="transfer_to">التحويل إلى المخزن فقط</option>
                        <option value="both">التحويل من وإلى المخزن</option>
                    </select>
                </div>
            </div>
        `,
        showCancelButton: true,
        confirmButtonText: 'إضافة الصلاحية',
        cancelButtonText: 'إلغاء',
        preConfirm: () => {
            const warehouse_id = document.getElementById('warehouse_id').value;
            const permission_type = document.getElementById('permission_type').value;
            
            if (!warehouse_id || !permission_type) {
                Swal.showValidationMessage('جميع الحقول مطلوبة');
                return false;
            }
            
            return { user_id: userId, warehouse_id, permission_type };
        }
    }).then((result) => {
        if (result.isConfirmed) {
            addPermission(result.value);
        }
    });
}

function editPermission(permissionId) {
    const permission = currentPermissions.find(p => p.permission_id == permissionId);
    
    Swal.fire({
        title: 'تعديل الصلاحية',
        html: `
            <div class="text-right">
                <p class="mb-4"><strong>المستخدم:</strong> ${permission.username}</p>
                <p class="mb-4"><strong>المخزن:</strong> ${permission.warehouse_name}</p>
                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 mb-2">نوع الصلاحية</label>
                    <select id="permission_type" class="w-full px-3 py-2 border border-gray-300 rounded-md" required>
                        <option value="transfer_from" ${permission.permission_type === 'transfer_from' ? 'selected' : ''}>التحويل من المخزن فقط</option>
                        <option value="transfer_to" ${permission.permission_type === 'transfer_to' ? 'selected' : ''}>التحويل إلى المخزن فقط</option>
                        <option value="both" ${permission.permission_type === 'both' ? 'selected' : ''}>التحويل من وإلى المخزن</option>
                    </select>
                </div>
            </div>
        `,
        showCancelButton: true,
        confirmButtonText: 'حفظ التغييرات',
        cancelButtonText: 'إلغاء',
        preConfirm: () => {
            const permission_type = document.getElementById('permission_type').value;
            return { permission_type };
        }
    }).then((result) => {
        if (result.isConfirmed) {
            updatePermission(permissionId, result.value);
        }
    });
}

function updatePermission(permissionId, data) {
    const formData = new FormData();
    formData.append('action', 'update_permission');
    formData.append('permission_id', permissionId);
    formData.append('permission_type', data.permission_type);
    
    fetch('warehouse_api.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            Swal.fire('نجح', data.message, 'success');
            setTimeout(() => location.reload(), 1500);
        } else {
            Swal.fire('خطأ', data.error, 'error');
        }
    })
    .catch(error => {
        console.error('Error:', error);
        Swal.fire('خطأ', 'حدث خطأ أثناء تحديث الصلاحية', 'error');
    });
}

function deletePermission(permissionId) {
    Swal.fire({
        title: 'هل أنت متأكد؟',
        text: 'سيتم حذف هذه الصلاحية نهائياً',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'نعم، احذف!',
        cancelButtonText: 'إلغاء'
    }).then((result) => {
        if (result.isConfirmed) {
            const formData = new FormData();
            formData.append('action', 'delete_permission');
            formData.append('permission_id', permissionId);
            
            fetch('warehouse_api.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    Swal.fire('نجح', data.message, 'success');
                    setTimeout(() => location.reload(), 1500);
                } else {
                    Swal.fire('خطأ', data.error, 'error');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                Swal.fire('خطأ', 'حدث خطأ أثناء حذف الصلاحية', 'error');
            });
        }
    });
}

function getUserPermissionText(permission) {
    const permissions = {
        'admin': 'مدير عام',
        'manager': 'مدير',
        'storekeeper': 'أمين مخزن',
        'technician': 'فني'
    };
    return permissions[permission] || permission;
}

function getPermissionTypeText(type) {
    const types = {
        'transfer_from': 'تحويل من',
        'transfer_to': 'تحويل إلى',
        'both': 'كلاهما'
    };
    return types[type] || type;
}
</script>

</body>
</html>

<?php
function getUserPermissionText($permission) {
    $permissions = [
        'admin' => 'مدير عام',
        'manager' => 'مدير',
        'storekeeper' => 'أمين مخزن',
        'technician' => 'فني',
        'sales' => 'مبيعات',
        'prep_engineer' => 'مهندس تحضير'
    ];
    return $permissions[$permission] ?? $permission;
}

function getPermissionTypeText($type) {
    $types = [
        'transfer_from' => 'تحويل من',
        'transfer_to' => 'تحويل إلى',
        'both' => 'كلاهما'
    ];
    return $types[$type] ?? $type;
}

function getPermissionTypeClass($type) {
    $classes = [
        'transfer_from' => 'bg-yellow-100 text-yellow-800',
        'transfer_to' => 'bg-blue-100 text-blue-800',
        'both' => 'bg-green-100 text-green-800'
    ];
    return $classes[$type] ?? 'bg-gray-100 text-gray-800';
}
?>
