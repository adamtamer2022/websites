 <?php
session_start();

// التحقق من تسجيل الدخول
if (!isset($_SESSION['full_name'])) {
    header('Location: login.php');
    exit();
}

$current_user = $_SESSION['full_name'];

// إعدادات قاعدة البيانات
$db_file = 'mission_permits.db';

try {
    $pdo = new PDO('sqlite:' . $db_file);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // إنشاء جدول تصاريح المأمورية
$pdo->exec("CREATE TABLE IF NOT EXISTS mission_permits (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    mission_type TEXT NOT NULL,
    mission_destination TEXT NOT NULL,
    start_date TEXT NOT NULL,
    start_time TEXT NOT NULL,
    end_date TEXT NOT NULL,
    end_time TEXT NOT NULL,
    mission_value DECIMAL(10,2) DEFAULT 0,
    performer_signature TEXT,
    department_head TEXT,
    responsible_manager TEXT,
    status TEXT DEFAULT 'قيد التنفيذ',
    created_by TEXT NOT NULL,
    created_at DATETIME DEFAULT (datetime('now','localtime'))
)");
    
} catch (PDOException $e) {
    die("خطأ في الاتصال بقاعدة البيانات: " . $e->getMessage());
}

$message = '';

// إضافة عمود mission_value للجداول القديمة إذا لم يكن موجوداً
try {
    $pdo->exec("ALTER TABLE mission_permits ADD COLUMN mission_value DECIMAL(10,2) DEFAULT 0");
} catch (PDOException $e) {
    // العمود موجود بالفعل
}
// إضافة عمود is_approved للجداول القديمة (0 = غير معتمد، 1 = معتمد للطباعة)
try {
    $pdo->exec("ALTER TABLE mission_permits ADD COLUMN is_approved INTEGER DEFAULT 0");
} catch (PDOException $e) {
    // العمود موجود بالفعل
}
// دالة جلب المستخدمين
function getUsers() {
    try {
        $users_pdo = new PDO('sqlite:users.db');
        $users_pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $stmt = $users_pdo->query("SELECT id, username, full_name FROM users WHERE status = 'active' OR status = 'pending' ORDER BY full_name");
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        return [];
    }
}
// دالة جلب جميع أسماء منشئي التصاريح
function getPermitCreators() {
    try {
        global $pdo;
        $stmt = $pdo->query("SELECT DISTINCT created_by FROM mission_permits ORDER BY created_by");
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    } catch (PDOException $e) {
        return [];
    }
}
// معالجة إضافة تصريح جديد من المدير
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_permit'])) {
    $name = $_POST['name'];
    $mission_type = $_POST['mission_type'];
    $mission_destination = $_POST['mission_destination'];
    $start_date = $_POST['start_date'];
    $start_time = $_POST['start_time'];
    $end_date = $_POST['end_date'];
    $end_time = $_POST['end_time'];
    $performer_signature = $_POST['performer_signature'] ?? '';
    $department_head = $_POST['department_head'] ?? '';
    $responsible_manager = $_POST['responsible_manager'] ?? '';
    $assigned_user = $_POST['assigned_user'] ?? $current_user;
    $mission_value = !empty($_POST['mission_value']) ? floatval($_POST['mission_value']) : 0;

    
    if (!empty($name) && !empty($mission_type) && !empty($mission_destination) && 
        !empty($start_date) && !empty($start_time) && !empty($end_date) && !empty($end_time)) {
        
        try {
$stmt = $pdo->prepare("INSERT INTO mission_permits 
    (name, mission_type, mission_destination, start_date, start_time, end_date, end_time, 
     mission_value, performer_signature, department_head, responsible_manager, created_by) 
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");

$stmt->execute([
    $name, $mission_type, $mission_destination, $start_date, $start_time, 
    $end_date, $end_time, $mission_value, $performer_signature, $department_head, 
    $responsible_manager, $assigned_user
]);
            
            // إعادة توجيه لتجنب إعادة الإرسال
            header('Location: admin.php?success=add');
            exit();
        } catch (PDOException $e) {
            $message = '<div class="alert alert-danger">حدث خطأ: ' . $e->getMessage() . '</div>';
        }
    } else {
        $message = '<div class="alert alert-warning">الرجاء ملء جميع الحقول المطلوبة.</div>';
    }
}

