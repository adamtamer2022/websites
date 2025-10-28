<?php
session_start();

// التحقق من تسجيل الدخول
if (!isset($_SESSION['user_id']) || !isset($_SESSION['username'])) {
    header('Location: login.php');
    exit;
}

// التحقق من صلاحيات المستخدم العادي (للتأكد أنه ليس أدمن)
if ($_SESSION['role'] === 'admin') {
    header('Location: expenses_admin.php'); // توجيه الأدمن لصفحته
    exit;
}

// الحصول على معلومات المستخدم المسجل
$current_user = $_SESSION['username'];
$current_user_full_name = $_SESSION['full_name'];
$current_user_role = $_SESSION['role'];


// دالة إرسال إشعار تيليجرام
function sendTelegramMessage($message, $inline_keyboard = null) {   
}

// تعريف اسم ملف قاعدة البيانات
$db_file = 'expenses.db';

try {
    // الاتصال بقاعدة بيانات SQLite. سيتم إنشاء الملف إذا لم يكن موجودًا.
    $pdo = new PDO('sqlite:' . $db_file);
    // تفعيل عرض الأخطاء لتسهيل التصحيح
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // إنشاء جدول المصروفات إذا لم يكن موجودًا مع الحقول الجديدة
    $pdo->exec("CREATE TABLE IF NOT EXISTS expenses (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        expense_date TEXT NOT NULL,
        amount REAL NOT NULL,
        description TEXT NOT NULL,
        type TEXT NOT NULL,
        case_link TEXT,
        receipt_path TEXT,
        added_by TEXT NOT NULL,
        payment_status TEXT DEFAULT 'pending',
        payment_date DATETIME NULL,
        created_at DATETIME DEFAULT (datetime('now','localtime'))
    )");

    // التحقق من وجود الحقول الجديدة وإضافتها إذا لم تكن موجودة
    $stmt = $pdo->query("PRAGMA table_info(expenses)");
    $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $has_payment_status = false;
    $has_payment_date = false;
    
    foreach ($columns as $column) {
        if ($column['name'] === 'payment_status') {
            $has_payment_status = true;
        }
        if ($column['name'] === 'payment_date') {
            $has_payment_date = true;
        }
    }

    if (!$has_payment_status) {
        $pdo->exec("ALTER TABLE expenses ADD COLUMN payment_status TEXT DEFAULT 'pending'");
    }
    
    if (!$has_payment_date) {
        $pdo->exec("ALTER TABLE expenses ADD COLUMN payment_date DATETIME NULL");
    }

} catch (PDOException $e) {
    // في حالة فشل الاتصال، يتم عرض رسالة خطأ واضحة
    die("فشل الاتصال بقاعدة البيانات: " . $e->getMessage());
}

// --- نهاية الإعدادات والاتصال بقاعدة البيانات ---


