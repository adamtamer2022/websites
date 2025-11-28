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

// معالجة إضافة تصريح جديد
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_permit'])) {
    $name = $_POST['name'];
    $mission_type = $_POST['mission_type'];
    $mission_destination = $_POST['mission_destination'];
    $start_date = $_POST['start_date'];
    $start_time = $_POST['start_time'];
    $end_date = $_POST['end_date'];
    $end_time = $_POST['end_time'];
    $performer_signature = '';
    $department_head = '';
    $responsible_manager = '';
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
    $responsible_manager, $current_user
]);
            
            $message = '<div class="alert alert-success">تم إضافة تصريح المأمورية بنجاح!</div>';
            
            // إعادة توجيه لتجنب إعادة الإرسال
            header('Location: user.php?success=1');
            exit();
        } catch (PDOException $e) {
            $message = '<div class="alert alert-danger">حدث خطأ: ' . $e->getMessage() . '</div>';
        }
    } else {
        $message = '<div class="alert alert-warning">الرجاء ملء جميع الحقول المطلوبة.</div>';
    }
}

// عرض رسالة النجاح بعد إعادة التوجيه
if (isset($_GET['success']) && $_GET['success'] == '1') {
    $message = '<div class="alert alert-success">تم إضافة تصريح المأمورية بنجاح!</div>';
}

// جلب التصاريح الخاصة بالمستخدم الحالي مع الفلترة
try {
    $sql = "SELECT * FROM mission_permits WHERE created_by = ?";
    $params = [$current_user];
    
    // إضافة شروط الفلترة
    if (!empty($_GET['search'])) {
        $sql .= " AND (mission_type LIKE ? OR mission_destination LIKE ?)";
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
    $permits = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $permits = [];
}
// إضافة عمود is_approved للجداول القديمة (0 = غير معتمد، 1 = معتمد للطباعة)
try {
    $pdo->exec("ALTER TABLE mission_permits ADD COLUMN is_approved INTEGER DEFAULT 0");
} catch (PDOException $e) {
    // العمود موجود بالفعل
}
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>نظام تصاريح المأمورية - المستخدم</title>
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
        
        .alert-warning {
            background: linear-gradient(45deg, rgba(255, 193, 7, 0.1), rgba(255, 152, 0, 0.1));
            color: #856404;
            border-left: 4px solid #ffc107;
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
                <i class="fas fa-clipboard-list me-2"></i>
                نظام تصاريح المأمورية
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
                            <label class="form-label fw-bold">نوع المأمورية *</label>
                            <input type="text" class="form-control" name="mission_type" required>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label fw-bold">جهة المأمورية *</label>
                        <input type="text" class="form-control" name="mission_destination" required>
                    </div>
                        <div class="col-md-12 mb-3">
        <label class="form-label fw-bold">قيمة المأمورية (اختياري)</label>
        <input type="number" class="form-control" name="mission_value" step="0.01" min="0" placeholder="0.00">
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
                <!-- قسم البحث والفلترة للمستخدم -->
<div class="card mb-4">
    <div class="card-header" style="background: linear-gradient(45deg, #28a745, #20c997);">
        <h4 class="mb-0">
            <i class="fas fa-search me-2"></i>
            البحث والفلترة في مأمورياتي
        </h4>
    </div>
    <div class="card-body">
        <form method="GET" action="user.php">
            <div class="row">
                <div class="col-md-4 mb-3">
                    <label class="form-label fw-bold">البحث في النصوص</label>
                    <input type="text" class="form-control" name="search" value="<?php echo isset($_GET['search']) ? htmlspecialchars($_GET['search']) : ''; ?>" placeholder="ابحث في نوع المأمورية أو الوجهة...">
                </div>
                <div class="col-md-3 mb-3">
                    <label class="form-label fw-bold">الحالة</label>
                    <select class="form-select" name="status">
                        <option value="">جميع الحالات</option>
                        <option value="قيد التنفيذ" <?php echo (isset($_GET['status']) && $_GET['status'] === 'قيد التنفيذ') ? 'selected' : ''; ?>>قيد التنفيذ</option>
                        <option value="تم التنفيذ" <?php echo (isset($_GET['status']) && $_GET['status'] === 'تم التنفيذ') ? 'selected' : ''; ?>>تم التنفيذ</option>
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
                    <a href="user.php" class="btn btn-secondary me-2">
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
                    <a href="print_filtered_permits.php?<?php echo http_build_query($search_params); ?>" class="btn btn-info" target="_blank">
                        <i class="fas fa-print me-1"></i>
                        طباعة النتائج المفلترة
                    </a>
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
                    مأمورياتي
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
                                <th>الإجراءات</th>
                                <th>قيمة المأمورية</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($permits)): ?>
                                <tr>
                                    <td colspan="8" class="text-center text-muted py-4">
                                        <i class="fas fa-inbox fa-3x mb-3 d-block"></i>
                                        لا توجد مأموريات حتى الآن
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
<td>
    <?php if ($permit['status'] === 'قيد التنفيذ'): ?>
        
        <?php if ($permit['is_approved'] == 1): ?>
            <a href="print.php?id=<?php echo $permit["id"]; ?>" class="btn btn-info btn-sm" target="_blank">
                <i class="fas fa-print me-1"></i>
                طباعة
            </a>
        <?php else: ?>
            <span class="badge bg-secondary">
                <i class="fas fa-clock me-1"></i>
                بانتظار الاعتماد
            </span>
        <?php endif; ?>

    <?php else: ?>
        <span class="text-muted">تم الانتهاء</span>
    <?php endif; ?>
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