// معالجة تعديل تصريح
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_permit'])) {
    $id = $_POST['permit_id'];
    $name = $_POST['name'];
    $mission_type = $_POST['mission_type'];
    $mission_destination = $_POST['mission_destination'];
    $start_date = $_POST['start_date'];
    $start_time = $_POST['start_time'];
    $end_date = $_POST['end_date'];
    $end_time = $_POST['end_time'];
    $performer_signature = $_POST['performer_signature'] ?? '';
    $department_head = $_POST['department_head'] ?? '';
    $responsible_manager = $_POST['responsible_manager'] ?? '';
    $mission_value = !empty($_POST['mission_value']) ? floatval($_POST['mission_value']) : 0;

    
    try {
$stmt = $pdo->prepare("UPDATE mission_permits SET 
    name = ?, mission_type = ?, mission_destination = ?, start_date = ?, start_time = ?, 
    end_date = ?, end_time = ?, mission_value = ?, performer_signature = ?, department_head = ?, 
    responsible_manager = ? WHERE id = ?");

$stmt->execute([
    $name, $mission_type, $mission_destination, $start_date, $start_time, 
    $end_date, $end_time, $mission_value, $performer_signature, $department_head, 
    $responsible_manager, $id
]);
        
        // إعادة توجيه لتجنب إعادة الإرسال
        header('Location: admin.php?success=edit');
        exit();
    } catch (PDOException $e) {
        $message = '<div class="alert alert-danger">حدث خطأ: ' . $e->getMessage() . '</div>';
    }
}

// معالجة تغيير حالة التصريح مباشرة
if (isset($_GET['action']) && $_GET['action'] === 'toggle_status' && isset($_GET['id'])) {
    $id = $_GET['id'];
    
    try {
        // جلب الحالة الحالية
        $stmt = $pdo->prepare("SELECT status FROM mission_permits WHERE id = ?");
        $stmt->execute([$id]);
        $current_status = $stmt->fetchColumn();
        
        // تبديل الحالة
        $new_status = ($current_status === 'قيد التنفيذ') ? 'تم التنفيذ' : 'قيد التنفيذ';
        
        $stmt = $pdo->prepare("UPDATE mission_permits SET status = ? WHERE id = ?");
        $stmt->execute([$new_status, $id]);
        
        // إعادة توجيه مع رسالة نجاح
        header('Location: admin.php?success=status');
        exit();
    } catch (PDOException $e) {
        header('Location: admin.php?error=status');
        exit();
    }
}

// معالجة حذف تصريح مباشرة
if (isset($_GET['action']) && $_GET['action'] === 'delete' && isset($_GET['id'])) {
    $id = $_GET['id'];
    
    try {
        $stmt = $pdo->prepare("DELETE FROM mission_permits WHERE id = ?");
        $stmt->execute([$id]);
        
        // إعادة توجيه مع رسالة نجاح
        header('Location: admin.php?success=delete');
        exit();
    } catch (PDOException $e) {
        header('Location: admin.php?error=delete');
        exit();
    }
}

// عرض رسائل النجاح والخطأ بعد إعادة التوجيه
if (isset($_GET['success'])) {
    switch ($_GET['success']) {
        case 'add':
            $message = '<div class="alert alert-success">تم إضافة تصريح المأمورية بنجاح!</div>';
            break;
        case 'edit':
            $message = '<div class="alert alert-success">تم تعديل التصريح بنجاح!</div>';
            break;
        case 'status':
            $message = '<div class="alert alert-success">تم تغيير حالة التصريح بنجاح!</div>';
            break;
        case 'delete':
            $message = '<div class="alert alert-success">تم حذف التصريح بنجاح!</div>';
            break;
    }
}

if (isset($_GET['error'])) {
    switch ($_GET['error']) {
        case 'status':
            $message = '<div class="alert alert-danger">حدث خطأ أثناء تغيير حالة التصريح!</div>';
            break;
        case 'delete':
            $message = '<div class="alert alert-danger">حدث خطأ أثناء حذف التصريح!</div>';
            break;
    }
}