// --- بداية معالجة تحديث حالة الصرف عند الطباعة ---
$message = ''; // متغير لتخزين رسائل النجاح أو الفشل

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mark_as_paid_and_print'])) {
    $expense_id = $_POST['expense_id'];
    $current_user = isset($_SESSION['filemanager']['logged']) ? $_SESSION['filemanager']['logged'] : 'مستخدم غير مسجل';
    
    try {
        // جلب بيانات المصروف قبل التحديث لإرسال الإشعار
        $stmt = $pdo->prepare("SELECT * FROM expenses WHERE id = :id");
        $stmt->execute([':id' => $expense_id]);
        $expense_to_print = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($expense_to_print && $expense_to_print['payment_status'] === 'pending') {
            // تحديث حالة الصرف
            $stmt = $pdo->prepare("UPDATE expenses SET payment_status = 'paid', payment_date = datetime('now','localtime') WHERE id = :id AND payment_status = 'pending'");
            $stmt->execute([':id' => $expense_id]);
            
            // إرسال إشعار تيليجرام عند الطباعة
            $telegram_message = "🖨️ *تم الطباعة*\n\n";
            $telegram_message .= "📅 *التاريخ:* " . htmlspecialchars($expense_to_print['expense_date']) . "\n";
            $telegram_message .= "💵 *المبلغ:* " . number_format($expense_to_print['amount'], 2) . " ج.م\n";
            $telegram_message .= "📝 *البيان:* " . htmlspecialchars($expense_to_print['description']) . "\n";
            $telegram_message .= "🏷️ *النوع:* " . htmlspecialchars($expense_to_print['type']) . "\n";
            
            if (!empty($expense_to_print['case_link'])) {
                $telegram_message .= "⚖️ *القضية:* " . htmlspecialchars($expense_to_print['case_link']) . "\n";
            }
            
            $telegram_message .= "👤 *أضيف بواسطة:* " . htmlspecialchars($expense_to_print['added_by']) . "\n";
            $telegram_message .= "🖨️ *طبع بواسطة:* " . htmlspecialchars($current_user) . "\n";
            $telegram_message .= "⏰ *وقت الطباعة:* " . date('Y-m-d H:i:s');
            
            sendTelegramMessage($telegram_message);
            
            // Redirect to print page after update
            header('Location: print_expense.php?id=' . $expense_id . '&auto_print=1');
            exit;
        }
    } catch (PDOException $e) {
        $message = '<div class="alert alert-danger">حدث خطأ أثناء تحديث حالة الصرف: ' . $e->getMessage() . '</div>';
    }
}
// --- نهاية معالجة تحديث حالة الصرف عند الطباعة ---


// --- بداية معالجة حذف مصروف ---

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_expense'])) {
    $expense_id = $_POST['expense_id'];
    // تحديد المستخدم الذي قام بالحذف: إذا كان مسجل دخول، استخدم اسمه، وإلا استخدم 'مستخدم غير مسجل'
    $current_user = isset($_SESSION['filemanager']['logged']) ? $_SESSION['filemanager']['logged'] : 'مستخدم غير مسجل';
    
    try {
        // جلب بيانات المصروف قبل الحذف لإرسال الإشعار
        $stmt = $pdo->prepare("SELECT * FROM expenses WHERE id = :id");
        $stmt->execute([':id' => $expense_id]);
        $expense_to_delete = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($expense_to_delete) {
            // التحقق من حالة الصرف - المستخدم العادي لا يمكنه حذف المصروفات المصروفة
            if ($expense_to_delete['payment_status'] === 'paid') {
                $message = '<div class="alert alert-warning">لا يمكن حذف مصروف تم صرفه بالفعل. يرجى مراجعة الإدارة.</div>';
            } else {
                // حذف المصروف من قاعدة البيانات
                $stmt = $pdo->prepare("DELETE FROM expenses WHERE id = :id");
                $stmt->execute([':id' => $expense_id]);
                
                // إرسال إشعار تيليجرام عند الحذف
                $telegram_message = "🗑️ *تم حذف مصروف*\n\n";
                $telegram_message .= "📅 *التاريخ:* " . htmlspecialchars($expense_to_delete['expense_date']) . "\n";
                $telegram_message .= "💵 *المبلغ:* " . number_format($expense_to_delete['amount'], 2) . " ج.م\n";
                $telegram_message .= "📝 *البيان:* " . htmlspecialchars($expense_to_delete['description']) . "\n";
                $telegram_message .= "🏷️ *النوع:* " . htmlspecialchars($expense_to_delete['type']) . "\n";
                
                if (!empty($expense_to_delete['case_link'])) {
                    $telegram_message .= "⚖️ *القضية:* " . htmlspecialchars($expense_to_delete['case_link']) . "\n";
                }
                
                $telegram_message .= "👤 *أضيف بواسطة:* " . htmlspecialchars($expense_to_delete['added_by']) . "\n";
                $telegram_message .= "🗑️ *حذف بواسطة:* " . htmlspecialchars($current_user) . "\n";
                $telegram_message .= "⏰ *وقت الحذف:* " . date('Y-m-d H:i:s');
                
                sendTelegramMessage($telegram_message);
                
                $message = '<div class="alert alert-success">تم حذف المصروف بنجاح وإرسال إشعار.</div>';
            }
        } else {
            $message = '<div class="alert alert-danger">المصروف المطلوب حذفه غير موجود.</div>';
        }
        
    } catch (PDOException $e) {
        $message = '<div class="alert alert-danger">حدث خطأ أثناء حذف المصروف: ' . $e->getMessage() . '</div>';
    }
}

