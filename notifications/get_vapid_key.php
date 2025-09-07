<?php
session_start();
require '../db.php';

// التحقق من تسجيل الدخول
if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit;
}
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>الحصول على VAPID Key</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700&display=swap" rel="stylesheet">
    
    <style>
        body { font-family: 'Cairo', sans-serif; }
    </style>
</head>
<body class="bg-gray-100">

<div class="container mx-auto p-4 sm:p-6 lg:p-8">
    
    <!-- رأس الصفحة -->
    <div class="mb-6">
        <h1 class="text-3xl font-bold text-gray-800">🔑 الحصول على VAPID Key</h1>
        <p class="text-gray-500">دليل خطوة بخطوة للحصول على VAPID Key الصحيح من Firebase</p>
    </div>

    <!-- الخطوات -->
    <div class="bg-white rounded-lg shadow p-6 mb-6">
        <h3 class="text-lg font-semibold mb-4">📋 خطوات الحصول على VAPID Key:</h3>
        
        <div class="space-y-4">
            <!-- الخطوة 1 -->
            <div class="flex items-start space-x-4 space-x-reverse">
                <div class="w-8 h-8 bg-blue-500 text-white rounded-full flex items-center justify-center font-bold">1</div>
                <div class="flex-1">
                    <h4 class="font-semibold text-gray-800">انتقل إلى Firebase Console</h4>
                    <p class="text-sm text-gray-600">افتح <a href="https://console.firebase.google.com/" target="_blank" class="text-blue-600 hover:underline">https://console.firebase.google.com/</a></p>
                </div>
            </div>

            <!-- الخطوة 2 -->
            <div class="flex items-start space-x-4 space-x-reverse">
                <div class="w-8 h-8 bg-blue-500 text-white rounded-full flex items-center justify-center font-bold">2</div>
                <div class="flex-1">
                    <h4 class="font-semibold text-gray-800">اختر مشروعك</h4>
                    <p class="text-sm text-gray-600">اختر مشروع "laptop-repair-system"</p>
                </div>
            </div>

            <!-- الخطوة 3 -->
            <div class="flex items-start space-x-4 space-x-reverse">
                <div class="w-8 h-8 bg-blue-500 text-white rounded-full flex items-center justify-center font-bold">3</div>
                <div class="flex-1">
                    <h4 class="font-semibold text-gray-800">انتقل إلى إعدادات المشروع</h4>
                    <p class="text-sm text-gray-600">اضغط على أيقونة الترس (⚙️) بجانب "Project Overview"</p>
                </div>
            </div>

            <!-- الخطوة 4 -->
            <div class="flex items-start space-x-4 space-x-reverse">
                <div class="w-8 h-8 bg-blue-500 text-white rounded-full flex items-center justify-center font-bold">4</div>
                <div class="flex-1">
                    <h4 class="font-semibold text-gray-800">اختر Cloud Messaging</h4>
                    <p class="text-sm text-gray-600">من القائمة الجانبية، اختر "Cloud Messaging"</p>
                </div>
            </div>

            <!-- الخطوة 5 -->
            <div class="flex items-start space-x-4 space-x-reverse">
                <div class="w-8 h-8 bg-blue-500 text-white rounded-full flex items-center justify-center font-bold">5</div>
                <div class="flex-1">
                    <h4 class="font-semibold text-gray-800">ابحث عن Web configuration</h4>
                    <p class="text-sm text-gray-600">في قسم "Web configuration"، ستجد "Web push certificates"</p>
                </div>
            </div>

            <!-- الخطوة 6 -->
            <div class="flex items-start space-x-4 space-x-reverse">
                <div class="w-8 h-8 bg-green-500 text-white rounded-full flex items-center justify-center font-bold">6</div>
                <div class="flex-1">
                    <h4 class="font-semibold text-gray-800">انسخ VAPID Key</h4>
                    <p class="text-sm text-gray-600">انسخ المفتاح العام (Public Key) الذي يبدأ بـ "B"</p>
                </div>
            </div>
        </div>
    </div>

    <!-- مثال VAPID Key -->
    <div class="bg-white rounded-lg shadow p-6 mb-6">
        <h3 class="text-lg font-semibold mb-4">📝 مثال على VAPID Key:</h3>
        <div class="bg-gray-50 p-4 rounded-lg">
            <code class="text-sm font-mono text-gray-800 break-all">
                BEl62iUYgUivxIkv69yViEuiBIa40HI8F7j1Ow09zycdgVq4Z0gK8D-W50ZbT2u8Lx14cO2LpUw2fjmE1yAvic
            </code>
        </div>
        <p class="text-sm text-gray-600 mt-2">VAPID Key يجب أن يبدأ بـ "B" ويحتوي على 87 حرف</p>
    </div>

    <!-- تحديث VAPID Key -->
    <div class="bg-white rounded-lg shadow p-6 mb-6">
        <h3 class="text-lg font-semibold mb-4">🔄 تحديث VAPID Key في الكود:</h3>
        
        <div class="space-y-4">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-2">VAPID Key الجديد:</label>
                <input type="text" 
                       id="vapidKey" 
                       placeholder="أدخل VAPID Key هنا..."
                       class="w-full p-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
            </div>
            
            <button onclick="updateVapidKey()" 
                    class="w-full bg-green-600 text-white py-2 px-4 rounded-lg hover:bg-green-700 transition-colors">
                تحديث VAPID Key
            </button>
        </div>
    </div>

    <!-- معلومات إضافية -->
    <div class="bg-white rounded-lg shadow p-6">
        <h3 class="text-lg font-semibold mb-4">ℹ️ معلومات مهمة:</h3>
        
        <div class="space-y-3 text-sm text-gray-600">
            <div class="flex items-start space-x-2 space-x-reverse">
                <span class="text-blue-500">•</span>
                <span>VAPID Key هو مفتاح عام آمن للاستخدام في الكود</span>
            </div>
            <div class="flex items-start space-x-2 space-x-reverse">
                <span class="text-blue-500">•</span>
                <span>يجب أن يكون VAPID Key من نفس مشروع Firebase</span>
            </div>
            <div class="flex items-start space-x-2 space-x-reverse">
                <span class="text-blue-500">•</span>
                <span>إذا لم تجد VAPID Key، قد تحتاج لإنشاء زوج مفاتيح جديد</span>
            </div>
            <div class="flex items-start space-x-2 space-x-reverse">
                <span class="text-blue-500">•</span>
                <span>VAPID Key يجب أن يبدأ بـ "B" ويحتوي على 87 حرف</span>
            </div>
        </div>
    </div>

    <!-- روابط مفيدة -->
    <div class="bg-white rounded-lg shadow p-6 mt-6">
        <h3 class="text-lg font-semibold mb-4">🔗 روابط مفيدة:</h3>
        
        <div class="space-y-2">
            <a href="https://console.firebase.google.com/" target="_blank" 
               class="block p-3 bg-blue-50 rounded-lg hover:bg-blue-100 transition-colors">
                <span class="font-medium text-blue-800">Firebase Console</span>
                <span class="text-sm text-blue-600 block">إدارة مشروع Firebase</span>
            </a>
            
            <a href="firebase_fixed_test.php" 
               class="block p-3 bg-green-50 rounded-lg hover:bg-green-100 transition-colors">
                <span class="font-medium text-green-800">اختبار Firebase</span>
                <span class="text-sm text-green-600 block">العودة لصفحة الاختبار</span>
            </a>
        </div>
    </div>
</div>

<script>
function updateVapidKey() {
    const vapidKey = document.getElementById('vapidKey').value.trim();
    
    if (!vapidKey) {
        alert('يرجى إدخال VAPID Key');
        return;
    }
    
    if (!vapidKey.startsWith('B') || vapidKey.length !== 87) {
        alert('VAPID Key غير صحيح. يجب أن يبدأ بـ "B" ويحتوي على 87 حرف');
        return;
    }
    
    // حفظ VAPID Key في localStorage
    localStorage.setItem('vapidKey', vapidKey);
    
    alert('تم حفظ VAPID Key بنجاح! يمكنك الآن العودة لصفحة الاختبار');
    
    // إعادة توجيه لصفحة الاختبار
    window.location.href = 'firebase_fixed_test.php';
}

// تحميل VAPID Key المحفوظ
window.addEventListener('load', function() {
    const savedVapidKey = localStorage.getItem('vapidKey');
    if (savedVapidKey) {
        document.getElementById('vapidKey').value = savedVapidKey;
    }
});
</script>

</body>
</html>
