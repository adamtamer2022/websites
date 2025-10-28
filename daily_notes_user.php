<?php
// في بداية الملف، أضف هذا السطر
session_start();

// --- بداية متغيرات البحث والفلترة ---
$search_query = isset($_GET['search']) ? trim($_GET['search']) : '';
$status_filter = isset($_GET['status']) ? $_GET['status'] : '';
$performer_filter = isset($_GET['performer']) ? $_GET['performer'] : '';
$date_from = isset($_GET['date_from']) ? $_GET['date_from'] : '';
$date_to = isset($_GET['date_to']) ? $_GET['date_to'] : '';
// --- نهاية متغيرات البحث والفلترة ---

// --- بداية الإعدادات والاتصال بقاعدة البيانات ---
// عرض الرسائل من الجلسة
if (isset($_SESSION['message_display'])) {
    $message_display = $_SESSION['message_display'];
    unset($_SESSION['message_display']);
} else {
    $message_display = '';
}

// دالة إرسال رسائل التلجرام مع تحديد الـ webhook URL حسب القائم بالعمل
function sendTelegramMessage($message, $performer = '') {
    // التحقق من اسم طاهر الفحام وعدم إرسال رسالة له
    if (strpos($performer, 'Taher') !== false || strpos($performer, 'طاهر الفحام') !== false) {
        // عدم إرسال رسالة لطاهر الفحام
        return false; // أو يمكنك إرجاع رسالة توضيحية
    }
    
    // استخدام webhook الافتراضي للآخرين
    $webhookUrl = "https://script.google.com/macros/s/AKfycbw2ujJKJK5Sv4OOZt9sq2e05OD3aTFcqN3JyxFpV4DpSb0vFK1L4zMrDoNkAty9XGtK/exec";
    
    $data = [
        'message' => $message
    ];
    
    $post_fields = json_encode($data);
    
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $webhookUrl);
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $post_fields);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, array('Content-Type: application/json'));
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);
    
    $response = curl_exec($ch);
    curl_close($ch);
    
    return $response;
}
// --- بداية إعدادات المستخدم والصلاحيات ---
if (isset($_SESSION['full_name'])) {
    $current_user = $_SESSION['full_name'];
} else {
    // توجيه المستخدم لصفحة تسجيل الدخول إذا لم يكن مسجلاً
    header('Location: login.php');
    exit();
}
$user_role = 'user';
// --- نهاية إعدادات المستخدم والصلاحيات ---

$db_file = 'daily_notes.db';

// إنشاء مجلد الملفات الرئيسي إذا لم يكن موجوداً
$main_files_dir = 'main-files/ملفات-ملاحظات';
if (!file_exists($main_files_dir)) {
    mkdir($main_files_dir, 0755, true);
}

try {
    $pdo = new PDO('sqlite:' . $db_file);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $pdo->exec("CREATE TABLE IF NOT EXISTS daily_notes (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        note_date TEXT NOT NULL,
        title TEXT NOT NULL,
        note_content TEXT NOT NULL,
        status TEXT NOT NULL DEFAULT 'قيد التنفيذ',
        added_by TEXT NOT NULL,
        performer TEXT,
        created_at DATETIME DEFAULT (datetime('now','localtime'))
    )");

    // إنشاء جدول الملفات
    $pdo->exec("CREATE TABLE IF NOT EXISTS note_files (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        note_id INTEGER NOT NULL,
        file_name TEXT NOT NULL,
        original_name TEXT NOT NULL,
        file_path TEXT NOT NULL,
        file_size INTEGER NOT NULL,
        upload_date DATETIME DEFAULT (datetime('now','localtime')),
        FOREIGN KEY (note_id) REFERENCES daily_notes (id) ON DELETE CASCADE
    )");

    try {
        $pdo->exec("ALTER TABLE daily_notes ADD COLUMN title TEXT NOT NULL DEFAULT 'بدون عنوان'");
    } catch (PDOException $e) {
        // تجاهل الخطأ
    }

} catch (PDOException $e) {
    die("فشل الاتصال بقاعدة البيانات: " . $e->getMessage());
}

// دالة لإنشاء مجلد للملاحظة
function createNoteFolder($noteId, $noteTitle) {
    global $main_files_dir;
    
    // تنظيف اسم المجلد من الأحرف غير المسموحة
    $folderName = preg_replace('/[^a-zA-Z0-9\u0600-\u06FF\s\-_]/', '', $noteTitle);
    $folderName = trim($folderName);
    if (empty($folderName)) {
        $folderName = "ملاحظة_" . $noteId;
    } else {
        $folderName = $noteId . "_" . $folderName;
    }
    
    $folderPath = $main_files_dir . '/' . $folderName;
    
    if (!file_exists($folderPath)) {
        mkdir($folderPath, 0755, true);
    }
    
    return $folderPath;
}

