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

// جلب الفروع
$branches_query = $pdo->query("
    SELECT b.*, 
           COUNT(w.warehouse_id) as warehouses_count,
           u.username as manager_name
    FROM branches b 
    LEFT JOIN warehouses w ON b.branch_id = w.branch_id
    LEFT JOIN users u ON b.manager_id = u.user_id
    GROUP BY b.branch_id
    ORDER BY b.branch_name
");
$branches = $branches_query->fetchAll(PDO::FETCH_ASSOC);

// جلب المديرين المحتملين
$managers_query = $pdo->query("
    SELECT user_id, username 
    FROM users 
    WHERE permissions IN ('admin', 'manager') 
    ORDER BY username
");
$managers = $managers_query->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>إدارة الفروع</title>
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
            <h1 class="text-3xl font-bold text-gray-800">إدارة الفروع</h1>
            <p class="text-gray-600">إدارة فروع الشركة ومديريها</p>
        </div>
        <div class="flex items-center gap-4">
            <button onclick="openCreateBranchModal()" class="px-6 py-3 bg-blue-600 text-white font-semibold rounded-lg shadow-md hover:bg-blue-700">
                إضافة فرع جديد
            </button>
            <a href="warehouses.php" class="px-6 py-3 bg-green-600 text-white font-semibold rounded-lg shadow-md hover:bg-green-700">
                إدارة المخازن
            </a>
            <a href="warehouse_index.php" class="text-sm text-blue-600 hover:underline">العودة لإدارة المخازن</a>
        </div>
    </div>

    <!-- Statistics -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-8">
        <div class="bg-white rounded-xl shadow-md p-6 border-l-4 border-blue-500">
            <h3 class="text-lg font-semibold text-gray-800">إجمالي الفروع</h3>
            <p class="text-3xl font-bold text-blue-600"><?= count($branches) ?></p>
        </div>
        <div class="bg-white rounded-xl shadow-md p-6 border-l-4 border-green-500">
            <h3 class="text-lg font-semibold text-gray-800">الفروع النشطة</h3>
            <p class="text-3xl font-bold text-green-600"><?= count(array_filter($branches, fn($b) => $b['status'] === 'active')) ?></p>
        </div>
        <div class="bg-white rounded-xl shadow-md p-6 border-l-4 border-yellow-500">
            <h3 class="text-lg font-semibold text-gray-800">إجمالي المخازن</h3>
            <p class="text-3xl font-bold text-yellow-600"><?= array_sum(array_column($branches, 'warehouses_count')) ?></p>
        </div>
    </div>

    <!-- Branches Grid -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <?php foreach ($branches as $branch): ?>
        <div class="bg-white rounded-xl shadow-md p-6 border-t-4 border-blue-500">
            <div class="flex justify-between items-start mb-4">
                <div>
                    <h3 class="text-lg font-semibold text-gray-800"><?= htmlspecialchars($branch['branch_name']) ?></h3>
                    <p class="text-sm text-gray-500">كود الفرع: <?= htmlspecialchars($branch['branch_code']) ?></p>
                </div>
                <span class="px-3 py-1 text-xs font-semibold rounded-full <?= $branch['status'] === 'active' ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700' ?>">
                    <?= $branch['status'] === 'active' ? 'نشط' : 'غير نشط' ?>
                </span>
            </div>

            <div class="space-y-2 mb-4 text-sm text-gray-600">
                <p><i class="fas fa-map-marker-alt ml-2"></i><?= htmlspecialchars($branch['location'] ?: 'غير محدد') ?></p>
                <p><i class="fas fa-user ml-2"></i>المدير: <?= htmlspecialchars($branch['manager_name'] ?: 'غير محدد') ?></p>
                <p><i class="fas fa-warehouse ml-2"></i>عدد المخازن: <?= $branch['warehouses_count'] ?></p>
                <p><i class="fas fa-calendar ml-2"></i>تاريخ الإنشاء: <?= date('Y-m-d', strtotime($branch['created_at'])) ?></p>
            </div>

            <div class="flex items-center gap-2 pt-4 border-t border-gray-200">
                <button onclick="editBranch(<?= $branch['branch_id'] ?>)" class="flex-1 px-3 py-2 text-sm bg-blue-100 text-blue-700 rounded-lg hover:bg-blue-200">
                    تعديل
                </button>
                <button onclick="viewBranchWarehouses(<?= $branch['branch_id'] ?>)" class="flex-1 px-3 py-2 text-sm bg-green-100 text-green-700 rounded-lg hover:bg-green-200">
                    المخازن (<?= $branch['warehouses_count'] ?>)
                </button>
                <?php if ($branch['warehouses_count'] == 0): ?>
                <button onclick="deleteBranch(<?= $branch['branch_id'] ?>)" class="px-3 py-2 text-sm bg-red-100 text-red-700 rounded-lg hover:bg-red-200">
                    حذف
                </button>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <!-- Empty State -->
    <?php if (empty($branches)): ?>
    <div class="text-center py-16">
        <svg class="mx-auto h-12 w-12 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"></path>
        </svg>
        <h3 class="mt-2 text-sm font-medium text-gray-900">لا توجد فروع</h3>
        <p class="mt-1 text-sm text-gray-500">ابدأ بإنشاء فرع جديد لإدارة المخازن.</p>
        <div class="mt-6">
            <button onclick="openCreateBranchModal()" class="inline-flex items-center px-4 py-2 border border-transparent shadow-sm text-sm font-medium rounded-md text-white bg-blue-600 hover:bg-blue-700">
                إضافة فرع جديد
            </button>
        </div>
    </div>
    <?php endif; ?>
</div>

<script>
const managers = <?= json_encode($managers, JSON_UNESCAPED_UNICODE) ?>;

function openCreateBranchModal() {
    Swal.fire({
        title: 'إضافة فرع جديد',
        html: `
            <div class="text-right">
                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 mb-2">اسم الفرع</label>
                    <input type="text" id="branch_name" class="w-full px-3 py-2 border border-gray-300 rounded-md" placeholder="اسم الفرع" required>
                </div>
                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 mb-2">كود الفرع</label>
                    <input type="text" id="branch_code" class="w-full px-3 py-2 border border-gray-300 rounded-md" placeholder="كود الفرع (مثل: MZN)" required>
                </div>
                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 mb-2">الموقع</label>
                    <input type="text" id="location" class="w-full px-3 py-2 border border-gray-300 rounded-md" placeholder="موقع الفرع">
                </div>
                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 mb-2">مدير الفرع</label>
                    <select id="manager_id" class="w-full px-3 py-2 border border-gray-300 rounded-md">
                        <option value="">اختر مدير الفرع (اختياري)</option>
                        ${managers.map(manager => 
                            `<option value="${manager.user_id}">${manager.username}</option>`
                        ).join('')}
                    </select>
                </div>
            </div>
        `,
        showCancelButton: true,
        confirmButtonText: 'إضافة الفرع',
        cancelButtonText: 'إلغاء',
        preConfirm: () => {
            const branch_name = document.getElementById('branch_name').value;
            const branch_code = document.getElementById('branch_code').value;
            const location = document.getElementById('location').value;
            const manager_id = document.getElementById('manager_id').value;
            
            if (!branch_name || !branch_code) {
                Swal.showValidationMessage('اسم الفرع وكود الفرع مطلوبان');
                return false;
            }
            
            return { branch_name, branch_code, location, manager_id };
        }
    }).then((result) => {
        if (result.isConfirmed) {
            createBranch(result.value);
        }
    });
}

function createBranch(data) {
    const formData = new FormData();
    formData.append('action', 'create_branch');
    formData.append('branch_name', data.branch_name);
    formData.append('branch_code', data.branch_code);
    formData.append('location', data.location);
    formData.append('manager_id', data.manager_id);
    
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
        Swal.fire('خطأ', 'حدث خطأ أثناء إنشاء الفرع', 'error');
    });
}

