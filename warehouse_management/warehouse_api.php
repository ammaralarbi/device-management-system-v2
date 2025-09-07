<?php
session_start();
require '../db.php';

// =================================================================================
// الحماية والصلاحيات
// =================================================================================
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'غير مصرح']);
    exit;
}

$user_id = $_SESSION['user_id'];
$user_permissions = $_SESSION['permissions'];

// =================================================================================
// دالة مساعدة لتسجيل العمليات في جدول operations
// =================================================================================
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

// =================================================================================
// معالجة الطلبات
// =================================================================================
$action = $_POST['action'] ?? $_GET['action'] ?? '';

switch ($action) {
    case 'create_transfer':
        createTransfer($pdo, $user_id);
        break;
        
    case 'confirm_receipt':
        confirmReceipt($pdo, $user_id);
        break;
        
    case 'cancel_transfer':
        cancelTransfer($pdo, $user_id);
        break;
        
    case 'get_warehouse_devices':
        getWarehouseDevices($pdo, $user_id);
        break;
        
    case 'get_transfer_details':
        getTransferDetails($pdo, $user_id);
        break;
        
    case 'create_warehouse':
        createWarehouse($pdo, $user_permissions);
        break;
        
    case 'update_warehouse':
        updateWarehouse($pdo, $user_permissions);
        break;
        
    case 'delete_warehouse':
        deleteWarehouse($pdo, $user_permissions);
        break;
        
    case 'get_warehouse_stats':
        getWarehouseStats($pdo, $user_id);
        break;
        
    case 'create_branch':
        createBranch($pdo, $user_permissions);
        break;
        
    case 'update_branch':
        updateBranch($pdo, $user_permissions);
        break;
        
    case 'delete_branch':
        deleteBranch($pdo, $user_permissions);
        break;
        
    case 'get_branch_details':
        getBranchDetails($pdo, $user_permissions);
        break;
        
    case 'get_branches':
        getBranches($pdo, $user_permissions);
        break;
        
    case 'get_warehouse_details':
        getWarehouseDetails($pdo, $user_permissions);
        break;
        
    case 'add_permission':
        addWarehousePermission($pdo, $user_permissions);
        break;
        
    case 'update_permission':
        updateWarehousePermission($pdo, $user_permissions);
        break;
        
    case 'delete_permission':
        deleteWarehousePermission($pdo, $user_permissions);
        break;
        
    case 'get_pending_notifications':
        getPendingNotifications($pdo, $user_id);
        break;
        
    case 'get_warehouse_by_branch':
        getWarehousesByBranch($pdo, $user_permissions);
        break;
        
    case 'create_accounting_transfer':
        createAccountingTransfer($pdo, $user_id);
        break;
        
    case 'get_time_report':
        getTimeReport($pdo, $user_permissions);
        break;
        
    case 'get_transfer_details':
        getTransferDetailsForReceive($pdo, $user_id);
        break;
        
    case 'get_transfer_devices':
        getTransferDevices($pdo, $user_id);
        break;
        
    case 'update_transfer':
        updateTransfer($pdo, $user_id);
        break;
        
    case 'receive_bulk_transfer':
        receiveBulkTransfer($pdo, $user_id);
        break;
        
    case 'request_transfer_edit':
        requestTransferEdit($pdo, $user_id);
        break;
        
    case 'get_warehouse_stats':
        getWarehouseStats($pdo, $user_id);
        break;
        
    default:
        http_response_code(400);
        echo json_encode(['error' => 'إجراء غير معروف']);
        break;
}

// =================================================================================
// دوال العمليات
// =================================================================================

/**
 * إنشاء تحويل جديد
 */