// دالة لرفع الملفات
function uploadFiles($noteId, $noteTitle, $files) {
    global $pdo;
    
    $folderPath = createNoteFolder($noteId, $noteTitle);
    $uploadedFiles = [];
    
    foreach ($files['tmp_name'] as $key => $tmpName) {
        if ($files['error'][$key] == 0) {
            $originalName = $files['name'][$key];
            $fileSize = $files['size'][$key];
            $fileExtension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
            
            // تحديد الملفات المسموحة
            $allowedExtensions = ['pdf', 'doc', 'docx', 'txt', 'jpg', 'jpeg', 'png', 'gif', 'zip', 'rar', 'xlsx', 'xls'];
            
            if (in_array($fileExtension, $allowedExtensions)) {
                // إنشاء اسم فريد للملف
                $fileName = time() . '_' . $key . '.' . $fileExtension;
                $filePath = $folderPath . '/' . $fileName;
                
                if (move_uploaded_file($tmpName, $filePath)) {
                    // حفظ معلومات الملف في قاعدة البيانات
                    $stmt = $pdo->prepare("INSERT INTO note_files (note_id, file_name, original_name, file_path, file_size) VALUES (?, ?, ?, ?, ?)");
                    $stmt->execute([$noteId, $fileName, $originalName, $filePath, $fileSize]);
                    
                    $uploadedFiles[] = $originalName;
                }
            }
        }
    }
    
    return $uploadedFiles;
}

// --- نهاية الإعدادات ---

// --- بداية معالجة الطلبات ---

// 1. معالجة إضافة ملاحظة جديدة - مُحدث مع الملفات
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_note'])) {
    $note_date = $_POST['note_date'];
    $title = $_POST['title'];
    $note_content = $_POST['note_content'];
    $performer = $_POST['performer'] ?? '';
    
    // توحيد اسم "طاهر الفحام" عند الإدخال
    $trimmed_performer = trim($performer);
    if ($trimmed_performer === 'طاهر' || $trimmed_performer === 'الفحام') {
        $performer = 'طاهر الفحام';
    }

    if (!empty($note_date) && !empty($title) && !empty($note_content)) {
        try {
            $stmt = $pdo->prepare("INSERT INTO daily_notes (note_date, title, note_content, added_by, performer) VALUES (:note_date, :title, :note_content, :added_by, :performer)");
            $stmt->execute([':note_date' => $note_date, ':title' => $title, ':note_content' => $note_content, ':added_by' => $current_user, ':performer' => $performer]);
            
            $noteId = $pdo->lastInsertId();
            
            // رفع الملفات إذا تم اختيارها
            if (!empty($_FILES['note_files']['name'][0])) {
                $uploadedFiles = uploadFiles($noteId, $title, $_FILES['note_files']);
                if (!empty($uploadedFiles)) {
                    $_SESSION['message_display'] = '<div class="alert alert-success">تم إضافة الملاحظة بنجاح مع ' . count($uploadedFiles) . ' ملف(ات).</div>';
                } else {
                    $_SESSION['message_display'] = '<div class="alert alert-success">تم إضافة الملاحظة بنجاح.</div>';
                }
            } else {
                $_SESSION['message_display'] = '<div class="alert alert-success">تم إضافة الملاحظة بنجاح.</div>';
            }
            
        } catch (PDOException $e) {
            $_SESSION['message_display'] = '<div class="alert alert-danger">حدث خطأ: ' . $e->getMessage() . '</div>';
        }
    } else {
        $_SESSION['message_display'] = '<div class="alert alert-warning">الرجاء ملء جميع الحقول.</div>';
    }
    
    header('Location: ' . $_SERVER['PHP_SELF']);
    exit();
}

// معالجة رفع ملفات إضافية لملاحظة موجودة
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['upload_files'])) {
    $noteId = $_POST['note_id'];
    
    // جلب معلومات الملاحظة
    $stmt = $pdo->prepare("SELECT title, performer FROM daily_notes WHERE id = ?");
    $stmt->execute([$noteId]);
    $note = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($note && !empty($_FILES['additional_files']['name'][0])) {
        $uploadedFiles = uploadFiles($noteId, $note['title'], $_FILES['additional_files']);
        if (!empty($uploadedFiles)) {
            $_SESSION['message_display'] = '<div class="alert alert-success">تم رفع ' . count($uploadedFiles) . ' ملف(ات) بنجاح.</div>';
            
            // إرسال رسالة تليجرام عند إضافة ملفات جديدة
            foreach ($uploadedFiles as $fileName) {
                $telegram_message = "📎 <b>ملف جديد تم إضافته</b>\n\n";
                $telegram_message .= "📋 <b>الملاحظة:</b> " . htmlspecialchars($note['title']) . "\n";
                $telegram_message .= "📄 <b>اسم الملف:</b> " . htmlspecialchars($fileName) . "\n";
                $telegram_message .= "👤 <b>القائم بالعمل:</b> " . htmlspecialchars($note['performer']) . "\n";
                $telegram_message .= "✍️ <b>أضيف بواسطة:</b> " . htmlspecialchars($current_user) . "\n";
                $telegram_message .= "⏰ <b>الوقت:</b> " . date('Y-m-d H:i:s');
                
                sendTelegramMessage($telegram_message, $note["performer"]);
            }
        } else {
            $_SESSION['message_display'] = '<div class="alert alert-warning">لم يتم رفع أي ملفات.</div>';
        }
    } else {
        $_SESSION['message_display'] = '<div class="alert alert-warning">لم يتم اختيار أي ملفات للرفع.</div>';
    }
    
    header('Location: ' . $_SERVER['PHP_SELF']);
    exit();
}