// --- نهاية معالجة حذف مصروف ---


// --- بداية معالجة إضافة مصروف جديد (عندما يتم إرسال النموذج) ---

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_expense'])) {
    // استقبال البيانات من النموذج
    $expense_date = $_POST['expense_date'];
    $amount = $_POST['amount'];
    $description = $_POST['description'];
    $type = $_POST['type'];
    $case_link = ($type === 'قضية') ? $_POST['case_link'] : null;
    // تحديد المستخدم الذي قام بالإضافة: إذا كان مسجل دخول، استخدم اسمه، وإلا استخدم 'مستخدم غير مسجل'
    $added_by = isset($_SESSION['filemanager']['logged']) ? $_SESSION['filemanager']['logged'] : 'مستخدم غير مسجل';

    // التحقق من أن الحقول الأساسية ليست فارغة
    if (!empty($expense_date) && !empty($amount) && !empty($description) && !empty($type)) {
        try {
            // تجهيز جملة الإدخال لمنع الحقن (SQL Injection)
            $stmt = $pdo->prepare(
                "INSERT INTO expenses (expense_date, amount, description, type, case_link, added_by, payment_status) 
                 VALUES (:expense_date, :amount, :description, :type, :case_link, :added_by, 'pending')"
            );

            // ربط المتغيرات بالقيم
            $stmt->bindParam(':expense_date', $expense_date);
            $stmt->bindParam(':amount', $amount);
            $stmt->bindParam(':description', $description);
            $stmt->bindParam(':type', $type);
            $stmt->bindParam(':case_link', $case_link);
            $stmt->bindParam(':added_by', $added_by);

            // تنفيذ الإدخال
            $stmt->execute();

            // إرسال إشعار تيليجرام عند إضافة مصروف جديد
            $telegram_message = "💰 *تم إضافة مصروف جديد*\n\n";
            $telegram_message .= "📅 *التاريخ:* " . htmlspecialchars($expense_date) . "\n";
            $telegram_message .= "💵 *المبلغ:* " . number_format($amount, 2) . " ج.م\n";
            $telegram_message .= "📝 *البيان:* " . htmlspecialchars($description) . "\n";
            $telegram_message .= "🏷️ *النوع:* " . htmlspecialchars($type) . "\n";
            
            if (!empty($case_link)) {
                $telegram_message .= "⚖️ *القضية:* " . htmlspecialchars($case_link) . "\n";
            }
            
            $telegram_message .= "👤 *أضيف بواسطة:* " . htmlspecialchars($added_by) . "\n";
            $telegram_message .= "⏰ *الوقت:* " . date('Y-m-d H:i:s');
            
            sendTelegramMessage($telegram_message);

            $message = '<div class="alert alert-success">تم إضافة المصروف بنجاح وإرسال إشعار.</div>';

        } catch (PDOException $e) {
            $message = '<div class="alert alert-danger">حدث خطأ أثناء إضافة المصروف: ' . $e->getMessage() . '</div>';
        }
    } else {
        $message = '<div class="alert alert-warning">الرجاء ملء جميع الحقول الأساسية.</div>';
    }
}

// --- نهاية معالجة إضافة مصروف جديد ---


// --- بداية جلب كل المصروفات لعرضها في الجدول ---

$expenses = [];
try {
    // جلب كل السجلات مرتبة من الأحدث إلى الأقدم
    $current_user = isset($_SESSION['filemanager']['logged']) ? $_SESSION['filemanager']['logged'] : 'مستخدم غير مسجل';
    $stmt = $pdo->prepare("SELECT * FROM expenses WHERE added_by = :added_by ORDER BY expense_date DESC, id DESC");
    $stmt->execute([':added_by' => $current_user]);
    $expenses = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $message .= '<div class="alert alert-danger">حدث خطأ أثناء جلب المصروفات: ' . $e->getMessage() . '</div>';
}

