-- إنشاء جدول FCM Tokens للإشعارات حتى لو كان المتصفح مغلق
CREATE TABLE IF NOT EXISTS `fcm_tokens` (
  `token_id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `token` varchar(500) NOT NULL,
  `device_type` varchar(50) DEFAULT 'web',
  `browser` varchar(100) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `last_used` timestamp NULL DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  PRIMARY KEY (`token_id`),
  UNIQUE KEY `unique_user_token` (`user_id`, `token`),
  KEY `user_id` (`user_id`),
  KEY `token` (`token`),
  KEY `is_active` (`is_active`),
  FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- تحديث جدول notifications لإضافة حقول جديدة
ALTER TABLE `notifications` 
ADD COLUMN IF NOT EXISTS `notification_type` enum('fcm','browser','email','sms') DEFAULT 'fcm',
ADD COLUMN IF NOT EXISTS `priority` enum('low','normal','high','urgent') DEFAULT 'normal',
ADD COLUMN IF NOT EXISTS `data` text DEFAULT NULL,
ADD COLUMN IF NOT EXISTS `sent_at` timestamp NULL DEFAULT NULL,
ADD COLUMN IF NOT EXISTS `delivered_at` timestamp NULL DEFAULT NULL;

-- إنشاء جدول سجل الإشعارات المرسلة
CREATE TABLE IF NOT EXISTS `notification_logs` (
  `log_id` int(11) NOT NULL AUTO_INCREMENT,
  `sent_by_user_id` int(11) NOT NULL,
  `send_type` enum('broadcast','branch','permission','individual','fcm_test') NOT NULL,
  `title` varchar(255) NOT NULL,
  `message` text NOT NULL,
  `link` varchar(500) DEFAULT NULL,
  `recipients_count` int(11) NOT NULL DEFAULT 0,
  `success_count` int(11) NOT NULL DEFAULT 0,
  `failed_count` int(11) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`log_id`),
  KEY `sent_by_user_id` (`sent_by_user_id`),
  KEY `created_at` (`created_at`),
  KEY `send_type` (`send_type`),
  FOREIGN KEY (`sent_by_user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