// معالجة حذف ملف
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_file'])) {
    $fileId = $_POST['file_id'];
    
    try {
        // جلب معلومات الملف والملاحظة
        $stmt = $pdo->prepare("SELECT nf.file_path, nf.original_name, n.title, n.performer 
                               FROM note_files nf 
                               JOIN daily_notes n ON nf.note_id = n.id 
                               WHERE nf.id = ?");
        $stmt->execute([$fileId]);
        $fileData = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($fileData) {
            // حذف الملف من النظام
            if (file_exists($fileData['file_path'])) {
                unlink($fileData['file_path']);
            }
            
            // حذف الملف من قاعدة البيانات
            $stmt = $pdo->prepare("DELETE FROM note_files WHERE id = ?");
            $stmt->execute([$fileId]);
            
            $_SESSION['message_display'] = '<div class="alert alert-success">تم حذف الملف بنجاح.</div>';
            
            // إرسال رسالة تليجرام عند حذف ملف
            $telegram_message = "🗑️ <b>تم حذف ملف</b>\n\n";
            $telegram_message .= "📋 <b>الملاحظة:</b> " . htmlspecialchars($fileData['title']) . "\n";
            $telegram_message .= "📄 <b>اسم الملف:</b> " . htmlspecialchars($fileData['original_name']) . "\n";
            $telegram_message .= "👤 <b>القائم بالعمل:</b> " . htmlspecialchars($fileData['performer']) . "\n";
            $telegram_message .= "✍️ <b>حذف بواسطة:</b> " . htmlspecialchars($current_user) . "\n";
            $telegram_message .= "⏰ <b>الوقت:</b> " . date('Y-m-d H:i:s');
            
            sendTelegramMessage($telegram_message, $note["performer"]);
        }
    } catch (PDOException $e) {
        $_SESSION['message_display'] = '<div class="alert alert-danger">حدث خطأ في حذف الملف: ' . $e->getMessage() . '</div>';
    }
    
    header('Location: ' . $_SERVER['PHP_SELF']);
    exit();
}

// 2. معالجة تعديل ملاحظة - مُحدث
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_note'])) {
    $note_id = $_POST['edit_note_id'];
    $note_content = $_POST['edit_note_content'];
    
    if (!empty($note_id) && !empty($note_content)) {
        try {
            // جلب بيانات الملاحظة قبل التعديل
            $stmt = $pdo->prepare("SELECT * FROM daily_notes WHERE id = :id");
            $stmt->execute([':id' => $note_id]);
            $note = $stmt->fetch(PDO::FETCH_ASSOC);
            
            // تحديث الملاحظة
            $stmt = $pdo->prepare("UPDATE daily_notes SET note_content = :note_content WHERE id = :id");
            $stmt->execute([':note_content' => $note_content, ':id' => $note_id]);
            
            // إرسال رسالة تلجرام عند التعديل
            if ($note) {
                $telegram_message = "🔄 تم تعديل ملاحظة:\n\n";
                $telegram_message .= "📅 التاريخ: " . $note['note_date'] . "\n";
                $telegram_message .= "📝 العنوان: " . $note['title'] . "\n";
                $telegram_message .= "👤 القائم بالعمل: " . ($note['performer'] ?? 'غير محدد') . "\n";
                $telegram_message .= "📄 المحتوى الجديد: " . $note_content . "\n";
                $telegram_message .= "👨‍💼 تم التعديل بواسطة: " . $current_user;
                
                sendTelegramMessage($telegram_message, $note["performer"]);
            }
            
            $_SESSION['message_display'] = '<div class="alert alert-success">تم تعديل الملاحظة بنجاح.</div>';
        } catch (PDOException $e) {
            $_SESSION['message_display'] = '<div class="alert alert-danger">حدث خطأ أثناء التعديل: ' . $e->getMessage() . '</div>';
        }
    } else {
         $_SESSION['message_display'] = '<div class="alert alert-warning">حقل نص الملاحظة مطلوب.</div>';
    }
    
    header('Location: ' . $_SERVER['PHP_SELF']);
    exit();
}

// 3. معالجة تغيير حالة الملاحظة - مُحدث
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['complete_note'])) {
    $note_id = $_POST['note_id'];
    try {
        // جلب بيانات الملاحظة قبل تغيير الحالة
        $stmt = $pdo->prepare("SELECT * FROM daily_notes WHERE id = :id");
        $stmt->execute([':id' => $note_id]);
        $note = $stmt->fetch(PDO::FETCH_ASSOC);
        
        // تحديث حالة الملاحظة
        $stmt = $pdo->prepare("UPDATE daily_notes SET status = 'تم التنفيذ' WHERE id = :id");
        $stmt->execute([':id' => $note_id]);
        
        // إرسال رسالة تلجرام عند تغيير الحالة إلى "تم التنفيذ"
        if ($note) {
            $telegram_message = "✅ تم إنجاز مهمة:\n\n";
            $telegram_message .= "📅 التاريخ: " . $note['note_date'] . "\n";
            $telegram_message .= "📝 العنوان: " . $note['title'] . "\n";
            $telegram_message .= "👤 القائم بالعمل: " . ($note['performer'] ?? 'غير محدد') . "\n";
            $telegram_message .= "📄 المحتوى: " . $note['note_content'] . "\n";
            $telegram_message .= "🎉 تم تحديث الحالة إلى: تم التنفيذ";
            
            sendTelegramMessage($telegram_message, $fileData["performer"]);
        }
        
        $_SESSION['message_display'] = '<div class="alert alert-info">تم تحديث حالة الملاحظة.</div>';
    } catch (PDOException $e) {
        $_SESSION['message_display'] = '<div class="alert alert-danger">حدث خطأ: ' . $e->getMessage() . '</div>';
    }
    
    header('Location: ' . $_SERVER['PHP_SELF']);
    exit();
}

