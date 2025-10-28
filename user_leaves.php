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
        created_at DATETIME DEFAULT (datetime('now','localtime'))
    )");
    
} catch (PDOException $e) {
    die("خطأ في الاتصال بقاعدة البيانات: " . $e->getMessage());
}

$message = '';

// دالة محسنة لحساب الرصيد المتبقي للموظف مع التجديد السنوي
function getEmployeeLeaveBalance($employee_name) {
    try {
        global $pdo;
        
        // الحصول على السنة الحالية
        $current_year = date('Y');
        
        // حساب الأيام المستخدمة في السنة الحالية - جميع الطلبات المعتمدة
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
        return 30; // في حالة الخطأ، إرجاع الرصيد الكامل
    }
}

// دالة حساب إجمالي الرصيد المستخدم (تحديث لتشمل جميع الإجازات)
function getEmployeeUsedDays($employee_name) {
    try {
        global $pdo;
        
        $current_year = date('Y');
        
        // حساب جميع الطلبات المعتمدة بغض النظر عن من أنشأها
        $stmt = $pdo->prepare("SELECT SUM(number_of_days) as used_days 
                              FROM leave_requests 
                              WHERE employee_name = ? 
                              AND status != 'مرفوض'
                              AND strftime('%Y', start_date) = ?");
        $stmt->execute([$employee_name, $current_year]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return $result['used_days'] ?? 0;
        
    } catch (PDOException $e) {
        return 0;
    }
}

// دالة الإحصائيات محدثة لتشمل جميع الإجازات
function getLeaveStatisticsByYear($employee_name, $year = null) {
    try {
        global $pdo;
        
        if ($year === null) {
            $year = date('Y');
        }
        
        // حساب جميع الطلبات المعتمدة بغض النظر عن من أنشأها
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

// معالجة إضافة طلب إجازة جديد
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_leave'])) {
    $employee_name = $_POST['employee_name'];
    $manager_name = $_POST['manager_name'];
    $department = $_POST['department'];
    $leave_type = $_POST['leave_type'];
    $start_date = $_POST['start_date'];
    $end_date = $_POST['end_date'];
    $substitute_employee = $_POST['substitute_employee'] ?? '';
    $applicant_signature = '';
    $department_head_approval = '';
    $responsible_manager_approval = '';
    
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
                    $responsible_manager_approval, $current_user
                ]);
                
                $message = '<div class="alert alert-success">تم إضافة طلب الإجازة بنجاح!</div>';
                
                // إعادة توجيه لتجنب إعادة الإرسال
                header('Location: user_leaves.php?success=1');
                exit();
            } catch (PDOException $e) {
                $message = '<div class="alert alert-danger">حدث خطأ: ' . $e->getMessage() . '</div>';
            }
        }
    } else {
        $message = '<div class="alert alert-warning">الرجاء ملء جميع الحقول المطلوبة.</div>';
    }
}

// عرض رسالة النجاح بعد إعادة التوجيه
if (isset($_GET['success']) && $_GET['success'] == '1') {
    $message = '<div class="alert alert-success">تم إضافة طلب الإجازة بنجاح!</div>';
}