// --- نهاية جلب المصروفات ---

// --- بداية حساب إحصائيات المصروفات للمستخدم ---

// حساب إجمالي المصروفات
$total_expenses = 0;
$paid_expenses = 0;
$pending_expenses = 0;
$total_count = 0;
$paid_count = 0;
$pending_count = 0;

try {
    // حساب إجمالي المبالغ والعدد
    $current_user = isset($_SESSION["filemanager"]["logged"]) ? $_SESSION["filemanager"]["logged"] : "مستخدم غير مسجل";
    $stmt = $pdo->prepare("SELECT 
        COUNT(*) as total_count,
        SUM(amount) as total_amount,
        SUM(CASE WHEN payment_status = 'paid' THEN amount ELSE 0 END) as paid_amount,
        SUM(CASE WHEN payment_status = 'pending' THEN amount ELSE 0 END) as pending_amount,
        SUM(CASE WHEN payment_status = 'paid' THEN 1 ELSE 0 END) as paid_count,
        SUM(CASE WHEN payment_status = 'pending' THEN 1 ELSE 0 END) as pending_count
        FROM expenses WHERE added_by = :added_by");
    $stmt->execute([':added_by' => $current_user]);
    
    $stats = $stmt->fetch(PDO::FETCH_ASSOC);
    
    $total_expenses = $stats['total_amount'] ?? 0;
    $paid_expenses = $stats['paid_amount'] ?? 0;
    $pending_expenses = $stats['pending_amount'] ?? 0;
    $total_count = $stats['total_count'] ?? 0;
    $paid_count = $stats['paid_count'] ?? 0;
    $pending_count = $stats['pending_count'] ?? 0;
    
    // حساب نسبة الصرف
    $payment_percentage = ($total_expenses > 0) ? round(($paid_expenses / $total_expenses) * 100, 1) : 0;
    
} catch (PDOException $e) {
    // في حالة حدوث خطأ، استخدم القيم الافتراضية
    $total_expenses = 0;
    $paid_expenses = 0;
    $pending_expenses = 0;
    $payment_percentage = 0;
}

// --- نهاية حساب إحصائيات المصروفات ---

?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>إدارة المصروفات اليومية - المستخدم</title>
    <!-- استخدام نفس مكتبة Bootstrap و FontAwesome من المشروع الأساسي لتوحيد الشكل -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/4.7.0/css/font-awesome.min.css">
    <style>
        body {
            background-color: #f8f9fa;
        }
        .container {
            max-width: 1200px;
        }
        .card-header {
            font-weight: bold;
        }
        /* لجعل حقل ربط القضية يظهر ويختفي بسلاسة */
        #caseLinkContainer {
            display: none; /* إخفاء الحقل بشكل افتراضي */
        }
        .btn-print {
            background-color: #6f42c1;
            border-color: #6f42c1;
            color: white;
        }
        .btn-print:hover {
            background-color: #5a359a;
            border-color: #5a359a;
            color: white;
        }
        .btn-delete {
            background-color: #dc3545;
            border-color: #dc3545;
            color: white;
        }
        .btn-delete:hover {
            background-color: #c82333;
            border-color: #bd2130;
            color: white;
        }
        /* تنسيق المصروفات المصروفة */
        .paid-expense {
            text-decoration: line-through;
            opacity: 0.7;
            background-color: #f8f9fa;
        }
        .paid-badge {
            background-color: #28a745;
            color: white;
            padding: 2px 8px;
            border-radius: 12px;
            font-size: 0.8em;
            margin-right: 5px;
        }
        .pending-badge {
            background-color: #ffc107;
            color: #212529;
            padding: 2px 8px;
            border-radius: 12px;
            font-size: 0.8em;
            margin-right: 5px;
        }
    </style>