function editBranch(branchId) {
    // جلب بيانات الفرع الحالية
    fetch(`warehouse_api.php?action=get_branch_details&branch_id=${branchId}`)
        .then(response => response.json())
        .then(result => {
            if (result.success) {
                const branch = result.branch;
                Swal.fire({
                    title: 'تعديل الفرع',
                    html: `
                        <div class="text-right">
                            <div class="mb-4">
                                <label class="block text-sm font-medium text-gray-700 mb-2">اسم الفرع</label>
                                <input type="text" id="branch_name" class="w-full px-3 py-2 border border-gray-300 rounded-md" value="${branch.branch_name}" required>
                            </div>
                            <div class="mb-4">
                                <label class="block text-sm font-medium text-gray-700 mb-2">كود الفرع</label>
                                <input type="text" id="branch_code" class="w-full px-3 py-2 border border-gray-300 rounded-md" value="${branch.branch_code}" required>
                            </div>
                            <div class="mb-4">
                                <label class="block text-sm font-medium text-gray-700 mb-2">الموقع</label>
                                <input type="text" id="location" class="w-full px-3 py-2 border border-gray-300 rounded-md" value="${branch.location || ''}">
                            </div>
                            <div class="mb-4">
                                <label class="block text-sm font-medium text-gray-700 mb-2">مدير الفرع</label>
                                <select id="manager_id" class="w-full px-3 py-2 border border-gray-300 rounded-md">
                                    <option value="">اختر مدير الفرع (اختياري)</option>
                                    ${managers.map(manager => 
                                        `<option value="${manager.user_id}" ${manager.user_id == branch.manager_id ? 'selected' : ''}>${manager.username}</option>`
                                    ).join('')}
                                </select>
                            </div>
                            <div class="mb-4">
                                <label class="block text-sm font-medium text-gray-700 mb-2">الحالة</label>
                                <select id="status" class="w-full px-3 py-2 border border-gray-300 rounded-md">
                                    <option value="active" ${branch.status === 'active' ? 'selected' : ''}>نشط</option>
                                    <option value="inactive" ${branch.status === 'inactive' ? 'selected' : ''}>غير نشط</option>
                                </select>
                            </div>
                        </div>
                    `,
                    showCancelButton: true,
                    confirmButtonText: 'حفظ التغييرات',
                    cancelButtonText: 'إلغاء',
                    preConfirm: () => {
                        const branch_name = document.getElementById('branch_name').value;
                        const branch_code = document.getElementById('branch_code').value;
                        const location = document.getElementById('location').value;
                        const manager_id = document.getElementById('manager_id').value;
                        const status = document.getElementById('status').value;
                        
                        if (!branch_name || !branch_code) {
                            Swal.showValidationMessage('اسم الفرع وكود الفرع مطلوبان');
                            return false;
                        }
                        
                        return { branch_name, branch_code, location, manager_id, status };
                    }
                }).then((result) => {
                    if (result.isConfirmed) {
                        updateBranch(branchId, result.value);
                    }
                });
            } else {
                Swal.fire('خطأ', result.error, 'error');
            }
        });
}

function updateBranch(branchId, data) {
    const formData = new FormData();
    formData.append('action', 'update_branch');
    formData.append('branch_id', branchId);
    formData.append('branch_name', data.branch_name);
    formData.append('branch_code', data.branch_code);
    formData.append('location', data.location);
    formData.append('manager_id', data.manager_id);
    formData.append('status', data.status);
    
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
        Swal.fire('خطأ', 'حدث خطأ أثناء تحديث الفرع', 'error');
    });
}

function deleteBranch(branchId) {
    Swal.fire({
        title: 'هل أنت متأكد؟',
        text: 'سيتم حذف الفرع نهائياً',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'نعم، احذف!',
        cancelButtonText: 'إلغاء'
    }).then((result) => {
        if (result.isConfirmed) {
            const formData = new FormData();
            formData.append('action', 'delete_branch');
            formData.append('branch_id', branchId);
            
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
                Swal.fire('خطأ', 'حدث خطأ أثناء حذف الفرع', 'error');
            });
        }
    });
}

function viewBranchWarehouses(branchId) {
    window.location.href = `warehouses.php?branch_id=${branchId}`;
}
</script>

</body>
</html>
