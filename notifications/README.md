# نظام الإشعارات المتكامل - يعمل حتى لو كان المتصفح مغلق

## 🎯 المميزات الرئيسية

- ✅ **إشعارات FCM**: تعمل حتى لو كان المتصفح مغلق
- ✅ **إشعارات مع الصوت**: مثل التطبيقات تماماً
- ✅ **إرسال للجميع**: مثل الواتساب
- ✅ **إرسال حسب الفرع أو الصلاحيات**
- ✅ **إشعارات عاجلة**: مع أولوية عالية
- ✅ **سجل كامل**: للإشعارات المرسلة
- ✅ **إحصائيات فورية**: معدل التسليم

## 📁 هيكل الملفات

```
notifications/
├── setup_database.sql          # إعداد قاعدة البيانات
├── firebase-config.js          # إعدادات Firebase
├── test.php                    # صفحة اختبار الإشعارات
└── README.md                   # هذا الملف

firebase-messaging-sw.js        # Service Worker (في الجذر)
notifications_helper.php        # مكتبة الإشعارات (في الجذر)
```

## 🚀 خطوات الإعداد

### 1. إعداد Firebase

1. اذهب إلى [Firebase Console](https://console.firebase.google.com/)
2. أنشئ مشروع جديد أو استخدم مشروع موجود
3. فعّل **Cloud Messaging**
4. احصل على:
   - `apiKey`
   - `authDomain`
   - `projectId`
   - `storageBucket`
   - `messagingSenderId`
   - `appId`
   - `vapidKey` (من Cloud Messaging > Web Push certificates)
   - `FCM_SERVER_KEY` (من Project Settings > Cloud Messaging)

### 2. تحديث الإعدادات

#### في `firebase-messaging-sw.js`:
```javascript
const firebaseConfig = {
    apiKey: "AIzaSyCO43nELGbIQiFnRfNH91eX1vq4CUp-FK4",
    authDomain: "laptop-repair-system.firebaseapp.com",
    projectId: "laptop-repair-system",
    storageBucket: "laptop-repair-system.firebasestorage.app",
    messagingSenderId: "830039624562",
    appId: "1:830039624562:web:24882a1285352fee6e6beb",
    measurementId: "G-DLC11P1D3C"
};
```

#### في `notifications_helper.php`:
```php
define('FCM_SERVER_KEY', 'YOUR_FCM_SERVER_KEY_HERE'); // احصل على Server Key من Firebase Console
```

#### في `notifications/test.php`:
```javascript
const firebaseConfig = {
    apiKey: "AIzaSyCO43nELGbIQiFnRfNH91eX1vq4CUp-FK4",
    authDomain: "laptop-repair-system.firebaseapp.com",
    projectId: "laptop-repair-system",
    storageBucket: "laptop-repair-system.firebasestorage.app",
    messagingSenderId: "830039624562",
    appId: "1:830039624562:web:24882a1285352fee6e6beb",
    measurementId: "G-DLC11P1D3C"
};

const token = await getToken(messaging, {
    vapidKey: 'BDwW5BTszRwGBNswY84zreFDQBQSXH51XEJc_CG_F--sPm9zk780pibsGIumr1VIll1bnsXnILRJJy0WHuOs7L4'
});
```

### 3. إعداد قاعدة البيانات

```sql
-- تشغيل ملف setup_database.sql
source notifications/setup_database.sql;
```

### 4. رفع الملفات

- ضع `firebase-messaging-sw.js` في الجذر الرئيسي للموقع
- ضع `notifications_helper.php` في الجذر الرئيسي
- ضع مجلد `notifications/` في الجذر الرئيسي

## 🧪 كيفية الاختبار

### 1. افتح صفحة الاختبار
```
http://your-domain.com/notifications/test.php
```

### 2. خطوات الاختبار
1. **تهيئة FCM**: اضغط على "تهيئة FCM"
2. **اختبار بسيط**: اضغط على "إرسال إشعار بسيط"
3. **اختبار عاجل**: اضغط على "إرسال إشعار عاجل"
4. **اختبار للجميع**: اضغط على "إرسال للجميع"

### 3. اختبار المتصفح مغلق
1. أرسل إشعار
2. أغلق المتصفح تماماً
3. يجب أن تصل الإشعارات حتى لو كان المتصفح مغلق

## 📱 أنواع الإشعارات

### 1. إشعارات عادية
```php
send_fcm_notification($pdo, $user_id, 'عنوان', 'رسالة', 'رابط', [], 'normal');
```

### 2. إشعارات عاجلة
```php
send_fcm_notification($pdo, $user_id, 'عنوان عاجل', 'رسالة عاجلة', 'رابط', [], 'urgent');
```

### 3. إرسال للجميع
```php
send_broadcast_notification($pdo, 'عنوان للجميع', 'رسالة للجميع', 'رابط', [], 'normal');
```

### 4. إرسال حسب الفرع
```php
send_branch_notification($pdo, 'اسم الفرع', 'عنوان', 'رسالة', 'رابط', 'normal');
```

### 5. إرسال حسب الصلاحيات
```php
send_permission_notification($pdo, ['admin', 'manager'], 'عنوان', 'رسالة', 'رابط', 'normal');
```

## 🔧 API Endpoints

### 1. حفظ FCM Token
```
POST /api_handler.php?action=save_fcm_token
Body: {"token": "fcm_token_here"}
```

### 2. اختبار FCM
```
POST /api_handler.php?action=test_fcm_notification
Body: {"title": "عنوان", "message": "رسالة", "user_id": 123}
```

### 3. إرسال للجميع
```
POST /api_handler.php?action=test_broadcast_notification
Body: {"title": "عنوان", "message": "رسالة"}
```

### 4. إرسال مخصص
```
POST /api_handler.php?action=send_notification
Body: {
    "send_type": "broadcast|branch|permission|individual",
    "title": "عنوان",
    "message": "رسالة",
    "link": "رابط",
    "priority": "low|normal|high|urgent"
}
```

## 🎵 إعداد الأصوات

### 1. إنشاء مجلد الأصوات
```
notifications/sounds/
├── notification.mp3    # صوت الإشعار العادي
├── urgent.mp3         # صوت الإشعار العاجل
├── high.mp3           # صوت الإشعار المهم
└── low.mp3            # صوت الإشعار المنخفض
```

### 2. تنسيقات الصوت المدعومة
- MP3 (مفضل)
- WAV
- OGG

## 📊 الإحصائيات

### 1. إحصائيات المستخدم
```php
$stats = get_notification_stats($pdo, $user_id);
// Returns: ['total' => 10, 'unread' => 3, 'today' => 2]
```

### 2. إحصائيات الإرسال
```php
$result = send_broadcast_notification($pdo, $title, $message);
// Returns: ['success' => true, 'sent_to' => 5, 'total_users' => 6, 'failed' => 1]
```

## 🛠️ استكشاف الأخطاء

### 1. الإشعارات لا تصل
- ✅ تأكد من إعدادات Firebase
- ✅ تأكد من FCM_SERVER_KEY
- ✅ تأكد من VAPID Key
- ✅ تأكد من إذن الإشعارات في المتصفح

### 2. Service Worker لا يعمل
- ✅ تأكد من وجود `firebase-messaging-sw.js` في الجذر
- ✅ تأكد من دعم المتصفح لـ Service Workers
- ✅ راجع Console للأخطاء

### 3. FCM Token لا يتم حفظه
- ✅ تأكد من وجود جدول `fcm_tokens`
- ✅ تأكد من صلاحيات قاعدة البيانات
- ✅ راجع سجلات الأخطاء

## 🔒 الأمان

### 1. حماية FCM Server Key
- لا تشارك FCM Server Key في الكود المصدري
- استخدم متغيرات البيئة
- قم بتحديث المفاتيح دورياً

### 2. التحقق من الصلاحيات
- تأكد من التحقق من صلاحيات المستخدم
- استخدم Prepared Statements
- قم بتشفير البيانات الحساسة

## 📈 التطوير المستقبلي

### 1. مميزات مقترحة
- [ ] إشعارات البريد الإلكتروني
- [ ] إشعارات SMS
- [ ] إشعارات WhatsApp
- [ ] جدولة الإشعارات
- [ ] قوالب الإشعارات
- [ ] إحصائيات متقدمة

### 2. تحسينات تقنية
- [ ] WebSocket للإشعارات الفورية
- [ ] PWA (Progressive Web App)
- [ ] إشعارات Rich Media
- [ ] تتبع معدل الفتح
- [ ] A/B Testing للإشعارات

## 📞 الدعم

### للمطورين
- الكود منظم ومعلق عليه
- استخدام أفضل الممارسات
- قابل للتوسع والتطوير
- توثيق شامل للوظائف

### للمستخدمين
- واجهة بسيطة وواضحة
- إشعارات فورية وموثوقة
- سهولة الاستخدام
- دعم جميع المتصفحات الحديثة

## 🎉 النتيجة النهائية

بعد تطبيق هذا النظام ستحصل على:

1. **✅ إشعارات تعمل حتى لو كان المتصفح مغلق**
2. **✅ إشعارات مع الصوت مثل التطبيقات**
3. **✅ إرسال للجميع مثل الواتساب**
4. **✅ نظام متكامل وموثوق**
5. **✅ إحصائيات شاملة**
6. **✅ سهولة الاستخدام**

---

**ملاحظة**: تأكد من تحديث جميع إعدادات Firebase قبل الاستخدام!
