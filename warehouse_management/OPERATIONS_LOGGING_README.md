# نظام تسجيل العمليات في جدول Operations

## نظرة عامة
تم تطوير نظام متكامل لتسجيل جميع العمليات المتعلقة بالأجهزة في جدول `operations`، بما في ذلك عمليات التحويل والاستلام والتعديل والإلغاء.

## العمليات المسجلة

### 1. إنشاء التحويل العادي (createTransfer)
**نوع العملية**: `تحويل مخزني`
**التفاصيل**: 
- تم تحويل الجهاز من مخزن: [اسم المخزن المصدر] إلى مخزن: [اسم المخزن المقصود]
- رقم التحويل المحاسبي: [رقم التحويل] (إن وجد)
- ملاحظات: [الملاحظات] (إن وجدت)

**مثال**:
```
تم تحويل الجهاز من مخزن: مخزن الفرع الرئيسي إلى مخزن: مخزن الإصلاح - رقم التحويل المحاسبي: INV-2024-001 - ملاحظات: جهاز يحتاج إصلاح عاجل
```

### 2. إنشاء التحويل المحاسبي (createAccountingTransfer)
**نوع العملية**: `تحويل محاسبي`
**التفاصيل**:
- تم إنشاء تحويل محاسبي للجهاز من مخزن: [اسم المخزن الحالي] إلى مخزن مقصود
- رقم التحويل المحاسبي: [رقم التحويل]
- ملاحظات: [الملاحظات] (إن وجدت)

**مثال**:
```
تم إنشاء تحويل محاسبي للجهاز من مخزن: مخزن المبيعات إلى مخزن مقصود - رقم التحويل المحاسبي: INV-2024-002 - ملاحظات: تحويل للصيانة
```

### 3. تأكيد الاستلام (confirmReceipt)
**نوع العملية**: `استلام مخزني`
**التفاصيل**:
- تم استلام الجهاز في مخزن: [اسم المخزن المستقبل]
- رقم التحويل المحاسبي: [رقم التحويل] (إن وجد)

**مثال**:
```
تم استلام الجهاز في مخزن: مخزن الإصلاح - رقم التحويل المحاسبي: INV-2024-001
```

### 4. إلغاء التحويل (cancelTransfer)
**نوع العملية**: `إلغاء تحويل مخزني`
**التفاصيل**:
- تم إلغاء التحويل والعودة للمخزن الأصلي: [اسم المخزن]
- رقم التحويل المحاسبي: [رقم التحويل] (إن وجد)

**مثال**:
```
تم إلغاء التحويل والعودة للمخزن الأصلي: مخزن المبيعات - رقم التحويل المحاسبي: INV-2024-001
```

### 5. تحديث التحويل (updateTransfer)
**نوع العملية**: `تحديث تحويل مخزني`
**التفاصيل**:
- تم تحديث التحويل - رقم التحويل المحاسبي: [رقم التحويل الجديد]
- ملاحظات: [الملاحظات الجديدة]

**مثال**:
```
تم تحديث التحويل - رقم التحويل المحاسبي: INV-2024-001-REV - ملاحظات: تصحيح في البيانات
```

## كيفية العمل

### 1. وظيفة logOperation
```php
function logOperation($pdo, $laptop_id, $user_id, $repair_result, $details) {
    try {
        $insert_query = $pdo->prepare("
            INSERT INTO operations (
                laptop_id, user_id, repair_result, details, operation_date
            ) VALUES (?, ?, ?, ?, NOW())
        ");
        
        $insert_query->execute([$laptop_id, $user_id, $repair_result, $details]);
        return $pdo->lastInsertId();
    } catch (Exception $e) {
        // في حالة فشل تسجيل العملية، نستمر بدون إيقاف العملية الرئيسية
        error_log("فشل في تسجيل العملية: " . $e->getMessage());
        return false;
    }
}
```

### 2. استدعاء الوظيفة
```php
// مثال: تسجيل عملية التحويل
$operation_details = "تم تحويل الجهاز من مخزن: {$from_warehouse} إلى مخزن: {$to_warehouse}";
if ($accounting_transfer_number) {
    $operation_details .= " - رقم التحويل المحاسبي: $accounting_transfer_number";
}

logOperation($pdo, $laptop_id, $user_id, 'تحويل مخزني', $operation_details);
```

## جدول Operations

### البنية
```sql
CREATE TABLE operations (
    operation_id INT PRIMARY KEY AUTO_INCREMENT,
    laptop_id INT NOT NULL,
    user_id INT NOT NULL,
    repair_result VARCHAR(255) NOT NULL,
    details TEXT,
    operation_date DATETIME DEFAULT CURRENT_TIMESTAMP,
    image_path VARCHAR(500),
    receipt_number VARCHAR(100),
    remaining_problems_count INT DEFAULT 0
);
```

