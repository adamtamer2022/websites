<?php
session_start();

// التحقق من تسجيل الدخول
if (!isset($_SESSION['full_name'])) {
    header('Location: login.php');
    exit();
}

$current_user = $_SESSION['full_name'];

// إعدادات قاعدة البيانات
$db_file = 'leave_requests.db';

try {
    $pdo = new PDO('sqlite:' . $db_file);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // إنشاء جدول طلبات الإجازات
    $pdo->exec("CREATE TABLE IF NOT EXISTS leave_requests (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        employee_name TEXT NOT NULL,
        manager_name TEXT NOT NULL,
        department TEXT NOT NULL,
        leave_type TEXT NOT NULL,
        start_date TEXT NOT NULL,
        end_date TEXT NOT NULL,
        number_of_days INTEGER NOT NULL,
        substitute_employee TEXT,
        applicant_signature TEXT,
        department_head_approval TEXT,
        responsible_manager_approval TEXT,
        status TEXT DEFAULT 'قيد المراجعة',
        created_by TEXT NOT NULL,
        added_by_admin INTEGER DEFAULT 0,
        created_at DATETIME DEFAULT (datetime('now','localtime'))
    )");
    
    // إضافة عمود added_by_admin إذا لم يكن موجوداً
    try {
        $pdo->exec("ALTER TABLE leave_requests ADD COLUMN added_by_admin INTEGER DEFAULT 0");
    } catch (PDOException $e) {
        // العمود موجود بالفعل
    }
    
} catch (PDOException $e) {
    die("خطأ في الاتصال بقاعدة البيانات: " . $e->getMessage());
}

$message = '';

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

// دالة جلب جميع أسماء منشئي طلبات الإجازات
function getLeaveCreators() {
    try {
        global $pdo;
        $stmt = $pdo->query("SELECT DISTINCT created_by FROM leave_requests ORDER BY created_by");
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    } catch (PDOException $e) {
        return [];
    }
}