// 4. معالجة حذف ملاحظة - مُحدث
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_note'])) {
    $note_id = $_POST['note_id'];
    try {
        // جلب معلومات الملاحظة والملفات المرتبطة بها
        $stmt = $pdo->prepare("SELECT title FROM daily_notes WHERE id = ?");
        $stmt->execute([$note_id]);
        $note = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($note) {
            // حذف جميع الملفات المرتبطة
            $stmt = $pdo->prepare("SELECT file_path FROM note_files WHERE note_id = ?");
            $stmt->execute([$note_id]);
            $files = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            foreach ($files as $file) {
                if (file_exists($file['file_path'])) {
                    unlink($file['file_path']);
                }
            }
            
            // حذف مجلد الملاحظة إذا كان فارغاً
            $folderPath = createNoteFolder($note_id, $note['title']);
            if (is_dir($folderPath) && count(scandir($folderPath)) == 2) { // فقط . و ..
                rmdir($folderPath);
            }
        }
        
        $stmt = $pdo->prepare("DELETE FROM daily_notes WHERE id = :id");
        $stmt->execute([':id' => $note_id]);
        $_SESSION['message_display'] = '<div class="alert alert-danger">تم حذف الملاحظة وجميع الملفات المرتبطة بها.</div>';
    } catch (PDOException $e) {
        $_SESSION['message_display'] = '<div class="alert alert-danger">حدث خطأ: ' . $e->getMessage() . '</div>';
    }
    
    header('Location: ' . $_SERVER['PHP_SELF']);
    exit();
}

// --- نهاية معالجة الطلبات ---

