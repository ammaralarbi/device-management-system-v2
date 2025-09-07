# نظام الإشعارات وعرض تفاصيل التحويل

## نظرة عامة
تم تطوير نظام إشعارات متكامل يعمل مع صفحة `warehouse_transfers.php` لعرض تفاصيل التحويلات عند النقر فوق الإشعارات.

## كيفية العمل

### 1. إنشاء الإشعار عند التحويل
عند إنشاء تحويل جديد في `warehouse_accounting_transfers.php`، يتم إنشاء إشعار تلقائياً:

```php
// في warehouse_api.php - وظيفة createAccountingTransfer
$notification_message = "تحويل جديد: جهاز #$laptop_id برقم محاسبي $accounting_transfer_number";
$notification_link = "warehouse_transfers.php?transfer_id=$transfer_id";

$notification_query->execute([
    $notify_user['user_id'],
    $notification_message,
    $notification_link
]);
```

### 2. معالجة transfer_id في warehouse_transfers.php
عند فتح الصفحة مع `transfer_id`، يتم جلب تفاصيل التحويل:

```php
// معالجة عرض تفاصيل التحويل من الإشعار
$selected_transfer_id = $_GET['transfer_id'] ?? null;
$selected_transfer_details = null;

if ($selected_transfer_id) {
    // جلب تفاصيل التحويل المحدد
    $transfer_details_query = $pdo->prepare("
        SELECT wt.*, 
               w1.warehouse_name as from_warehouse_name,
               w1.warehouse_number as from_warehouse_number,
               w2.warehouse_name as to_warehouse_name,
               w2.warehouse_number as to_warehouse_number,
               bl.item_number, bl.serial_number, bl.specs, bl.employee_name,
               u1.username as transfer_user_name,
               u2.username as receive_user_name,
               b1.branch_name as from_branch_name,
               b2.branch_name as to_branch_name
        FROM warehouse_transfers wt
        JOIN warehouses w1 ON wt.from_warehouse_id = w1.warehouse_id
        JOIN warehouses w2 ON wt.to_warehouse_id = w2.warehouse_id
        JOIN branches b1 ON w1.branch_id = b1.branch_id
        JOIN branches b2 ON w2.branch_id = b2.branch_id
        JOIN broken_laptops bl ON wt.laptop_id = bl.laptop_id
        JOIN users u1 ON wt.transfer_user_id = u1.user_id
        LEFT JOIN users u2 ON wt.receive_user_id = u2.user_id
        WHERE wt.transfer_id = ?
    ");
    $transfer_details_query->execute([$selected_transfer_id]);
    $selected_transfer_details = $transfer_details_query->fetch(PDO::FETCH_ASSOC);
}
```

### 3. عرض تفاصيل التحويل
يتم عرض التفاصيل في قسم مخصص أعلى الصفحة:

```html
<!-- عرض تفاصيل التحويل المحدد من الإشعار -->
<?php if ($selected_transfer_details): ?>
<div class="bg-white rounded-xl shadow-lg p-6 mb-8 border-r-4 border-blue-500">
    <!-- معلومات التحويل -->
</div>
<?php endif; ?>
```

## المميزات

### 1. عرض شامل للتحويل
- **رقم التحويل**: عرض رقم التحويل الفريد
- **حالة التحويل**: عرض الحالة مع ألوان مميزة
- **معلومات الجهاز**: رقم الجهاز، رقم الصنف، الرقم التسلسلي، المواصفات، اسم الموظف
- **معلومات التحويل**: المخازن المرسلة والمستلمة، أرقام المخازن، تاريخ التحويل
- **معلومات إضافية**: المستخدمين، رقم التحويل المحاسبي، الملاحظات

### 2. تصميم متجاوب
- **بطاقات منظمة**: تقسيم المعلومات في بطاقات واضحة
- **ألوان مميزة**: ألوان مختلفة لحالات التحويل المختلفة
- **تصميم متجاوب**: يعمل على جميع أحجام الشاشات

### 3. أزرار الإجراءات
- **تحديث الصفحة**: إعادة تحميل الصفحة مع نفس التحويل
- **عرض جميع التحويلات**: العودة لعرض جميع التحويلات

## حالات التحويل

### 1. في الانتظار (pending)
- **اللون**: أصفر
- **المعنى**: التحويل تم إنشاؤه ولم يتم استلامه بعد

