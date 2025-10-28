<?php

// --- بداية الإعدادات والاتصال بقاعدة البيانات ---
session_start();

// التحقق من تسجيل الدخول
if (!isset($_SESSION['user_id']) || !isset($_SESSION['username'])) {
    header('Location: login.php');
    exit;
}

// التحقق من صلاحيات الأدمن
if ($_SESSION['role'] !== 'admin') {
    header('Location: expenses_user.php'); // توجيه المستخدم العادي لصفحته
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


// --- بداية معالجة تغيير حالة الصرف ---

$message = ''; // متغير لتخزين رسائل النجاح أو الفشل

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_payment_status'])) {
    $expense_id = $_POST['expense_id'];
    $new_status = $_POST['payment_status'];
    $current_user = isset($_SESSION['filemanager']['logged']) ? $_SESSION['filemanager']['logged'] : 'تامر سعيد';
    
    try {
        // جلب بيانات المصروف الحالية
        $stmt = $pdo->prepare("SELECT * FROM expenses WHERE id = :id");
        $stmt->execute([':id' => $expense_id]);
        $expense = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($expense) {
            $payment_date = ($new_status === 'paid') ? date('Y-m-d H:i:s') : null;
            
            // تحديث حالة الصرف
            $stmt = $pdo->prepare("UPDATE expenses SET payment_status = :status, payment_date = :payment_date WHERE id = :id");
            $stmt->execute([
                ':status' => $new_status,
                ':payment_date' => $payment_date,
                ':id' => $expense_id
            ]);
            
            // إرسال إشعار تيليجرام
            $status_text = ($new_status === 'paid') ? 'تم الصرف' : 'في الانتظار';
            $telegram_message = "💳 *تم تغيير حالة الصرف*\n\n";
            $telegram_message .= "📅 *التاريخ:* " . htmlspecialchars($expense['expense_date']) . "\n";
            $telegram_message .= "💵 *المبلغ:* " . number_format($expense['amount'], 2) . " ج.م\n";
            $telegram_message .= "📝 *البيان:* " . htmlspecialchars($expense['description']) . "\n";
            $telegram_message .= "🏷️ *النوع:* " . htmlspecialchars($expense['type']) . "\n";
            
            if (!empty($expense['case_link'])) {
                $telegram_message .= "⚖️ *القضية:* " . htmlspecialchars($expense['case_link']) . "\n";
            }
            
            $telegram_message .= "📊 *الحالة الجديدة:* " . $status_text . "\n";
            $telegram_message .= "👤 *تم بواسطة:* " . htmlspecialchars($current_user) . "\n";
            $telegram_message .= "⏰ *الوقت:* " . date('Y-m-d H:i:s');
            
            sendTelegramMessage($telegram_message);
            
            $message = '<div class="alert alert-success">تم تغيير حالة الصرف بنجاح وإرسال إشعار.</div>';
        } else {
            $message = '<div class="alert alert-danger">المصروف المطلوب غير موجود.</div>';
        }
        
    } catch (PDOException $e) {
        $message = '<div class="alert alert-danger">حدث خطأ أثناء تغيير حالة الصرف: ' . $e->getMessage() . '</div>';
    }
}