// --- بداية جلب الملاحظات مع الملفات والبحث (ملف المستخدم) - محدث ---
$notes = [];
try {
    // بناء الاستعلام مع شروط البحث
    $sql = "SELECT n.*, COUNT(f.id) as file_count
            FROM daily_notes n
            LEFT JOIN note_files f ON n.id = f.note_id
            WHERE (n.performer = :current_user_exact OR n.performer LIKE :current_user_like)";
    
    $params = [];
    $params[':current_user_exact'] = $current_user;
    $params[':current_user_like'] = '%' . $current_user . '%';
    
    // إضافة شرط البحث في النص والعنوان
    if (!empty($search_query)) {
        $sql .= " AND (n.title LIKE :search OR n.note_content LIKE :search)";
        $params[':search'] = '%' . $search_query . '%';
    }
    
    // إضافة فلتر الحالة
    if (!empty($status_filter)) {
        $sql .= " AND n.status = :status";
        $params[':status'] = $status_filter;
    }
    
    // إضافة فلتر التاريخ من
    if (!empty($date_from)) {
        $sql .= " AND n.note_date >= :date_from";
        $params[':date_from'] = $date_from;
    }
    
    // إضافة فلتر التاريخ إلى
    if (!empty($date_to)) {
        $sql .= " AND n.note_date <= :date_to";
        $params[':date_to'] = $date_to;
    }
    
    $sql .= " GROUP BY n.id ORDER BY n.note_date DESC, n.id DESC";
        
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $notes = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
} catch (PDOException $e) {
    $message_display .= '<div class="alert alert-danger">حدث خطأ أثناء جلب الملاحظات: ' . $e->getMessage() . '</div>';
}
// --- نهاية جلب الملاحظات مع البحث -
// دالة لجلب ملفات ملاحظة معينة
function getNoteFiles($noteId) {
    global $pdo;
    try {
        $stmt = $pdo->prepare("SELECT * FROM note_files WHERE note_id = ? ORDER BY upload_date DESC");
        $stmt->execute([$noteId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        return [];
    }
}

// --- نهاية جلب الملاحظات ---

// --- بداية كود الإحصائية (نفس الكود السابق) ---
$performer_stats = [];
try {
    $stmt = $pdo->prepare("
        SELECT
            :current_user_name AS unified_performer,
            COUNT(*) as total_tasks,
            SUM(CASE WHEN status = 'تم التنفيذ' THEN 1 ELSE 0 END) as completed_tasks,
            SUM(CASE WHEN status = 'قيد التنفيذ' THEN 1 ELSE 0 END) as pending_tasks
        FROM daily_notes
        WHERE performer = :current_user_name
    ");
    
    $stmt->execute([
        ':current_user_name' => $current_user
    ]);
    
    $raw_stats = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // ... (بقية الكود الخاص بمعالجة الإحصائيات يبقى كما هو)


    $performer_stats = array_map(function($stat) {
        if ($stat['total_tasks'] > 0) {
            return [
                'performer' => $stat['unified_performer'],
                'total_tasks' => $stat['total_tasks'],
                'completed_tasks' => $stat['completed_tasks'],
                'pending_tasks' => $stat['pending_tasks'],
            ];
        }
        return null;
    }, $raw_stats);
    
    $performer_stats = array_filter($performer_stats);

} catch (PDOException $e) {
    $performer_stats = [];
    $message_display .= '<div class="alert alert-danger">خطأ في الإحصائيات: ' . $e->getMessage() . '</div>';
}

// حساب الإجماليات
$total_all_tasks = 0;
$total_completed = 0;
$total_pending = 0;

foreach ($performer_stats as $stat) {
    $total_all_tasks += $stat['total_tasks'];
    $total_completed += $stat['completed_tasks'];
    $total_pending += $stat['pending_tasks'];
}
// --- نهاية كود الإحصائية ---
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>مهام - <?php echo htmlspecialchars($current_user); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        body { background-color: #f8f9fa; transition: all 0.3s ease; }
        .container { max-width: 1200px; }
        .card-header { font-weight: bold; }
        .note-completed .note-title, .note-completed .note-content { text-decoration: line-through; color: #6c757d; }
        .action-buttons form, .action-buttons button, .action-buttons a { margin-left: 5px; }
        .note-title { font-weight: bold; font-size: 1.1rem; }
        .note-content { color: #555; }
        .progress-bar { font-size: 0.8rem; font-weight: bold; }
        .file-item { 
            background: #f8f9fa; 
            border: 1px solid #dee2e6; 
            border-radius: 5px; 
            padding: 8px; 
            margin: 3px 0; 
            display: flex; 
            justify-content: space-between; 
            align-items: center; 
        }
        .file-item .file-info { flex-grow: 1; }
        .file-item .file-actions { margin-right: 10px; }
        .files-section { max-height: 200px; overflow-y: auto; }
        
        /* Theme Styles */
        
        /* Default Theme */
        .theme-default {
            --bg-color: #f8f9fa;
            --text-color: #333;
            --navbar-bg: #343a40;
            --card-bg: #ffffff;
            --border-color: #dee2e6;
            --primary-color: #0d6efd;
            --success-color: #198754;
            --warning-color: #ffc107;
            --info-color: #0dcaf0;
        }
        
        /* Dark Theme */
        .theme-dark {
            --bg-color: #1a1a1a;
            --text-color: #ffffff;
            --navbar-bg: #000000;
            --card-bg: #2d2d2d;
            --border-color: #404040;
            --primary-color: #375a7f;
            --success-color: #00bc8c;
            --warning-color: #f39c12;
            --info-color: #3498db;
        }
        
        /* Golden Theme */
        .theme-golden {
            --bg-color: #fdf6e3;
            --text-color: #5d4e37;
            --navbar-bg: #8b4513;
            --card-bg: #fff8dc;
            --border-color: #daa520;
            --primary-color: #b8860b;
            --success-color: #228b22;
            --warning-color: #ff8c00;
            --info-color: #4682b4;
        }
        
        /* Green Theme */
        .theme-green {
            --bg-color: #f0f8f0;
            --text-color: #2d5016;
            --navbar-bg: #2d5016;
            --card-bg: #ffffff;
            --border-color: #90ee90;
            --primary-color: #228b22;
            --success-color: #32cd32;
            --warning-color: #ffa500;
            --info-color: #20b2aa;
        }
        
        /* Apply theme variables */
        body {
            background-color: var(--bg-color) !important;
            color: var(--text-color) !important;
        }
        
        #main-navbar {
            background-color: var(--navbar-bg) !important;
        }
        
        .card {
            background-color: var(--card-bg) !important;
            border-color: var(--border-color) !important;
            color: var(--text-color) !important;
        }
        
        .card-header {
            background-color: var(--primary-color) !important;
            border-color: var(--border-color) !important;
        }
        
        .bg-primary {
            background-color: var(--primary-color) !important;
        }
        
        .bg-success {
            background-color: var(--success-color) !important;
        }
        
        .bg-warning {
            background-color: var(--warning-color) !important;
        }
        
        .bg-info {
            background-color: var(--info-color) !important;
        }
        
        .border-primary {
            border-color: var(--primary-color) !important;
        }
        
        .table {
            color: var(--text-color) !important;
        }
        
        .table-light {
            background-color: var(--card-bg) !important;
            color: var(--text-color) !important;
        }
        
        .form-control, .form-select {
            background-color: var(--card-bg) !important;
            border-color: var(--border-color) !important;
            color: var(--text-color) !important;
        }
        
        .btn-primary {
            background-color: var(--primary-color) !important;
            border-color: var(--primary-color) !important;
        }
        
        .btn-success {
            background-color: var(--success-color) !important;
            border-color: var(--success-color) !important;
        }
        
        .btn-warning {
            background-color: var(--warning-color) !important;
            border-color: var(--warning-color) !important;
        }
        
        .btn-info {
            background-color: var(--info-color) !important;
            border-color: var(--info-color) !important;
        }
        
        .file-item {
            background-color: var(--card-bg) !important;
            border-color: var(--border-color) !important;
            color: var(--text-color) !important;
        }
        
        .dropdown-menu {
            background-color: var(--card-bg) !important;
            border-color: var(--border-color) !important;
        }
        
        .dropdown-item {
            color: var(--text-color) !important;
        }
        
        .dropdown-item:hover {
            background-color: var(--primary-color) !important;
            color: white !important;
        }
    </style>
</head>
<body>

    <nav class="navbar navbar-expand-lg navbar-dark mb-4" id="main-navbar">
        <div class="container-fluid">
            <a class="navbar-brand" href="user_dashboard.php"><i class="fas fa-user-check"></i> مهام وملاحظات - <?php echo htmlspecialchars($current_user); ?></a>
            <div class="collapse navbar-collapse">
                <ul class="navbar-nav me-auto">
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" href="#" id="themeDropdown" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <i class="fas fa-palette"></i> المظهر
                        </a>
                        <ul class="dropdown-menu" aria-labelledby="themeDropdown">
                            <li><a class="dropdown-item" href="#" onclick="changeTheme('default')"><i class="fas fa-circle text-primary"></i> المظهر الافتراضي</a></li>
                            <li><a class="dropdown-item" href="#" onclick="changeTheme('dark')"><i class="fas fa-circle text-dark"></i> المظهر الداكن</a></li>
                            <li><a class="dropdown-item" href="#" onclick="changeTheme('golden')"><i class="fas fa-circle text-warning"></i> المظهر الذهبي</a></li>
                            <li><a class="dropdown-item" href="#" onclick="changeTheme('green')"><i class="fas fa-circle text-success"></i> المظهر الأخضر</a></li>
                        </ul>
                    </li>
                    <li class="nav-item">
                        <span class="navbar-text">مرحباً بك, <?php echo htmlspecialchars($current_user); ?></span>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <div class="container mt-5">
        <?php if (!empty($message_display)) echo $message_display; ?>

        <!-- شريط الإحصائية -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="card border-primary">
                    <div class="card-header bg-primary text-white">
                        <h5 class="mb-0"><i class="fas fa-chart-bar"></i> إحصائيات المهام</h5>
                    </div>
                    <div class="card-body">
                        <!-- الإحصائيات العامة -->
                        <div class="row mb-3">
                            <div class="col-md-4">
                                <div class="card bg-info text-white text-center">
                                    <div class="card-body">
                                        <h4><?php echo $total_all_tasks; ?></h4>
                                        <p class="mb-0">إجمالي المهام</p>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="card bg-success text-white text-center">
                                    <div class="card-body">
                                        <h4><?php echo $total_completed; ?></h4>
                                        <p class="mb-0">المهام المكتملة</p>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="card bg-warning text-dark text-center">
                                    <div class="card-body">
                                        <h4><?php echo $total_pending; ?></h4>
                                        <p class="mb-0">المهام قيد التنفيذ</p>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- إحصائيات القائمين بالعمل -->
                        <?php if (!empty($performer_stats)): ?>
                        <div class="row">
                            <div class="col-12">
                                <div class="table-responsive">
                                    <table class="table table-sm table-striped">
                                        <thead class="table-light">
                                            <tr>
                                                <th>القائم بالعمل</th>
                                                <th class="text-center">إجمالي المهام</th>
                                                <th class="text-center">مكتملة</th>
                                                <th class="text-center">قيد التنفيذ</th>
                                                <th class="text-center" style="width: 25%;">نسبة الإنجاز</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($performer_stats as $stat): ?>
                                                <?php 
                                                $completion_rate = $stat['total_tasks'] > 0 ? 
                                                    round(($stat['completed_tasks'] / $stat['total_tasks']) * 100, 1) : 0;
                                                ?>
                                                <tr>
                                                    <td><strong><?php echo htmlspecialchars($stat['performer']); ?></strong></td>
                                                    <td class="text-center">
                                                        <span class="badge bg-primary rounded-pill"><?php echo $stat['total_tasks']; ?></span>
                                                    </td>
                                                    <td class="text-center">
                                                        <span class="badge bg-success rounded-pill"><?php echo $stat['completed_tasks']; ?></span>
                                                    </td>
                                                    <td class="text-center">
                                                        <span class="badge bg-warning text-dark rounded-pill"><?php echo $stat['pending_tasks']; ?></span>
                                                    </td>
                                                    <td>
                                                        <div class="progress" style="height: 20px;">
                                                            <div class="progress-bar bg-success" role="progressbar" 
                                                                 style="width: <?php echo $completion_rate; ?>%" 
                                                                 aria-valuenow="<?php echo $completion_rate; ?>" 
                                                                 aria-valuemin="0" aria-valuemax="100">
                                                                <?php echo $completion_rate; ?>%
                                                            </div>
                                                        </div>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                        <?php else: ?>
                        <div class="alert alert-info text-center">
                            <i class="fas fa-info-circle"></i> لا توجد مهام مسندة حالياً.
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        <!-- نهاية شريط الإحصائية -->
         <!-- نموذج البحث والفلترة -->
<div class="row mb-4">
    <div class="col-12">
        <div class="card border-warning">
            <div class="card-header bg-warning text-dark">
                <h5 class="mb-0"><i class="fas fa-search"></i> البحث والفلترة</h5>
            </div>
            <div class="card-body">
                <form method="GET" class="row g-3">
                    <div class="col-md-6">
                        <label for="search" class="form-label">البحث في العنوان والمحتوى:</label>
                        <input type="text" class="form-control" id="search" name="search" 
                               value="<?php echo htmlspecialchars($search_query); ?>" 
                               placeholder="ابحث في النصوص والعناوين...">
                    </div>
                    <div class="col-md-3">
                        <label for="status" class="form-label">فلترة حسب الحالة:</label>
                        <select class="form-control" id="status" name="status">
                            <option value="">جميع الحالات</option>
                            <option value="قيد التنفيذ" <?php echo ($status_filter === 'قيد التنفيذ') ? 'selected' : ''; ?>>قيد التنفيذ</option>
                            <option value="تم التنفيذ" <?php echo ($status_filter === 'تم التنفيذ') ? 'selected' : ''; ?>>تم التنفيذ</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                    </div>
                    <div class="col-md-3">
                        <label for="date_from" class="form-label">من تاريخ:</label>
                        <input type="date" class="form-control" id="date_from" name="date_from" 
                               value="<?php echo htmlspecialchars($date_from); ?>">
                    </div>
                    <div class="col-md-3">
                        <label for="date_to" class="form-label">إلى تاريخ:</label>
                        <input type="date" class="form-control" id="date_to" name="date_to" 
                               value="<?php echo htmlspecialchars($date_to); ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">&nbsp;</label>
                        <div class="d-flex gap-2">
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-search"></i> بحث
                            </button>
                            <a href="<?php echo $_SERVER['PHP_SELF']; ?>" class="btn btn-secondary">
                                <i class="fas fa-times"></i> مسح الفلاتر
                            </a>
                        </div>
                    </div>
                </form>
                
                <!-- عرض نتائج البحث -->
                <?php if (!empty($search_query) || !empty($status_filter) || !empty($performer_filter) || !empty($date_from) || !empty($date_to)): ?>
                <div class="mt-3">
                    <div class="alert alert-info">
                        <strong>نتائج البحث:</strong> تم العثور على <?php echo count($notes); ?> ملاحظة
                        <?php if (!empty($search_query)): ?>
                            <span class="badge bg-primary">البحث: "<?php echo htmlspecialchars($search_query); ?>"</span>
                        <?php endif; ?>
                        <?php if (!empty($status_filter)): ?>
                            <span class="badge bg-success">الحالة: <?php echo htmlspecialchars($status_filter); ?></span>
                        <?php endif; ?>
                        <?php if (!empty($performer_filter)): ?>
                            <span class="badge bg-warning text-dark">القائم بالعمل: <?php echo htmlspecialchars($performer_filter); ?></span>
                        <?php endif; ?>
                        <?php if (!empty($date_from) || !empty($date_to)): ?>
                            <span class="badge bg-secondary">
                                التاريخ: <?php echo $date_from ? htmlspecialchars($date_from) : '...'; ?> 
                                إلى <?php echo $date_to ? htmlspecialchars($date_to) : '...'; ?>
                            </span>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

        <div class="card">
            <div class="card-header"><i class="fas fa-list-alt"></i> سجل الملاحظات والمهام</div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-bordered table-hover">
                        <thead class="table-dark">
                            <tr>
                                <th>التاريخ</th>
                                <th>الملاحظة / المهمة</th>
                                <th>القائم بالعمل</th>
                                <th>الحالة</th>
                                <th>الملفات</th>
                                <th>أضيفت بواسطة</th>
                                <th style="width: 25%;">إجراءات</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($notes)): ?>
                                <tr><td colspan="7" class="text-center">لا توجد ملاحظات مسجلة.</td></tr>
                            <?php else: ?>
                                <?php foreach ($notes as $note): ?>
                                    <?php $noteFiles = getNoteFiles($note['id']); ?>
                                    <tr class="<?php echo ($note['status'] === 'تم التنفيذ') ? 'table-light' : ''; ?>">
                                        <td><?php echo htmlspecialchars($note['note_date']); ?></td>
                                        <td>
                                            <div class="note-title <?php echo ($note['status'] === 'تم التنفيذ') ? 'note-completed' : ''; ?>">
                                                <?php echo htmlspecialchars($note['title']); ?>
                                            </div>
                                            <div class="note-content <?php echo ($note['status'] === 'تم التنفيذ') ? 'note-completed' : ''; ?>">
                                                <?php echo nl2br(htmlspecialchars($note['note_content'])); ?>
                                            </div>
                                        </td>
                                        <td><?php echo htmlspecialchars($note['performer'] ?? ''); ?></td>
                                        <td>
                                            <span class="badge <?php echo ($note['status'] === 'تم التنفيذ') ? 'bg-success' : 'bg-warning text-dark'; ?>">
                                                <?php echo htmlspecialchars($note['status']); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?php if (!empty($noteFiles)): ?>
                                                <button type="button" class="btn btn-sm btn-outline-info" data-bs-toggle="modal" data-bs-target="#filesModal<?php echo $note['id']; ?>">
                                                    <i class="fas fa-file"></i> <?php echo count($noteFiles); ?> ملف
                                                </button>
                                            <?php else: ?>
                                                <span class="text-muted">لا توجد ملفات</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo htmlspecialchars($note['added_by']); ?></td>
                                        <td class="action-buttons">
                                            <div class="d-flex flex-wrap gap-1">
                                                <?php if ($note['status'] !== 'تم التنفيذ'): ?>
                                                    <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#editModal<?php echo $note['id']; ?>">
                                                        <i class="fas fa-edit"></i> تعديل
                                                    </button>
                                                    <form method="POST" style="display: inline;">
                                                        <input type="hidden" name="note_id" value="<?php echo $note['id']; ?>">
                                                        <button type="submit" name="complete_note" class="btn btn-sm btn-success" onclick="return confirm('هل أنت متأكد من تحديث حالة هذه الملاحظة إلى تم التنفيذ؟')">
                                                            <i class="fas fa-check"></i> تم التنفيذ
                                                        </button>
                                                    </form>
                                                <?php endif; ?>
                                                
                                                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#uploadModal<?php echo $note['id']; ?>">
                                                    <i class="fas fa-upload"></i> رفع ملفات
                                                </button>
                                            </div>
                                        </td>
                                    </tr>

                                    <!-- Modal للتعديل -->
                                    <div class="modal fade" id="editModal<?php echo $note['id']; ?>" tabindex="-1">
                                        <div class="modal-dialog">
                                            <div class="modal-content">
                                                <div class="modal-header">
                                                    <h5 class="modal-title">تعديل الملاحظة</h5>
                                                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                </div>
                                                <form method="POST">
                                                    <div class="modal-body">
                                                        <input type="hidden" name="edit_note_id" value="<?php echo $note['id']; ?>">
                                                        <div class="mb-3">
                                                            <label class="form-label">نص الملاحظة:</label>
                                                            <textarea name="edit_note_content" class="form-control" rows="4" required><?php echo htmlspecialchars($note['note_content']); ?></textarea>
                                                        </div>
                                                    </div>
                                                    <div class="modal-footer">
                                                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">إلغاء</button>
                                                        <button type="submit" name="edit_note" class="btn btn-primary">حفظ التعديلات</button>
                                                    </div>
                                                </form>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Modal لرفع الملفات -->
                                    <div class="modal fade" id="uploadModal<?php echo $note['id']; ?>" tabindex="-1">
                                        <div class="modal-dialog">
                                            <div class="modal-content">
                                                <div class="modal-header">
                                                    <h5 class="modal-title">رفع ملفات إضافية</h5>
                                                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                </div>
                                                <form method="POST" enctype="multipart/form-data">
                                                    <div class="modal-body">
                                                        <input type="hidden" name="note_id" value="<?php echo $note['id']; ?>">
                                                        <div class="mb-3">
                                                            <label class="form-label">اختر الملفات:</label>
                                                            <input type="file" name="additional_files[]" class="form-control" multiple accept=".pdf,.doc,.docx,.txt,.jpg,.jpeg,.png,.gif,.zip,.rar,.xlsx,.xls" required>
                                                            <small class="text-muted">يمكنك اختيار عدة ملفات. الملفات المسموحة: PDF, DOC, DOCX, TXT, JPG, PNG, GIF, ZIP, RAR, XLSX, XLS</small>
                                                        </div>
                                                    </div>
                                                    <div class="modal-footer">
                                                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">إلغاء</button>
                                                        <button type="submit" name="upload_files" class="btn btn-primary">رفع الملفات</button>
                                                    </div>
                                                </form>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Modal لعرض الملفات -->
                                    <?php if (!empty($noteFiles)): ?>
                                    <div class="modal fade" id="filesModal<?php echo $note['id']; ?>" tabindex="-1">
                                        <div class="modal-dialog modal-lg">
                                            <div class="modal-content">
                                                <div class="modal-header">
                                                    <h5 class="modal-title">ملفات الملاحظة: <?php echo htmlspecialchars($note['title']); ?></h5>
                                                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                </div>
                                                <div class="modal-body">
                                                    <div class="files-section">
                                                        <?php foreach ($noteFiles as $file): ?>
                                                            <div class="file-item">
                                                                <div class="file-info">
                                                                    <i class="fas fa-file"></i>
                                                                    <a href="<?php echo htmlspecialchars($file['file_path']); ?>" target="_blank">
                                                                        <?php echo htmlspecialchars($file['original_name']); ?>
                                                                    </a>
                                                                    <small class="text-muted d-block">
                                                                        حجم الملف: <?php echo number_format($file['file_size'] / 1024, 2); ?> KB
                                                                        | تاريخ الرفع: <?php echo date('Y-m-d H:i', strtotime($file['upload_date'])); ?>
                                                                    </small>
                                                                </div>
                                                                <div class="file-actions">
                                                                    <a href="<?php echo htmlspecialchars($file['file_path']); ?>" class="btn btn-sm btn-outline-primary" download>
                                                                        <i class="fas fa-download"></i> تحميل
                                                                    </a>
                                                                    </form>
                                                                </div>
                                                            </div>
                                                        <?php endforeach; ?>
                                                    </div>
                                                </div>
                                                <div class="modal-footer">
                                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">إغلاق</button>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <?php endif; ?>
                                    
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    
    <script>
        // Theme Management System
        function changeTheme(themeName) {
            // Remove all existing theme classes
            document.body.classList.remove('theme-default', 'theme-dark', 'theme-golden', 'theme-green');
            
            // Add the new theme class
            document.body.classList.add('theme-' + themeName);
            
            // Save theme preference to localStorage
            localStorage.setItem('preferred-theme', themeName);
            
            // Show notification
            showThemeNotification(getThemeName(themeName));
        }
        
        function getThemeName(themeKey) {
            const themeNames = {
                'default': 'المظهر الافتراضي',
                'dark': 'المظهر الداكن',
                'golden': 'المظهر الذهبي',
                'green': 'المظهر الأخضر'
            };
            return themeNames[themeKey] || 'مظهر غير معروف';
        }
        
        function showThemeNotification(themeName) {
            // Create notification element
            const notification = document.createElement('div');
            notification.className = 'alert alert-success alert-dismissible fade show position-fixed';
            notification.style.cssText = 'top: 20px; right: 20px; z-index: 9999; min-width: 300px;';
            notification.innerHTML = `
                <i class="fas fa-palette"></i> تم تغيير المظهر إلى: <strong>${themeName}</strong>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            `;
            
            // Add to page
            document.body.appendChild(notification);
            
            // Auto remove after 3 seconds
            setTimeout(() => {
                if (notification.parentNode) {
                    notification.remove();
                }
            }, 3000);
        }
        
        // Load saved theme on page load
        document.addEventListener('DOMContentLoaded', function() {
            const savedTheme = localStorage.getItem('preferred-theme') || 'default';
            changeTheme(savedTheme);
        });
        
        // Prevent dropdown from closing when clicking theme options
        document.querySelectorAll('.dropdown-item').forEach(item => {
            item.addEventListener('click', function(e) {
                e.preventDefault();
            });
        });
    </script>
</body>
</html>