// جلب جميع التصاريح مع الفلترة
try {
    $sql = "SELECT * FROM mission_permits WHERE 1=1";
    $params = [];
    
    // إضافة شروط الفلترة
    if (!empty($_GET['search'])) {
        $sql .= " AND (name LIKE ? OR mission_type LIKE ? OR mission_destination LIKE ?)";
        $search_term = '%' . $_GET['search'] . '%';
        $params[] = $search_term;
        $params[] = $search_term;
        $params[] = $search_term;
    }
    
    if (!empty($_GET['status'])) {
        $sql .= " AND status = ?";
        $params[] = $_GET['status'];
    }
    
    if (!empty($_GET['created_by'])) {
        $sql .= " AND created_by = ?";
        $params[] = $_GET['created_by'];
    }
    
    if (!empty($_GET['mission_type'])) {
        $sql .= " AND mission_type LIKE ?";
        $params[] = '%' . $_GET['mission_type'] . '%';
    }
    
    if (!empty($_GET['destination'])) {
        $sql .= " AND mission_destination LIKE ?";
        $params[] = '%' . $_GET['destination'] . '%';
    }
    
    if (!empty($_GET['date_from'])) {
        $sql .= " AND start_date >= ?";
        $params[] = $_GET['date_from'];
    }
    
    if (!empty($_GET['date_to'])) {
        $sql .= " AND start_date <= ?";
        $params[] = $_GET['date_to'];
    }
    
    $sql .= " ORDER BY created_at DESC";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $permits = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $permits = [];
}
// معالجة اعتماد الطباعة
if (isset($_GET['action']) && $_GET['action'] === 'approve_print' && isset($_GET['id'])) {
    $id = $_GET['id'];
    try {
        $stmt = $pdo->prepare("UPDATE mission_permits SET is_approved = 1 WHERE id = ?");
        $stmt->execute([$id]);
        header('Location: admin.php?success=approved');
        exit();
    } catch (PDOException $e) {
        // معالجة الخطأ
    }
}