// دالة محسنة لحساب الرصيد المتبقي للموظف مع التجديد السنوي
function getEmployeeLeaveBalance($employee_name) {
    try {
        global $pdo;
        
        // الحصول على السنة الحالية
        $current_year = date('Y');
        
        // حساب الأيام المستخدمة - جميع الطلبات المعتمدة بغض النظر عن من أنشأها
        $stmt = $pdo->prepare("SELECT SUM(number_of_days) as used_days 
                              FROM leave_requests 
                              WHERE employee_name = ? 
                              AND status != 'مرفوض' 
                              AND strftime('%Y', start_date) = ?");
        $stmt->execute([$employee_name, $current_year]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        $used_days = $result['used_days'] ?? 0;
        
        // الرصيد السنوي الأساسي 30 يوم
        $annual_leave_entitlement = 30;
        
        return $annual_leave_entitlement - $used_days;
        
    } catch (PDOException $e) {
        return 30;
    }
}
// دالة لجلب إحصائيات الإجازات للموظف حسب السنة
function getLeaveStatisticsByYear($employee_name, $year = null) {
    try {
        global $pdo;
        
        if ($year === null) {
            $year = date('Y');
        }
        
        $stmt = $pdo->prepare("SELECT 
                                leave_type,
                                COUNT(*) as count,
                                SUM(number_of_days) as total_days
                              FROM leave_requests 
                              WHERE employee_name = ? 
                              AND status != 'مرفوض'
                              AND strftime('%Y', start_date) = ?
                              GROUP BY leave_type");
        $stmt->execute([$employee_name, $year]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
        
    } catch (PDOException $e) {
        return [];
    }
}
// معالجة إضافة طلب إجازة جديد من المدير
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_leave'])) {
    $employee_name = $_POST['employee_name'];
    $manager_name = $_POST['manager_name'];
    $department = $_POST['department'];
    $leave_type = $_POST['leave_type'];
    $start_date = $_POST['start_date'];
    $end_date = $_POST['end_date'];
    $substitute_employee = $_POST['substitute_employee'] ?? '';
    $applicant_signature = $_POST['applicant_signature'] ?? '';
    $department_head_approval = $_POST['department_head_approval'] ?? '';
    $responsible_manager_approval = $_POST['responsible_manager_approval'] ?? '';
    $assigned_user = $_POST['assigned_user'] ?? $current_user;
    
    // حساب عدد الأيام
    $start = new DateTime($start_date);
    $end = new DateTime($end_date);
    $number_of_days = $end->diff($start)->days + 1;
    
    if (!empty($employee_name) && !empty($manager_name) && !empty($department) && 
        !empty($leave_type) && !empty($start_date) && !empty($end_date)) {
        
        // التحقق من الرصيد المتاح
        $remaining_balance = getEmployeeLeaveBalance($employee_name);
        if ($number_of_days > $remaining_balance) {
            $message = '<div class="alert alert-danger">عذراً، عدد الأيام المطلوبة (' . $number_of_days . ') يتجاوز الرصيد المتاح (' . $remaining_balance . ' يوم).</div>';
        } else {
            try {
                $stmt = $pdo->prepare("INSERT INTO leave_requests 
                    (employee_name, manager_name, department, leave_type, start_date, end_date, number_of_days,
                     substitute_employee, applicant_signature, department_head_approval, responsible_manager_approval, created_by) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                
                $stmt->execute([
                    $employee_name, $manager_name, $department, $leave_type, $start_date, $end_date, $number_of_days,
                    $substitute_employee, $applicant_signature, $department_head_approval, 
                    $responsible_manager_approval, $assigned_user
                ]);
                
                // إعادة توجيه لتجنب إعادة الإرسال
                header('Location: admin_leaves.php?success=add');
                exit();
            } catch (PDOException $e) {
                $message = '<div class="alert alert-danger">حدث خطأ: ' . $e->getMessage() . '</div>';
            }
        }
    } else {
        $message = '<div class="alert alert-warning">الرجاء ملء جميع الحقول المطلوبة.</div>';
    }
}

// معالجة تعديل طلب إجازة
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_leave'])) {
    $id = $_POST['leave_id'];
    $employee_name = $_POST['employee_name'];
    $manager_name = $_POST['manager_name'];
    $department = $_POST['department'];
    $leave_type = $_POST['leave_type'];
    $start_date = $_POST['start_date'];
    $end_date = $_POST['end_date'];
    $substitute_employee = $_POST['substitute_employee'] ?? '';
    $applicant_signature = $_POST['applicant_signature'] ?? '';
    $department_head_approval = $_POST['department_head_approval'] ?? '';
    $responsible_manager_approval = $_POST['responsible_manager_approval'] ?? '';
    
    // حساب عدد الأيام
    $start = new DateTime($start_date);
    $end = new DateTime($end_date);
    $number_of_days = $end->diff($start)->days + 1;
    
    try {
        $stmt = $pdo->prepare("UPDATE leave_requests SET 
            employee_name = ?, manager_name = ?, department = ?, leave_type = ?, start_date = ?, end_date = ?, 
            number_of_days = ?, substitute_employee = ?, applicant_signature = ?, department_head_approval = ?, 
            responsible_manager_approval = ? WHERE id = ?");
        
        $stmt->execute([
            $employee_name, $manager_name, $department, $leave_type, $start_date, $end_date, $number_of_days,
            $substitute_employee, $applicant_signature, $department_head_approval, 
            $responsible_manager_approval, $id
        ]);
        
        // إعادة توجيه لتجنب إعادة الإرسال
        header('Location: admin_leaves.php?success=edit');
        exit();
    } catch (PDOException $e) {
        $message = '<div class="alert alert-danger">حدث خطأ: ' . $e->getMessage() . '</div>';
    }
}

// معالجة تغيير حالة الطلب مع إضافة خيار الرفض
if (isset($_GET['action']) && isset($_GET['id'])) {
    $id = $_GET['id'];
    
    try {
        if ($_GET['action'] === 'approve') {
            // موافقة على الطلب
            $stmt = $pdo->prepare("UPDATE leave_requests SET status = 'موافق عليه' WHERE id = ?");
            $stmt->execute([$id]);
            header('Location: admin_leaves.php?success=approve');
            exit();
            
        } elseif ($_GET['action'] === 'reject') {
            // رفض الطلب
            $stmt = $pdo->prepare("UPDATE leave_requests SET status = 'مرفوض' WHERE id = ?");
            $stmt->execute([$id]);
            header('Location: admin_leaves.php?success=reject');
            exit();
            
        } elseif ($_GET['action'] === 'pending') {
            // إرجاع الطلب لقيد المراجعة
            $stmt = $pdo->prepare("UPDATE leave_requests SET status = 'قيد المراجعة' WHERE id = ?");
            $stmt->execute([$id]);
            header('Location: admin_leaves.php?success=pending');
            exit();
            
        } elseif ($_GET['action'] === 'delete') {
            // حذف الطلب
            $stmt = $pdo->prepare("DELETE FROM leave_requests WHERE id = ?");
            $stmt->execute([$id]);
            header('Location: admin_leaves.php?success=delete');
            exit();
        }
    } catch (PDOException $e) {
        header('Location: admin_leaves.php?error=action');
        exit();
    }
}

// معالجة حذف طلب إجازة مباشرة
if (isset($_GET['action']) && $_GET['action'] === 'delete' && isset($_GET['id'])) {
    $id = $_GET['id'];
    
    try {
        $stmt = $pdo->prepare("DELETE FROM leave_requests WHERE id = ?");
        $stmt->execute([$id]);
        
        // إعادة توجيه مع رسالة نجاح
        header('Location: admin_leaves.php?success=delete');
        exit();
    } catch (PDOException $e) {
        header('Location: admin_leaves.php?error=delete');
        exit();
    }
}

// إضافة رسائل النجاح الجديدة
if (isset($_GET['success'])) {
    switch ($_GET['success']) {
        case 'add':
            $message = '<div class="alert alert-success">تم إضافة طلب الإجازة بنجاح!</div>';
            break;
        case 'edit':
            $message = '<div class="alert alert-success">تم تعديل الطلب بنجاح!</div>';
            break;
        case 'approve':
            $message = '<div class="alert alert-success">تم الموافقة على الطلب بنجاح!</div>';
            break;
        case 'reject':
            $message = '<div class="alert alert-warning">تم رفض الطلب!</div>';
            break;
        case 'pending':
            $message = '<div class="alert alert-info">تم إرجاع الطلب لقيد المراجعة!</div>';
            break;
        case 'delete':
            $message = '<div class="alert alert-success">تم حذف الطلب بنجاح!</div>';
            break;
    }
}

if (isset($_GET['error'])) {
    switch ($_GET['error']) {
        case 'status':
            $message = '<div class="alert alert-danger">حدث خطأ أثناء تغيير حالة الطلب!</div>';
            break;
        case 'delete':
            $message = '<div class="alert alert-danger">حدث خطأ أثناء حذف الطلب!</div>';
            break;
    }
}

// جلب جميع طلبات الإجازات مع الفلترة
try {
    $sql = "SELECT * FROM leave_requests WHERE 1=1";
    $params = [];
    
    // إضافة شروط الفلترة
    if (!empty($_GET['search'])) {
        $sql .= " AND (employee_name LIKE ? OR leave_type LIKE ? OR department LIKE ?)";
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
    
    if (!empty($_GET['leave_type'])) {
        $sql .= " AND leave_type = ?";
        $params[] = $_GET['leave_type'];
    }
    
    if (!empty($_GET['department'])) {
        $sql .= " AND department = ?";
        $params[] = $_GET['department'];
    }
    
    if (!empty($_GET['date_from'])) {
        $sql .= " AND start_date >= ?";
        $params[] = $_GET['date_from'];
    }
    
    if (!empty($_GET['date_to'])) {
        $sql .= " AND start_date <= ?";
        $params[] = $_GET['date_to'];
    }
    if (!empty($_GET['year'])) {
    $sql .= " AND strftime('%Y', start_date) = ?";
    $params[] = $_GET['year'];
}
    
    $sql .= " ORDER BY created_at DESC";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $leaves = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $leaves = [];
}

// جلب طلب إجازة للتعديل
$edit_leave = null;
if (isset($_GET['edit']) && is_numeric($_GET['edit'])) {
    try {
        $stmt = $pdo->prepare("SELECT * FROM leave_requests WHERE id = ?");
        $stmt->execute([$_GET['edit']]);
        $edit_leave = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        $edit_leave = null;
    }
}
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>نظام طلبات الإجازات - لوحة الإدارة</title>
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
            background: linear-gradient(45deg, #28a745, #20c997);
            color: white;
            border-radius: 15px 15px 0 0 !important;
            padding: 20px;
        }
        
        .card-header.edit {
            background: linear-gradient(45deg, #ffc107, #fd7e14);
        }
        
        .form-control, .form-select {
            border-radius: 10px;
            border: 2px solid #e9ecef;
            padding: 12px 15px;
            transition: all 0.3s ease;
        }
        
        .form-control:focus, .form-select:focus {
            border-color: #28a745;
            box-shadow: 0 0 0 0.2rem rgba(40, 167, 69, 0.25);
        }
        
        .btn-primary {
            background: linear-gradient(45deg, #28a745, #20c997);
            border: none;
            border-radius: 10px;
            padding: 12px 30px;
            font-weight: 600;
            transition: all 0.3s ease;
        }
        
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(40, 167, 69, 0.4);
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
            background-color: rgba(40, 167, 69, 0.1);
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
        
        .status-approved {
            background: linear-gradient(45deg, #28a745, #20c997);
            color: white;
        }
        
        .status-rejected {
            background: linear-gradient(45deg, #dc3545, #c82333);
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
        /* إضافة هذا CSS لتحسين عرض الأزرار */
.btn-group-vertical .btn-group {
    display: flex;
    width: 100%;
}

.btn-group-vertical .btn-group .btn {
    flex: 1;
    margin: 0 1px;
}

.btn-group-vertical > .btn {
    width: 100%;
}

/* تحسين الجدول على الشاشات الصغيرة */
@media (max-width: 768px) {
    .btn-group-vertical .btn-group .btn {
        padding: 4px 6px;
        font-size: 0.75em;
    }
}
    </style>
</head>
<body>
    <nav class="navbar navbar-expand-lg">
        <div class="container">
            <a class="navbar-brand fw-bold text-success" href="index.php">
                <i class="fas fa-calendar-alt me-2"></i>
                لوحة إدارة طلبات الإجازات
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
        
        <?php if (!$edit_leave): ?>
        <!-- نموذج إضافة طلب إجازة جديد -->
        <div class="card mb-4">
            <div class="card-header">
                <h4 class="mb-0">
                    <i class="fas fa-plus-circle me-2"></i>
                    إضافة طلب إجازة جديد
                </h4>
            </div>
            <div class="card-body">
                <form method="POST">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label fw-bold">اسم الموظف *</label>
                            <input type="text" class="form-control" name="employee_name" value="<?php echo htmlspecialchars($current_user); ?>" required readonly>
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
                            <label class="form-label fw-bold">السيد/مدير *</label>
                            <input type="text" class="form-control" name="manager_name" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label fw-bold">القسم *</label>
                            <select class="form-select" name="department" required>
                                <option value="">اختر القسم</option>
                                <option value="الشئون القانونية">الشئون القانونية</option>
                                <option value="الشئون الإدارية">الشئون الإدارية</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label fw-bold">نوع الإجازة *</label>
                            <select class="form-select" name="leave_type" required>
                                <option value="">اختر نوع الإجازة</option>
                                <option value="اعتيادية">اعتيادية</option>
                                <option value="عارضة">عارضة</option>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label fw-bold">القائم بالعمل أثناء الإجازة</label>
                            <input type="text" class="form-control" name="substitute_employee">
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label fw-bold">تاريخ بدء الإجازة *</label>
                            <input type="date" class="form-control" name="start_date" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label fw-bold">تاريخ انتهاء الإجازة *</label>
                            <input type="date" class="form-control" name="end_date" required>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label class="form-label fw-bold">توقيع طالب الإجازة</label>
                            <input type="text" class="form-control" name="applicant_signature">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label fw-bold">رئيس القسم</label>
                            <input type="text" class="form-control" name="department_head_approval">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label fw-bold">المدير المسئول</label>
                            <input type="text" class="form-control" name="responsible_manager_approval">
                        </div>
                    </div>
                    
                    <div class="text-center">
                        <button type="submit" name="add_leave" class="btn btn-primary btn-lg">
                            <i class="fas fa-save me-2"></i>
                            حفظ طلب الإجازة
                        </button>
                    </div>
                </form>
            </div>
        </div>
        <?php endif; ?>
        
        <?php if ($edit_leave): ?>
        <!-- نموذج تعديل طلب الإجازة -->
        <div class="card mb-4">
            <div class="card-header edit">
                <h4 class="mb-0">
                    <i class="fas fa-edit me-2"></i>
                    تعديل طلب الإجازة رقم <?php echo $edit_leave['id']; ?>
                </h4>
            </div>
            <div class="card-body">
                <form method="POST">
                    <input type="hidden" name="leave_id" value="<?php echo $edit_leave['id']; ?>">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label fw-bold">اسم الموظف *</label>
                            <input type="text" class="form-control" name="employee_name" value="<?php echo htmlspecialchars($edit_leave['employee_name']); ?>" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label fw-bold">السيد/مدير *</label>
                            <input type="text" class="form-control" name="manager_name" value="<?php echo htmlspecialchars($edit_leave['manager_name']); ?>" required>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label fw-bold">القسم *</label>
                            <select class="form-select" name="department" required>
                                <option value="الشئون القانونية" <?php echo ($edit_leave['department'] === 'الشئون القانونية') ? 'selected' : ''; ?>>الشئون القانونية</option>
                                <option value="الشئون الإدارية" <?php echo ($edit_leave['department'] === 'الشئون الإدارية') ? 'selected' : ''; ?>>الشئون الإدارية</option>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label fw-bold">نوع الإجازة *</label>
                            <select class="form-select" name="leave_type" required>
                                <option value="اعتيادية" <?php echo ($edit_leave['leave_type'] === 'اعتيادية') ? 'selected' : ''; ?>>اعتيادية</option>
                                <option value="عارضة" <?php echo ($edit_leave['leave_type'] === 'عارضة') ? 'selected' : ''; ?>>عارضة</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label fw-bold">تاريخ بدء الإجازة *</label>
                            <input type="date" class="form-control" name="start_date" value="<?php echo $edit_leave['start_date']; ?>" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label fw-bold">تاريخ انتهاء الإجازة *</label>
                            <input type="date" class="form-control" name="end_date" value="<?php echo $edit_leave['end_date']; ?>" required>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label fw-bold">القائم بالعمل أثناء الإجازة</label>
                        <input type="text" class="form-control" name="substitute_employee" value="<?php echo htmlspecialchars($edit_leave['substitute_employee']); ?>">
                    </div>
                    
                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label class="form-label fw-bold">توقيع طالب الإجازة</label>
                            <input type="text" class="form-control" name="applicant_signature" value="<?php echo htmlspecialchars($edit_leave['applicant_signature']); ?>">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label fw-bold">رئيس القسم</label>
                            <input type="text" class="form-control" name="department_head_approval" value="<?php echo htmlspecialchars($edit_leave['department_head_approval']); ?>">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label fw-bold">المدير المسئول</label>
                            <input type="text" class="form-control" name="responsible_manager_approval" value="<?php echo htmlspecialchars($edit_leave['responsible_manager_approval']); ?>">
                        </div>
                    </div>
                    
                    <div class="text-center">
                        <button type="submit" name="edit_leave" class="btn btn-success btn-lg me-2">
                            <i class="fas fa-save me-2"></i>
                            حفظ التعديلات
                        </button>
                        <a href="admin_leaves.php" class="btn btn-secondary btn-lg">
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
                    البحث والفلترة في جميع طلبات الإجازات
                </h4>
            </div>
            <div class="card-body">
                <form method="GET" action="admin_leaves.php">
                    <!-- إذا كان هناك تعديل، حافظ على معرف التعديل -->
                    <?php if (isset($_GET['edit'])): ?>
                        <input type="hidden" name="edit" value="<?php echo $_GET['edit']; ?>">
                    <?php endif; ?>
                    
                    <div class="row">
                        <div class="col-md-3 mb-3">
                            <label class="form-label fw-bold">البحث في النصوص</label>
                            <input type="text" class="form-control" name="search" value="<?php echo isset($_GET['search']) ? htmlspecialchars($_GET['search']) : ''; ?>" placeholder="ابحث في الاسم أو نوع الإجازة...">
                        </div>
                        <div class="col-md-2 mb-3">
                            <label class="form-label fw-bold">الحالة</label>
                            <select class="form-select" name="status">
                                <option value="">جميع الحالات</option>
                                <option value="قيد المراجعة" <?php echo (isset($_GET['status']) && $_GET['status'] === 'قيد المراجعة') ? 'selected' : ''; ?>>قيد المراجعة</option>
                                <option value="موافق عليه" <?php echo (isset($_GET['status']) && $_GET['status'] === 'موافق عليه') ? 'selected' : ''; ?>>موافق عليه</option>
                                <option value="مرفوض" <?php echo (isset($_GET['status']) && $_GET['status'] === 'مرفوض') ? 'selected' : ''; ?>>مرفوض</option>
                            </select>
                        </div>
                        <div class="col-md-3 mb-3">
                            <label class="form-label fw-bold">أنشأ بواسطة</label>
                            <select class="form-select" name="created_by">
                                <option value="">جميع المستخدمين</option>
                                <?php 
                                $creators = getLeaveCreators();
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
                        <div class="col-md-4 mb-3">
                            <label class="form-label fw-bold">نوع الإجازة</label>
                            <select class="form-select" name="leave_type">
                                <option value="">جميع الأنواع</option>
                                <option value="اعتيادية" <?php echo (isset($_GET['leave_type']) && $_GET['leave_type'] === 'اعتيادية') ? 'selected' : ''; ?>>اعتيادية</option>
                                <option value="عارضة" <?php echo (isset($_GET['leave_type']) && $_GET['leave_type'] === 'عارضة') ? 'selected' : ''; ?>>عارضة</option>
                            </select>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label fw-bold">القسم</label>
                            <select class="form-select" name="department">
                                <option value="">جميع الأقسام</option>
                                <option value="الشئون القانونية" <?php echo (isset($_GET['department']) && $_GET['department'] === 'الشئون القانونية') ? 'selected' : ''; ?>>الشئون القانونية</option>
                                <option value="الشئون الإدارية" <?php echo (isset($_GET['department']) && $_GET['department'] === 'الشئون الإدارية') ? 'selected' : ''; ?>>الشئون الإدارية</option>
                            </select>
                        </div>
                        <div class="col-md-2 mb-3">
    <label class="form-label fw-bold">السنة</label>
    <select class="form-select" name="year">
        <option value="">جميع السنوات</option>
        <?php 
        $current_year = date('Y');
        for ($i = $current_year; $i >= $current_year - 5; $i--): 
        ?>
            <option value="<?php echo $i; ?>" <?php echo (isset($_GET['year']) && $_GET['year'] == $i) ? 'selected' : ''; ?>>
                <?php echo $i; ?>
            </option>
        <?php endfor; ?>
    </select>
</div>
                    </div>
                    
                    <div class="row">
                        <div class="col-12 text-center">
                            <button type="submit" class="btn btn-primary me-2">
                                <i class="fas fa-filter me-1"></i>
                                تطبيق الفلاتر
                            </button>
                            <a href="admin_leaves.php" class="btn btn-secondary me-2">
                                <i class="fas fa-times me-1"></i>
                                إلغاء الفلاتر
                            </a>
                            <?php 
                            $search_params = [];
                            if (!empty($_GET['search'])) $search_params['search'] = $_GET['search'];
                            if (!empty($_GET['status'])) $search_params['status'] = $_GET['status'];
                            if (!empty($_GET['created_by'])) $search_params['created_by'] = $_GET['created_by'];
                            if (!empty($_GET['leave_type'])) $search_params['leave_type'] = $_GET['leave_type'];
                            if (!empty($_GET['department'])) $search_params['department'] = $_GET['department'];
                            if (!empty($_GET['date_from'])) $search_params['date_from'] = $_GET['date_from'];
                            if (!empty($_GET['date_to'])) $search_params['date_to'] = $_GET['date_to'];
                            if (!empty($_GET['year'])) $search_params['year'] = $_GET['year']; // إضافة فلتر السنة

                            
                            if (!empty($search_params)):
                            ?>
                            <a href="print_filtered_leaves.php?<?php echo http_build_query($search_params); ?>" class="btn btn-info me-2" target="_blank">
                                <i class="fas fa-print me-1"></i>
                                طباعة النتائج المفلترة
                            </a>
                            <?php endif; ?>
                            
                            <!-- عرض عدد النتائج -->
                            <?php if (!empty($search_params)): ?>
                                <span class="badge bg-success ms-2">
                                    <i class="fas fa-list-ol me-1"></i>
                                    <?php echo count($leaves); ?> نتيجة
                                </span>
                            <?php endif; ?>
                        </div>
                    </div>
                </form>
            </div>
        </div>
        
        <!-- قائمة طلبات الإجازات -->
        <div class="card">
            <div class="card-header">
                <h4 class="mb-0">
                    <i class="fas fa-list me-2"></i>
                    إدارة طلبات الإجازات
                </h4>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>الرقم</th>
                                <th>اسم الموظف</th>
                                <th>القسم</th>
                                <th>نوع الإجازة</th>
                                <th>تاريخ البداية</th>
                                <th>تاريخ النهاية</th>
                                <th>عدد الأيام</th>
                                <th>الحالة</th>
                                <th>أنشأ بواسطة</th>
                                <th>الإجراءات</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($leaves)): ?>
                                <tr>
                                    <td colspan="10" class="text-center text-muted py-4">
                                        <i class="fas fa-inbox fa-3x mb-3 d-block"></i>
                                        لا توجد طلبات إجازات حتى الآن
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($leaves as $leave): ?>
                                    <tr>
                                        <td><?php echo $leave['id']; ?></td>
                                        <td><?php echo htmlspecialchars($leave['employee_name']); ?></td>
                                        <td><?php echo htmlspecialchars($leave['department']); ?></td>
                                        <td><?php echo htmlspecialchars($leave['leave_type']); ?></td>
                                        <td><?php echo $leave['start_date']; ?></td>
                                        <td><?php echo $leave['end_date']; ?></td>
                                        <td><?php echo $leave['number_of_days']; ?> يوم</td>
                                        <td>
                                            <?php
                                            $status_class = '';
                                            switch ($leave['status']) {
                                                case 'قيد المراجعة':
                                                    $status_class = 'status-pending';
                                                    break;
                                                case 'موافق عليه':
                                                    $status_class = 'status-approved';
                                                    break;
                                                case 'مرفوض':
                                                    $status_class = 'status-rejected';
                                                    break;
                                            }
                                            ?>
                                            <span class="status-badge <?php echo $status_class; ?>">
                                                <?php echo $leave['status']; ?>
                                            </span>
                                        </td>
                                        <td><?php echo htmlspecialchars($leave['created_by']); ?></td>
<td>
    <div class="btn-group-vertical" role="group">
        <!-- صف الأزرار الأول -->
        <div class="btn-group mb-1" role="group">
            <a href="admin_leaves.php?edit=<?php echo $leave['id']; ?>" 
               class="btn btn-warning btn-sm" title="تعديل">
                <i class="fas fa-edit"></i>
            </a>
            <a href="print_leave.php?id=<?php echo $leave['id']; ?>" 
               class="btn btn-info btn-sm" target="_blank" title="طباعة">
                <i class="fas fa-print"></i>
            </a>
        </div>
        
        <!-- صف الأزرار الثاني -->
        <div class="btn-group mb-1" role="group">
            <?php if ($leave['status'] !== 'موافق عليه'): ?>
                <a href="admin_leaves.php?action=approve&id=<?php echo $leave['id']; ?>" 
                   class="btn btn-success btn-sm" 
                   onclick="return confirm('هل تريد الموافقة على هذا الطلب؟')" title="موافقة">
                    <i class="fas fa-check"></i>
                </a>
            <?php endif; ?>
            
            <?php if ($leave['status'] !== 'مرفوض'): ?>
                <a href="admin_leaves.php?action=reject&id=<?php echo $leave['id']; ?>" 
                   class="btn btn-danger btn-sm" 
                   onclick="return confirm('هل تريد رفض هذا الطلب؟')" title="رفض">
                    <i class="fas fa-times"></i>
                </a>
            <?php endif; ?>
            
            <?php if ($leave['status'] !== 'قيد المراجعة'): ?>
                <a href="admin_leaves.php?action=pending&id=<?php echo $leave['id']; ?>" 
                   class="btn btn-secondary btn-sm" 
                   onclick="return confirm('هل تريد إرجاع هذا الطلب لقيد المراجعة؟')" title="قيد المراجعة">
                    <i class="fas fa-clock"></i>
                </a>
            <?php endif; ?>
        </div>
        
        <!-- زر الحذف منفصل -->
        <a href="admin_leaves.php?action=delete&id=<?php echo $leave['id']; ?>" 
           class="btn btn-outline-danger btn-sm" 
           onclick="return confirm('هل أنت متأكد من حذف هذا الطلب؟')" title="حذف">
            <i class="fas fa-trash"></i>
        </a>
    </div>
</td>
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