### الحقول
- **operation_id**: معرف العملية الفريد
- **laptop_id**: معرف الجهاز
- **user_id**: معرف المستخدم الذي قام بالعملية
- **repair_result**: نوع العملية (تحويل مخزني، استلام مخزني، إلغاء تحويل مخزني، إلخ)
- **details**: تفاصيل العملية
- **operation_date**: تاريخ ووقت العملية
- **image_path**: مسار الصورة (اختياري)
- **receipt_number**: رقم الإيصال (اختياري)
- **remaining_problems_count**: عدد المشاكل المتبقية (اختياري)

## أمثلة على الاستخدام

### 1. تسجيل التحويل العادي
```php
// في وظيفة createTransfer
$warehouse_info = $pdo->prepare("
    SELECT w1.warehouse_name as from_warehouse, w2.warehouse_name as to_warehouse
    FROM warehouses w1, warehouses w2
    WHERE w1.warehouse_id = ? AND w2.warehouse_id = ?
");
$warehouse_info->execute([$from_warehouse_id, $to_warehouse_id]);
$warehouses = $warehouse_info->fetch(PDO::FETCH_ASSOC);

$operation_details = "تم تحويل الجهاز من مخزن: {$warehouses['from_warehouse']} إلى مخزن: {$warehouses['to_warehouse']}";
if ($accounting_transfer_number) {
    $operation_details .= " - رقم التحويل المحاسبي: $accounting_transfer_number";
}
if ($notes) {
    $operation_details .= " - ملاحظات: $notes";
}

logOperation($pdo, $laptop_id, $user_id, 'تحويل مخزني', $operation_details);
```

### 2. تسجيل التحويل المحاسبي
```php
// في وظيفة createAccountingTransfer
$operation_details = "تم إنشاء تحويل محاسبي للجهاز من مخزن: {$device['current_warehouse_name']} إلى مخزن مقصود";
if ($accounting_transfer_number) {
    $operation_details .= " - رقم التحويل المحاسبي: $accounting_transfer_number";
}
if ($notes) {
    $operation_details .= " - ملاحظات: $notes";
}

logOperation($pdo, $laptop_id, $user_id, 'تحويل محاسبي', $operation_details);
```

### 3. تسجيل الاستلام
```php
// في وظيفة confirmReceipt
$operation_details = "تم استلام الجهاز في مخزن: $warehouse_name";
if ($accounting_transfer_number) {
    $operation_details .= " - رقم التحويل المحاسبي: $accounting_transfer_number";
}

logOperation($pdo, $laptop_id, $user_id, 'استلام مخزني', $operation_details);
```

## الفوائد

### 1. تتبع شامل
- **تاريخ كامل**: تسجيل جميع العمليات مع التواريخ
- **المستخدمين**: معرفة من قام بكل عملية
- **التفاصيل**: معلومات مفصلة عن كل عملية

### 2. التقارير
- **تقارير الحركة**: تتبع حركة كل جهاز
- **تقارير المستخدمين**: معرفة نشاط كل مستخدم
- **تقارير المخازن**: معرفة العمليات في كل مخزن

### 3. التدقيق
- **مراجعة العمليات**: إمكانية مراجعة جميع العمليات
- **حل المشاكل**: تتبع مصدر أي مشكلة
- **الامتثال**: توثيق كامل للعمليات

## الأمان

### 1. معالجة الأخطاء
- **استمرارية العملية**: عدم توقف العملية الرئيسية في حالة فشل التسجيل
- **سجل الأخطاء**: تسجيل أي أخطاء في سجل النظام
- **التحقق**: التأكد من صحة البيانات قبل التسجيل

### 2. حماية البيانات
- **Prepared Statements**: منع SQL Injection
- **التحقق من الصلاحيات**: التأكد من صلاحيات المستخدم
- **تشفير البيانات**: حماية البيانات الحساسة

## التطوير المستقبلي

### 1. المميزات المقترحة
- **إشعارات فورية**: إشعارات عند تسجيل العمليات
- **تصدير البيانات**: تصدير سجلات العمليات
- **بحث متقدم**: بحث في سجلات العمليات
- **تحليلات**: تحليل أنماط العمليات

### 2. التحسينات التقنية
- **فهرسة**: فهرسة سريعة للبيانات
- **أرشفة**: أرشفة العمليات القديمة
- **نسخ احتياطي**: نسخ احتياطي تلقائي
- **مزامنة**: مزامنة مع أنظمة أخرى

## استكشاف الأخطاء

### 1. إذا لم يتم تسجيل العملية
1. تحقق من وجود جدول `operations`
2. تحقق من صحة البيانات المرسلة
3. راجع سجلات الأخطاء
4. تأكد من صلاحيات قاعدة البيانات

### 2. إذا فشل التسجيل
1. تحقق من اتصال قاعدة البيانات
2. تأكد من صحة SQL
3. راجع رسائل الخطأ
4. تحقق من مساحة التخزين

## الدعم والمساعدة

### للمطورين
- الكود منظم ومعلق عليه
- استخدام أفضل الممارسات
- قابل للتوسع والتطوير
- توثيق شامل للوظائف

### للمستخدمين
- تتبع شامل للعمليات
- تقارير مفصلة
- سهولة الوصول للبيانات
- تحديث فوري للسجلات