// جلب طلبات الإجازات الخاصة بالمستخدم الحالي مع الفلترة
try {
    $sql = "SELECT * FROM leave_requests WHERE created_by = ?";
    $params = [$current_user];
    
    // إضافة شروط الفلترة
    if (!empty($_GET['search'])) {
        $sql .= " AND (leave_type LIKE ? OR department LIKE ?)";
        $search_term = '%' . $_GET['search'] . '%';
        $params[] = $search_term;
        $params[] = $search_term;
    }
    
    if (!empty($_GET['status'])) {
        $sql .= " AND status = ?";
        $params[] = $_GET['status'];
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
    $leaves = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $leaves = [];
}

// حساب الرصيد للمستخدم الحالي
$used_days = getEmployeeUsedDays($current_user);
$remaining_balance = getEmployeeLeaveBalance($current_user);
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>نظام طلبات الإجازات - المستخدم</title>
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
            background: linear-gradient(45deg, #FFC107, #FF9800);
            color: white;
            border-radius: 15px 15px 0 0 !important;
            padding: 20px;
        }
        
        .form-control, .form-select {
            border-radius: 10px;
            border: 2px solid #e9ecef;
            padding: 12px 15px;
            transition: all 0.3s ease;
        }
        
        .form-control:focus, .form-select:focus {
            border-color: #FFC107;
            box-shadow: 0 0 0 0.2rem rgba(255, 193, 7, 0.25);
        }
        
        .btn-primary {
            background: linear-gradient(45deg, #FFC107, #FF9800);
            border: none;
            border-radius: 10px;
            padding: 12px 30px;
            font-weight: 600;
            transition: all 0.3s ease;
        }
        
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(255, 193, 7, 0.4);
        }
        
        .btn-info {
            background: linear-gradient(45deg, #17a2b8, #138496);
            border: none;
            border-radius: 8px;
            padding: 8px 15px;
        }
        
        .btn-success {
            background: linear-gradient(45deg, #28a745, #20c997);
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
            background-color: rgba(255, 193, 7, 0.1);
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
        
        .alert-warning {
            background: linear-gradient(45deg, rgba(255, 193, 7, 0.1), rgba(255, 152, 0, 0.1));
            color: #856404;
            border-left: 4px solid #ffc107;
        }
        
        .balance-card {
            background: linear-gradient(45deg, #28a745, #20c997);
            color: white;
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 20px;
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
            <a class="navbar-brand fw-bold text-primary" href="user_dashboard.php">
                <i class="fas fa-calendar-check me-2"></i>
                نظام طلبات الإجازات
            </a>
            <div class="navbar-nav ms-auto">
                <span class="navbar-text me-3">
                    <i class="fas fa-user me-1"></i>
                    مرحباً، <?php echo htmlspecialchars($current_user); ?>
                </span>
            </div>
        </div>
    </nav>

    <div class="container main-container">
        <?php echo $message; ?>
        
<!-- عرض رصيد الإجازات -->
<?php
$current_year = date('Y');
$used_days = getEmployeeUsedDays($current_user);
$remaining_balance = getEmployeeLeaveBalance($current_user);
$statistics = getLeaveStatisticsByYear($current_user);
?>

<div class="row mb-4">
    <div class="col-md-8 mb-3">
        <div class="balance-card">
            <div class="row text-center">
                <div class="col-md-3">
                    <h3><i class="fas fa-calendar-alt me-2"></i>السنة</h3>
                    <h2><?php echo $current_year; ?></h2>
                    <small>السنة الحالية</small>
                </div>
                <div class="col-md-3">
                    <h3><i class="fas fa-gift me-2"></i>الرصيد السنوي</h3>
                    <h2>30 يوم</h2>
                    <small>الحد الأقصى</small>
                </div>
                <div class="col-md-3">
                    <h3><i class="fas fa-calendar-times me-2"></i>المستخدم</h3>
                    <h2><?php echo $used_days; ?> يوم</h2>
                    <small>في <?php echo $current_year; ?></small>
                </div>
                <div class="col-md-3">
                    <h3><i class="fas fa-calendar-check me-2"></i>المتبقي</h3>
                    <h2><?php echo $remaining_balance; ?> يوم</h2>
                    <small>متاح للاستخدام</small>
                </div>
            </div>
        </div>
    </div>
    
    <!-- بطاقة إحصائيات -->
    <div class="col-md-4 mb-3">
        <div class="card h-100">
            <div class="card-header" style="background: linear-gradient(45deg, #6f42c1, #563d7c);">
                <h5 class="mb-0 text-white">
                    <i class="fas fa-chart-pie me-2"></i>
                    إحصائيات <?php echo $current_year; ?>
                </h5>
            </div>
            <div class="card-body">
                <?php if (empty($statistics)): ?>
                    <p class="text-muted text-center">لا توجد إجازات هذا العام</p>
                <?php else: ?>
                    <?php foreach ($statistics as $stat): ?>
                        <div class="mb-2">
                            <strong><?php echo htmlspecialchars($stat['leave_type']); ?>:</strong>
                            <br>
                            <small class="text-muted">
                                <?php echo $stat['count']; ?> طلب | 
                                <?php echo $stat['total_days']; ?> يوم
                            </small>
                        </div>
                        <hr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- شريط تقدم الرصيد -->
<div class="card mb-4">
    <div class="card-body">
        <h6 class="fw-bold mb-3">مؤشر استخدام رصيد الإجازات لسنة <?php echo $current_year; ?></h6>
        <?php 
        $usage_percentage = $used_days > 0 ? ($used_days / 30) * 100 : 0;
        $progress_color = 'success';
        if ($usage_percentage > 80) {
            $progress_color = 'danger';
        } elseif ($usage_percentage > 60) {
            $progress_color = 'warning';
        }
        ?>
        <div class="progress" style="height: 20px;">
            <div class="progress-bar bg-<?php echo $progress_color; ?>" 
                 role="progressbar" 
                 style="width: <?php echo $usage_percentage; ?>%" 
                 aria-valuenow="<?php echo $usage_percentage; ?>" 
                 aria-valuemin="0" 
                 aria-valuemax="100">
                <?php echo round($usage_percentage, 1); ?>%
            </div>
        </div>
        <small class="text-muted">
            تم استخدام <?php echo $used_days; ?> يوم من أصل 30 يوم في <?php echo $current_year; ?>
        </small>
    </div>
</div>
        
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
                            <label class="form-label fw-bold">السيد/مدير *</label>
                            <input type="text" class="form-control" name="manager_name" required>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label fw-bold">القسم *</label>
                            <select class="form-select" name="department" required>
                                <option value="">اختر القسم</option>
                                <option value="الشئون القانونية">الشئون القانونية</option>
                                <option value="الشئون الإدارية">الشئون الإدارية</option>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label fw-bold">نوع الإجازة *</label>
                            <select class="form-select" name="leave_type" required>
                                <option value="">اختر نوع الإجازة</option>
                                <option value="اعتيادية">اعتيادية</option>
                                <option value="عارضة">عارضة</option>
                            </select>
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
                        <div class="col-md-6 mb-3">
                            <label class="form-label fw-bold">القائم بالعمل أثناء الإجازة</label>
                            <input type="text" class="form-control" name="substitute_employee">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label fw-bold">صافي الرصيد المتبقي</label>
                            <input type="text" class="form-control" value="<?php echo $remaining_balance; ?> يوم" readonly>
                        </div>
                    </div>
                    
                    <div class="text-center">
                        <button type="submit" name="add_leave" class="btn btn-primary btn-lg">
                            <i class="fas fa-save me-2"></i>
                            حفظ طلب الإجازة
                        </button>
                    </div>
                    <!-- أضف هذا التحذير في نموذج إضافة الإجازة الجديدة -->
<div class="alert alert-info mb-3">
    <i class="fas fa-info-circle me-2"></i>
    <strong>ملاحظة مهمة:</strong> الرصيد المعروض يشمل جميع الإجازات المعتمدة (التي أضافها المستخدم والإدارة).
    تأكد من عدد الأيام المطلوبة قبل إرسال الطلب.
</div>
                </form>
            </div>
        </div>
        
        <!-- قسم البحث والفلترة للمستخدم -->
        <div class="card mb-4">
            <div class="card-header" style="background: linear-gradient(45deg, #28a745, #20c997);">
                <h4 class="mb-0">
                    <i class="fas fa-search me-2"></i>
                    البحث والفلترة في إجازاتي
                </h4>
            </div>
            <div class="card-body">
                <form method="GET" action="user_leaves.php">
                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label class="form-label fw-bold">البحث في النصوص</label>
                            <input type="text" class="form-control" name="search" value="<?php echo isset($_GET['search']) ? htmlspecialchars($_GET['search']) : ''; ?>" placeholder="ابحث في نوع الإجازة أو القسم...">
                        </div>
                        <div class="col-md-3 mb-3">
                            <label class="form-label fw-bold">الحالة</label>
                            <select class="form-select" name="status">
                                <option value="">جميع الحالات</option>
                                <option value="قيد المراجعة" <?php echo (isset($_GET['status']) && $_GET['status'] === 'قيد المراجعة') ? 'selected' : ''; ?>>قيد المراجعة</option>
                                <option value="موافق عليه" <?php echo (isset($_GET['status']) && $_GET['status'] === 'موافق عليه') ? 'selected' : ''; ?>>موافق عليه</option>
                                <option value="مرفوض" <?php echo (isset($_GET['status']) && $_GET['status'] === 'مرفوض') ? 'selected' : ''; ?>>مرفوض</option>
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
                        <div class="col-md-1 mb-3 d-flex align-items-end">
                            <button type="submit" class="btn btn-success">
                                <i class="fas fa-search"></i>
                            </button>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-12 text-center">
                            <button type="submit" class="btn btn-primary me-2">
                                <i class="fas fa-filter me-1"></i>
                                تطبيق الفلاتر
                            </button>
                            <a href="user_leaves.php" class="btn btn-secondary me-2">
                                <i class="fas fa-times me-1"></i>
                                إلغاء الفلاتر
                            </a>
                            <?php 
                            $search_params = [];
                            if (!empty($_GET['search'])) $search_params['search'] = $_GET['search'];
                            if (!empty($_GET['status'])) $search_params['status'] = $_GET['status'];
                            if (!empty($_GET['date_from'])) $search_params['date_from'] = $_GET['date_from'];
                            if (!empty($_GET['date_to'])) $search_params['date_to'] = $_GET['date_to'];
                            $search_params['created_by'] = $current_user; // فلترة حسب المستخدم الحالي
                            
                            if (!empty($search_params)):
                            ?>
                            <a href="print_filtered_leaves.php?<?php echo http_build_query($search_params); ?>" class="btn btn-info" target="_blank">
                                <i class="fas fa-print me-1"></i>
                                طباعة النتائج المفلترة
                            </a>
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
                    إجازاتي
                </h4>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>الرقم</th>
                                <th>القسم</th>
                                <th>نوع الإجازة</th>
                                <th>تاريخ البداية</th>
                                <th>تاريخ النهاية</th>
                                <th>عدد الأيام</th>
                                <th>الحالة</th>
                                <th>تاريخ الطلب</th>
                                <th>الإجراءات</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($leaves)): ?>
                                <tr>
                                    <td colspan="9" class="text-center text-muted py-4">
                                        <i class="fas fa-inbox fa-3x mb-3 d-block"></i>
                                        لا توجد طلبات إجازات حتى الآن
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($leaves as $leave): ?>
                                    <tr>
                                        <td><?php echo $leave['id']; ?></td>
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
                                        <td><?php echo date('Y-m-d', strtotime($leave['created_at'])); ?></td>
                                        <td>
<?php if ($leave["status"] === "موافق عليه"): ?>
    <a href="print_leave.php?id=<?php echo $leave["id"]; ?>" class="btn btn-info btn-sm" target="_blank">
        <i class="fas fa-print"></i> طباعة
    </a>
                                        </td>
                                    </tr>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
// حساب عدد الأيام تلقائياً مع التحقق من الرصيد
document.addEventListener('DOMContentLoaded', function() {
    const startDateInput = document.querySelector('input[name="start_date"]');
    const endDateInput = document.querySelector('input[name="end_date"]');
    const remainingBalance = <?php echo $remaining_balance; ?>;
    
    function calculateDays() {
        if (startDateInput.value && endDateInput.value) {
            const startDate = new Date(startDateInput.value);
            const endDate = new Date(endDateInput.value);
            
            if (endDate < startDate) {
                alert('تاريخ النهاية يجب أن يكون بعد تاريخ البداية');
                endDateInput.value = '';
                return;
            }
            
            const timeDiff = endDate.getTime() - startDate.getTime();
            const daysDiff = Math.ceil(timeDiff / (1000 * 3600 * 24)) + 1;
            
            if (daysDiff > 0) {
                // التحقق من الرصيد المتاح
                if (daysDiff > remainingBalance) {
                    alert(`عذراً، عدد الأيام المطلوبة (${daysDiff}) يتجاوز رصيدك المتاح (${remainingBalance} يوم)`);
                    endDateInput.value = '';
                    return;
                }
                
                // عرض عدد الأيام للمستخدم (يمكن إضافة عنصر HTML لعرضه)
                console.log('عدد الأيام المطلوبة:', daysDiff);
                console.log('الرصيد المتبقي بعد هذه الإجازة:', remainingBalance - daysDiff);
            }
        }
    }
    
    startDateInput.addEventListener('change', calculateDays);
    endDateInput.addEventListener('change', calculateDays);
});
    </script>
</body>
</html>

