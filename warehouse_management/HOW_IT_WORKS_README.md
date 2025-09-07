# كيفية عمل نظام التحويل المحاسبي - خطوة بخطوة

## نظرة عامة
هذا الملف يوضح كيفية عمل صفحة `warehouse_accounting_transfers.php` بالتفصيل، وكيف يتم عرض الأجهزة عند اختيار المخزن المرسل.

## تدفق العمل المفصل

### الخطوة 1: اختيار المخزن المرسل
1. **المستخدم يفتح الصفحة**
   - يرى قائمة المخازن المرتبطة بالفرع الذي يملكه
   - يرى رسالة توضيحية: "يرجى اختيار المخزن المرسل أولاً لعرض الأجهزة المتاحة للتحويل"

2. **المستخدم يختار مخزن من القائمة**
   - يتم استدعاء `onSourceWarehouseChange()`
   - يتم تحديث رقم المخزن المرسل تلقائياً
   - تظهر رسالة تأكيد: "تم اختيار المخزن المرسل"

3. **النظام يبدأ في جلب الأجهزة**
   - تظهر رسالة التحميل: "جاري جلب الأجهزة..."
   - يتم استدعاء API: `warehouse_api.php?action=get_warehouse_devices&warehouse_id=X`

### الخطوة 2: عرض الأجهزة
1. **عند نجاح جلب الأجهزة**
   - إذا وجدت أجهزة: تظهر رسالة "تم جلب الأجهزة بنجاح! تم العثور على X جهاز"
   - إذا لم توجد أجهزة: تظهر رسالة "لا توجد أجهزة"

2. **الأجهزة تظهر في الواجهة**
   - كل جهاز في بطاقة منفصلة
   - يمكن النقر على البطاقة لتحديد/إلغاء تحديد الجهاز
   - يمكن استخدام البحث والفلترة

### الخطوة 3: اختيار المخزن المستقبل
1. **المستخدم يختار المخزن المستقبل**
   - يتم استدعاء `onTargetWarehouseChange()`
   - يتم تحديث رقم المخزن المستقبل تلقائياً
   - تظهر رسالة تأكيد: "تم اختيار المخزن المستقبل"

### الخطوة 4: إدخال بيانات التحويل
1. **المستخدم يدخل البيانات المطلوبة**
   - رقم التحويل المحاسبي
   - تاريخ التحويل
   - ملاحظات (اختياري)

### الخطوة 5: تنفيذ التحويل
1. **المستخدم يضغط على "تنفيذ التحويل"**
   - يتم التحقق من صحة البيانات
   - تظهر رسالة تأكيد مع تفاصيل التحويل
   - يتم إرسال البيانات إلى API

## الكود التقني

### وظيفة `onSourceWarehouseChange()`
```javascript
async onSourceWarehouseChange() {
    // 1. التحقق من اختيار المخزن
    if (!this.transferData.source_warehouse_id) {
        this.transferData.source_warehouse_number = '';
        this.devices = [];
        this.selectedDevices = [];
        return;
    }

    // 2. تحديث رقم المخزن
    const selectedSource = this.sourceWarehouses.find(w => w.warehouse_id == this.transferData.source_warehouse_id);
    if (selectedSource) {
        this.transferData.source_warehouse_number = selectedSource.warehouse_number;
        
        // رسالة تأكيد
        Swal.fire({
            icon: 'info',
            title: 'تم اختيار المخزن المرسل',
            text: `تم اختيار: ${selectedSource.branch_name} - ${selectedSource.warehouse_name}`,
            timer: 1500,
            showConfirmButton: false
        });
    }

    // 3. رسالة التحميل
    Swal.fire({
        title: 'جاري جلب الأجهزة...',
        text: 'يرجى الانتظار',
        allowOutsideClick: false,
        didOpen: () => {
            Swal.showLoading();
        }
    });

    // 4. جلب الأجهزة
    try {
        const response = await fetch(`warehouse_api.php?action=get_warehouse_devices&warehouse_id=${this.transferData.source_warehouse_id}`);
        const result = await response.json();
        
        if (result.success) {
            this.devices = result.devices;
            this.selectedDevices = [];
            
            // رسالة النجاح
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
}
```

