<?php
session_start();
require '../db.php';

// الحماية والصلاحيات
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$user_permissions = $_SESSION['permissions'];
if (!in_array($user_permissions, ['admin', 'manager', 'storekeeper'])) {
    header("Location: index.php?error=access_denied");
    exit;
}

$user_id = $_SESSION['user_id'];

// جلب المخازن المرتبطة بالفرع نفسه للمستخدم (مخازن المرسل)
// إذا كان المستخدم admin، يمكنه التحويل من أي مخزن
// إذا لم يكن admin، يمكنه التحويل فقط من مخازن فرعه
if ($user_permissions === 'admin') {
    $source_warehouses_query = $pdo->prepare("
        SELECT DISTINCT w.warehouse_id, w.warehouse_name, w.warehouse_number, b.branch_id, b.branch_name, w.warehouse_type
        FROM warehouses w
        JOIN branches b ON w.branch_id = b.branch_id
        JOIN warehouse_permissions wp ON w.warehouse_id = wp.warehouse_id
        WHERE wp.user_id = ? 
        AND wp.permission_type IN ('transfer_from', 'both') 
        AND wp.status = 'active'
        AND w.status = 'active'
        ORDER BY b.branch_name, w.warehouse_name
    ");
} else {
    // للمستخدمين العاديين: فقط مخازن فرعهم
    $source_warehouses_query = $pdo->prepare("
        SELECT DISTINCT w.warehouse_id, w.warehouse_name, w.warehouse_number, b.branch_id, b.branch_name, w.warehouse_type
        FROM warehouses w
        JOIN branches b ON w.branch_id = b.branch_id
        JOIN warehouse_permissions wp ON w.warehouse_id = wp.warehouse_id
        WHERE wp.user_id = ? 
        AND wp.permission_type IN ('transfer_from', 'both') 
        AND wp.status = 'active'
        AND w.status = 'active'
        AND w.warehouse_id IN (
            SELECT w2.warehouse_id 
            FROM warehouses w2 
            JOIN warehouse_permissions wp2 ON w2.warehouse_id = wp2.warehouse_id
            WHERE wp2.user_id = ? AND wp2.permission_type IN ('transfer_from', 'both')
            AND wp2.status = 'active'
        )
        ORDER BY b.branch_name, w.warehouse_name
    ");
}

$source_warehouses_query->execute($user_permissions === 'admin' ? [$user_id] : [$user_id, $user_id]);
$source_warehouses = $source_warehouses_query->fetchAll(PDO::FETCH_ASSOC);

// جلب المخازن المتاحة للتحويل إليها (مخازن المستقبل)
// فقط المخازن التي يمكن للمستخدم التحويل إليها حسب صلاحياته
$target_warehouses_query = $pdo->prepare("
    SELECT DISTINCT w.warehouse_id, w.warehouse_name, w.warehouse_number, b.branch_name, w.warehouse_type
    FROM warehouses w
    JOIN branches b ON w.branch_id = b.branch_id
    JOIN warehouse_permissions wp ON w.warehouse_id = wp.warehouse_id
    WHERE w.status = 'active'
    AND wp.user_id = ? 
    AND wp.permission_type IN ('transfer_to', 'both')
    AND wp.status = 'active'
    AND w.warehouse_id NOT IN (
        SELECT wp2.warehouse_id 
        FROM warehouse_permissions wp2 
        WHERE wp2.user_id = ? AND wp2.permission_type IN ('transfer_from')
    )
    ORDER BY b.branch_name, w.warehouse_name
");
$target_warehouses_query->execute([$user_id, $user_id]);
$target_warehouses = $target_warehouses_query->fetchAll(PDO::FETCH_ASSOC);

// جلب الأجهزة (سيتم تحديثها حسب المخزن المختار)
$devices = [];

?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تحويل محاسبي - نظام إدارة المخازن</title>
    
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js" defer></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="warehouse_mobile_styles.css">
    
    <style>
        body { font-family: 'Cairo', sans-serif; }
        [x-cloak] { display: none !important; }
        .device-card { transition: all 0.3s ease; }
        .device-card:hover { transform: translateY(-2px); }
        .selected-device { 
            border-color: #3B82F6; 
            background-color: #EBF8FF; 
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1); 
        }
    </style>
</head>
<body class="bg-gray-50">

<div class="container mx-auto p-4 sm:p-6 lg:p-8" x-data="accountingTransferPage()">
    
    <!-- Header -->
    <div class="flex justify-between items-center mb-6">
        <div>
            <h1 class="text-3xl font-bold text-gray-800">التحويل المحاسبي</h1>
            <p class="text-gray-600">إدخال رقم التحويل من النظام المحاسبي وتحويل الأجهزة</p>
        </div>
        <a href="warehouse_index.php" class="text-blue-600 hover:underline">العودة للمخازن</a>
    </div>

    <!-- نموذج إدخال بيانات التحويل المحاسبي -->
    <div class="bg-white rounded-xl shadow-lg p-6 mb-8">
        <h2 class="text-xl font-bold mb-4 border-b pb-2">بيانات التحويل المحاسبي</h2>
        
        <!-- اختيار المخزن المرسل -->
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
            <div>
                <label for="source_warehouse" class="block text-sm font-medium text-gray-700 mb-2">المخزن المرسل *</label>
                <select id="source_warehouse" x-model="transferData.source_warehouse_id" 
                        @change="onSourceWarehouseChange()"
                        class="w-full p-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500" required>
                    <option value="">اختر المخزن المرسل</option>
                    <?php foreach ($source_warehouses as $warehouse): ?>
                        <option value="<?= $warehouse['warehouse_id'] ?>" 
                                data-warehouse-number="<?= $warehouse['warehouse_number'] ?>"
                                data-branch-id="<?= $warehouse['branch_id'] ?>">
                            <?= htmlspecialchars($warehouse['branch_name']) ?> - <?= htmlspecialchars($warehouse['warehouse_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="source_warehouse_number" class="block text-sm font-medium text-gray-700 mb-2">رقم المخزن المرسل</label>
                <input type="text" id="source_warehouse_number" x-model="transferData.source_warehouse_number" 
                       class="w-full p-3 border border-gray-300 rounded-lg bg-gray-100" 
                       readonly placeholder="سيتم ملؤه تلقائياً">
            </div>
        </div>

        <!-- اختيار المخزن المستقبل -->
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
            <div>
                <label for="target_warehouse" class="block text-sm font-medium text-gray-700 mb-2">المخزن المستقبل *</label>
                <select id="target_warehouse" x-model="transferData.target_warehouse_id" 
                        @change="onTargetWarehouseChange()"
                        class="w-full p-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500" required>
                    <option value="">اختر المخزن المستقبل</option>
                    <?php foreach ($target_warehouses as $warehouse): ?>
                        <option value="<?= $warehouse['warehouse_id'] ?>" 
                                data-warehouse-number="<?= $warehouse['warehouse_number'] ?>">
                            <?= htmlspecialchars($warehouse['branch_name']) ?> - <?= htmlspecialchars($warehouse['warehouse_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="target_warehouse_number" class="block text-sm font-medium text-gray-700 mb-2">رقم المخزن المستقبل</label>
                <input type="text" id="target_warehouse_number" x-model="transferData.target_warehouse_number" 
                       class="w-full p-3 border border-gray-300 rounded-lg bg-gray-100" 
                       readonly placeholder="سيتم ملؤه تلقائياً">
            </div>
        </div>

        <!-- بيانات التحويل المحاسبي -->
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
            <div>
                <label for="accounting_transfer_number" class="block text-sm font-medium text-gray-700 mb-2">رقم التحويل المحاسبي *</label>
                <input type="text" id="accounting_transfer_number" x-model="transferData.accounting_transfer_number" 
                       class="w-full p-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500" 
                       placeholder="أدخل رقم التحويل من النظام المحاسبي" required>
            </div>
            <div>
                <label for="transfer_date" class="block text-sm font-medium text-gray-700 mb-2">تاريخ التحويل *</label>
                <input type="date" id="transfer_date" x-model="transferData.transfer_date" 
                       class="w-full p-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500" required>
            </div>
        </div>
        
        <div class="mt-4">
            <label for="notes" class="block text-sm font-medium text-gray-700 mb-2">ملاحظات</label>
            <textarea id="notes" x-model="transferData.notes" rows="3" 
                      class="w-full p-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500" 
                      placeholder="ملاحظات إضافية عن التحويل..."></textarea>
        </div>
    </div>

    <!-- اختيار الأجهزة للتحويل -->
    <div class="bg-white rounded-xl shadow-lg p-6 mb-8">
        <div class="flex justify-between items-center mb-4">
            <h2 class="text-xl font-bold">اختيار الأجهزة للتحويل</h2>
            <div class="flex items-center gap-4">
                <button @click="selectAll()" class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">
                    تحديد الكل
                </button>
                <button @click="clearSelection()" class="px-4 py-2 bg-gray-500 text-white rounded-lg hover:bg-gray-600">
                    إلغاء التحديد
                </button>
                <span class="text-sm text-gray-600" x-text="`${selectedDevices.length} جهاز محدد`"></span>
            </div>
        </div>

        <!-- رسالة توضيحية -->
        <div x-show="!transferData.source_warehouse_id" class="mb-6 p-4 bg-blue-50 border border-blue-200 rounded-lg">
            <div class="flex items-center">
                <svg class="w-5 h-5 text-blue-600 ml-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                </svg>
                <p class="text-blue-800">يرجى اختيار المخزن المرسل أولاً لعرض الأجهزة المتاحة للتحويل</p>
            </div>
        </div>

        <!-- رسالة عند اختيار المخزن -->
        <div x-show="transferData.source_warehouse_id && devices.length === 0" class="mb-6 p-4 bg-yellow-50 border border-yellow-200 rounded-lg">
            <div class="flex items-center">
                <svg class="w-5 h-5 text-yellow-600 ml-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-2.5L13.732 4c-.77-.833-1.964-.833-2.732 0L3.732 16.5c-.77.833.192 2.5 1.732 2.5z"></path>
                </svg>
                <p class="text-yellow-800">جاري جلب الأجهزة من المخزن المختار...</p>
            </div>
        </div>

        <!-- فلتر البحث -->
        <div class="mb-4">
            <input type="text" x-model="searchFilter" placeholder="ابحث بالرقم التسلسلي أو المواصفات..." 
                   class="w-full p-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
        </div>

        <!-- قائمة الأجهزة -->
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4 max-h-96 overflow-y-auto">
            <template x-for="device in filteredDevices" :key="device.laptop_id">
                <div class="device-card border rounded-lg p-4 cursor-pointer" 
                     :class="selectedDevices.includes(device.laptop_id) ? 'selected-device' : 'border-gray-200 hover:border-blue-300'"
                     @click="toggleDevice(device.laptop_id)">
                    <div class="flex items-start justify-between">
                        <div class="flex-1">
                            <div class="flex items-center gap-2 mb-2">
                                <input type="checkbox" :checked="selectedDevices.includes(device.laptop_id)" 
                                       class="text-blue-600 rounded" readonly>
                                <span class="font-bold text-blue-600" x-text="'#' + device.laptop_id"></span>
                            </div>
                            <h3 class="font-semibold text-gray-800 mb-1" x-text="device.serial_number || 'بدون رقم تسلسلي'"></h3>
                            <p class="text-sm text-gray-600 mb-2" x-text="device.specs || 'بدون مواصفات'"></p>
                            <p class="text-xs text-gray-500" x-text="device.employee_name"></p>
                            <p class="text-xs text-blue-500 mt-1" x-text="device.warehouse_name + ' - ' + device.branch_name"></p>
                        </div>
                    </div>
                </div>
            </template>
        </div>

        <!-- رسالة عدم وجود أجهزة -->
        <div x-show="filteredDevices.length === 0" class="text-center py-8 text-gray-500">
            <svg class="w-16 h-16 mx-auto mb-4 text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 13V6a2 2 0 00-2-2H6a2 2 0 00-2 2v7m16 0v5a2 2 0 01-2 2H6a2 2 0 01-2-2v-5m16 0h-2M4 13h2m0 0V9a2 2 0 012-2h2m0 0V6a2 2 0 012-2h2.5"></path>
            </svg>
            <p>لا توجد أجهزة متاحة للتحويل</p>
        </div>
    </div>

    <!-- زر التحويل -->
    <div class="text-center">
        <button @click="submitTransfer()" 
                :disabled="!canSubmit" 
                :class="canSubmit ? 'bg-green-600 hover:bg-green-700' : 'bg-gray-400 cursor-not-allowed'"
                class="px-8 py-3 text-white font-bold rounded-lg transition-colors">
            <span x-show="!isSubmitting">تنفيذ التحويل</span>
            <span x-show="isSubmitting">جاري التحويل...</span>
        </button>
    </div>

</div>

<script>
document.addEventListener('alpine:init', () => {
    Alpine.data('accountingTransferPage', () => ({
        devices: <?= json_encode($devices, JSON_UNESCAPED_UNICODE) ?>,
        sourceWarehouses: <?= json_encode($source_warehouses, JSON_UNESCAPED_UNICODE) ?>,
        targetWarehouses: <?= json_encode($target_warehouses, JSON_UNESCAPED_UNICODE) ?>,
        transferData: {
            source_warehouse_id: '',
            source_warehouse_number: '',
            target_warehouse_id: '',
            target_warehouse_number: '',
            accounting_transfer_number: '',
            transfer_date: new Date().toISOString().split('T')[0],
            notes: ''
        },
        selectedDevices: [],
        searchFilter: '',
        isSubmitting: false,

        get filteredDevices() {
            if (!this.searchFilter.trim()) return this.devices;
            const filter = this.searchFilter.toLowerCase();
            return this.devices.filter(device => 
                (device.serial_number && device.serial_number.toLowerCase().includes(filter)) ||
                (device.specs && device.specs.toLowerCase().includes(filter)) ||
                (device.employee_name && device.employee_name.toLowerCase().includes(filter))
            );
        },

        get canSubmit() {
            return this.transferData.source_warehouse_id && 
                   this.transferData.target_warehouse_id && 
                   this.transferData.accounting_transfer_number.trim() && 
                   this.transferData.transfer_date && 
                   this.selectedDevices.length > 0 && 
                   !this.isSubmitting;
        },

        toggleDevice(deviceId) {
            const index = this.selectedDevices.indexOf(deviceId);
            if (index > -1) {
                this.selectedDevices.splice(index, 1);
            } else {
                this.selectedDevices.push(deviceId);
            }
        },

        selectAll() {
            this.selectedDevices = this.filteredDevices.map(device => device.laptop_id);
        },

        clearSelection() {
            this.selectedDevices = [];
        },

        // عند تغيير المخزن المرسل
        async onSourceWarehouseChange() {
            if (!this.transferData.source_warehouse_id) {
                this.transferData.source_warehouse_number = '';
                this.devices = [];
                this.selectedDevices = [];
                return;
            }

            // تحديث رقم المخزن المرسل
            const selectedSource = this.sourceWarehouses.find(w => w.warehouse_id == this.transferData.source_warehouse_id);
            if (selectedSource) {
                this.transferData.source_warehouse_number = selectedSource.warehouse_number;
                
                // رسالة تأكيد اختيار المخزن
                Swal.fire({
                    icon: 'info',
                    title: 'تم اختيار المخزن المرسل',
                    text: `تم اختيار: ${selectedSource.branch_name} - ${selectedSource.warehouse_name}`,
                    timer: 1500,
                    showConfirmButton: false
                });
            }

            // إظهار رسالة التحميل
            Swal.fire({
                title: 'جاري جلب الأجهزة...',
                text: 'يرجى الانتظار',
                allowOutsideClick: false,
                didOpen: () => {
                    Swal.showLoading();
                }
            });

            // جلب الأجهزة من المخزن المختار
            try {
                const response = await fetch(`warehouse_api.php?action=get_warehouse_devices&warehouse_id=${this.transferData.source_warehouse_id}`);
                const result = await response.json();
                
                if (result.success) {
                    this.devices = result.devices;
                    this.selectedDevices = []; // إعادة تعيين الأجهزة المحددة
                    
                    // إغلاق رسالة التحميل وعرض رسالة النجاح
                    Swal.close();
                    
                    if (this.devices.length > 0) {
                        Swal.fire({
                            icon: 'success',
                            title: 'تم جلب الأجهزة بنجاح!',
                            text: `تم العثور على ${this.devices.length} جهاز في المخزن المختار`,
                            timer: 2000,
                            showConfirmButton: false
                        });
                    } else {
                        Swal.fire({
                            icon: 'info',
                            title: 'لا توجد أجهزة',
                            text: 'المخزن المختار لا يحتوي على أجهزة متاحة للتحويل'
                        });
                    }
                } else {
                    this.devices = [];
                    Swal.fire('خطأ', result.error || 'فشل في جلب الأجهزة', 'error');
                }
            } catch (error) {
                console.error('Error:', error);
                this.devices = [];
                Swal.fire('خطأ', 'حدث خطأ أثناء جلب الأجهزة', 'error');
            }
        },

        // عند تغيير المخزن المستقبل
        onTargetWarehouseChange() {
            if (!this.transferData.target_warehouse_id) {
                this.transferData.target_warehouse_number = '';
                return;
            }

            // تحديث رقم المخزن المستقبل
            const selectedTarget = this.targetWarehouses.find(w => w.warehouse_id == this.transferData.target_warehouse_id);
            if (selectedTarget) {
                this.transferData.target_warehouse_number = selectedTarget.warehouse_number;
                
                // رسالة تأكيد اختيار المخزن المستقبل
                Swal.fire({
                    icon: 'info',
                    title: 'تم اختيار المخزن المستقبل',
                    text: `تم اختيار: ${selectedTarget.branch_name} - ${selectedTarget.warehouse_name}`,
                    timer: 1500,
                    showConfirmButton: false
                });
            }
        },

        // الحصول على اسم المخزن
        getWarehouseName(warehouseId, warehousesList) {
            const warehouse = warehousesList.find(w => w.warehouse_id == warehouseId);
            return warehouse ? `${warehouse.branch_name} - ${warehouse.warehouse_name}` : 'غير محدد';
        },

        async submitTransfer() {
            if (!this.canSubmit) return;

            const result = await Swal.fire({
                title: 'تأكيد التحويل',
                html: `
                    <div class="text-right">
                        <p><strong>من مخزن:</strong> ${this.getWarehouseName(this.transferData.source_warehouse_id, this.sourceWarehouses)}</p>
                        <p><strong>إلى مخزن:</strong> ${this.getWarehouseName(this.transferData.target_warehouse_id, this.targetWarehouses)}</p>
                        <p><strong>رقم التحويل:</strong> ${this.transferData.accounting_transfer_number}</p>
                        <p><strong>عدد الأجهزة:</strong> ${this.selectedDevices.length}</p>
                        <p class="text-red-600 mt-2">هل أنت متأكد من تنفيذ التحويل؟</p>
                    </div>
                `,
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: '#16A34A',
                cancelButtonColor: '#DC2626',
                confirmButtonText: 'نعم، نفذ التحويل',
                cancelButtonText: 'إلغاء'
            });

            if (!result.isConfirmed) return;

            this.isSubmitting = true;

            try {
                const formData = new FormData();
                formData.append('source_warehouse_id', this.transferData.source_warehouse_id);
                formData.append('target_warehouse_id', this.transferData.target_warehouse_id);
                formData.append('accounting_transfer_number', this.transferData.accounting_transfer_number);
                formData.append('transfer_date', this.transferData.transfer_date);
                formData.append('notes', this.transferData.notes);
                formData.append('device_ids', JSON.stringify(this.selectedDevices));

                const response = await fetch('warehouse_api.php?action=create_accounting_transfer', {
                    method: 'POST',
                    body: formData
                });

                const result = await response.json();

                if (result.success) {
                    await Swal.fire({
                        icon: 'success',
                        title: 'تم التحويل بنجاح!',
                        html: `
                            <div class="text-right">
                                <p>تم تحويل ${this.selectedDevices.length} جهاز بنجاح</p>
                                <p><strong>رقم التحويل:</strong> ${this.transferData.accounting_transfer_number}</p>
                            </div>
                        `,
                        timer: 3000
                    });

                    // إعادة تحميل الصفحة لتحديث البيانات
                    window.location.reload();
                } else {
                    throw new Error(result.error || 'حدث خطأ غير متوقع');
                }

            } catch (error) {
                Swal.fire({
                    icon: 'error',
                    title: 'خطأ في التحويل',
                    text: error.message
                });
            } finally {
                this.isSubmitting = false;
            }
        }
    }));
});
</script>

</body>
</html>
