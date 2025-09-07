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

// جلب البيانات
$branches_query = $pdo->query("SELECT * FROM branches ORDER BY branch_name");
$branches = $branches_query->fetchAll(PDO::FETCH_ASSOC);

$warehouses_query = $pdo->query("
    SELECT w.*, b.branch_name, COUNT(bl.laptop_id) as current_devices
    FROM warehouses w 
    LEFT JOIN branches b ON w.branch_id = b.branch_id
    LEFT JOIN broken_laptops bl ON b.branch_name = bl.branch_name AND bl.status != 'deleted'
    GROUP BY w.warehouse_id
    ORDER BY w.warehouse_type, w.warehouse_name
");
$warehouses = $warehouses_query->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>إدارة المخازن المتقدمة</title>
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
            <h1 class="text-3xl font-bold text-gray-800">إدارة المخازن المتقدمة</h1>
            <p class="text-gray-600">إدارة شاملة للمخازن والفروع والصلاحيات</p>
        </div>
        <div class="flex items-center gap-4">
            <button onclick="openCreateWarehouseModal()" class="px-6 py-3 bg-blue-600 text-white font-semibold rounded-lg shadow-md hover:bg-blue-700">
                إضافة مخزن جديد
            </button>
            <a href="warehouse_transfers.php" class="px-6 py-3 bg-purple-600 text-white font-semibold rounded-lg shadow-md hover:bg-purple-700">
                التحويلات
            </a>
            <a href="index.php" class="text-sm text-blue-600 hover:underline">العودة للرئيسية</a>
        </div>
    </div>

    <!-- Statistics -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-8">
        <div class="bg-white rounded-xl shadow-md p-6 border-l-4 border-blue-500">
            <h3 class="text-lg font-semibold text-gray-800">إجمالي المخازن</h3>
            <p class="text-3xl font-bold text-blue-600"><?= count($warehouses) ?></p>
        </div>
        <div class="bg-white rounded-xl shadow-md p-6 border-l-4 border-green-500">
            <h3 class="text-lg font-semibold text-gray-800">إجمالي الفروع</h3>
            <p class="text-3xl font-bold text-green-600"><?= count($branches) ?></p>
        </div>
        <div class="bg-white rounded-xl shadow-md p-6 border-l-4 border-yellow-500">
            <h3 class="text-lg font-semibold text-gray-800">المخازن النشطة</h3>
            <p class="text-3xl font-bold text-yellow-600"><?= count(array_filter($warehouses, fn($w) => $w['status'] === 'active')) ?></p>
        </div>
    </div>

    <!-- Warehouses Grid -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <?php foreach ($warehouses as $warehouse): ?>
        <div class="bg-white rounded-xl shadow-md p-6 border-t-4 border-blue-500">
            <div class="flex justify-between items-start mb-4">
                <div>
                    <h3 class="text-lg font-semibold text-gray-800"><?= htmlspecialchars($warehouse['warehouse_name']) ?></h3>
                    <p class="text-sm text-gray-500"><?= htmlspecialchars($warehouse['warehouse_number']) ?></p>
                </div>
                <span class="px-3 py-1 text-xs font-semibold rounded-full bg-blue-100 text-blue-700">
                    <?= getWarehouseTypeText($warehouse['warehouse_type']) ?>
                </span>
            </div>

            <div class="space-y-2 mb-4 text-sm text-gray-600">
                <p>الفرع: <?= htmlspecialchars($warehouse['branch_name']) ?></p>
                <p>المدير: <?= htmlspecialchars($warehouse['manager_name'] ?: 'غير محدد') ?></p>
                <p>الأجهزة: <?= $warehouse['current_devices'] ?> جهاز</p>
                <p>الحالة: <?= $warehouse['status'] === 'active' ? 'نشط' : 'غير نشط' ?></p>
            </div>

            <div class="flex items-center gap-2 pt-4 border-t border-gray-200">
                <button onclick="editWarehouse(<?= $warehouse['warehouse_id'] ?>)" class="flex-1 px-3 py-2 text-sm bg-blue-100 text-blue-700 rounded-lg hover:bg-blue-200">
                    تعديل
                </button>
                <button onclick="deleteWarehouse(<?= $warehouse['warehouse_id'] ?>)" class="px-3 py-2 text-sm bg-red-100 text-red-700 rounded-lg hover:bg-red-200">
                    حذف
                </button>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
</div>

<script>
function openCreateWarehouseModal() {
    Swal.fire('قريباً', 'سيتم إضافة هذه الميزة قريباً', 'info');
}

function editWarehouse(warehouseId) {
    Swal.fire('قريباً', 'سيتم إضافة هذه الميزة قريباً', 'info');
}

function deleteWarehouse(warehouseId) {
    Swal.fire({
        title: 'هل أنت متأكد؟',
        text: 'سيتم حذف المخزن نهائياً',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'نعم، احذف!',
        cancelButtonText: 'إلغاء'
    }).then((result) => {
        if (result.isConfirmed) {
            const formData = new FormData();
            formData.append('action', 'delete_warehouse');
            formData.append('warehouse_id', warehouseId);
            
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
                Swal.fire('خطأ', 'حدث خطأ أثناء حذف المخزن', 'error');
            });
        }
    });
}
</script>

</body>
</html>

<?php
function getWarehouseTypeText($type) {
    $types = [
        'repair' => 'إصلاح',
        'sales' => 'مبيعات',
        'scrap' => 'تشليح'
    ];
    return $types[$type] ?? $type;
}
?>