// --- نهاية معالجة تغيير حالة الصرف ---

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_expense'])) {
    $expense_id = $_POST['expense_id'];
    $expense_date = $_POST['expense_date'];
    $amount = $_POST['amount'];
    $description = $_POST['description'];
    $type = $_POST['type'];
    $case_link = ($type === 'قضية') ? $_POST['case_link'] : null;
    $current_user = isset($_SESSION['filemanager']['logged']) ? $_SESSION['filemanager']['logged'] : 'تامر سعيد';

    // التحقق من أن الحقول الأساسية ليست فارغة
    if (!empty($expense_date) && !empty($amount) && !empty($description) && !empty($type)) {
        try {
            // جلب بيانات المصروف القديمة للمقارنة
            $stmt = $pdo->prepare("SELECT * FROM expenses WHERE id = :id");
            $stmt->execute([':id' => $expense_id]);
            $old_expense = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($old_expense) {
                // تحديث المصروف
                $stmt = $pdo->prepare(
                    "UPDATE expenses SET 
                     expense_date = :expense_date, 
                     amount = :amount, 
                     description = :description, 
                     type = :type, 
                     case_link = :case_link 
                     WHERE id = :id"
                );
                
                $stmt->execute([
                    ':expense_date' => $expense_date,
                    ':amount' => $amount,
                    ':description' => $description,
                    ':type' => $type,
                    ':case_link' => $case_link,
                    ':id' => $expense_id
                ]);

                // إرسال إشعار تيليجرام عند التعديل
                $telegram_message = "✏️ *تم تعديل مصروف (أدمن)*\n\n";
                $telegram_message .= "🆔 *رقم المصروف:* " . $expense_id . "\n\n";
                
                $telegram_message .= "📋 *البيانات القديمة:*\n";
                $telegram_message .= "📅 التاريخ: " . htmlspecialchars($old_expense['expense_date']) . "\n";
                $telegram_message .= "💵 المبلغ: " . number_format($old_expense['amount'], 2) . " ج.م\n";
                $telegram_message .= "📝 البيان: " . htmlspecialchars($old_expense['description']) . "\n";
                $telegram_message .= "🏷️ النوع: " . htmlspecialchars($old_expense['type']) . "\n";
                if (!empty($old_expense['case_link'])) {
                    $telegram_message .= "⚖️ القضية: " . htmlspecialchars($old_expense['case_link']) . "\n";
                }
                
                $telegram_message .= "\n📋 *البيانات الجديدة:*\n";
                $telegram_message .= "📅 التاريخ: " . htmlspecialchars($expense_date) . "\n";
                $telegram_message .= "💵 المبلغ: " . number_format($amount, 2) . " ج.م\n";
                $telegram_message .= "📝 البيان: " . htmlspecialchars($description) . "\n";
                $telegram_message .= "🏷️ النوع: " . htmlspecialchars($type) . "\n";
                if (!empty($case_link)) {
                    $telegram_message .= "⚖️ القضية: " . htmlspecialchars($case_link) . "\n";
                }
                
                $telegram_message .= "\n👤 *عدل بواسطة:* " . htmlspecialchars($current_user) . "\n";
                $telegram_message .= "⏰ *وقت التعديل:* " . date('Y-m-d H:i:s');
                
                sendTelegramMessage($telegram_message);
                
                $message = '<div class="alert alert-success">تم تعديل المصروف بنجاح وإرسال إشعار.</div>';
            } else {
                $message = '<div class="alert alert-danger">المصروف المطلوب تعديله غير موجود.</div>';
            }
            
        } catch (PDOException $e) {
            $message = '<div class="alert alert-danger">حدث خطأ أثناء تعديل المصروف: ' . $e->getMessage() . '</div>';
        }
    } else {
        $message = '<div class="alert alert-warning">الرجاء ملء جميع الحقول الأساسية.</div>';
    }
}
// --- بداية معالجة حذف مصروف ---

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_expense'])) {
    $expense_id = $_POST['expense_id'];
    // تحديد المستخدم الذي قام بالحذف: إذا كان مسجل دخول، استخدم اسمه، وإلا استخدم 'مستخدم غير مسجل'
    $current_user = isset($_SESSION['filemanager']['logged']) ? $_SESSION['filemanager']['logged'] : 'تامر سعيد';
    
    try {
        // جلب بيانات المصروف قبل الحذف لإرسال الإشعار
        $stmt = $pdo->prepare("SELECT * FROM expenses WHERE id = :id");
        $stmt->execute([':id' => $expense_id]);
        $expense_to_delete = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($expense_to_delete) {
            // حذف المصروف من قاعدة البيانات (الأدمن يمكنه حذف أي مصروف)
            $stmt = $pdo->prepare("DELETE FROM expenses WHERE id = :id");
            $stmt->execute([':id' => $expense_id]);
            
            // إرسال إشعار تيليجرام عند الحذف
            $telegram_message = "🗑️ *تم حذف مصروف (أدمن)*\n\n";
            $telegram_message .= "📅 *التاريخ:* " . htmlspecialchars($expense_to_delete['expense_date']) . "\n";
            $telegram_message .= "💵 *المبلغ:* " . number_format($expense_to_delete['amount'], 2) . " ج.م\n";
            $telegram_message .= "📝 *البيان:* " . htmlspecialchars($expense_to_delete['description']) . "\n";
            $telegram_message .= "🏷️ *النوع:* " . htmlspecialchars($expense_to_delete['type']) . "\n";
            
            if (!empty($expense_to_delete['case_link'])) {
                $telegram_message .= "⚖️ *القضية:* " . htmlspecialchars($expense_to_delete['case_link']) . "\n";
            }
            
            $telegram_message .= "📊 *حالة الصرف:* " . ($expense_to_delete['payment_status'] === 'paid' ? 'تم الصرف' : 'في الانتظار') . "\n";
            $telegram_message .= "👤 *أضيف بواسطة:* " . htmlspecialchars($expense_to_delete['added_by']) . "\n";
            $telegram_message .= "🗑️ *حذف بواسطة:* " . htmlspecialchars($current_user) . "\n";
            $telegram_message .= "⏰ *وقت الحذف:* " . date('Y-m-d H:i:s');
            
            sendTelegramMessage($telegram_message);
            
            $message = '<div class="alert alert-success">تم حذف المصروف بنجاح وإرسال إشعار.</div>';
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
    $added_by = isset($_SESSION['filemanager']['logged']) ? $_SESSION['filemanager']['logged'] : 'تامر سعيد';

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
            $telegram_message = "💰 *تم إضافة مصروف جديد (أدمن)*\n\n";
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
    $stmt = $pdo->query("SELECT * FROM expenses ORDER BY expense_date DESC, id DESC");
    $expenses = $stmt->fetchAll(PDO::FETCH_ASSOC);
                    $total_amount = 0;
                    $paid_amount = 0;
                    $pending_amount = 0;
                    $total_count = count($expenses);
                    $paid_count = 0;
                    $pending_count = 0;
                    
                    foreach ($expenses as $expense) {
                        $total_amount += $expense['amount'];
                        if ($expense['payment_status'] === 'paid') {
                            $paid_amount += $expense['amount'];
                            $paid_count++;
                        } else {
                            $pending_amount += $expense['amount'];
                            $pending_count++;
                        }
                    }
} catch (PDOException $e) {
    $message .= '<div class="alert alert-danger">حدث خطأ أثناء جلب المصروفات: ' . $e->getMessage() . '</div>';
}

// --- نهاية جلب المصروفات ---

// --- بداية جلب كل المصروفات لعرضها في الجدول ---

// --- بداية جلب المصروفات مع الفلاتر ---
$expenses = [];

// استقبال معاملات البحث والفلترة من الـ URL (بالأسماء الموحدة)
$search_text = $_GET["search_text"] ?? "";
$date_from = $_GET["date_from"] ?? "";
$date_to = $_GET["date_to"] ?? "";
$filter_type = $_GET["type"] ?? ""; // تم التعديل
$filter_status = $_GET["payment_status"] ?? ""; // تم التعديل
$filter_added_by = $_GET["added_by"] ?? ""; // تم التعديل


try {
    // بناء الاستعلام الأساسي
    $sql = "SELECT * FROM expenses WHERE 1=1"; // 1=1 لتسهيل إضافة شروط AND لاحقاً
    $params = []; // مصفوفة لتخزين قيم المعاملات لمنع SQL Injection

    // إضافة شرط البحث في النص (البيان أو رابط القضية)
    if (!empty($search_text)) {
        $sql .= " AND (description LIKE :search_text OR case_link LIKE :search_text2)";
        $params[":search_text"] = "%" . $search_text . "%";
        $params[":search_text2"] = "%" . $search_text . "%";
    }

    // إضافة شرط فلترة التاريخ من
    if (!empty($date_from)) {
        $sql .= " AND expense_date >= :date_from";
        $params[":date_from"] = $date_from;
    }

    // إضافة شرط فلترة التاريخ إلى
    if (!empty($date_to)) {
        $sql .= " AND expense_date <= :date_to";
        $params[":date_to"] = $date_to;
    }

    // إضافة شرط فلترة نوع المصروف
    if (!empty($filter_type)) {
        $sql .= " AND type = :filter_type";
        $params[":filter_type"] = $filter_type;
    }

    // إضافة شرط فلترة حالة الصرف
    if (!empty($filter_status)) {
        $sql .= " AND payment_status = :filter_status";
        $params[":filter_status"] = $filter_status;
    }

    // إضافة شرط فلترة المستخدم الذي أضاف المصروف
    if (!empty($filter_added_by)) {
        $sql .= " AND added_by = :filter_added_by";
        $params[":filter_added_by"] = $filter_added_by;
    }

    // ترتيب النتائج
    $sql .= " ORDER BY expense_date DESC, id DESC";

    // تنفيذ الاستعلام
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $expenses = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // جلب قائمة المستخدمين المميزين لملء قائمة الاختيار "أضيف بواسطة"
    $users_stmt = $pdo->query("SELECT DISTINCT added_by FROM expenses ORDER BY added_by");
    $users_list = $users_stmt->fetchAll(PDO::FETCH_COLUMN);

} catch (PDOException $e) {
    $message .= '<div class="alert alert-danger">حدث خطأ أثناء جلب المصروفات: ' . $e->getMessage() . '</div>';
}
// --- نهاية جلب المصروفات مع الفلاتر ---

// --- بداية حساب الإحصائيات بناءً على النتائج (المفلترة أو الكاملة) ---
$total_amount = 0;
$paid_amount = 0;
$pending_amount = 0;
$total_count = count($expenses); // $expenses هنا تحتوي على النتائج المفلترة
$paid_count = 0;
$pending_count = 0;

foreach ($expenses as $expense) {
    $total_amount += $expense['amount'];
    if ($expense['payment_status'] === 'paid') {
        $paid_amount += $expense['amount'];
        $paid_count++;
    } else {
        $pending_amount += $expense['amount'];
        $pending_count++;
    }
}
// --- نهاية حساب الإحصائيات ---

?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>إدارة المصروفات اليومية - الأدمن</title>
    <!-- استخدام نفس مكتبة Bootstrap و FontAwesome من المشروع الأساسي لتوحيد الشكل -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/4.7.0/css/font-awesome.min.css">
    <style>
        body {
            background-color: #f8f9fa;
        }
        .container {
            max-width: 1400px;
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
        .btn-status {
            background-color: #17a2b8;
            border-color: #17a2b8;
            color: white;
        }
        .btn-status:hover {
            background-color: #138496;
            border-color: #117a8b;
            color: white;
        }
        /* تنسيق المصروفات المصروفة */
        .paid-expense {
            background-color: #f8f9fa;
            border-left: 4px solid #28a745;
        }
        .pending-expense {
            border-left: 4px solid #ffc107;
        }
        /* تحسينات الإحصائيات */
.stats-card {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    border-radius: 15px;
    padding: 25px;
    color: white;
    box-shadow: 0 10px 30px rgba(0,0,0,0.2);
    transition: all 0.3s ease;
    position: relative;
    overflow: hidden;
}

.stats-card::before {
    content: '';
    position: absolute;
    top: 0;
    left: -100%;
    width: 100%;
    height: 100%;
    background: linear-gradient(90deg, transparent, rgba(255,255,255,0.2), transparent);
    transition: left 0.5s;
}

.stats-card:hover::before {
    left: 100%;
}

.stats-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 15px 40px rgba(0,0,0,0.3);
}

.stats-item {
    text-align: center;
    padding: 20px;
    background: rgba(255,255,255,0.1);
    border-radius: 12px;
    backdrop-filter: blur(10px);
    border: 1px solid rgba(255,255,255,0.2);
    transition: all 0.3s ease;
}

.stats-item:hover {
    background: rgba(255,255,255,0.2);
    transform: scale(1.05);
}

.stats-icon {
    font-size: 2.5rem;
    margin-bottom: 15px;
    animation: pulse 2s infinite;
}

.stats-number {
    font-size: 2rem;
    font-weight: bold;
    margin: 10px 0;
    counter-reset: number;
    animation: countUp 2s ease-out;
}

.stats-label {
    font-size: 0.9rem;
    opacity: 0.8;
    text-transform: uppercase;
    letter-spacing: 1px;
}

.progress-ring {
    width: 80px;
    height: 80px;
    margin: 0 auto 15px;
}

.progress-ring-circle {
    stroke: rgba(255,255,255,0.3);
    stroke-width: 4;
    fill: transparent;
    r: 35;
    cx: 40;
    cy: 40;
}

.progress-ring-progress {
    stroke: #fff;
    stroke-width: 4;
    stroke-linecap: round;
    fill: transparent;
    r: 35;
    cx: 40;
    cy: 40;
    stroke-dasharray: 220;
    stroke-dashoffset: 220;
    animation: progress 2s ease-out forwards;
}

@keyframes pulse {
    0%, 100% { transform: scale(1); }
    50% { transform: scale(1.1); }
}

@keyframes countUp {
    from { opacity: 0; transform: translateY(20px); }
    to { opacity: 1; transform: translateY(0); }
}

@keyframes progress {
    to { stroke-dashoffset: 0; }
}

/* ألوان مختلفة لكل إحصائية */
.stats-total { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); }
.stats-paid { background: linear-gradient(135deg, #56ab2f 0%, #a8e6cf 100%); }
.stats-pending { background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%); }
.stats-percentage { background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%); }
/* أضف هذا الـ CSS في قسم الـ style */
.btn-edit {
    background-color: #17a2b8;
    border-color: #17a2b8;
    color: white;
}
.btn-edit:hover {
    background-color: #138496;
    border-color: #117a8b;
    color: white;
}