### API `get_warehouse_devices`
```php
function getWarehouseDevices($pdo, $user_id) {
    try {
        $warehouse_id = $_GET['warehouse_id'] ?? null;
        
        if (!$warehouse_id) {
            throw new Exception('معرف المخزن مطلوب');
        }
        
        // التحقق من الصلاحيات
        $permission_check = $pdo->prepare("
            SELECT COUNT(*) FROM warehouse_permissions 
            WHERE user_id = ? AND warehouse_id = ? AND status = 'active'
        ");
        $permission_check->execute([$user_id, $warehouse_id]);
        
        if ($permission_check->fetchColumn() == 0) {
            throw new Exception('ليس لديك صلاحية للوصول لهذا المخزن');
        }
        
        // جلب الأجهزة
        $devices_query = $pdo->prepare("
            SELECT bl.*, wt.transfer_status, wt.transfer_id
            FROM broken_laptops bl
            LEFT JOIN warehouse_transfers wt ON bl.laptop_id = wt.laptop_id AND wt.transfer_status IN ('pending', 'in_transit')
            WHERE bl.warehouse_id = ? AND bl.status != 'deleted'
            ORDER BY bl.item_number, bl.serial_number
        ");
        
        $devices_query->execute([$warehouse_id]);
        $devices = $devices_query->fetchAll(PDO::FETCH_ASSOC);
        
        echo json_encode([
            'success' => true,
            'devices' => $devices
        ]);
        
    } catch (Exception $e) {
        http_response_code(400);
        echo json_encode(['error' => $e->getMessage()]);
    }
}
```

## الرسائل والتنبيهات

### رسائل التوجيه
- **قبل اختيار المخزن**: "يرجى اختيار المخزن المرسل أولاً لعرض الأجهزة المتاحة للتحويل"
- **أثناء التحميل**: "جاري جلب الأجهزة من المخزن المختار..."

### رسائل التأكيد
- **اختيار المخزن المرسل**: "تم اختيار: [اسم الفرع] - [اسم المخزن]"
- **اختيار المخزن المستقبل**: "تم اختيار: [اسم الفرع] - [اسم المخزن]"

### رسائل النجاح
- **تم جلب الأجهزة**: "تم جلب الأجهزة بنجاح! تم العثور على X جهاز في المخزن المختار"
- **لا توجد أجهزة**: "المخزن المختار لا يحتوي على أجهزة متاحة للتحويل"

### رسائل الخطأ
- **فشل في جلب الأجهزة**: "فشل في جلب الأجهزة"
- **خطأ في الاتصال**: "حدث خطأ أثناء جلب الأجهزة"

## مثال عملي

### سيناريو: المهندس سلطان
1. **سلطان يفتح الصفحة**
   - يرى قائمة المخازن في فرعه
   - يرى رسالة: "يرجى اختيار المخزن المرسل أولاً لعرض الأجهزة المتاحة للتحويل"

2. **سلطان يختار "مخزن المتجر"**
   - تظهر رسالة: "تم اختيار: فرع الرياض - مخزن المتجر"
   - تظهر رسالة: "جاري جلب الأجهزة..."
   - يتم جلب الأجهزة من مخزن المتجر

3. **النظام يعرض الأجهزة**
   - تظهر رسالة: "تم جلب الأجهزة بنجاح! تم العثور على 15 جهاز في المخزن المختار"
   - سلطان يرى 15 جهاز في بطاقات منفصلة
   - يمكنه تحديد الأجهزة المطلوب تحويلها

4. **سلطان يختار "مخزن مصطفى" كهدف**
   - تظهر رسالة: "تم اختيار: فرع الرياض - مخزن مصطفى"

5. **سلطان يدخل بيانات التحويل**
   - رقم التحويل المحاسبي: INV-2024-001
   - تاريخ التحويل: 2024-01-15
   - يحدد 5 أجهزة للتحويل

6. **سلطان يضغط "تنفيذ التحويل"**
   - تظهر رسالة تأكيد مع تفاصيل التحويل
   - يتم تنفيذ التحويل
   - تظهر رسالة النجاح

## الفوائد

### للمستخدم
- **وضوح العملية**: رسائل واضحة في كل خطوة
- **تأكيد الإجراءات**: رسائل تأكيد لكل اختيار
- **عرض فوري**: الأجهزة تظهر فور اختيار المخزن
- **سهولة الاستخدام**: واجهة بسيطة ومنطقية

### للنظام
- **أمان**: التحقق من الصلاحيات
- **دقة**: عرض البيانات الصحيحة
- **تتبع**: سجل كامل للعمليات
- **أداء**: تحديث فوري للبيانات

## استكشاف الأخطاء

### إذا لم تظهر الأجهزة
1. تأكد من اختيار المخزن المرسل
2. تحقق من وجود أجهزة في المخزن
3. تحقق من الصلاحيات
4. راجع سجلات الأخطاء

### إذا فشل جلب الأجهزة
1. تحقق من اتصال قاعدة البيانات
2. تحقق من صحة API
3. تحقق من الصلاحيات
4. راجع رسائل الخطأ

### إذا لم تعمل الرسائل
1. تأكد من تحميل SweetAlert2
2. تحقق من JavaScript Console
3. تأكد من Alpine.js
4. راجع الأخطاء في المتصفح
