# كيفية الحصول على Legacy Server Key

## 🔑 المشكلة:
FCM Server Key يجب أن يكون **Legacy Server Key** وليس Private Key من Service Account.

## 📋 خطوات الحصول على Legacy Server Key:

### 1. اذهب إلى Firebase Console
- افتح [Firebase Console](https://console.firebase.google.com/)
- اختر مشروع `laptop-repair-system`

### 2. اذهب إلى Project Settings
- اضغط على ⚙️ (Settings) في الشريط الجانبي
- اختر "Project settings"

### 3. اذهب إلى Cloud Messaging
- اضغط على تبويب "Cloud Messaging"
- ستجد قسم "Cloud Messaging API (Legacy)"

### 4. تفعيل Legacy API
- إذا كان "Cloud Messaging API (Legacy)" معطل، فعّله
- اضغط على "Enable" أو "تفعيل"

### 5. الحصول على Server Key
- بعد التفعيل، ستجد "Server key" في نفس القسم
- انسخ Server Key (يبدأ عادة بـ `AAAA...`)

### 6. تحديث notifications_helper.php
```php
define('FCM_SERVER_KEY', 'AAAA...your_legacy_server_key_here');
```

## ⚠️ ملاحظة مهمة:
- Legacy Server Key يبدأ بـ `AAAA...`
- Private Key يبدأ بـ `-----BEGIN PRIVATE KEY-----`
- نحتاج Legacy Server Key وليس Private Key

## 🔄 إذا لم تجد Legacy Server Key:

### الطريقة البديلة - استخدام Firebase Admin SDK:
```php
// في notifications_helper.php
require_once 'vendor/autoload.php';

use Kreait\Firebase\Factory;
use Kreait\Firebase\Messaging\CloudMessage;
use Kreait\Firebase\Messaging\Notification;

$factory = (new Factory)
    ->withServiceAccount('path/to/your/service-account-key.json');

$messaging = $factory->createMessaging();
```

## 📝 مثال على Legacy Server Key:
```
AAAA1234567890:APA91bH... (طويل جداً)
```

## 🎯 النتيجة المتوقعة:
بعد وضع Legacy Server Key الصحيح، ستعمل الإشعارات بشكل طبيعي.