/* تحسين ترتيب الأزرار */
.btn-group .btn {
    margin-left: 2px;
}

/* تحسين شكل المودال */
.modal-header {
    background-color: #f8f9fa;
    border-bottom: 2px solid #dee2e6;
}

.modal-title i {
    color: #17a2b8;
}
    </style>
</head>
<body>

    <nav class="navbar navbar-expand-lg navbar-dark bg-dark mb-4">
        <div class="container-fluid">
            <a class="navbar-brand" href="#">الشؤون الإدارية - المصروفات (الأدمن)</a>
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
               <div class="row mt-4">
    <div class="col-12">
        <h3 class="text-center mb-4">📊 إحصائيات المصروفات - لوحة الأدمن</h3>
    </div>
</div>

<div class="row g-4 mb-5">
    <div class="col-lg-3 col-md-6">
        <div class="stats-card stats-total">
            <div class="stats-item">
                <div class="stats-icon">
                    <i class="fa fa-money"></i>
                </div>
                <div class="stats-number" data-target="<?php echo $total_amount; ?>">
                    <?php echo number_format($total_amount, 2); ?> ج.م
                </div>
                <div class="stats-label">إجمالي المصروفات</div>
                <small style="opacity: 0.7;"><?php echo $total_count; ?> مصروف</small>
            </div>
        </div>
    </div>
    
    <div class="col-lg-3 col-md-6">
        <div class="stats-card stats-paid">
            <div class="stats-item">
                <div class="stats-icon">
                    <i class="fa fa-check-circle"></i>
                </div>
                <div class="stats-number">
                    <?php echo number_format($paid_amount, 2); ?> ج.م
                </div>
                <div class="stats-label">تم الصرف</div>
                <small style="opacity: 0.7;"><?php echo $paid_count; ?> مصروف</small>
            </div>
        </div>
    </div>
    
    <div class="col-lg-3 col-md-6">
        <div class="stats-card stats-pending">
            <div class="stats-item">
                <div class="stats-icon">
                    <i class="fa fa-clock-o"></i>
                </div>
                <div class="stats-number">
                    <?php echo number_format($pending_amount, 2); ?> ج.م
                </div>
                <div class="stats-label">في الانتظار</div>
                <small style="opacity: 0.7;"><?php echo $pending_count; ?> مصروف</small>
            </div>
        </div>
    </div>
    
    <div class="col-lg-3 col-md-6">
        <div class="stats-card stats-percentage">
            <div class="stats-item">
                <svg class="progress-ring">
                    <circle class="progress-ring-circle"></circle>
                    <circle class="progress-ring-progress" 
                            style="stroke-dashoffset: <?php echo 220 - (220 * ($total_amount > 0 ? ($paid_amount / $total_amount) : 0)); ?>"></circle>
                </svg>
                <div class="stats-number">
                    <?php echo $total_amount > 0 ? number_format(($paid_amount / $total_amount) * 100, 1) : 0; ?>%
                </div>
                <div class="stats-label">نسبة الصرف</div>
                <small style="opacity: 0.7;">من الإجمالي</small>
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
<!-- قسم البحث والفلترة (تم تعديله بالكامل) -->
<div class="card mb-4" style="background: linear-gradient(135deg, #ffc107 0%, #ff8f00 100%);">
    <div class="card-header text-center" style="background: transparent; border: none;">
        <h5 class="mb-0" style="color: #000; font-weight: bold;">
            <i class="fa fa-search"></i> البحث والفلترة
        </h5>
    </div>
    <div class="card-body">
        <form method="GET" action="" id="filterForm">
            <div class="row">
                <!-- البحث في المحتوى -->
                <div class="col-md-4 mb-3">
                    <label for="search_text" class="form-label" style="color: #000; font-weight: bold;">البحث في العنوان والمحتوى:</label>
                    <input type="text" class="form-control" id="search_text" name="search_text" 
                           placeholder="ابحث في النصوص والعناوين..." 
                           value="<?php echo htmlspecialchars($search_text); ?>">
                </div>
                
                <!-- من تاريخ -->
                <div class="col-md-2 mb-3">
                    <label for="date_from" class="form-label" style="color: #000; font-weight: bold;">من تاريخ:</label>
                    <input type="date" class="form-control" id="date_from" name="date_from" 
                           value="<?php echo htmlspecialchars($date_from); ?>">
                </div>
                
                <!-- إلى تاريخ -->
                <div class="col-md-2 mb-3">
                    <label for="date_to" class="form-label" style="color: #000; font-weight: bold;">إلى تاريخ:</label>
                    <input type="date" class="form-control" id="date_to" name="date_to" 
                           value="<?php echo htmlspecialchars($date_to); ?>">
                </div>
                
                <!-- فلترة حسب الحالة (تم تعديل name) -->
                <div class="col-md-2 mb-3">
                    <label for="filter_status" class="form-label" style="color: #000; font-weight: bold;">فلترة حسب الحالة:</label>
                    <select class="form-select" id="filter_status" name="payment_status">
                        <option value="">جميع الحالات</option>
                        <option value="paid" <?php echo ($filter_status === 'paid') ? 'selected' : ''; ?>>تم الصرف</option>
                        <option value="pending" <?php echo ($filter_status === 'pending') ? 'selected' : ''; ?>>في الانتظار</option>
                    </select>
                </div>
                
                <!-- فلترة حسب القائم بالعمل (تم تعديل name) -->
                <div class="col-md-2 mb-3">
                    <label for="filter_added_by" class="form-label" style="color: #000; font-weight: bold;">فلترة حسب القائم بالعمل:</label>
                    <select class="form-select" id="filter_added_by" name="added_by">
                        <option value="">جميع القائمين بالعمل</option>
                        <?php if (isset($users_list)): ?>
                            <?php foreach ($users_list as $user): ?>
                                <option value="<?php echo htmlspecialchars($user); ?>" 
                                        <?php echo ($filter_added_by === $user) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($user); ?>
                                </option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </select>
                </div>
            </div>
            
            <div class="row">
                <!-- نوع المصروف (تم تعديل name) -->
                <div class="col-md-3 mb-3">
                    <label for="filter_type" class="form-label" style="color: #000; font-weight: bold;">نوع المصروف:</label>
                    <select class="form-select" id="filter_type" name="type">
                        <option value="">جميع الأنواع</option>
                        <option value="إدارية" <?php echo ($filter_type === 'إدارية') ? 'selected' : ''; ?>>مصروفات إدارية</option>
                        <option value="قضية" <?php echo ($filter_type === 'قضية') ? 'selected' : ''; ?>>مصروفات قضائية</option>
                        <option value="اخري" <?php echo ($filter_type === 'اخري') ? 'selected' : ''; ?>>مصروفات أخرى</option>
                    </select>
                </div>
                
                <!-- أزرار التحكم -->
                <div class="col-md-9 mb-3 d-flex align-items-end">
                    <button type="submit" class="btn btn-primary me-2">
                        <i class="fa fa-search"></i> بحث
                    </button>
                    <button type="button" class="btn btn-secondary me-2" onclick="clearFilters()">
                        <i class="fa fa-times"></i> مسح الفلاتر
                    </button>
                    <button type="button" class="btn btn-success" onclick="printFilteredResults()">
                        <i class="fa fa-print"></i> طباعة النتائج
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>


        <!-- القسم الثاني: جدول عرض المصروفات -->