</head>
<body>

    <nav class="navbar navbar-expand-lg navbar-dark bg-dark mb-4">
        <div class="container-fluid">
            <a class="navbar-brand" href="#">الشؤون الإدارية - المصروفات (المستخدم)</a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav" aria-controls="navbarNav" aria-expanded="false" aria-label="Toggle navigation">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav me-auto">
                    <li class="nav-item">
                        <a class="nav-link" href="index.php"><i class="fa fa-files-o"></i> العودة لمدير الملفات</a>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <div class="container mt-5">
        <!-- عرض رسائل النجاح أو الخطأ -->
        <?php if (!empty($message )) echo $message; ?>

        <!-- لوحة إحصائيات المصروفات للمستخدم -->
        <div class="card mb-4" style="border: 1px solid #e0e0e0; border-radius: 8px; background: white;">
            <!-- عنوان اللوحة -->
            <div class="card-header" style="background: #2196F3; color: white; padding: 15px; border-radius: 8px 8px 0 0; text-align: center;">
                <h5 class="mb-0" style="font-weight: bold;">
                    <i class="fa fa-bar-chart"></i> إحصائيات المصروفات - لوحة المستخدم
                </h5>
            </div>
            
            <!-- البطاقات الإحصائية -->
            <div class="card-body" style="padding: 20px;">
                <div class="row g-3">
                    <!-- إجمالي المصروفات -->
                    <div class="col-md-3">
                        <div class="card text-center" style="background: #00BCD4; color: white; border: none; border-radius: 8px;">
                            <div class="card-body" style="padding: 20px;">
                                <h2 class="card-title" style="font-size: 2.5rem; font-weight: bold; margin-bottom: 10px;">
                                    <?php echo $total_count; ?>
                                </h2>
                                <p class="card-text" style="font-size: 1.1rem; margin-bottom: 5px;">إجمالي المصروفات</p>
                                <small style="font-size: 0.9rem; opacity: 0.9;">
                                    <?php echo number_format($total_expenses, 2); ?> ج.م
                                </small>
                            </div>
                        </div>
                    </div>
                    
                    <!-- تم الصرف -->
                    <div class="col-md-3">
                        <div class="card text-center" style="background: #4CAF50; color: white; border: none; border-radius: 8px;">
                            <div class="card-body" style="padding: 20px;">
                                <h2 class="card-title" style="font-size: 2.5rem; font-weight: bold; margin-bottom: 10px;">
                                    <?php echo $paid_count; ?>
                                </h2>
                                <p class="card-text" style="font-size: 1.1rem; margin-bottom: 5px;">تم الصرف</p>
                                <small style="font-size: 0.9rem; opacity: 0.9;">
                                    <?php echo number_format($paid_expenses, 2); ?> ج.م
                                </small>
                            </div>
                        </div>
                    </div>
                    
                    <!-- في الانتظار -->
                    <div class="col-md-3">
                        <div class="card text-center" style="background: #FF9800; color: white; border: none; border-radius: 8px;">
                            <div class="card-body" style="padding: 20px;">
                                <h2 class="card-title" style="font-size: 2.5rem; font-weight: bold; margin-bottom: 10px;">
                                    <?php echo $pending_count; ?>
                                </h2>
                                <p class="card-text" style="font-size: 1.1rem; margin-bottom: 5px;">في الانتظار</p>
                                <small style="font-size: 0.9rem; opacity: 0.9;">
                                    <?php echo number_format($pending_expenses, 2); ?> ج.م
                                </small>
                            </div>
                        </div>
                    </div>
                    
                    <!-- نسبة الصرف -->
                    <div class="col-md-3">
                        <div class="card text-center" style="background: #9C27B0; color: white; border: none; border-radius: 8px;">
                            <div class="card-body" style="padding: 20px;">
                                <h2 class="card-title" style="font-size: 2.5rem; font-weight: bold; margin-bottom: 10px;">
                                    <?php echo $payment_percentage; ?>%
                                </h2>
                                <p class="card-text" style="font-size: 1.1rem; margin-bottom: 5px;">نسبة الصرف</p>
                                <small style="font-size: 0.9rem; opacity: 0.9;">من الإجمالي</small>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- شريط التقدم -->
                <div class="row mt-4">
                    <div class="col-12">
                        <div class="card" style="background: #f8f9fa; border: 1px solid #e9ecef; border-radius: 8px;">
                            <div class="card-body" style="padding: 15px;">
                                <h6 class="mb-3" style="color: #495057; font-weight: bold;">تفصيل نسبة الصرف:</h6>
                                <div class="progress" style="height: 25px; border-radius: 12px;">
                                    <div class="progress-bar" 
                                         style="background-color: #4CAF50; width: <?php echo $payment_percentage; ?>%; border-radius: 12px;"
                                         role="progressbar" 
                                         aria-valuenow="<?php echo $payment_percentage; ?>" 
                                         aria-valuemin="0" 
                                         aria-valuemax="100">
                                        <strong><?php echo $payment_percentage; ?>%</strong>
                                    </div>
                                </div>
                                <div class="row mt-2">
                                    <div class="col-6">
                                        <small class="text-success">
                                            <i class="fa fa-check-circle"></i> 
                                            تم الصرف: <?php echo $paid_count; ?> مصروف
                                        </small>
                                    </div>
                                    <div class="col-6 text-end">
                                        <small class="text-warning">
                                            <i class="fa fa-clock-o"></i> 
                                            في الانتظار: <?php echo $pending_count; ?> مصروف
                                        </small>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- القسم الأول: نموذج إضافة مصروف جديد -->
        <div class="card mb-4">
            <div class="card-header">
                <i class="fa fa-plus-circle"></i> إضافة مصروف جديد
            </div>
            <div class="card-body">
                <form method="POST" action="">
                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label for="expense_date" class="form-label">تاريخ المصروف</label>
                            <input type="date" class="form-control" id="expense_date" name="expense_date" value="<?php echo date('Y-m-d'); ?>" required>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label for="amount" class="form-label">المبلغ (بالجنيه)</label>
                            <input type="number" step="0.01" class="form-control" id="amount" name="amount" placeholder="مثال: 150.50" required>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label for="type" class="form-label">نوع المصروف</label>
                            <select class="form-select" id="type" name="type" required onchange="toggleCaseLink()">
                                <option value="إدارية">مصروفات ادارية</option>
                                <option value="قضية">مصروفات قضائية</option>
                                <option value="اخري">مصروفات اخري</option>
                            </select>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-12 mb-3">
                            <label for="description" class="form-label">بيان المصروف</label>
                            <textarea class="form-control" id="description" name="description" rows="3" placeholder="اكتب هنا تفاصيل المصروف..." required></textarea>
                        </div>
                    </div>
                    <!-- هذا الحقل سيظهر فقط عند اختيار "مصروف قضية" -->
                    <div class="row" id="caseLinkContainer">
                        <div class="col-md-12 mb-3">
                            <label for="case_link" class="form-label">ربط بقضية</label>
                            <input type="text" class="form-control" id="case_link" name="case_link" placeholder="اكتب رقم القضية أو اسم الموكل">
                        </div>
                    </div>
                    <button type="submit" name="add_expense" class="btn btn-primary"><i class="fa fa-save"></i> حفظ المصروف</button>
                </form>
            </div>
        </div>

        <!-- القسم الثاني: جدول عرض المصروفات -->
        <div class="card">
            <div class="card-header">
                <i class="fa fa-table"></i> جدول المصروفات
            </div>
            <div class="card-body">
                <?php if (count($expenses) > 0): ?>
                    <div class="table-responsive">
                        <table class="table table-striped table-hover">
                            <thead class="table-dark">
                                <tr>
                                    <th>التاريخ</th>
                                    <th>المبلغ</th>
                                    <th>البيان</th>
                                    <th>النوع</th>
                                    <th>القضية</th>
                                    <th>أضيف بواسطة</th>
                                    <th>حالة الصرف</th>
                                    <th>الإجراءات</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($expenses as $expense): ?>
                                    <tr class="<?php echo ($expense['payment_status'] === 'paid') ? 'paid-expense' : ''; ?>">
                                        <td><?php echo htmlspecialchars($expense['expense_date']); ?></td>
                                        <td><?php echo number_format($expense['amount'], 2); ?> ج.م</td>
                                        <td><?php echo htmlspecialchars($expense['description']); ?></td>
                                        <td>
                                            <span class="badge bg-<?php echo ($expense['type'] === 'قضية') ? 'warning' : 'info'; ?>">
                                                <?php echo htmlspecialchars($expense['type']); ?>
                                            </span>
                                        </td>
                                        <td><?php echo !empty($expense['case_link']) ? htmlspecialchars($expense['case_link']) : '-'; ?></td>
                                        <td><?php echo htmlspecialchars($expense['added_by']); ?></td>
                                        <td>
                                            <?php if ($expense['payment_status'] === 'paid'): ?>
                                                <span class="paid-badge">تم الصرف</span>
                                            <?php else: ?>
                                                <span class="pending-badge">في الانتظار</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div class="btn-group" role="group">
                                                <!-- زر الطباعة مع تحديث الحالة -->
                                                <?php if ($expense['payment_status'] === 'pending'): ?>
                                                    <form method="POST" style="display: inline;" onsubmit="return confirm('سيتم تحديث حالة المصروف إلى \'تم الصرف\' عند الطباعة. هل تريد المتابعة؟');">
                                                        <input type="hidden" name="expense_id" value="<?php echo $expense['id']; ?>">
                                                        <button type="submit" name="mark_as_paid_and_print" class="btn btn-print btn-sm" title="طباعة وتحديث الحالة">
                                                            <i class="fa fa-print"></i> طباعة
                                                        </button>
                                                    </form>
                                                <?php else: ?>

                                                <?php endif; ?>
                                                
                                                <!-- زر الحذف (فقط للمصروفات غير المصروفة) -->
                                                <?php if ($expense['payment_status'] === 'pending'): ?>
                                                    <form method="POST" style="display: inline;" onsubmit="return confirm('هل أنت متأكد من حذف هذا المصروف؟');">
                                                        <input type="hidden" name="expense_id" value="<?php echo $expense['id']; ?>">
                                                        <button type="submit" name="delete_expense" class="btn btn-delete btn-sm" title="حذف">
                                                            <i class="fa fa-trash"></i>
                                                        </button>
                                                    </form>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="alert alert-info text-center">
                        <i class="fa fa-info-circle"></i> لا توجد مصروفات مسجلة حتى الآن.
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Bootstrap JavaScript -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    
    <script>
        // دالة لإظهار/إخفاء حقل ربط القضية
        function toggleCaseLink() {
            const typeSelect = document.getElementById('type');
            const caseLinkContainer = document.getElementById('caseLinkContainer');
            
            if (typeSelect.value === 'قضية') {
                caseLinkContainer.style.display = 'block';
                document.getElementById('case_link').required = true;
            } else {
                caseLinkContainer.style.display = 'none';
                document.getElementById('case_link').required = false;
                document.getElementById('case_link').value = '';
            }
        }
    </script>
<script>
// منع إعادة إرسال النموذج عند refresh
if (window.history.replaceState) {
    window.history.replaceState(null, null, window.location.href);
}

// أو استخدم هذا البديل
window.addEventListener('beforeunload', function(e) {
    // مسح بيانات POST من التاريخ
    if (performance.navigation.type === 1) { // reload
        window.history.replaceState({}, document.title, window.location.pathname);
    }
});

// حل آخر باستخدام sessionStorage
document.addEventListener('DOMContentLoaded', function() {
    // التحقق من وجود رسالة في sessionStorage
    const message = sessionStorage.getItem('flash_message');
    if (message) {
        // عرض الرسالة
        const alertDiv = document.createElement('div');
        alertDiv.innerHTML = message;
        const container = document.querySelector('.container');
        if (container && container.firstChild) {
            container.insertBefore(alertDiv, container.firstChild);
        }
        // حذف الرسالة من sessionStorage
        sessionStorage.removeItem('flash_message');
    }
});
</script>
</body>
</html>