### 2. قيد النقل (in_transit)
- **اللون**: أزرق
- **المعنى**: التحويل في طريقه للمخزن المستقبل

### 3. مكتمل (completed)
- **اللون**: أخضر
- **المعنى**: تم استلام التحويل بنجاح

## مثال على الاستخدام

### سيناريو: المستخدم يرى إشعار
1. **المستخدم يرى إشعار**: "تحويل جديد: جهاز #123 برقم محاسبي INV-2024-001"
2. **النقر فوق الإشعار**: يتم توجيه المستخدم إلى `warehouse_transfers.php?transfer_id=456`
3. **عرض التفاصيل**: تظهر صفحة `warehouse_transfers.php` مع تفاصيل التحويل #456
4. **معلومات شاملة**: المستخدم يرى جميع تفاصيل التحويل في قسم مخصص

### رابط الإشعار
```
warehouse_transfers.php?transfer_id=456
```

## قاعدة البيانات

### الجداول المستخدمة
- `warehouse_transfers`: بيانات التحويلات
- `warehouses`: بيانات المخازن
- `branches`: بيانات الفروع
- `broken_laptops`: بيانات الأجهزة
- `users`: بيانات المستخدمين
- `notifications`: بيانات الإشعارات

### الاستعلام الرئيسي
```sql
SELECT wt.*, 
       w1.warehouse_name as from_warehouse_name,
       w1.warehouse_number as from_warehouse_number,
       w2.warehouse_name as to_warehouse_name,
       w2.warehouse_number as to_warehouse_number,
       bl.item_number, bl.serial_number, bl.specs, bl.employee_name,
       u1.username as transfer_user_name,
       u2.username as receive_user_name,
       b1.branch_name as from_branch_name,
       b2.branch_name as to_branch_name
FROM warehouse_transfers wt
JOIN warehouses w1 ON wt.from_warehouse_id = w1.warehouse_id
JOIN warehouses w2 ON wt.to_warehouse_id = w2.warehouse_id
JOIN branches b1 ON w1.branch_id = b1.branch_id
JOIN branches b2 ON w2.branch_id = b2.branch_id
JOIN broken_laptops bl ON wt.laptop_id = bl.laptop_id
JOIN users u1 ON wt.transfer_user_id = u1.user_id
LEFT JOIN users u2 ON wt.receive_user_id = u2.user_id
WHERE wt.transfer_id = ?
```

## الأمان والصلاحيات

### التحقق من الصلاحيات
- **عرض التحويل**: يمكن للمستخدم رؤية التحويلات المرتبطة بمخازنه
- **الصلاحيات**: يتم التحقق من صلاحيات الوصول للمخازن

### حماية البيانات
- **SQL Injection**: استخدام Prepared Statements
- **XSS**: استخدام `htmlspecialchars` لجميع البيانات المعروضة
- **الوصول**: التحقق من صلاحيات المستخدم

## التطوير المستقبلي

### المميزات المقترحة
- **إشعارات فورية**: استخدام WebSocket للإشعارات الفورية
- **تحديث تلقائي**: تحديث حالة التحويل تلقائياً
- **إشعارات متعددة**: دعم أنواع مختلفة من الإشعارات
- **أرشفة الإشعارات**: حفظ سجل الإشعارات

### التحسينات التقنية
- **PWA**: تطبيق ويب تقدمي مع إشعارات
- **Push Notifications**: إشعارات متصفح
- **Email Notifications**: إشعارات بريد إلكتروني
- **SMS Notifications**: إشعارات رسائل نصية

## استكشاف الأخطاء

### إذا لم تظهر تفاصيل التحويل
1. تأكد من وجود `transfer_id` في URL
2. تحقق من صحة رقم التحويل
3. تأكد من صلاحيات الوصول
4. راجع سجلات الأخطاء

### إذا فشل جلب البيانات
1. تحقق من اتصال قاعدة البيانات
2. تأكد من وجود جميع الجداول المطلوبة
3. تحقق من صحة الاستعلام
4. راجع رسائل الخطأ

## الدعم والمساعدة

### للمطورين
- الكود منظم ومعلق عليه
- استخدام أفضل الممارسات
- قابل للتوسع والتطوير
- توثيق شامل للوظائف

### للمستخدمين
- واجهة بسيطة وواضحة
- معلومات شاملة ومفصلة
- سهولة الوصول والاستخدام
- تحديث فوري للبيانات