<div class="card-header d-flex justify-content-between align-items-center">
    <span><i class="fa fa-list-alt"></i> سجل المصروفات - لوحة الأدمن</span>
    <div class="btn-group">
        <button type="button" class="btn btn-success btn-sm" onclick="showPrintFilterModal()">
            <i class="fa fa-print"></i> طباعة مفلترة
        </button>
        <button type="button" class="btn btn-info btn-sm" onclick="printAllExpenses()">
            <i class="fa fa-print"></i> طباعة الكل
        </button>
    </div>
</div>

            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-bordered table-striped table-hover">
                        <thead class="table-dark">
                            <tr>
                                <th>التاريخ</th>
                                <th>المبلغ</th>
                                <th>البيان</th>
                                <th>النوع</th>
                                <th>القضية المرتبطة</th>
                                <th>أضيف بواسطة</th>
                                <th>حالة الصرف</th>
                                <th>تاريخ الصرف</th>
                                <th>الإجراءات</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($expenses)): ?>
                                <tr>
                                    <td colspan="9" class="text-center">لا توجد مصروفات مسجلة حتى الآن.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($expenses as $expense): ?>
                                    <tr class="<?php echo ($expense['payment_status'] === 'paid') ? 'paid-expense' : 'pending-expense'; ?>">
                                        <td><?php echo htmlspecialchars($expense['expense_date']); ?></td>
                                        <td><?php echo htmlspecialchars(number_format($expense['amount'], 2)); ?> ج.م</td>
                                        <td><?php echo htmlspecialchars($expense['description']); ?></td>
                                        <td>
                                            <span class="badge <?php echo ($expense['type'] === 'قضية') ? 'bg-success' : 'bg-secondary'; ?>">
                                                <?php echo htmlspecialchars($expense['type']); ?>
                                            </span>
                                        </td>
                                        <td><?php echo htmlspecialchars($expense['case_link'] ?? '---'); ?></td>
                                        <td><?php echo htmlspecialchars($expense['added_by']); ?></td>
                                        <td>
                                            <?php if ($expense['payment_status'] === 'paid'): ?>
                                                <span class="badge bg-success">تم الصرف</span>
                                            <?php else: ?>
                                                <span class="badge bg-warning text-dark">في الانتظار</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if (!empty($expense['payment_date'])): ?>
                                                <?php echo date('Y-m-d H:i', strtotime($expense['payment_date'])); ?>
                                            <?php else: ?>
                                                <span class="text-muted">---</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div class="btn-group-vertical" role="group">
                                                <div class="btn-group mb-1" role="group">
                                                    <a href="print_expense.php?id=<?php echo $expense['id']; ?>" 
                                                       class="btn btn-print btn-sm" 
                                                       title="طباعة سند الصرف"
                                                       target="_blank">
                                                        <i class="fa fa-print"></i>
                                                        طباعة
                                                    </a>
                                                                <button type="button" 
                    class="btn btn-info btn-sm" 
                    onclick="editExpense(<?php echo htmlspecialchars(json_encode($expense), ENT_QUOTES); ?>)"
                    title="تعديل المصروف">
                <i class="fa fa-edit"></i>
                تعديل
            </button>
                                                    <button type="button" 
                                                            class="btn btn-delete btn-sm" 
                                                            onclick="confirmDelete(<?php echo $expense['id']; ?>, '<?php echo htmlspecialchars($expense['description'], ENT_QUOTES); ?>')"
                                                            title="حذف المصروف">
                                                        <i class="fa fa-trash"></i>
                                                        حذف
                                                    </button>
                                                </div>
                                                <div class="btn-group" role="group">
                                                    <?php if ($expense['payment_status'] === 'pending'): ?>
                                                        <button type="button" 
                                                                class="btn btn-success btn-sm" 
                                                                onclick="changePaymentStatus(<?php echo $expense['id']; ?>, 'paid')"
                                                                title="تأكيد الصرف">
                                                            <i class="fa fa-check"></i>
                                                            تأكيد الصرف
                                                        </button>
                                                    <?php else: ?>
                                                        <button type="button" 
                                                                class="btn btn-warning btn-sm" 
                                                                onclick="changePaymentStatus(<?php echo $expense['id']; ?>, 'pending')"
                                                                title="إلغاء الصرف">
                                                            <i class="fa fa-undo"></i>
                                                            إلغاء الصرف
                                                        </button>
                                                    <?php endif; ?>
                                                </div>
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

    <!-- نموذج تأكيد الحذف المخفي -->
    <form id="deleteForm" method="POST" style="display: none;">
        <input type="hidden" name="delete_expense" value="1">
        <input type="hidden" name="expense_id" id="deleteExpenseId">
    </form>

    <!-- نموذج تغيير حالة الصرف المخفي -->
    <form id="statusForm" method="POST" style="display: none;">
        <input type="hidden" name="change_payment_status" value="1">
        <input type="hidden" name="expense_id" id="statusExpenseId">
        <input type="hidden" name="payment_status" id="statusValue">
    </form>

    <!-- تضمين Bootstrap JavaScript -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

    <script>
        // دالة إظهار/إخفاء حقل ربط القضية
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

        // دالة تأكيد الحذف
        function confirmDelete(expenseId, description) {
            if (confirm('هل أنت متأكد من حذف هذا المصروف؟\n\n' + description)) {
                document.getElementById('deleteExpenseId').value = expenseId;
                document.getElementById('deleteForm').submit();
            }
        }

        // دالة تغيير حالة الصرف
        function changePaymentStatus(expenseId, newStatus) {
            const statusText = (newStatus === 'paid') ? 'تأكيد الصرف' : 'إلغاء الصرف';
            if (confirm('هل أنت متأكد من ' + statusText + '؟')) {
                document.getElementById('statusExpenseId').value = expenseId;
                document.getElementById('statusValue').value = newStatus;
                document.getElementById('statusForm').submit();
            }
        }
        // دالة إظهار نافذة فلترة الطباعة
