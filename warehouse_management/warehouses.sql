--
-- =================================================================================
-- استبدال النظام بالكامل - التحويلات بين المخازن فقط
-- =================================================================================

-- 1. جدول الفروع
CREATE TABLE `branches` (
  `branch_id` int(11) NOT NULL AUTO_INCREMENT,
  `branch_name` varchar(100) NOT NULL COMMENT 'اسم الفرع',
  `branch_code` varchar(10) NOT NULL COMMENT 'رمز الفرع',
  `location` varchar(200) DEFAULT NULL COMMENT 'موقع الفرع',
  `manager_id` int(11) DEFAULT NULL COMMENT 'مدير الفرع',
  `status` enum('active','inactive') DEFAULT 'active' COMMENT 'حالة الفرع',
  `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`branch_id`),
  UNIQUE KEY `branch_name` (`branch_name`),
  UNIQUE KEY `branch_code` (`branch_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='جدول الفروع';

-- 2. جدول المخازن المرتبط بالفروع
CREATE TABLE `warehouses` (
  `warehouse_id` int(11) NOT NULL AUTO_INCREMENT,
  `warehouse_number` int(11) NOT NULL COMMENT 'رقم المخزن (مثل 165, 166, 111, إلخ)',
  `warehouse_name` varchar(100) NOT NULL COMMENT 'اسم المخزن',
  `warehouse_type` enum('repair','sales','scrap') NOT NULL COMMENT 'نوع المخزن: اصلاح، مبيعات، تشليح',
  `branch_id` int(11) NOT NULL COMMENT 'معرف الفرع (مرتبط بجدول branches)',
  `manager_name` varchar(100) DEFAULT NULL COMMENT 'اسم مدير المخزن',
  `location` varchar(200) DEFAULT NULL COMMENT 'موقع المخزن',
  `status` enum('active','inactive') DEFAULT 'active' COMMENT 'حالة المخزن',
  `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`warehouse_id`),
  UNIQUE KEY `warehouse_number` (`warehouse_number`),
  KEY `branch_id` (`branch_id`),
  KEY `warehouse_type` (`warehouse_type`),
  CONSTRAINT `fk_warehouses_branch` FOREIGN KEY (`branch_id`) REFERENCES `branches` (`branch_id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='جدول المخازن المرتبط بالفروع';

-- 3. جدول صلاحيات الموظفين على المخازن
CREATE TABLE `warehouse_permissions` (
  `permission_id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL COMMENT 'معرف الموظف (مرتبط بجدول users)',
  `warehouse_id` int(11) NOT NULL COMMENT 'معرف المخزن (مرتبط بجدول warehouses)',
  `permission_type` enum('transfer_from','transfer_to','both') NOT NULL DEFAULT 'both' COMMENT 'نوع الصلاحية: تحويل من، تحويل إلى، أو كلاهما',
  `status` enum('active','inactive') DEFAULT 'active' COMMENT 'حالة الصلاحية',
  `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`permission_id`),
  UNIQUE KEY `user_warehouse_permission` (`user_id`, `warehouse_id`),
  KEY `warehouse_id` (`warehouse_id`),
  CONSTRAINT `fk_warehouse_permissions_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_warehouse_permissions_warehouse` FOREIGN KEY (`warehouse_id`) REFERENCES `warehouses` (`warehouse_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='جدول صلاحيات الموظفين على المخازن';

-- 4. إدخال بيانات الفروع
INSERT INTO `branches` (`branch_name`, `branch_code`, `location`) VALUES
('المازن', 'MZN', 'المازن - المقر الرئيسي'),
('المتجر', 'STORE', 'المتجر - فرع صنعاء'),
('الحكمة', 'HIKMA', 'الحكمة - فرع صنعاء'),
('المازن-الحديدة', 'HODEIDA', 'المازن الحديدة  - فرع الحديدة'),
('المازن-عدن', 'ADEN', 'عدن - فرع عدن'),
('عدن نون', 'NOON', 'نون - فرع عدن');

-- 5. إدخال بيانات المخازن المرتبطة بالفروع
INSERT INTO `warehouses` (`warehouse_number`, `warehouse_name`, `warehouse_type`, `branch_id`, `manager_name`, `location`) VALUES
-- مخازن الإصلاح (2 مخازن في المازن)


(165, 'مخزن الإصلاح - مصطفى', 'repair', 1, 'مصطفى', 'المازن - الطابق الثاني'),
(166, 'مخزن الإصلاح - مروان', 'repair', 1, 'مروان', 'المازن - الطابق الثالث'),

-- مخازن المبيعات (6 مخازن بحسب الفروع)
(111, 'مخزن المبيعات - المازن', 'sales', 1, 'مدير المازن', 'المازن - الطابق الأرضي'),
(203, 'مخزن المبيعات - المتجر', 'sales', 2, 'مدير المتجر', 'المتجر - الطابق الأرضي'),
(261, 'مخزن المبيعات - الحكمة', 'sales', 3, 'مدير الحكمة', 'الحكمة - الطابق الأرضي'),
(401, 'مخزن المبيعات - الحديدة', 'sales', 4, 'مدير الحديدة', 'الحديدة - الطابق الأرضي'),
(301, 'مخزن المبيعات - عدن', 'sales', 5, 'مدير عدن', 'عدن - الطابق الأرضي'),
(112, 'مخزن المبيعات - اليماني', 'sales', 6, 'مدير اليماني', 'اليماني - الطابق الأرضي'),

-- مخازن التشليح (2 مخازن في المازن)
(161, 'مخزن التشليح - احمد فواد', 'scrap', 1, 'احمد فواد', 'المازن - الطابق السفلي'),
(163, 'مخزن التشليح - الخضر', 'scrap', 1, 'الخضر', 'المازن - الطابق السفلي');

-- 6. إدخال صلاحيات الموظفين على المخازن (مثال)
INSERT INTO `warehouse_permissions` (`user_id`, `warehouse_id`, `permission_type`) VALUES
-- مصطفى حميد يمكنه التحويل من مخزن الإصلاح 165
(9, 1, 'transfer_from'),
-- مروان يمكنه التحويل من مخزن الإصلاح 166  
(32, 2, 'transfer_from'),
-- عمار يمكنه التحويل من وإلى مخزن المبيعات 111
(20, 3, 'both'),
-- احمد فواد يمكنه التحويل من وإلى مخزن المبيعات 203
(40, 4, 'both'),
-- حمزة الحكمة يمكنه التحويل من وإلى مخزن المبيعات 261
(27, 5, 'both'),
-- حمدي الحديدة يمكنه التحويل من وإلى مخزن المبيعات 401
(23, 6, 'both'),
-- بسام عدن يمكنه التحويل من وإلى مخزن المبيعات 301
(24, 7, 'both'),
-- اسعد نيو يمكنه التحويل من وإلى مخزن المبيعات 112
(25, 8, 'both'),
-- الخضر يمكنه التحويل من وإلى مخزن التشليح 161
(26, 9, 'both'),
-- احمد فواد يمكنه التحويل من وإلى مخزن التشليح 163
(40, 10, 'both');

-- 7. استبدال جدول inventory_transfers بالكامل مع الأعمدة الجديدة
DROP TABLE IF EXISTS `inventory_transfers`;
CREATE TABLE `warehouse_transfers` (
  `transfer_id` int(11) NOT NULL AUTO_INCREMENT,
  `laptop_id` int(11) NOT NULL COMMENT 'معرف الجهاز (مرتبط بجدول broken_laptops)',
  `from_warehouse_id` int(11) NOT NULL COMMENT 'المخزن المصدر',
  `to_warehouse_id` int(11) NOT NULL COMMENT 'المخزن المقصد',
  `accounting_transfer_number` varchar(100) DEFAULT NULL COMMENT 'رقم التحويل المصدر من النظام المحاسبي',
  `transfer_date` timestamp DEFAULT CURRENT_TIMESTAMP COMMENT 'تاريخ ووقت التحويل',
  `transfer_user_id` int(11) NOT NULL COMMENT 'المستخدم المحول (مرتبط بجدول users)',
  `receive_user_id` int(11) DEFAULT NULL COMMENT 'المستخدم المستلم (مرتبط بجدول users)',
  `is_received` tinyint(1) DEFAULT 0 COMMENT 'هل تم الاستلام؟',
  `receive_date` timestamp NULL DEFAULT NULL COMMENT 'تاريخ ووقت الاستلام',
  `transfer_status` enum('pending','in_transit','received','cancelled') DEFAULT 'pending' COMMENT 'حالة التحويل',
  `notes` text DEFAULT NULL COMMENT 'ملاحظات',
  `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`transfer_id`),
  KEY `laptop_id` (`laptop_id`),
  KEY `from_warehouse_id` (`from_warehouse_id`),
  KEY `to_warehouse_id` (`to_warehouse_id`),
  KEY `transfer_user_id` (`transfer_user_id`),
  KEY `receive_user_id` (`receive_user_id`),
  KEY `transfer_status` (`transfer_status`),
  KEY `accounting_transfer_number` (`accounting_transfer_number`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='جدول التحويلات بين المخازن مع ربط النظام المحاسبي';

-- 8. إضافة Foreign Keys
ALTER TABLE `warehouse_transfers`
ADD CONSTRAINT `fk_warehouse_transfers_laptop` FOREIGN KEY (`laptop_id`) REFERENCES `broken_laptops` (`laptop_id`) ON DELETE CASCADE,
ADD CONSTRAINT `fk_warehouse_transfers_from_warehouse` FOREIGN KEY (`from_warehouse_id`) REFERENCES `warehouses` (`warehouse_id`) ON DELETE RESTRICT,
ADD CONSTRAINT `fk_warehouse_transfers_to_warehouse` FOREIGN KEY (`to_warehouse_id`) REFERENCES `warehouses` (`warehouse_id`) ON DELETE RESTRICT,
ADD CONSTRAINT `fk_warehouse_transfers_transfer_user` FOREIGN KEY (`transfer_user_id`) REFERENCES `users` (`user_id`) ON DELETE RESTRICT,
ADD CONSTRAINT `fk_warehouse_transfers_receive_user` FOREIGN KEY (`receive_user_id`) REFERENCES `users` (`user_id`) ON DELETE RESTRICT;

-- 9. إضافة Indexes
CREATE INDEX `idx_warehouse_transfers_status` ON `warehouse_transfers` (`transfer_status`, `is_received`);
CREATE INDEX `idx_warehouse_transfers_warehouse` ON `warehouse_transfers` (`from_warehouse_id`, `to_warehouse_id`);
CREATE INDEX `idx_warehouse_transfers_accounting` ON `warehouse_transfers` (`accounting_transfer_number`);
CREATE INDEX `idx_warehouse_transfers_dates` ON `warehouse_transfers` (`transfer_date`, `receive_date`);

-- 10. Trigger لتحديث فرع الجهاز عند التحويل
DELIMITER $$
CREATE TRIGGER `update_laptop_branch_on_warehouse_transfer` 
AFTER UPDATE ON `warehouse_transfers` 
FOR EACH ROW 
BEGIN
    IF NEW.is_received = 1 AND NEW.transfer_status = 'received' THEN
        -- تحديث فرع الجهاز في جدول broken_laptops
        UPDATE broken_laptops bl
        JOIN warehouses w ON w.warehouse_id = NEW.to_warehouse_id
        JOIN branches b ON b.branch_id = w.branch_id
        SET bl.branch_name = b.branch_name
        WHERE bl.laptop_id = NEW.laptop_id;
    END IF;
END$$
DELIMITER ;

-- 11. Trigger لمنع التحويلات المتعددة
DELIMITER $$
CREATE TRIGGER `prevent_multiple_warehouse_transfers` 
BEFORE INSERT ON `warehouse_transfers` 
FOR EACH ROW 
BEGIN
    DECLARE v_count INT;
    
    -- تحقق إذا الجهاز عنده تحويل مفتوح
    SELECT COUNT(*)
    INTO v_count
    FROM warehouse_transfers
    WHERE laptop_id = NEW.laptop_id
      AND transfer_status IN ('pending', 'in_transit');

    -- لو موجود تحويل غير مستلم → منع الإدخال
    IF v_count > 0 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'لا يمكن تحويل الجهاز مرتين قبل الاستلام.';
    END IF;
END$$
DELIMITER ;

-- 12. Trigger لتسجيل وقت التحديث
DELIMITER $$
CREATE TRIGGER `update_warehouse_transfers_timestamp` 
BEFORE UPDATE ON `warehouse_transfers` 
FOR EACH ROW 
BEGIN
    SET NEW.updated_at = CURRENT_TIMESTAMP;
END$$
DELIMITER ;

-- 13. Trigger للتحقق من صلاحيات المستخدم
DELIMITER $$
CREATE TRIGGER `check_user_warehouse_permissions` 
BEFORE INSERT ON `warehouse_transfers` 
FOR EACH ROW 
BEGIN
    DECLARE v_has_permission INT DEFAULT 0;
    
    -- التحقق من صلاحية المستخدم على المخزن المصدر
    SELECT COUNT(*)
    INTO v_has_permission
    FROM warehouse_permissions wp
    WHERE wp.user_id = NEW.transfer_user_id
      AND wp.warehouse_id = NEW.from_warehouse_id
      AND wp.permission_type IN ('transfer_from', 'both')
      AND wp.status = 'active';
    
    -- إذا لم يكن لديه صلاحية
    IF v_has_permission = 0 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'المستخدم ليس لديه صلاحية للتحويل من هذا المخزن.';
    END IF;
END$$
DELIMITER ;

-- 14. جدول سجل التحويلات (Audit Log)
CREATE TABLE `warehouse_transfer_logs` (
  `log_id` int(11) NOT NULL AUTO_INCREMENT,
  `transfer_id` int(11) NOT NULL COMMENT 'معرف التحويل',
  `action_type` enum('created','updated','received','cancelled') NOT NULL COMMENT 'نوع العملية',
  `action_date` timestamp DEFAULT CURRENT_TIMESTAMP COMMENT 'تاريخ العملية',
  `user_id` int(11) NOT NULL COMMENT 'المستخدم الذي قام بالعملية',
  `old_values` text DEFAULT NULL COMMENT 'القيم القديمة (JSON)',
  `new_values` text DEFAULT NULL COMMENT 'القيم الجديدة (JSON)',
  `notes` text DEFAULT NULL COMMENT 'ملاحظات',
  PRIMARY KEY (`log_id`),
  KEY `transfer_id` (`transfer_id`),
  KEY `action_type` (`action_type`),
  KEY `action_date` (`action_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='سجل عمليات التحويلات';

-- 15. Trigger لتسجيل سجل التحويلات
DELIMITER $$
CREATE TRIGGER `log_warehouse_transfer_actions` 
AFTER INSERT ON `warehouse_transfers` 
FOR EACH ROW 
BEGIN
    INSERT INTO warehouse_transfer_logs (
        transfer_id, 
        action_type, 
        user_id, 
        new_values, 
        notes
    ) VALUES (
        NEW.transfer_id,
        'created',
        NEW.transfer_user_id,
        JSON_OBJECT(
            'laptop_id', NEW.laptop_id,
            'from_warehouse_id', NEW.from_warehouse_id,
            'to_warehouse_id', NEW.to_warehouse_id,
            'accounting_transfer_number', NEW.accounting_transfer_number,
            'transfer_status', NEW.transfer_status
        ),
        'إنشاء تحويل جديد'
    );
END$$
DELIMITER ;

-- 16. Trigger لتسجيل تحديثات التحويل
DELIMITER $$
CREATE TRIGGER `log_warehouse_transfer_updates` 
AFTER UPDATE ON `warehouse_transfers` 
FOR EACH ROW 
BEGIN
    DECLARE v_action_type VARCHAR(20);
    
    -- تحديد نوع العملية
    IF NEW.is_received = 1 AND OLD.is_received = 0 THEN
        SET v_action_type = 'received';
    ELSE
        SET v_action_type = 'updated';
    END IF;
    
    INSERT INTO warehouse_transfer_logs (
        transfer_id, 
        action_type, 
        user_id, 
        old_values, 
        new_values, 
        notes
    ) VALUES (
        NEW.transfer_id,
        v_action_type,
        COALESCE(NEW.receive_user_id, NEW.transfer_user_id),
        JSON_OBJECT(
            'laptop_id', OLD.laptop_id,
            'from_warehouse_id', OLD.from_warehouse_id,
            'to_warehouse_id', OLD.to_warehouse_id,
            'transfer_status', OLD.transfer_status,
            'is_received', OLD.is_received
        ),
        JSON_OBJECT(
            'laptop_id', NEW.laptop_id,
            'from_warehouse_id', NEW.from_warehouse_id,
            'to_warehouse_id', NEW.to_warehouse_id,
            'transfer_status', NEW.transfer_status,
            'is_received', NEW.is_received
        ),
        CASE 
            WHEN v_action_type = 'received' THEN 'تم استلام التحويل'
            ELSE 'تم تحديث التحويل'
        END
    );
END$$
DELIMITER ;

 6. إدخال صلاحيات الموظفين على المخازن حسب المستخدمين الموجودين
INSERT INTO `warehouse_permissions` (`user_id`, `warehouse_id`, `permission_type`) VALUES
-- مصطفى حميد (user_id: 9) - مدير المازن
(9, 1, 'both'),           -- يمكنه التحويل من وإلى مخزن الإصلاح - مصطفى (165)
(9, 2, 'both'),           -- يمكنه التحويل من وإلى مخزن الإصلاح - مروان (166)
(9, 3, 'both'),           -- يمكنه التحويل من وإلى مخزن المبيعات - المازن (111)
(9, 7, 'both'),           -- يمكنه التحويل من وإلى مخزن التشليح - احمد فواد (161)
(9, 8, 'both'),           -- يمكنه التحويل من وإلى مخزن التشليح - الخضر (163)

-- عمار (user_id: 20) - أمين مخزن المتجر
(20, 4, 'both'),          -- يمكنه التحويل من وإلى مخزن المبيعات - المتجر (203)

-- حمزة الحكمة (user_id: 27) - أمين مخزن الحكمة
(27, 5, 'both'),          -- يمكنه التحويل من وإلى مخزن المبيعات - الحكمة (261)

-- حمدي الحديدة (user_id: 23) - أمين مخزن الحديدة
(23, 6, 'both'),          -- يمكنه التحويل من وإلى مخزن المبيعات - الحديدة (401)

-- بسام عدن (user_id: 24) - أمين مخزن عدن
(24, 7, 'both'),          -- يمكنه التحويل من وإلى مخزن المبيعات - عدن (301)

-- مروان (user_id: 32) - مندوب مبيعات الحكمة
(32, 5, 'transfer_to'),   -- يمكنه التحويل إلى مخزن المبيعات - الحكمة (261)

-- احمد فواد (user_id: 40) - فني
(40, 1, 'transfer_to'),   -- يمكنه التحويل إلى مخزن الإصلاح - مصطفى (165)
(40, 2, 'transfer_to'),   -- يمكنه التحويل إلى مخزن الإصلاح - مروان (166)
(40, 7, 'transfer_to'),   -- يمكنه التحويل إلى مخزن التشليح - احمد فواد (161)
(40, 8, 'transfer_to');   -- يمكنه التحويل إلى مخزن التشليح - الخضر (163)
