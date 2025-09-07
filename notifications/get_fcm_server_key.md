# كيفية الحصول على FCM Server Key

## 🔑 خطوات الحصول على FCM Server Key:

### 1. اذهب إلى Firebase Console
- افتح [Firebase Console](https://console.firebase.google.com/)
- اختر مشروع `laptop-repair-system`

### 2. اذهب إلى Project Settings
- اضغط على ⚙️ (Settings) في الشريط الجانبي
- اختر "Project settings"

### 3. اذهب إلى Service Accounts
- اضغط على تبويب "Service accounts"
- ستجد "Firebase Admin SDK"

### 4. إنشاء Private Key
- اضغط على "Generate new private key"
- اضغط على "Generate key"
- سيتم تحميل ملف JSON

### 5. استخراج Server Key
من ملف JSON المحمل، ستجد:
```json
{
  "type": "service_account",
  "project_id": "laptop-repair-system",
  "private_key_id": "...",
  "private_key": "-----BEGIN PRIVATE KEY-----\n...\n-----END PRIVATE KEY-----\n",
  "client_email": "firebase-adminsdk-fbsvc@laptop-repair-system.iam.gserviceaccount.com",
  "client_id": "...",
  "auth_uri": "https://accounts.google.com/o/oauth2/auth",
  "token_uri": "https://oauth2.googleapis.com/token",
  "auth_provider_x509_cert_url": "https://www.googleapis.com/oauth2/v1/certs",
  "client_x509_cert_url": "..."
}
```

### 6. تحديث notifications_helper.php
```php
// استبدل هذا السطر في notifications_helper.php
define('FCM_SERVER_KEY', 'YOUR_FCM_SERVER_KEY_HERE');

// بـ هذا (استخدم private_key من ملف JSON)
define('FCM_SERVER_KEY', '-----BEGIN PRIVATE KEY-----\n...\n-----END PRIVATE KEY-----\n');
```

## ⚠️ تحذير أمني:
- لا تشارك ملف JSON مع أي شخص
- لا ترفع ملف JSON على GitHub أو أي مكان عام
- استخدم متغيرات البيئة في الإنتاج

## 🔄 طريقة بديلة (أسهل):
يمكنك استخدام Firebase Admin SDK بدلاً من Server Key:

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

## 📝 ملاحظة:
إذا كنت تريد طريقة أبسط، يمكنك استخدام Firebase Admin SDK بدلاً من cURL مع Server Key.