function showPrintFilterModal() {
    const modal = new bootstrap.Modal(document.getElementById('printFilterModal'));
    modal.show();
}

// دالة طباعة جميع المصروفات
function printAllExpenses() {
    window.open('print_filtered_expenses.php', '_blank');
}

// دالة طباعة المصروفات المفلترة
function printFilteredExpenses() {
    const form = document.getElementById('printFilterForm');
    const formData = new FormData(form);
    const params = new URLSearchParams(formData);
    window.open('print_filtered_expenses.php?' + params.toString(), '_blank');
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
<script>
// تأثير العد التصاعدي للأرقام
function animateNumbers() {
    const numbers = document.querySelectorAll('.stats-number');
    numbers.forEach(number => {
        const target = parseFloat(number.textContent.replace(/[^\d.-]/g, ''));
        if (target > 0) {
            let current = 0;
            const increment = target / 50;
            const timer = setInterval(() => {
                current += increment;
                if (current >= target) {
                    current = target;
                    clearInterval(timer);
                }
                if (number.textContent.includes('ج.م')) {
                    number.textContent = current.toFixed(2) + ' ج.م';
                } else if (number.textContent.includes('%')) {
                    number.textContent = current.toFixed(1) + '%';
                }
            }, 40);
        }
    });
}

// تشغيل الانيميشن عند تحميل الصفحة
document.addEventListener('DOMContentLoaded', function() {
    setTimeout(animateNumbers, 500);
});
// دالة فتح نافذة التعديل وملء البيانات
function editExpense(expense) {
    // ملء البيانات في نافذة التعديل
    document.getElementById('editExpenseId').value = expense.id;
    document.getElementById('editExpenseDate').value = expense.expense_date;
    document.getElementById('editAmount').value = expense.amount;
    document.getElementById('editDescription').value = expense.description;
    document.getElementById('editType').value = expense.type;
    
    // التعامل مع حقل القضية
    if (expense.type === 'قضية') {
        document.getElementById('editCaseLinkContainer').style.display = 'block';
        document.getElementById('editCaseLink').value = expense.case_link || '';
        document.getElementById('editCaseLink').required = true;
    } else {
        document.getElementById('editCaseLinkContainer').style.display = 'none';
        document.getElementById('editCaseLink').value = '';
        document.getElementById('editCaseLink').required = false;
    }
    
    // فتح النافذة المنبثقة
    const modal = new bootstrap.Modal(document.getElementById('editExpenseModal'));
    modal.show();
}

// دالة إظهار/إخفاء حقل ربط القضية في نافذة التعديل
function toggleEditCaseLink() {
    const typeSelect = document.getElementById('editType');
    const caseLinkContainer = document.getElementById('editCaseLinkContainer');
    
    if (typeSelect.value === 'قضية') {
        caseLinkContainer.style.display = 'block';
        document.getElementById('editCaseLink').required = true;
    } else {
        caseLinkContainer.style.display = 'none';
        document.getElementById('editCaseLink').required = false;
        document.getElementById('editCaseLink').value = '';
    }
}

</script>
<script>
// دالة مسح الفلاتر
function clearFilters() {
    document.getElementById("search_text").value = "";
    document.getElementById("date_from").value = "";
    document.getElementById("date_to").value = "";
    document.getElementById("filter_type").value = "";
    document.getElementById("filter_status").value = "";
    document.getElementById("filter_added_by").value = "";
    
    // إعادة تحميل الصفحة بدون معاملات (لمسح الفلاتر من الـ URL)
    window.location.href = window.location.pathname;
}

// دالة طباعة النتائج المفلترة
function printFilteredResults() {
    const form = document.getElementById("filterForm");
    const formData = new FormData(form); // جمع بيانات النموذج
    const params = new URLSearchParams(formData); // تحويلها إلى معاملات URL
    window.open("print_filtered_expenses.php?" + params.toString(), "_blank"); // فتح صفحة الطباعة مع الفلاتر
}
</script>

<div class="modal fade" id="editExpenseModal" tabindex="-1" aria-labelledby="editExpenseModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="editExpenseModalLabel">
                    <i class="fa fa-edit"></i> تعديل المصروف
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="POST" action="" id="editExpenseForm">
                <div class="modal-body">
                    <input type="hidden" name="edit_expense" value="1">
                    <input type="hidden" name="expense_id" id="editExpenseId">
                    
                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label for="editExpenseDate" class="form-label">تاريخ المصروف</label>
                            <input type="date" class="form-control" id="editExpenseDate" name="expense_date" required>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label for="editAmount" class="form-label">المبلغ (بالجنيه)</label>
                            <input type="number" step="0.01" class="form-control" id="editAmount" name="amount" required>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label for="editType" class="form-label">نوع المصروف</label>
                            <select class="form-select" id="editType" name="type" required onchange="toggleEditCaseLink()">
                                <option value="إدارية">مصروفات ادارية</option>
                                <option value="قضية">مصروفات قضائية</option>
                                <option value="اخري">مصروفات اخري</option>
                            </select>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-12 mb-3">
                            <label for="editDescription" class="form-label">بيان المصروف</label>
                            <textarea class="form-control" id="editDescription" name="description" rows="3" required></textarea>
                        </div>
                    </div>
                    <div class="row" id="editCaseLinkContainer" style="display: none;">
                        <div class="col-md-12 mb-3">
                            <label for="editCaseLink" class="form-label">ربط بقضية</label>
                            <input type="text" class="form-control" id="editCaseLink" name="case_link" placeholder="اكتب رقم القضية أو اسم الموكل">
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                        <i class="fa fa-times"></i> إلغاء
                    </button>
                    <button type="submit" class="btn btn-success">
                        <i class="fa fa-save"></i> حفظ التعديلات
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
<!-- Modal فلترة الطباعة -->
<div class="modal fade" id="printFilterModal" tabindex="-1" aria-labelledby="printFilterModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="printFilterModalLabel">
                    <i class="fa fa-filter"></i> فلترة المصروفات للطباعة
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="printFilterForm">
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="filterDateFrom" class="form-label">من تاريخ</label>
                            <input type="date" class="form-control" id="filterDateFrom" name="date_from">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="filterDateTo" class="form-label">إلى تاريخ</label>
                            <input type="date" class="form-control" id="filterDateTo" name="date_to">
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="filterType" class="form-label">نوع المصروف</label>
                            <select class="form-select" id="filterType" name="type">
                                <option value="">جميع الأنواع</option>
                                <option value="إدارية">مصروفات إدارية</option>
                                <option value="قضية">مصروفات قضائية</option>
                                <option value="اخري">مصروفات أخرى</option>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="filterStatus" class="form-label">حالة الصرف</label>
                            <select class="form-select" id="filterStatus" name="payment_status">
                                <option value="">جميع الحالات</option>
                                <option value="paid">تم الصرف</option>
                                <option value="pending">في الانتظار</option>
                            </select>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-12 mb-3">
                            <label for="filterAddedBy" class="form-label">أضيف بواسطة</label>
                            <select class="form-select" id="filterAddedBy" name="added_by">
                                <option value="">جميع المستخدمين</option>
                                <?php
                                try {
                                    $users_stmt = $pdo->query("SELECT DISTINCT added_by FROM expenses ORDER BY added_by");
                                    $users = $users_stmt->fetchAll(PDO::FETCH_COLUMN);
                                    foreach ($users as $user) {
                                        echo '<option value="' . htmlspecialchars($user) . '">' . htmlspecialchars($user) . '</option>';
                                    }
                                } catch (PDOException $e) {
                                    // في حالة الخطأ، لا نعرض شيء
                                }
                                ?>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                        <i class="fa fa-times"></i> إلغاء
                    </button>
                    <button type="button" class="btn btn-primary" onclick="printFilteredExpenses()">
                        <i class="fa fa-print"></i> طباعة المفلترة
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
</body>
</html>