function createTransfer($pdo, $user_id) {
    try {
        $laptop_id = $_POST['laptop_id'] ?? null;
        $from_warehouse_id = $_POST['from_warehouse_id'] ?? null;
        $to_warehouse_id = $_POST['to_warehouse_id'] ?? null;
        $accounting_transfer_number = $_POST['accounting_transfer_number'] ?? null;
        $notes = $_POST['notes'] ?? null;
        
        if (!$laptop_id || !$from_warehouse_id || !$to_warehouse_id) {
            throw new Exception('جميع الحقول مطلوبة');
        }
        
        // التحقق من الصلاحيات
        $permission_check = $pdo->prepare("
            SELECT COUNT(*) FROM warehouse_permissions 
            WHERE user_id = ? AND warehouse_id = ? AND permission_type IN ('transfer_from', 'both') AND status = 'active'
        ");
        $permission_check->execute([$user_id, $from_warehouse_id]);
        
        if ($permission_check->fetchColumn() == 0) {
            throw new Exception('ليس لديك صلاحية للتحويل من هذا المخزن');
        }
        
        // التحقق من أن الجهاز متاح في الفرع المرتبط بالمخزن المصدر
        $device_check = $pdo->prepare("
            SELECT COUNT(*) FROM broken_laptops bl
            JOIN warehouses w ON EXISTS (
                SELECT 1 FROM branches b 
                WHERE b.branch_id = w.branch_id 
                AND b.branch_name = bl.branch_name
            )
            WHERE bl.laptop_id = ? AND w.warehouse_id = ? AND bl.status != 'deleted'
        ");
        $device_check->execute([$laptop_id, $from_warehouse_id]);
        
        if ($device_check->fetchColumn() == 0) {
            throw new Exception('الجهاز غير متاح في هذا المخزن');
        }
        
        // التحقق من عدم وجود تحويلات معلقة
        $pending_check = $pdo->prepare("
            SELECT COUNT(*) FROM warehouse_transfers 
            WHERE laptop_id = ? AND transfer_status IN ('pending', 'in_transit')
        ");
        $pending_check->execute([$laptop_id]);
        
        if ($pending_check->fetchColumn() > 0) {
            throw new Exception('هذا الجهاز لديه تحويل معلق بالفعل');
        }
        
        // إنشاء التحويل
        $insert_query = $pdo->prepare("
            INSERT INTO warehouse_transfers (
                laptop_id, from_warehouse_id, to_warehouse_id, 
                accounting_transfer_number, transfer_user_id, notes
            ) VALUES (?, ?, ?, ?, ?, ?)
        ");
        
        $insert_query->execute([
            $laptop_id, $from_warehouse_id, $to_warehouse_id,
            $accounting_transfer_number, $user_id, $notes
        ]);
        
        $transfer_id = $pdo->lastInsertId();
        
        // تحديث حالة التحويل إلى "في الطريق"
        $update_status = $pdo->prepare("
            UPDATE warehouse_transfers 
            SET transfer_status = 'in_transit'
            WHERE transfer_id = ?
        ");
        $update_status->execute([$transfer_id]);
        
        // جلب معلومات المخازن لتسجيل العملية
        $warehouse_info = $pdo->prepare("
            SELECT w1.warehouse_name as from_warehouse, w2.warehouse_name as to_warehouse
            FROM warehouses w1, warehouses w2
            WHERE w1.warehouse_id = ? AND w2.warehouse_id = ?
        ");
        $warehouse_info->execute([$from_warehouse_id, $to_warehouse_id]);
        $warehouses = $warehouse_info->fetch(PDO::FETCH_ASSOC);
        
        // تسجيل العملية في جدول operations
        $operation_details = "تم تحويل الجهاز من مخزن: {$warehouses['from_warehouse']} إلى مخزن: {$warehouses['to_warehouse']}";
        if ($accounting_transfer_number) {
            $operation_details .= " - رقم التحويل المحاسبي: $accounting_transfer_number";
        }
        if ($notes) {
            $operation_details .= " - ملاحظات: $notes";
        }
        
        logOperation($pdo, $laptop_id, $user_id, 'تحويل مخزني', $operation_details);
        
        echo json_encode([
            'success' => true,
            'message' => 'تم إنشاء التحويل بنجاح',
            'transfer_id' => $transfer_id
        ]);
        
    } catch (Exception $e) {
        http_response_code(400);
        echo json_encode(['error' => $e->getMessage()]);
    }
}

/**
 * تأكيد استلام التحويل
 */
function confirmReceipt($pdo, $user_id) {
    try {
        $transfer_id = $_POST['transfer_id'] ?? null;
        
        if (!$transfer_id) {
            throw new Exception('معرف التحويل مطلوب');
        }
        
        // التحقق من الصلاحيات
        $permission_check = $pdo->prepare("
            SELECT wt.* FROM warehouse_transfers wt
            JOIN warehouse_permissions wp ON wt.to_warehouse_id = wp.warehouse_id
            WHERE wt.transfer_id = ? AND wp.user_id = ? AND wp.permission_type IN ('transfer_to', 'both') AND wp.status = 'active'
        ");
        $permission_check->execute([$transfer_id, $user_id]);
        
        $transfer = $permission_check->fetch(PDO::FETCH_ASSOC);
        if (!$transfer) {
            throw new Exception('ليس لديك صلاحية لاستلام هذا التحويل');
        }
        
        if ($transfer['transfer_status'] !== 'in_transit') {
            throw new Exception('التحويل ليس في الطريق');
        }
        
        // تأكيد الاستلام
        $update_query = $pdo->prepare("
            UPDATE warehouse_transfers 
            SET is_received = 1, receive_user_id = ?, receive_date = NOW(), transfer_status = 'received'
            WHERE transfer_id = ?
        ");
        
        $update_query->execute([$user_id, $transfer_id]);
        
        // جلب معلومات المخزن لتسجيل العملية
        $warehouse_info = $pdo->prepare("
            SELECT w.warehouse_name
            FROM warehouses w
            WHERE w.warehouse_id = ?
        ");
        $warehouse_info->execute([$transfer['to_warehouse_id']]);
        $warehouse = $warehouse_info->fetch(PDO::FETCH_ASSOC);
        
        // تسجيل العملية في جدول operations
        $operation_details = "تم استلام الجهاز في مخزن: {$warehouse['warehouse_name']}";
        logOperation($pdo, $transfer['laptop_id'], $user_id, 'استلام مخزني', $operation_details);
        
        echo json_encode([
            'success' => true,
            'message' => 'تم تأكيد الاستلام بنجاح'
        ]);
        
    } catch (Exception $e) {
        http_response_code(400);
        echo json_encode(['error' => $e->getMessage()]);
    }
}

/**
 * إلغاء التحويل
 */
function cancelTransfer($pdo, $user_id) {
    try {
        $transfer_id = $_POST['transfer_id'] ?? null;
        
        if (!$transfer_id) {
            throw new Exception('معرف التحويل مطلوب');
        }
        
        // التحقق من الصلاحيات
        $permission_check = $pdo->prepare("
            SELECT * FROM warehouse_transfers 
            WHERE transfer_id = ? AND transfer_user_id = ? AND transfer_status IN ('pending', 'in_transit')
        ");
        $permission_check->execute([$transfer_id, $user_id]);
        
        $transfer = $permission_check->fetch(PDO::FETCH_ASSOC);
        if (!$transfer) {
            throw new Exception('لا يمكن إلغاء هذا التحويل');
        }
        
        // إلغاء التحويل
        $update_query = $pdo->prepare("
            UPDATE warehouse_transfers 
            SET transfer_status = 'cancelled'
            WHERE transfer_id = ?
        ");
        
        $update_query->execute([$transfer_id]);
        
        // إعادة الجهاز إلى المخزن الأصلي
        $update_device = $pdo->prepare("
            UPDATE broken_laptops 
            SET warehouse_id = ? 
            WHERE laptop_id = ?
        ");
        $update_device->execute([$transfer['from_warehouse_id'], $transfer['laptop_id']]);
        
        // جلب معلومات المخزن لتسجيل العملية
        $warehouse_info = $pdo->prepare("
            SELECT w.warehouse_name
            FROM warehouses w
            WHERE w.warehouse_id = ?
        ");
        $warehouse_info->execute([$transfer['from_warehouse_id']]);
        $warehouse = $warehouse_info->fetch(PDO::FETCH_ASSOC);
        
        // تسجيل العملية في جدول operations
        $operation_details = "تم إلغاء التحويل والعودة إلى مخزن: {$warehouse['warehouse_name']}";
        logOperation($pdo, $transfer['laptop_id'], $user_id, 'إلغاء تحويل مخزني', $operation_details);
        
        echo json_encode([
            'success' => true,
            'message' => 'تم إلغاء التحويل بنجاح'
        ]);
        
    } catch (Exception $e) {
        http_response_code(400);
        echo json_encode(['error' => $e->getMessage()]);
    }
}

/**
 * جلب الأجهزة في المخزن
 */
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

/**
 * جلب تفاصيل التحويل
 */
function getTransferDetails($pdo, $user_id) {
    try {
        $transfer_id = $_GET['transfer_id'] ?? null;
        
        if (!$transfer_id) {
            throw new Exception('معرف التحويل مطلوب');
        }
        
        // جلب تفاصيل التحويل
        $transfer_query = $pdo->prepare("
            SELECT wt.*, 
                   w1.warehouse_name as from_warehouse_name,
                   w1.warehouse_id as from_warehouse_id,
                   w2.warehouse_name as to_warehouse_name,
                   w2.warehouse_id as to_warehouse_id,
                   bl.item_number, bl.serial_number, bl.specs, bl.branch_name,
                   u1.username as transfer_user_name,
                   u2.username as receive_user_name
            FROM warehouse_transfers wt
            JOIN warehouses w1 ON wt.from_warehouse_id = w1.warehouse_id
            JOIN warehouses w2 ON wt.to_warehouse_id = w2.warehouse_id
            JOIN broken_laptops bl ON wt.laptop_id = bl.laptop_id
            JOIN users u1 ON wt.transfer_user_id = u1.user_id
            LEFT JOIN users u2 ON wt.receive_user_id = u2.user_id
            WHERE wt.transfer_id = ?
        ");
        
        $transfer_query->execute([$transfer_id]);
        $transfer = $transfer_query->fetch(PDO::FETCH_ASSOC);
        
        if (!$transfer) {
            throw new Exception('التحويل غير موجود');
        }
        
        echo json_encode([
            'success' => true,
            'transfer' => $transfer
        ]);
        
    } catch (Exception $e) {
        http_response_code(400);
        echo json_encode(['error' => $e->getMessage()]);
    }
}

/**
 * إنشاء مخزن جديد
 */
function createWarehouse($pdo, $user_permissions) {
    if (!in_array($user_permissions, ['admin', 'manager'])) {
        http_response_code(403);
        echo json_encode(['error' => 'ليس لديك صلاحية لإنشاء مخازن']);
        return;
    }
    
    try {
        $warehouse_number = $_POST['warehouse_number'] ?? null;
        $warehouse_name = $_POST['warehouse_name'] ?? null;
        $warehouse_type = $_POST['warehouse_type'] ?? null;
        $branch_id = $_POST['branch_id'] ?? null;
        $manager_name = $_POST['manager_name'] ?? null;
        $location = $_POST['location'] ?? null;
        
        if (!$warehouse_number || !$warehouse_name || !$warehouse_type || !$branch_id) {
            throw new Exception('جميع الحقول مطلوبة');
        }
        
        // إنشاء المخزن
        $insert_query = $pdo->prepare("
            INSERT INTO warehouses (
                warehouse_number, warehouse_name, warehouse_type, 
                branch_id, manager_name, location
            ) VALUES (?, ?, ?, ?, ?, ?)
        ");
        
        $insert_query->execute([
            $warehouse_number, $warehouse_name, $warehouse_type,
            $branch_id, $manager_name, $location
        ]);
        
        $warehouse_id = $pdo->lastInsertId();
        
        echo json_encode([
            'success' => true,
            'message' => 'تم إنشاء المخزن بنجاح',
            'warehouse_id' => $warehouse_id
        ]);
        
    } catch (Exception $e) {
        http_response_code(400);
        echo json_encode(['error' => $e->getMessage()]);
    }
}

/**
 * تحديث المخزن
 */
function updateWarehouse($pdo, $user_permissions) {
    if (!in_array($user_permissions, ['admin', 'manager'])) {
        http_response_code(403);
        echo json_encode(['error' => 'ليس لديك صلاحية لتحديث المخازن']);
        return;
    }
    
    try {
        $warehouse_id = $_POST['warehouse_id'] ?? null;
        $warehouse_name = $_POST['warehouse_name'] ?? null;
        $warehouse_type = $_POST['warehouse_type'] ?? null;
        $branch_id = $_POST['branch_id'] ?? null;
        $manager_name = $_POST['manager_name'] ?? null;
        $location = $_POST['location'] ?? null;
        $status = $_POST['status'] ?? null;
        
        if (!$warehouse_id) {
            throw new Exception('معرف المخزن مطلوب');
        }
        
        // تحديث المخزن
        $update_query = $pdo->prepare("
            UPDATE warehouses 
            SET warehouse_name = ?, warehouse_type = ?, branch_id = ?, 
                manager_name = ?, location = ?, status = ?
            WHERE warehouse_id = ?
        ");
        
        $update_query->execute([
            $warehouse_name, $warehouse_type, $branch_id,
            $manager_name, $location, $status, $warehouse_id
        ]);
        
        echo json_encode([
            'success' => true,
            'message' => 'تم تحديث المخزن بنجاح'
        ]);
        
    } catch (Exception $e) {
        http_response_code(400);
        echo json_encode(['error' => $e->getMessage()]);
    }
}

/**
 * حذف المخزن
 */
function deleteWarehouse($pdo, $user_permissions) {
    if (!in_array($user_permissions, ['admin', 'manager'])) {
        http_response_code(403);
        echo json_encode(['error' => 'ليس لديك صلاحية لحذف المخازن']);
        return;
    }
    
    try {
        $warehouse_id = $_POST['warehouse_id'] ?? null;
        
        if (!$warehouse_id) {
            throw new Exception('معرف المخزن مطلوب');
        }
        
        // التحقق من عدم وجود أجهزة في المخزن
        $devices_check = $pdo->prepare("
            SELECT COUNT(*) FROM broken_laptops 
            WHERE warehouse_id = ? AND status != 'deleted'
        ");
        $devices_check->execute([$warehouse_id]);
        
        if ($devices_check->fetchColumn() > 0) {
            throw new Exception('لا يمكن حذف المخزن لوجود أجهزة فيه');
        }
        
        // التحقق من عدم وجود تحويلات
        $transfers_check = $pdo->prepare("
            SELECT COUNT(*) FROM warehouse_transfers 
            WHERE from_warehouse_id = ? OR to_warehouse_id = ?
        ");
        $transfers_check->execute([$warehouse_id, $warehouse_id]);
        
        if ($transfers_check->fetchColumn() > 0) {
            throw new Exception('لا يمكن حذف المخزن لوجود تحويلات مرتبطة به');
        }
        
        // حذف المخزن
        $delete_query = $pdo->prepare("DELETE FROM warehouses WHERE warehouse_id = ?");
        $delete_query->execute([$warehouse_id]);
        
        echo json_encode([
            'success' => true,
            'message' => 'تم حذف المخزن بنجاح'
        ]);
        
    } catch (Exception $e) {
        http_response_code(400);
        echo json_encode(['error' => $e->getMessage()]);
    }
}

/**
 * جلب إحصائيات المخازن
 */
function getWarehouseStats($pdo, $user_id) {
    try {
        // إحصائيات عامة
        $general_stats = $pdo->query("
            SELECT 
                COUNT(*) as total_warehouses,
                SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active_warehouses,
                SUM(CASE WHEN bl.laptop_id IS NOT NULL THEN 1 ELSE 0 END) as total_inventory
            FROM warehouses w
            LEFT JOIN broken_laptops bl ON w.warehouse_id = bl.warehouse_id AND bl.status != 'deleted'
        ")->fetch(PDO::FETCH_ASSOC);
        
        // إحصائيات حسب النوع
        $type_stats = $pdo->query("
            SELECT 
                w.warehouse_type,
                COUNT(*) as warehouse_count,
                SUM(CASE WHEN bl.laptop_id IS NOT NULL THEN 1 ELSE 0 END) as device_count
            FROM warehouses w
            LEFT JOIN broken_laptops bl ON w.warehouse_id = bl.warehouse_id AND bl.status != 'deleted'
            GROUP BY w.warehouse_type
        ")->fetchAll(PDO::FETCH_ASSOC);
        
        // إحصائيات التحويلات
        $transfer_stats = $pdo->query("
            SELECT 
                transfer_status,
                COUNT(*) as count
            FROM warehouse_transfers
            GROUP BY transfer_status
        ")->fetchAll(PDO::FETCH_ASSOC);
        
        echo json_encode([
            'success' => true,
            'general_stats' => $general_stats,
            'type_stats' => $type_stats,
            'transfer_stats' => $transfer_stats
        ]);
        
    } catch (Exception $e) {
        http_response_code(400);
        echo json_encode(['error' => $e->getMessage()]);
    }
}

/**
 * إنشاء فرع جديد
 */
function createBranch($pdo, $user_permissions) {
    if (!in_array($user_permissions, ['admin', 'manager'])) {
        http_response_code(403);
        echo json_encode(['error' => 'ليس لديك صلاحية لإنشاء فروع']);
        return;
    }
    
    try {
        $branch_name = $_POST['branch_name'] ?? null;
        $branch_code = $_POST['branch_code'] ?? null;
        $location = $_POST['location'] ?? null;
        $manager_id = $_POST['manager_id'] ?? null;
        
        if (!$branch_name || !$branch_code) {
            throw new Exception('اسم الفرع وكود الفرع مطلوبان');
        }
        
        // التحقق من عدم تكرار اسم الفرع أو الكود
        $check_query = $pdo->prepare("
            SELECT COUNT(*) FROM branches 
            WHERE branch_name = ? OR branch_code = ?
        ");
        $check_query->execute([$branch_name, $branch_code]);
        
        if ($check_query->fetchColumn() > 0) {
            throw new Exception('اسم الفرع أو كود الفرع موجود بالفعل');
        }
        
        // إنشاء الفرع
        $insert_query = $pdo->prepare("
            INSERT INTO branches (branch_name, branch_code, location, manager_id) 
            VALUES (?, ?, ?, ?)
        ");
        
        $insert_query->execute([
            $branch_name, $branch_code, $location, 
            $manager_id ?: null
        ]);
        
        $branch_id = $pdo->lastInsertId();
        
        echo json_encode([
            'success' => true,
            'message' => 'تم إنشاء الفرع بنجاح',
            'branch_id' => $branch_id
        ]);
        
    } catch (Exception $e) {
        http_response_code(400);
        echo json_encode(['error' => $e->getMessage()]);
    }
}

/**
 * تحديث الفرع
 */
function updateBranch($pdo, $user_permissions) {
    if (!in_array($user_permissions, ['admin', 'manager'])) {
        http_response_code(403);
        echo json_encode(['error' => 'ليس لديك صلاحية لتحديث الفروع']);
        return;
    }
    
    try {
        $branch_id = $_POST['branch_id'] ?? null;
        $branch_name = $_POST['branch_name'] ?? null;
        $branch_code = $_POST['branch_code'] ?? null;
        $location = $_POST['location'] ?? null;
        $manager_id = $_POST['manager_id'] ?? null;
        $status = $_POST['status'] ?? 'active';
        
        if (!$branch_id || !$branch_name || !$branch_code) {
            throw new Exception('جميع الحقول الأساسية مطلوبة');
        }
        
        // التحقق من عدم تكرار اسم الفرع أو الكود مع فروع أخرى
        $check_query = $pdo->prepare("
            SELECT COUNT(*) FROM branches 
            WHERE (branch_name = ? OR branch_code = ?) AND branch_id != ?
        ");
        $check_query->execute([$branch_name, $branch_code, $branch_id]);
        
        if ($check_query->fetchColumn() > 0) {
            throw new Exception('اسم الفرع أو كود الفرع موجود بالفعل');
        }
        
        // تحديث الفرع
        $update_query = $pdo->prepare("
            UPDATE branches 
            SET branch_name = ?, branch_code = ?, location = ?, 
                manager_id = ?, status = ?
            WHERE branch_id = ?
        ");
        
        $update_query->execute([
            $branch_name, $branch_code, $location, 
            $manager_id ?: null, $status, $branch_id
        ]);
        
        echo json_encode([
            'success' => true,
            'message' => 'تم تحديث الفرع بنجاح'
        ]);
        
    } catch (Exception $e) {
        http_response_code(400);
        echo json_encode(['error' => $e->getMessage()]);
    }
}

/**
 * حذف الفرع
 */
function deleteBranch($pdo, $user_permissions) {
    if (!in_array($user_permissions, ['admin'])) {
        http_response_code(403);
        echo json_encode(['error' => 'ليس لديك صلاحية لحذف الفروع']);
        return;
    }
    
    try {
        $branch_id = $_POST['branch_id'] ?? null;
        
        if (!$branch_id) {
            throw new Exception('معرف الفرع مطلوب');
        }
        
        // التحقق من عدم وجود مخازن في الفرع
        $warehouses_check = $pdo->prepare("
            SELECT COUNT(*) FROM warehouses WHERE branch_id = ?
        ");
        $warehouses_check->execute([$branch_id]);
        
        if ($warehouses_check->fetchColumn() > 0) {
            throw new Exception('لا يمكن حذف الفرع لوجود مخازن مرتبطة به');
        }
        
        // حذف الفرع
        $delete_query = $pdo->prepare("DELETE FROM branches WHERE branch_id = ?");
        $delete_query->execute([$branch_id]);
        
        echo json_encode([
            'success' => true,
            'message' => 'تم حذف الفرع بنجاح'
        ]);
        
    } catch (Exception $e) {
        http_response_code(400);
        echo json_encode(['error' => $e->getMessage()]);
    }
}

/**
 * جلب تفاصيل الفرع
 */
function getBranchDetails($pdo, $user_permissions) {
    try {
        $branch_id = $_GET['branch_id'] ?? null;
        
        if (!$branch_id) {
            throw new Exception('معرف الفرع مطلوب');
        }
        
        $branch_query = $pdo->prepare("
            SELECT * FROM branches WHERE branch_id = ?
        ");
        $branch_query->execute([$branch_id]);
        $branch = $branch_query->fetch(PDO::FETCH_ASSOC);
        
        if (!$branch) {
            throw new Exception('الفرع غير موجود');
        }
        
        echo json_encode([
            'success' => true,
            'branch' => $branch
        ]);
        
    } catch (Exception $e) {
        http_response_code(400);
        echo json_encode(['error' => $e->getMessage()]);
    }
}

/**
 * جلب جميع الفروع
 */
function getBranches($pdo, $user_permissions) {
    try {
        $branches_query = $pdo->query("
            SELECT branch_id, branch_name, branch_code, location, status
            FROM branches 
            WHERE status = 'active'
            ORDER BY branch_name
        ");
        $branches = $branches_query->fetchAll(PDO::FETCH_ASSOC);
        
        echo json_encode([
            'success' => true,
            'branches' => $branches
        ]);
        
    } catch (Exception $e) {
        http_response_code(400);
        echo json_encode(['error' => $e->getMessage()]);
    }
}

/**
 * جلب تفاصيل المخزن
 */
function getWarehouseDetails($pdo, $user_permissions) {
    try {
        $warehouse_id = $_GET['warehouse_id'] ?? null;
        
        if (!$warehouse_id) {
            throw new Exception('معرف المخزن مطلوب');
        }
        
        $warehouse_query = $pdo->prepare("
            SELECT w.*, b.branch_name,
                   COUNT(bl.laptop_id) as current_devices
            FROM warehouses w 
            LEFT JOIN branches b ON w.branch_id = b.branch_id
            LEFT JOIN broken_laptops bl ON b.branch_name = bl.branch_name AND bl.status != 'deleted'
            WHERE w.warehouse_id = ?
            GROUP BY w.warehouse_id
        ");
        $warehouse_query->execute([$warehouse_id]);
        $warehouse = $warehouse_query->fetch(PDO::FETCH_ASSOC);
        
        if (!$warehouse) {
            throw new Exception('المخزن غير موجود');
        }
        
        // جلب الفروع للتعديل
        $branches_query = $pdo->query("
            SELECT branch_id, branch_name 
            FROM branches 
            WHERE status = 'active'
            ORDER BY branch_name
        ");
        $branches = $branches_query->fetchAll(PDO::FETCH_ASSOC);
        
        echo json_encode([
            'success' => true,
            'warehouse' => $warehouse,
            'branches' => $branches
        ]);
        
    } catch (Exception $e) {
        http_response_code(400);
        echo json_encode(['error' => $e->getMessage()]);
    }
}

/**
 * إضافة صلاحية مخزن للمستخدم
 */
function addWarehousePermission($pdo, $user_permissions) {
    if (!in_array($user_permissions, ['admin', 'manager'])) {
        http_response_code(403);
        echo json_encode(['error' => 'ليس لديك صلاحية لإدارة الصلاحيات']);
        return;
    }
    
    try {
        $user_id = $_POST['user_id'] ?? null;
        $warehouse_id = $_POST['warehouse_id'] ?? null;
        $permission_type = $_POST['permission_type'] ?? null;
        
        if (!$user_id || !$warehouse_id || !$permission_type) {
            throw new Exception('جميع الحقول مطلوبة');
        }
        
        // التحقق من عدم وجود صلاحية مسبقة
        $check_query = $pdo->prepare("
            SELECT COUNT(*) FROM warehouse_permissions 
            WHERE user_id = ? AND warehouse_id = ?
        ");
        $check_query->execute([$user_id, $warehouse_id]);
        
        if ($check_query->fetchColumn() > 0) {
            throw new Exception('المستخدم لديه صلاحية على هذا المخزن بالفعل');
        }
        
        // إضافة الصلاحية
        $insert_query = $pdo->prepare("
            INSERT INTO warehouse_permissions (user_id, warehouse_id, permission_type) 
            VALUES (?, ?, ?)
        ");
        
        $insert_query->execute([$user_id, $warehouse_id, $permission_type]);
        
        echo json_encode([
            'success' => true,
            'message' => 'تم إضافة الصلاحية بنجاح'
        ]);
        
    } catch (Exception $e) {
        http_response_code(400);
        echo json_encode(['error' => $e->getMessage()]);
    }
}

/**
 * تحديث صلاحية المخزن
 */
function updateWarehousePermission($pdo, $user_permissions) {
    if (!in_array($user_permissions, ['admin', 'manager'])) {
        http_response_code(403);
        echo json_encode(['error' => 'ليس لديك صلاحية لإدارة الصلاحيات']);
        return;
    }
    
    try {
        $permission_id = $_POST['permission_id'] ?? null;
        $permission_type = $_POST['permission_type'] ?? null;
        
        if (!$permission_id || !$permission_type) {
            throw new Exception('جميع الحقول مطلوبة');
        }
        
        // تحديث الصلاحية
        $update_query = $pdo->prepare("
            UPDATE warehouse_permissions 
            SET permission_type = ?
            WHERE permission_id = ?
        ");
        
        $update_query->execute([$permission_type, $permission_id]);
        
        if ($update_query->rowCount() == 0) {
            throw new Exception('الصلاحية غير موجودة');
        }
        
        echo json_encode([
            'success' => true,
            'message' => 'تم تحديث الصلاحية بنجاح'
        ]);
        
    } catch (Exception $e) {
        http_response_code(400);
        echo json_encode(['error' => $e->getMessage()]);
    }
}

/**
 * حذف صلاحية المخزن
 */
function deleteWarehousePermission($pdo, $user_permissions) {
    if (!in_array($user_permissions, ['admin', 'manager'])) {
        http_response_code(403);
        echo json_encode(['error' => 'ليس لديك صلاحية لإدارة الصلاحيات']);
        return;
    }
    
    try {
        $permission_id = $_POST['permission_id'] ?? null;
        
        if (!$permission_id) {
            throw new Exception('معرف الصلاحية مطلوب');
        }
        
        // حذف الصلاحية
        $delete_query = $pdo->prepare("
            DELETE FROM warehouse_permissions WHERE permission_id = ?
        ");
        
        $delete_query->execute([$permission_id]);
        
        if ($delete_query->rowCount() == 0) {
            throw new Exception('الصلاحية غير موجودة');
        }
        
        echo json_encode([
            'success' => true,
            'message' => 'تم حذف الصلاحية بنجاح'
        ]);
        
    } catch (Exception $e) {
        http_response_code(400);
        echo json_encode(['error' => $e->getMessage()]);
    }
}

/**
 * جلب الإشعارات المعلقة للمستخدم
 */
function getPendingNotifications($pdo, $user_id) {
    try {
        $notifications = [];
        
        // التحقق من التحويلات الواردة المعلقة
        $incoming_query = $pdo->prepare("
            SELECT COUNT(*) as count
            FROM warehouse_transfers wt
            JOIN warehouse_permissions wp ON wt.to_warehouse_id = wp.warehouse_id
            WHERE wp.user_id = ? AND wt.transfer_status = 'in_transit'
            AND wp.permission_type IN ('transfer_to', 'both') AND wp.status = 'active'
        ");
        $incoming_query->execute([$user_id]);
        $incoming_count = $incoming_query->fetch(PDO::FETCH_ASSOC)['count'];
        
        if ($incoming_count > 0) {
            $notifications[] = [
                'type' => 'warning',
                'message' => "لديك {$incoming_count} تحويل(ات) واردة في انتظار الاستلام"
            ];
        }
        
        // التحقق من التحويلات القديمة (أكثر من 24 ساعة)
        $old_transfers_query = $pdo->prepare("
            SELECT COUNT(*) as count
            FROM warehouse_transfers wt
            JOIN warehouse_permissions wp ON wt.from_warehouse_id = wp.warehouse_id
            WHERE wp.user_id = ? AND wt.transfer_status = 'in_transit'
            AND wt.transfer_date < DATE_SUB(NOW(), INTERVAL 24 HOUR)
            AND wp.permission_type IN ('transfer_from', 'both') AND wp.status = 'active'
        ");
        $old_transfers_query->execute([$user_id]);
        $old_count = $old_transfers_query->fetch(PDO::FETCH_ASSOC)['count'];
        
        if ($old_count > 0) {
            $notifications[] = [
                'type' => 'error',
                'message' => "لديك {$old_count} تحويل(ات) معلقة لأكثر من 24 ساعة"
            ];
        }
        
        echo json_encode([
            'success' => true,
            'notifications' => $notifications
        ]);
        
    } catch (Exception $e) {
        http_response_code(400);
        echo json_encode(['error' => $e->getMessage()]);
    }
}

/**
 * جلب المخازن حسب الفرع
 */
function getWarehousesByBranch($pdo, $user_permissions) {
    try {
        $branch_id = $_GET['branch_id'] ?? null;
        
        if (!$branch_id) {
            throw new Exception('معرف الفرع مطلوب');
        }
        
        $query = $pdo->prepare("
            SELECT warehouse_id, warehouse_name, warehouse_type 
            FROM warehouses 
            WHERE branch_id = ? AND status = 'active'
            ORDER BY warehouse_name
        ");
        $query->execute([$branch_id]);
        $warehouses = $query->fetchAll(PDO::FETCH_ASSOC);
        
        echo json_encode([
            'success' => true,
            'warehouses' => $warehouses
        ]);
        
    } catch (Exception $e) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'error' => $e->getMessage()
        ]);
    }
}

/**
 * إنشاء تحويل محاسبي متعدد الأجهزة
 */
function createAccountingTransfer($pdo, $user_id) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['success' => false, 'error' => 'طريقة طلب غير صالحة']);
        return;
    }

    try {
        $pdo->beginTransaction();

        $accounting_transfer_number = trim($_POST['accounting_transfer_number'] ?? '');
        $transfer_date = $_POST['transfer_date'] ?? '';
        $target_warehouse_id = (int)($_POST['target_warehouse_id'] ?? 0);
        $notes = trim($_POST['notes'] ?? '');
        $device_ids = json_decode($_POST['device_ids'] ?? '[]', true);

        // التحقق من البيانات المطلوبة
        if (empty($accounting_transfer_number)) {
            throw new Exception('رقم التحويل المحاسبي مطلوب');
        }
        if (empty($transfer_date)) {
            throw new Exception('تاريخ التحويل مطلوب');
        }
        if ($target_warehouse_id <= 0) {
            throw new Exception('المخزن المقصود مطلوب');
        }
        if (empty($device_ids) || !is_array($device_ids)) {
            throw new Exception('يجب اختيار جهاز واحد على الأقل');
        }

        // التحقق من عدم تكرار رقم التحويل المحاسبي
        $check_query = $pdo->prepare("
            SELECT COUNT(*) FROM warehouse_transfers 
            WHERE accounting_transfer_number = ?
        ");
        $check_query->execute([$accounting_transfer_number]);
        if ($check_query->fetchColumn() > 0) {
            throw new Exception('رقم التحويل المحاسبي موجود مسبقاً');
        }

        // التحقق من صلاحيات المستخدم على المخزن المقصود
        $target_permission_check = $pdo->prepare("
            SELECT COUNT(*) FROM warehouse_permissions 
            WHERE warehouse_id = ? AND permission_type IN ('transfer_to', 'both') AND status = 'active'
        ");
        $target_permission_check->execute([$target_warehouse_id]);
        if ($target_permission_check->fetchColumn() == 0) {
            throw new Exception('المخزن المقصود غير متاح للتحويل');
        }

        $successful_transfers = 0;
        $failed_transfers = [];

        foreach ($device_ids as $laptop_id) {
            try {
                // جلب بيانات الجهاز والتحقق من توفره
                $device_query = $pdo->prepare("
                    SELECT bl.laptop_id, bl.warehouse_id as current_warehouse_id, bl.status,
                           w.warehouse_name as current_warehouse_name
                    FROM broken_laptops bl
                    JOIN warehouses w ON bl.warehouse_id = w.warehouse_id
                    JOIN warehouse_permissions wp ON w.warehouse_id = wp.warehouse_id
                    WHERE bl.laptop_id = ? 
                    AND wp.user_id = ? 
                    AND wp.permission_type IN ('transfer_from', 'both') 
                    AND wp.status = 'active'
                    AND bl.status NOT IN ('locked', 'مغلق')
                ");
                $device_query->execute([$laptop_id, $user_id]);
                $device = $device_query->fetch(PDO::FETCH_ASSOC);

                if (!$device) {
                    $failed_transfers[] = "الجهاز #$laptop_id غير متاح للتحويل";
                    continue;
                }

                // إنشاء سجل التحويل
                $transfer_query = $pdo->prepare("
                    INSERT INTO warehouse_transfers (
                        laptop_id, from_warehouse_id, to_warehouse_id, 
                        transfer_user_id, accounting_transfer_number, 
                        transfer_date, notes, transfer_status
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, 'in_transit')
                ");
                $transfer_query->execute([
                    $laptop_id,
                    $device['current_warehouse_id'],
                    $target_warehouse_id,
                    $user_id,
                    $accounting_transfer_number,
                    $transfer_date,
                    $notes
                ]);

                $transfer_id = $pdo->lastInsertId();

                // تسجيل في سجل العمليات
                $log_query = $pdo->prepare("
                    INSERT INTO warehouse_transfer_logs (
                        transfer_id, action_type, user_id, 
                        action_date, notes
                    ) VALUES (?, 'created', ?, NOW(), ?)
                ");
                $log_query->execute([
                    $transfer_id,
                    $user_id,
                    "تم إنشاء التحويل برقم محاسبي: $accounting_transfer_number"
                ]);

                // إرسال إشعار للمستلمين في المخزن المقصود
                $notify_users_query = $pdo->prepare("
                    SELECT DISTINCT u.user_id, u.username
                    FROM users u
                    JOIN warehouse_permissions wp ON u.user_id = wp.user_id
                    WHERE wp.warehouse_id = ? 
                    AND wp.permission_type IN ('transfer_to', 'both') 
                    AND wp.status = 'active'
                ");
                $notify_users_query->execute([$target_warehouse_id]);
                $notify_users = $notify_users_query->fetchAll(PDO::FETCH_ASSOC);

                foreach ($notify_users as $notify_user) {
                    $notification_query = $pdo->prepare("
                        INSERT INTO notifications (user_id, message, link, created_at) 
                        VALUES (?, ?, ?, NOW())
                    ");
                    $notification_message = "تحويل جديد: جهاز #$laptop_id برقم محاسبي $accounting_transfer_number";
                    $notification_link = "warehouse_transfers.php?transfer_id=$transfer_id";
                    $notification_query->execute([
                        $notify_user['user_id'],
                        $notification_message,
                        $notification_link
                    ]);
                }

                // تسجيل العملية في جدول operations عند إنشاء التحويل
                $operation_details = "تم إنشاء تحويل محاسبي للجهاز من مخزن: {$device['current_warehouse_name']} إلى مخزن مقصود";
                if ($accounting_transfer_number) {
                    $operation_details .= " - رقم التحويل المحاسبي: $accounting_transfer_number";
                }
                if ($notes) {
                    $operation_details .= " - ملاحظات: $notes";
                }
                
                logOperation($pdo, $laptop_id, $user_id, 'تحويل محاسبي', $operation_details);

                $successful_transfers++;

                // تحديث حالة الجهاز إذا لزم الأمر
                $update_device_status = $pdo->prepare("
                    UPDATE broken_laptops 
                    SET status = 'pending_transfer' 
                    WHERE laptop_id = ?
                ");
                $update_device_status->execute([$laptop_id]);

            } catch (Exception $e) {
                $failed_transfers[] = "الجهاز #$laptop_id: " . $e->getMessage();
            }
        }

        if ($successful_transfers == 0) {
            throw new Exception('فشل في تحويل جميع الأجهزة: ' . implode(', ', $failed_transfers));
        }

        $pdo->commit();

        $response = [
            'success' => true,
            'message' => "تم تحويل $successful_transfers جهاز بنجاح",
            'successful_count' => $successful_transfers,
            'total_count' => count($device_ids)
        ];

        if (!empty($failed_transfers)) {
            $response['warnings'] = $failed_transfers;
        }

        echo json_encode($response);

    } catch (Exception $e) {
        $pdo->rollBack();
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'error' => $e->getMessage()
        ]);
    }
}

/**
 * تقرير الأوقات والمدد في المخازن
 */
function getTimeReport($pdo, $user_permissions) {
    if (!in_array($user_permissions, ['admin', 'manager'])) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'ليس لديك صلاحية لعرض التقارير']);
        return;
    }

    try {
        $branch_id = $_GET['branch_id'] ?? '';
        $warehouse_id = $_GET['warehouse_id'] ?? '';
        $status = $_GET['status'] ?? '';
        $export = $_GET['export'] ?? '';

        // بناء الاستعلام الأساسي
        $where_conditions = ["bl.status NOT IN ('deleted')"];
        $params = [];

        if ($branch_id) {
            $where_conditions[] = "b.branch_id = ?";
            $params[] = $branch_id;
        }
        if ($warehouse_id) {
            $where_conditions[] = "w.warehouse_id = ?";
            $params[] = $warehouse_id;
        }
        if ($status) {
            $where_conditions[] = "bl.status = ?";
            $params[] = $status;
        }

        $where_sql = "WHERE " . implode(" AND ", $where_conditions);

        // الاستعلام الرئيسي للأجهزة
        $devices_query = $pdo->prepare("
            SELECT 
                bl.laptop_id,
                bl.specs,
                bl.status,
                bl.creation_date as entry_date,
                w.warehouse_name as current_warehouse,
                b.branch_name,
                DATEDIFF(NOW(), bl.creation_date) as days_in_warehouse,
                CASE WHEN DATEDIFF(NOW(), bl.creation_date) > 30 THEN 1 ELSE 0 END as is_overdue,
                (SELECT COUNT(*) FROM warehouse_transfers wt 
                 WHERE wt.laptop_id = bl.laptop_id AND wt.transfer_status = 'in_transit') as pending_transfers
            FROM broken_laptops bl
            LEFT JOIN warehouses w ON bl.warehouse_id = w.warehouse_id
            LEFT JOIN branches b ON w.branch_id = b.branch_id
            $where_sql
            ORDER BY days_in_warehouse DESC
        ");
        $devices_query->execute($params);
        $devices = $devices_query->fetchAll(PDO::FETCH_ASSOC);

        // حساب الإحصائيات
        $stats_query = $pdo->prepare("
            SELECT 
                COUNT(*) as total_devices,
                COUNT(CASE WHEN DATEDIFF(NOW(), bl.creation_date) > 30 THEN 1 END) as overdue_devices,
                AVG(DATEDIFF(NOW(), bl.creation_date)) as avg_time_days,
                (SELECT COUNT(DISTINCT laptop_id) FROM warehouse_transfers 
                 WHERE transfer_status = 'in_transit') as pending_transfers
            FROM broken_laptops bl
            LEFT JOIN warehouses w ON bl.warehouse_id = w.warehouse_id
            LEFT JOIN branches b ON w.branch_id = b.branch_id
            $where_sql
        ");
        $stats_query->execute($params);
        $stats = $stats_query->fetch(PDO::FETCH_ASSOC);

        // بيانات الرسوم البيانية
        $time_distribution = [
            'week' => 0,
            'month' => 0,
            'quarter' => 0,
            'over_quarter' => 0
        ];

        foreach ($devices as $device) {
            $days = $device['days_in_warehouse'];
            if ($days <= 7) {
                $time_distribution['week']++;
            } elseif ($days <= 30) {
                $time_distribution['month']++;
            } elseif ($days <= 90) {
                $time_distribution['quarter']++;
            } else {
                $time_distribution['over_quarter']++;
            }
        }

        // المخازن الأكثر ازدحاماً
        $warehouse_busy_query = $pdo->prepare("
            SELECT 
                w.warehouse_name,
                b.branch_name,
                COUNT(bl.laptop_id) as device_count
            FROM warehouses w
            LEFT JOIN branches b ON w.branch_id = b.branch_id
            LEFT JOIN broken_laptops bl ON w.warehouse_id = bl.warehouse_id
            WHERE w.status = 'active' AND bl.status NOT IN ('deleted', 'locked', 'مغلق')
            GROUP BY w.warehouse_id, w.warehouse_name, b.branch_name
            ORDER BY device_count DESC
            LIMIT 10
        ");
        $warehouse_busy_query->execute();
        $warehouse_busy = $warehouse_busy_query->fetchAll(PDO::FETCH_ASSOC);

        $warehouse_busy_labels = array_map(function($item) {
            return $item['branch_name'] . ' - ' . $item['warehouse_name'];
        }, $warehouse_busy);
        $warehouse_busy_data = array_column($warehouse_busy, 'device_count');

        // تحضير البيانات للإرسال
        $response = [
            'success' => true,
            'devices' => $devices,
            'stats' => [
                'total_devices' => (int)$stats['total_devices'],
                'overdue_devices' => (int)$stats['overdue_devices'],
                'avg_time_days' => round((float)$stats['avg_time_days'], 1),
                'pending_transfers' => (int)$stats['pending_transfers']
            ],
            'charts' => [
                'time_distribution' => $time_distribution,
                'warehouse_busy' => [
                    'labels' => $warehouse_busy_labels,
                    'data' => $warehouse_busy_data
                ]
            ]
        ];

        // إذا كان التصدير مطلوباً، إنشاء ملف Excel
        if ($export === 'excel') {
            generateExcelReport($devices, $stats);
            return;
        }

        echo json_encode($response);

    } catch (Exception $e) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'error' => $e->getMessage()
        ]);
    }
}

/**
 * إنشاء تقرير Excel للأوقات
 */
function generateExcelReport($devices, $stats) {
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment;filename="warehouse_time_report_' . date('Y-m-d') . '.csv"');
    header('Cache-Control: max-age=0');

    // إنشاء ملف CSV بسيط (يمكن تحسينه لاحقاً لـ Excel الحقيقي)
    $output = fopen('php://output', 'w');
    
    // إضافة BOM للعربية
    fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
    
    // العناوين
    fputcsv($output, [
        'رقم الجهاز',
        'المواصفات', 
        'المخزن الحالي',
        'الفرع',
        'تاريخ الدخول',
        'عدد الأيام',
        'الحالة',
        'التحويلات المعلقة',
        'متأخر؟'
    ]);
    
    // البيانات
    foreach ($devices as $device) {
        fputcsv($output, [
            $device['laptop_id'],
            $device['specs'] ?: 'غير محدد',
            $device['current_warehouse'] ?: 'غير محدد',
            $device['branch_name'] ?: 'غير محدد',
            $device['entry_date'],
            $device['days_in_warehouse'],
            $device['status'],
            $device['pending_transfers'],
            $device['is_overdue'] ? 'نعم' : 'لا'
        ]);
    }
    
    fclose($output);
}


// =================================================================================
// دوال نظام التحويل المحسن
// =================================================================================

function getTransferDetailsForReceive($pdo, $user_id) {
    try {
        $accounting_transfer_number = $_GET['accounting_transfer_number'] ?? '';
        $to_warehouse_id = $_GET['to_warehouse_id'] ?? '';
        
        if (!$accounting_transfer_number || !$to_warehouse_id) {
            throw new Exception('بيانات التحويل غير مكتملة');
        }
        
        // التحقق من صلاحية المستخدم
        $permission_query = $pdo->prepare("
            SELECT wp.permission_type 
            FROM warehouse_permissions wp 
            WHERE wp.user_id = ? AND wp.warehouse_id = ? 
            AND wp.permission_type IN ('transfer_to', 'both')
            AND wp.status = 'active'
        ");
        $permission_query->execute([$user_id, $to_warehouse_id]);
        if (!$permission_query->fetch()) {
            throw new Exception('ليس لديك صلاحية استلام في هذا المخزن');
        }
        
        // جلب تفاصيل التحويل
        $transfer_query = $pdo->prepare("
            SELECT wt.*, bl.laptop_id, bl.serial_number, bl.item_number, bl.specs,
                   u.username as transferred_by
            FROM warehouse_transfers wt
            JOIN broken_laptops bl ON wt.laptop_id = bl.laptop_id
            JOIN users u ON wt.transfer_user_id = u.user_id
            WHERE wt.accounting_transfer_number = ? 
            AND wt.to_warehouse_id = ?
            AND wt.is_received = 0 
            AND wt.transfer_status = 'in_transit'
            ORDER BY bl.laptop_id
        ");
        $transfer_query->execute([$accounting_transfer_number, $to_warehouse_id]);
        $transfers = $transfer_query->fetchAll(PDO::FETCH_ASSOC);
        
        if (empty($transfers)) {
            throw new Exception('لا توجد أجهزة في هذا التحويل أو تم استلامها مسبقاً');
        }
        
        echo json_encode([
            'success' => true,
            'transfer_date' => $transfers[0]['transfer_date'],
            'transferred_by' => $transfers[0]['transferred_by'],
            'devices' => $transfers
        ]);
        
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}

function receiveBulkTransfer($pdo, $user_id) {
    try {
        $accounting_transfer_number = $_POST['accounting_transfer_number'] ?? '';
        $to_warehouse_id = $_POST['to_warehouse_id'] ?? '';
        
        if (!$accounting_transfer_number || !$to_warehouse_id) {
            throw new Exception('بيانات التحويل غير مكتملة');
        }
        
        // التحقق من صلاحية المستخدم
        $permission_query = $pdo->prepare("
            SELECT wp.permission_type 
            FROM warehouse_permissions wp 
            WHERE wp.user_id = ? AND wp.warehouse_id = ? 
            AND wp.permission_type IN ('transfer_to', 'both')
            AND wp.status = 'active'
        ");
        $permission_query->execute([$user_id, $to_warehouse_id]);
        if (!$permission_query->fetch()) {
            throw new Exception('ليس لديك صلاحية استلام في هذا المخزن');
        }
        
        $pdo->beginTransaction();
        
        // جلب جميع التحويلات المعلقة
        $transfers_query = $pdo->prepare("
            SELECT transfer_id, laptop_id
            FROM warehouse_transfers 
            WHERE accounting_transfer_number = ? 
            AND to_warehouse_id = ?
            AND is_received = 0 
            AND transfer_status = 'in_transit'
        ");
        $transfers_query->execute([$accounting_transfer_number, $to_warehouse_id]);
        $transfers = $transfers_query->fetchAll(PDO::FETCH_ASSOC);
        
        if (empty($transfers)) {
            throw new Exception('لا توجد تحويلات معلقة لهذا الرقم المحاسبي');
        }
        
        $devices_count = 0;
        foreach ($transfers as $transfer) {
            // تحديث حالة التحويل
            $update_transfer = $pdo->prepare("
                UPDATE warehouse_transfers 
                SET is_received = 1,
                    receive_date = NOW(),
                    receive_user_id = ?,
                    transfer_status = 'received'
                WHERE transfer_id = ?
            ");
            $update_transfer->execute([$user_id, $transfer['transfer_id']]);
            
            // تحديث مخزن الجهاز
            $update_laptop = $pdo->prepare("
                UPDATE broken_laptops 
                SET warehouse_id = ?
                WHERE laptop_id = ?
            ");
            $update_laptop->execute([$to_warehouse_id, $transfer['laptop_id']]);
            
            // تسجيل في سجل العمليات
            $log_query = $pdo->prepare("
                INSERT INTO warehouse_transfer_logs (
                    transfer_id, action_type, user_id, notes
                ) VALUES (?, 'received', ?, ?)
            ");
            $log_query->execute([
                $transfer['transfer_id'],
                $user_id,
                "تم استلام التحويل المحاسبي رقم: $accounting_transfer_number"
            ]);
            
            // تسجيل العملية في جدول operations
            $operation_details = "تم استلام الجهاز من التحويل المحاسبي رقم: $accounting_transfer_number";
            logOperation($pdo, $transfer['laptop_id'], $user_id, 'استلام مخزني', $operation_details);
            
            $devices_count++;
        }
        
        // إرسال إشعار للمُرسل
        $sender_query = $pdo->prepare("
            SELECT DISTINCT transfer_user_id 
            FROM warehouse_transfers 
            WHERE accounting_transfer_number = ?
        ");
        $sender_query->execute([$accounting_transfer_number]);
        $sender = $sender_query->fetch();
        
        if ($sender) {
            $notification_query = $pdo->prepare("
                INSERT INTO notifications (user_id, message, link) 
                VALUES (?, ?, ?)
            ");
            $notification_query->execute([
                $sender['transfer_user_id'],
                "تم استلام التحويل المحاسبي رقم $accounting_transfer_number ($devices_count جهاز)",
                "warehouse_receive_transfers.php"
            ]);
        }
        
        $pdo->commit();
        
        echo json_encode([
            'success' => true,
            'message' => "تم استلام $devices_count جهاز بنجاح",
            'devices_count' => $devices_count
        ]);
        
    } catch (Exception $e) {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}

function requestTransferEdit($pdo, $user_id) {
    try {
        $accounting_transfer_number = $_POST['accounting_transfer_number'] ?? '';
        $to_warehouse_id = $_POST['to_warehouse_id'] ?? '';
        $edit_reason = $_POST['edit_reason'] ?? '';
        
        if (!$accounting_transfer_number || !$to_warehouse_id || !$edit_reason) {
            throw new Exception('بيانات طلب التعديل غير مكتملة');
        }
        
        // جلب معلومات المُرسل
        $sender_query = $pdo->prepare("
            SELECT DISTINCT wt.transfer_user_id, u.username as sender_name
            FROM warehouse_transfers wt
            JOIN users u ON wt.transfer_user_id = u.user_id
            WHERE wt.accounting_transfer_number = ? 
            AND wt.to_warehouse_id = ?
            AND wt.is_received = 0
        ");
        $sender_query->execute([$accounting_transfer_number, $to_warehouse_id]);
        $sender = $sender_query->fetch();
        
        if (!$sender) {
            throw new Exception('لا يمكن العثور على التحويل أو تم استلامه مسبقاً');
        }
        
        // إرسال إشعار للمُرسل
        $receiver_query = $pdo->prepare("SELECT username FROM users WHERE user_id = ?");
        $receiver_query->execute([$user_id]);
        $receiver = $receiver_query->fetch();
        
        $notification_query = $pdo->prepare("
            INSERT INTO notifications (user_id, message, link) 
            VALUES (?, ?, ?)
        ");
        $notification_query->execute([
            $sender['transfer_user_id'],
            "طلب تعديل التحويل رقم $accounting_transfer_number من {$receiver['username']}: $edit_reason",
            "warehouse_accounting_transfers.php"
        ]);
        
        // تسجيل في سجل العمليات
        $transfers_query = $pdo->prepare("
            SELECT transfer_id 
            FROM warehouse_transfers 
            WHERE accounting_transfer_number = ? AND to_warehouse_id = ?
        ");
        $transfers_query->execute([$accounting_transfer_number, $to_warehouse_id]);
        $transfers = $transfers_query->fetchAll(PDO::FETCH_COLUMN);
        
        foreach ($transfers as $transfer_id) {
            $log_query = $pdo->prepare("
                INSERT INTO warehouse_transfer_logs (
                    transfer_id, action_type, user_id, notes
                ) VALUES (?, 'updated', ?, ?)
            ");
            $log_query->execute([
                $transfer_id,
                $user_id,
                "طلب تعديل: $edit_reason"
            ]);
        }
        
        echo json_encode([
            'success' => true,
            'message' => 'تم إرسال طلب التعديل بنجاح'
        ]);
        
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}

/**
 * جلب تفاصيل الأجهزة في التحويل
 */
function getTransferDevices($pdo, $user_id) {
    try {
        $accounting_transfer_number = $_POST['accounting_transfer_number'] ?? '';
        $to_warehouse_id = $_POST['to_warehouse_id'] ?? '';
        
        if (!$accounting_transfer_number || !$to_warehouse_id) {
            throw new Exception('بيانات التحويل غير مكتملة');
        }
        
        // التحقق من الصلاحيات
        $permission_check = $pdo->prepare("
            SELECT COUNT(*) FROM warehouse_permissions 
            WHERE user_id = ? AND warehouse_id = ? AND permission_type IN ('transfer_to', 'both') AND status = 'active'
        ");
        $permission_check->execute([$user_id, $to_warehouse_id]);
        
        if ($permission_check->fetchColumn() == 0) {
            throw new Exception('ليس لديك صلاحية لاستلام التحويلات من هذا المخزن');
        }
        
        // جلب معلومات التحويل
        $transfer_query = $pdo->prepare("
            SELECT 
                wt.accounting_transfer_number,
                wt.transfer_date,
                wt.transfer_user_id,
                u.username as transferred_by,
                w.warehouse_name as to_warehouse
            FROM warehouse_transfers wt
            JOIN users u ON wt.transfer_user_id = u.user_id
            JOIN warehouses w ON wt.to_warehouse_id = w.warehouse_id
            WHERE wt.accounting_transfer_number = ? 
            AND wt.to_warehouse_id = ?
            AND wt.is_received = 0
            LIMIT 1
        ");
        $transfer_query->execute([$accounting_transfer_number, $to_warehouse_id]);
        $transfer = $transfer_query->fetch();
        
        if (!$transfer) {
            throw new Exception('لا يمكن العثور على التحويل أو تم استلامه مسبقاً');
        }
        
        // جلب جميع الأجهزة في التحويل
        $devices_query = $pdo->prepare("
            SELECT 
                wt.laptop_id,
                bl.item_number,
                bl.serial_number,
                bl.specs,
                bl.branch_name,
                bl.creation_date
            FROM warehouse_transfers wt
            JOIN broken_laptops bl ON wt.laptop_id = bl.laptop_id
            WHERE wt.accounting_transfer_number = ? 
            AND wt.to_warehouse_id = ?
            AND wt.is_received = 0
            ORDER BY bl.item_number, bl.serial_number
        ");
        $devices_query->execute([$accounting_transfer_number, $to_warehouse_id]);
        $devices = $devices_query->fetchAll(PDO::FETCH_ASSOC);
        
        if (empty($devices)) {
            throw new Exception('لا توجد أجهزة في هذا التحويل');
        }
        
        echo json_encode([
            'success' => true,
            'transfer_date' => date('Y-m-d H:i', strtotime($transfer['transfer_date'])),
            'transferred_by' => $transfer['transferred_by'],
            'to_warehouse' => $transfer['to_warehouse'],
            'devices' => $devices
        ]);
        
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}

/**
 * تحديث التحويل
 */
function updateTransfer($pdo, $user_id) {
    try {
        $transfer_id = $_POST['transfer_id'] ?? null;
        $accounting_transfer_number = $_POST['accounting_transfer_number'] ?? null;
        $notes = $_POST['notes'] ?? null;
        
        if (!$transfer_id) {
            throw new Exception('معرف التحويل مطلوب');
        }
        
        // التحقق من أن التحويل مملوك للمستخدم
        $ownership_check = $pdo->prepare("
            SELECT COUNT(*) FROM warehouse_transfers 
            WHERE transfer_id = ? AND transfer_user_id = ? AND transfer_status = 'pending'
        ");
        $ownership_check->execute([$transfer_id, $user_id]);
        
        if ($ownership_check->fetchColumn() == 0) {
            throw new Exception('لا يمكن تعديل هذا التحويل أو أنه ليس في حالة الانتظار');
        }
        
        // تحديث التحويل
        $update_query = $pdo->prepare("
            UPDATE warehouse_transfers 
            SET accounting_transfer_number = ?, notes = ?, updated_at = NOW()
            WHERE transfer_id = ?
        ");
        
        $update_query->execute([$accounting_transfer_number, $notes, $transfer_id]);
        
        // تسجيل في سجل العمليات
        $log_query = $pdo->prepare("
            INSERT INTO warehouse_transfer_logs (
                transfer_id, action_type, user_id, notes
            ) VALUES (?, 'updated', ?, ?)
        ");
        $log_query->execute([
            $transfer_id,
            $user_id,
            "تم تحديث التحويل: رقم محاسبي: $accounting_transfer_number, ملاحظات: $notes"
        ]);
        
        // جلب معرف الجهاز لتسجيل العملية
        $laptop_query = $pdo->prepare("
            SELECT laptop_id FROM warehouse_transfers WHERE transfer_id = ?
        ");
        $laptop_query->execute([$transfer_id]);
        $laptop = $laptop_query->fetch(PDO::FETCH_ASSOC);
        
        if ($laptop) {
            // تسجيل العملية في جدول operations
            $operation_details = "تم تحديث التحويل: رقم محاسبي: $accounting_transfer_number";
            if ($notes) {
                $operation_details .= " - ملاحظات: $notes";
            }
            logOperation($pdo, $laptop['laptop_id'], $user_id, 'تحديث تحويل مخزني', $operation_details);
        }
        
        echo json_encode([
            'success' => true,
            'message' => 'تم تحديث التحويل بنجاح'
        ]);
        
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
}
?>