// إضافة رسالة النجاح في switch case
if (isset($_GET['success']) && $_GET['success'] == 'approved') {
    $message = '<div class="alert alert-success">تم اعتماد المأمورية للطباعة بنجاح!</div>';
}
// جلب تصريح للتعديل
$edit_permit = null;
if (isset($_GET['edit']) && is_numeric($_GET['edit'])) {
    try {
        $stmt = $pdo->prepare("SELECT * FROM mission_permits WHERE id = ?");
        $stmt->execute([$_GET['edit']]);
        $edit_permit = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        $edit_permit = null;
    }
}
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>نظام تصاريح المأمورية - لوحة الإدارة</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Cairo', sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
        }
        
        .navbar {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            box-shadow: 0 2px 20px rgba(0,0,0,0.1);
        }
        
        .main-container {
            margin-top: 20px;
            margin-bottom: 20px;
        }
        
        .card {
            border: none;
            border-radius: 15px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.1);
            backdrop-filter: blur(10px);
            background: rgba(255, 255, 255, 0.95);
        }
        
        .card-header {
            background: linear-gradient(45deg, #dc3545, #c82333);
            color: white;
            border-radius: 15px 15px 0 0 !important;
            padding: 20px;
        }
        
        .card-header.edit {
            background: linear-gradient(45deg, #28a745, #20c997);
        }
        
        .form-control, .form-select {
            border-radius: 10px;
            border: 2px solid #e9ecef;
            padding: 12px 15px;
            transition: all 0.3s ease;
        }
        
        .form-control:focus, .form-select:focus {
            border-color: #dc3545;
            box-shadow: 0 0 0 0.2rem rgba(220, 53, 69, 0.25);
        }
        
        .btn-primary {
            background: linear-gradient(45deg, #dc3545, #c82333);
            border: none;
            border-radius: 10px;
            padding: 12px 30px;
            font-weight: 600;
            transition: all 0.3s ease;
        }
        
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(220, 53, 69, 0.4);
        }
        
        .btn-success {
            background: linear-gradient(45deg, #28a745, #20c997);
            border: none;
            border-radius: 8px;
            padding: 8px 15px;
        }
        
        .btn-warning {
            background: linear-gradient(45deg, #ffc107, #fd7e14);
            border: none;
            border-radius: 8px;
            padding: 8px 15px;
        }
        
        .btn-danger {
            background: linear-gradient(45deg, #dc3545, #c82333);
            border: none;
            border-radius: 8px;
            padding: 8px 15px;
        }
        
        .btn-info {
            background: linear-gradient(45deg, #17a2b8, #138496);
            border: none;
            border-radius: 8px;
            padding: 8px 15px;
        }
        
        .table {
            border-radius: 10px;
            overflow: hidden;
        }
        
        .table thead th {
            background: linear-gradient(45deg, #6c757d, #495057);
            color: white;
            border: none;
            font-weight: 600;
        }
        
        .table tbody tr {
            transition: all 0.3s ease;
        }
        
        .table tbody tr:hover {
            background-color: rgba(220, 53, 69, 0.1);
            transform: scale(1.01);
        }
        
        .status-badge {
            padding: 8px 15px;
            border-radius: 20px;
            font-weight: 600;
            font-size: 0.85em;
        }
        
        .status-pending {
            background: linear-gradient(45deg, #ffc107, #fd7e14);
            color: white;
        }
        
        .status-completed {
            background: linear-gradient(45deg, #28a745, #20c997);
            color: white;
        }
        
        .alert {
            border-radius: 10px;
            border: none;
            padding: 15px 20px;
            margin-bottom: 20px;
        }
        
        .alert-success {
            background: linear-gradient(45deg, rgba(40, 167, 69, 0.1), rgba(32, 201, 151, 0.1));
            color: #155724;
            border-left: 4px solid #28a745;
        }
        
        .alert-danger {
            background: linear-gradient(45deg, rgba(220, 53, 69, 0.1), rgba(255, 107, 107, 0.1));
            color: #721c24;
            border-left: 4px solid #dc3545;
        }
        
        @media (max-width: 768px) {
            .table-responsive {
                font-size: 0.85em;
            }
            
            .btn {
                padding: 6px 12px;
                font-size: 0.85em;
            }
        }
    </style>
</head>
<body>
    <nav class="navbar navbar-expand-lg">
        <div class="container">
            <a class="navbar-brand fw-bold text-danger" href="index.php">
                <i class="fas fa-cogs me-2"></i>
                لوحة إدارة تصاريح المأمورية
            </a>
            <div class="navbar-nav ms-auto">
                <span class="navbar-text me-3">
                    <i class="fas fa-user-shield me-1"></i>
                    مرحباً، <?php echo htmlspecialchars($current_user); ?>
                </span>
            </div>
        </div>
    </nav>

    <div class="container main-container">
        <?php echo $message; ?>
        
        <?php if (!$edit_permit): ?>
        <!-- نموذج إضافة تصريح جديد -->
        <div class="card mb-4">
            <div class="card-header">
                <h4 class="mb-0">
                    <i class="fas fa-plus-circle me-2"></i>
                    إضافة تصريح مأمورية جديد
                </h4>
            </div>
            <div class="card-body">
                <form method="POST">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label fw-bold">الاسم *</label>
<input type="text" class="form-control" name="name" value="<?php echo htmlspecialchars($current_user); ?>" required readonly>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label fw-bold">تعيين لمستخدم</label>
                            <select class="form-select" name="assigned_user">
                                <option value="<?php echo htmlspecialchars($current_user); ?>">المدير الحالي</option>
                                <?php 
                                $users = getUsers();
                                foreach ($users as $user): 
                                ?>
                                    <option value="<?php echo htmlspecialchars($user['full_name']); ?>">
                                        <?php echo htmlspecialchars($user['full_name']); ?> (<?php echo htmlspecialchars($user['username']); ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label fw-bold">نوع المأمورية *</label>
                            <input type="text" class="form-control" name="mission_type" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label fw-bold">جهة المأمورية *</label>
                            <input type="text" class="form-control" name="mission_destination" required>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-3 mb-3">
                            <label class="form-label fw-bold">تاريخ بدء المأمورية *</label>
                            <input type="date" class="form-control" name="start_date" required>
                        </div>
                        <div class="col-md-3 mb-3">
                            <label class="form-label fw-bold">الساعة *</label>
                            <input type="time" class="form-control" name="start_time" required step="1">
                        </div>
                        <div class="col-md-3 mb-3">
                            <label class="form-label fw-bold">تاريخ انتهاء المأمورية *</label>
                            <input type="date" class="form-control" name="end_date" required>
                        </div>
                        <div class="col-md-3 mb-3">
                            <label class="form-label fw-bold">الساعة *</label>
                            <input type="time" class="form-control" name="end_time" required step="1">
                        </div>
                        <div class="row">
    <div class="col-md-4 mb-3">
        <label class="form-label fw-bold">قيمة المأمورية (اختياري)</label>
        <input type="number" class="form-control" name="mission_value" step="0.01" min="0" placeholder="0.00">
    </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label class="form-label fw-bold">توقيع القائم بالمأمورية</label>
                            <input type="text" class="form-control" name="performer_signature">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label fw-bold">رئيس القسم</label>
                            <input type="text" class="form-control" name="department_head">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label fw-bold">المدير المسئول</label>
                            <input type="text" class="form-control" name="responsible_manager">
                        </div>
                    </div>
                    
                    <div class="text-center">
                        <button type="submit" name="add_permit" class="btn btn-primary btn-lg">
                            <i class="fas fa-save me-2"></i>
                            حفظ التصريح
                        </button>
                    </div>
                </form>
            </div>
        </div>
        <?php endif; ?>
        
        <?php if ($edit_permit): ?>
        <!-- نموذج تعديل التصريح -->
        <div class="card mb-4">
            <div class="card-header edit">
                <h4 class="mb-0">
                    <i class="fas fa-edit me-2"></i>
                    تعديل تصريح المأمورية رقم <?php echo $edit_permit['id']; ?>
                </h4>
            </div>
            <div class="card-body">
                <form method="POST">
                    <input type="hidden" name="permit_id" value="<?php echo $edit_permit['id']; ?>">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label fw-bold">الاسم *</label>
                            <input type="text" class="form-control" name="name" value="<?php echo htmlspecialchars($edit_permit['name']); ?>" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label fw-bold">نوع المأمورية *</label>
                            <input type="text" class="form-control" name="mission_type" value="<?php echo htmlspecialchars($edit_permit['mission_type']); ?>" required>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label fw-bold">جهة المأمورية *</label>
                        <input type="text" class="form-control" name="mission_destination" value="<?php echo htmlspecialchars($edit_permit['mission_destination']); ?>" required>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-3 mb-3">
                            <label class="form-label fw-bold">تاريخ بدء المأمورية *</label>
                            <input type="date" class="form-control" name="start_date" value="<?php echo $edit_permit['start_date']; ?>" required>
                        </div>
                        <div class="col-md-3 mb-3">
                            <label class="form-label fw-bold">الساعة *</label>
                            <input type="time" class="form-control" name="start_time" value="<?php echo $edit_permit['start_time']; ?>" required>
                        </div>
                        <div class="col-md-3 mb-3">
                            <label class="form-label fw-bold">تاريخ انتهاء المأمورية *</label>
                            <input type="date" class="form-control" name="end_date" value="<?php echo $edit_permit["end_date"]; ?>" required>
                        </div>
                        <div class="col-md-3 mb-3">
                            <label class="form-label fw-bold">الساعة *</label>
                            <input type="time" class="form-control" name="end_time" value="<?php echo $edit_permit["end_time"]; ?>" required>
                        </div>
                        <div class="row">
    <div class="col-md-3 mb-3">
        <label class="form-label fw-bold">قيمة المأمورية</label>
        <input type="number" class="form-control" name="mission_value" value="<?php echo $edit_permit['mission_value']; ?>" step="0.01" min="0">
    </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label class="form-label fw-bold">توقيع القائم بالمأمورية</label>
                            <input type="text" class="form-control" name="performer_signature" value="<?php echo htmlspecialchars($edit_permit['performer_signature']); ?>">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label fw-bold">رئيس القسم</label>
                            <input type="text" class="form-control" name="department_head" value="<?php echo htmlspecialchars($edit_permit['department_head']); ?>">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label fw-bold">المدير المسئول</label>
                            <input type="text" class="form-control" name="responsible_manager" value="<?php echo htmlspecialchars($edit_permit['responsible_manager']); ?>">
                        </div>
                    </div>
                    
                    <div class="text-center">
                        <button type="submit" name="edit_permit" class="btn btn-success btn-lg me-2">
                            <i class="fas fa-save me-2"></i>
                            حفظ التعديلات
                        </button>
                        <a href="admin.php" class="btn btn-secondary btn-lg">
                            <i class="fas fa-times me-2"></i>
                            إلغاء
                        </a>
                    </div>
                </form>
            </div>
        </div>
        <?php endif; ?>
        <!-- قسم البحث والفلترة للمدير -->
        <div class="card mb-4">
            <div class="card-header" style="background: linear-gradient(45deg, #17a2b8, #138496);">
                <h4 class="mb-0">
                    <i class="fas fa-search me-2"></i>
                    البحث والفلترة في جميع التصاريح
                </h4>
            </div>
            <div class="card-body">
                <form method="GET" action="admin.php">
                    <!-- إذا كان هناك تعديل، حافظ على معرف التعديل -->
                    <?php if (isset($_GET['edit'])): ?>
                        <input type="hidden" name="edit" value="<?php echo $_GET['edit']; ?>">
                    <?php endif; ?>
                    
                    <div class="row">
                        <div class="col-md-3 mb-3">
                            <label class="form-label fw-bold">البحث في النصوص</label>
                            <input type="text" class="form-control" name="search" value="<?php echo isset($_GET['search']) ? htmlspecialchars($_GET['search']) : ''; ?>" placeholder="ابحث في الاسم أو نوع المأمورية...">
                        </div>
                        <div class="col-md-2 mb-3">
                            <label class="form-label fw-bold">الحالة</label>
                            <select class="form-select" name="status">
                                <option value="">جميع الحالات</option>
                                <option value="قيد التنفيذ" <?php echo (isset($_GET['status']) && $_GET['status'] === 'قيد التنفيذ') ? 'selected' : ''; ?>>قيد التنفيذ</option>
                                <option value="تم التنفيذ" <?php echo (isset($_GET['status']) && $_GET['status'] === 'تم التنفيذ') ? 'selected' : ''; ?>>تم التنفيذ</option>
                            </select>
                        </div>
                        <div class="col-md-3 mb-3">
                            <label class="form-label fw-bold">أنشأ بواسطة</label>
                            <select class="form-select" name="created_by">
                                <option value="">جميع المستخدمين</option>
                                <?php 
                                $creators = getPermitCreators();
                                foreach ($creators as $creator): 
                                ?>
                                    <option value="<?php echo htmlspecialchars($creator); ?>" <?php echo (isset($_GET['created_by']) && $_GET['created_by'] === $creator) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($creator); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-2 mb-3">
                            <label class="form-label fw-bold">من تاريخ</label>
                            <input type="date" class="form-control" name="date_from" value="<?php echo isset($_GET['date_from']) ? $_GET['date_from'] : ''; ?>">
                        </div>
                        <div class="col-md-2 mb-3">
                            <label class="form-label fw-bold">إلى تاريخ</label>
                            <input type="date" class="form-control" name="date_to" value="<?php echo isset($_GET['date_to']) ? $_GET['date_to'] : ''; ?>">
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label fw-bold">نوع المأمورية</label>
                            <input type="text" class="form-control" name="mission_type" value="<?php echo isset($_GET['mission_type']) ? htmlspecialchars($_GET['mission_type']) : ''; ?>" placeholder="فلترة حسب نوع المأمورية">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label fw-bold">وجهة المأمورية</label>
                            <input type="text" class="form-control" name="destination" value="<?php echo isset($_GET['destination']) ? htmlspecialchars($_GET['destination']) : ''; ?>" placeholder="فلترة حسب الوجهة">
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-12 text-center">
                            <button type="submit" class="btn btn-primary me-2">
                                <i class="fas fa-filter me-1"></i>
                                تطبيق الفلاتر
                            </button>
                            <a href="admin.php" class="btn btn-secondary me-2">
                                <i class="fas fa-times me-1"></i>
                                إلغاء الفلاتر
                            </a>
                            <?php 
                            $search_params = [];
                            if (!empty($_GET['search'])) $search_params['search'] = $_GET['search'];
                            if (!empty($_GET['status'])) $search_params['status'] = $_GET['status'];
                            if (!empty($_GET['created_by'])) $search_params['created_by'] = $_GET['created_by'];
                            if (!empty($_GET['mission_type'])) $search_params['mission_type'] = $_GET['mission_type'];
                            if (!empty($_GET['destination'])) $search_params['destination'] = $_GET['destination'];
                            if (!empty($_GET['date_from'])) $search_params['date_from'] = $_GET['date_from'];
                            if (!empty($_GET['date_to'])) $search_params['date_to'] = $_GET['date_to'];
                            
                            if (!empty($search_params)):
                            ?>
                            <a href="print_filtered_permits.php?<?php echo http_build_query($search_params); ?>" class="btn btn-info me-2" target="_blank">
                                <i class="fas fa-print me-1"></i>
                                طباعة النتائج المفلترة
                            </a>
                            <?php endif; ?>
                            
                            <!-- عرض عدد النتائج -->
                            <?php if (!empty($search_params)): ?>
                                <span class="badge bg-success ms-2">
                                    <i class="fas fa-list-ol me-1"></i>
                                    <?php echo count($permits); ?> نتيجة
                                </span>
                            <?php endif; ?>
                        </div>
                    </div>
                </form>
            </div>
        </div>
        <!-- قائمة التصاريح -->
        <div class="card">
            <div class="card-header">
                <h4 class="mb-0">
                    <i class="fas fa-list me-2"></i>
                    إدارة تصاريح المأمورية
                </h4>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>الرقم</th>
                                <th>الاسم</th>
                                <th>نوع المأمورية</th>
                                <th>جهة المأمورية</th>
                                <th>تاريخ البداية</th>
                                <th>تاريخ النهاية</th>
                                <th>الحالة</th>
                                <th>أنشأ بواسطة</th>
                                <th>الإجراءات</th>
                                <th>قيمة المأمورية</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($permits)): ?>
                                <tr>
                                    <td colspan="9" class="text-center text-muted py-4">
                                        <i class="fas fa-inbox fa-3x mb-3 d-block"></i>
                                        لا توجد تصاريح مأمورية حتى الآن
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($permits as $permit): ?>
                                    <tr>
                                        <td><?php echo $permit['id']; ?></td>
                                        <td><?php echo htmlspecialchars($permit['name']); ?></td>
                                        <td><?php echo htmlspecialchars($permit['mission_type']); ?></td>
                                        <td><?php echo htmlspecialchars($permit['mission_destination']); ?></td>
                                        <td><?php echo $permit["start_date"] . " " . date("h:i A", strtotime($permit["start_time"])); ?></td>
                                        <td>
                                            <?php 
                                            if (!empty($permit["end_date"]) && !empty($permit["end_time"])) {
                                                echo $permit["end_date"] . " " . date("h:i A", strtotime($permit["end_time"]));
                                            } else {
                                                echo "غير محدد";
                                            }
                                            ?>
                                        </td>
                                        <td>
                                            <span class="status-badge <?php echo $permit['status'] === 'تم التنفيذ' ? 'status-completed' : 'status-pending'; ?>">
                                                <?php echo $permit['status']; ?>
                                            </span>
                                        </td>
                                        <td><?php echo htmlspecialchars($permit['created_by']); ?></td>
<td>
    <div class="btn-group" role="group">
        
        <?php if ($permit['is_approved'] == 1): ?>
            <a href="print.php?id=<?php echo $permit['id']; ?>" class="btn btn-info btn-sm" target="_blank" title="طباعة">
                <i class="fas fa-print"></i>
            </a>
        <?php else: ?>
            <a href="admin.php?action=approve_print&id=<?php echo $permit['id']; ?>" class="btn btn-secondary btn-sm" title="اعتماد للطباعة" onclick="return confirm('هل أنت متأكد من اعتماد هذه المأمورية للطباعة؟ لن يتمكن الموظف من التعديل عليها بعد ذلك.')">
                <i class="fas fa-check-double"></i> اعتماد
            </a>
        <?php endif; ?>
                                                <a href="admin.php?edit=<?php echo $permit['id']; ?>" class="btn btn-warning btn-sm" title="تعديل">
                                                    <i class="fas fa-edit"></i>
                                                </a>
                                                <a href="admin.php?action=toggle_status&id=<?php echo $permit['id']; ?>" class="btn btn-success btn-sm" title="تغيير الحالة" onclick="return confirm('هل أنت متأكد من تغيير حالة هذا التصريح؟\n\nالتصريح الخاص بـ: <?php echo htmlspecialchars($permit['name']); ?>\nالحالة الحالية: <?php echo $permit['status']; ?>\nالحالة الجديدة: <?php echo ($permit['status'] === 'قيد التنفيذ') ? 'تم التنفيذ' : 'قيد التنفيذ'; ?>')">
                                                    <i class="fas fa-exchange-alt"></i>
                                                </a>
                                                <a href="admin.php?action=delete&id=<?php echo $permit['id']; ?>" class="btn btn-danger btn-sm" title="حذف" onclick="return confirm('هل أنت متأكد من حذف هذا التصريح؟\n\nالتصريح الخاص بـ: <?php echo htmlspecialchars($permit['name']); ?>\nنوع المأمورية: <?php echo htmlspecialchars($permit['mission_type']); ?>\n\nهذا الإجراء لا يمكن التراجع عنه!')">
                                                    <i class="fas fa-trash"></i>
                                                </a>
                                            </div>
                                        </td>
                                        <td><?php echo number_format($permit['mission_value'], 2); ?> ج.م</td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
