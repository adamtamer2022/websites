<?php
session_start();
// --- بداية متغيرات البحث والفلترة ---
$search_query = isset($_GET['search']) ? trim($_GET['search']) : '';
$status_filter = isset($_GET['status']) ? $_GET['status'] : '';
$performer_filter = isset($_GET['performer']) ? $_GET['performer'] : '';
$date_from = isset($_GET['date_from']) ? $_GET['date_from'] : '';
$date_to = isset($_GET['date_to']) ? $_GET['date_to'] : '';
$city_filter = isset($_GET['city']) ? $_GET['city'] : '';
// --- نهاية متغيرات البحث والفلترة ---

// --- بداية التعديل: عرض الرسالة من الـ Session ---
// سنقوم بعرض الرسالة المحفوظة في الـ session ثم نحذفها
$message_display = '';
if (isset($_SESSION['message_display'])) {
    $message_display = $_SESSION['message_display'];
    unset($_SESSION['message_display']); // حذف الرسالة حتى لا تظهر مرة أخرى
}
// --- نهاية التعديل ---

// دالة إرسال رسائل التلجرام مع تحديد الـ webhook URL حسب القائم بالعمل
function sendTelegramMessage($message, $performer = '') {
    if (strpos($performer, 'تامر سعيد - مدير النظام') !== false || strpos($performer, 'admin') !== false) {
        return ""; // Do not send message
    }

    if (strpos($performer, 'Taher') !== false || strpos($performer, 'طاهر الفحام') !== false) {
    $webhookUrl = "https://script.google.com/macros/s/AKfycbyPw1Ub0chrL2kxqW9hi24HHgCCuEbFrXtF6adB63vVHYp-1O7z81H_nEcCq3KIfKkI9Q/exec"; // webhook
    } else {
    $webhookUrl = "https://script.google.com/macros/s/AKfycbw2ujJKJK5Sv4OOZt9sq2e05OD3aTFcqN3JyxFpV4DpSb0vFK1L4zMrDoNkAty9XGtK/exec";
    }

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



// تعريف المتغيرات
if (isset($_SESSION['full_name'])) {
    $current_user = $_SESSION['full_name'];
} else {
    // توجيه المستخدم لصفحة تسجيل الدخول إذا لم يكن مسجلاً
    header('Location: login.php');
    exit();
}
$db_file = 'daily_notes.db';

// إنشاء مجلد الملفات الرئيسي إذا لم يكن موجوداً
$main_files_dir = 'main-files/ملفات-ملاحظات';
if (!file_exists($main_files_dir)) {
    mkdir($main_files_dir, 0755, true);
}

try {
    $pdo = new PDO('sqlite:' . $db_file);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // إنشاء الجدول مع حقل 'title'
    $pdo->exec("CREATE TABLE IF NOT EXISTS daily_notes (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        note_date TEXT NOT NULL,
        title TEXT NOT NULL,
        note_content TEXT NOT NULL,
        status TEXT NOT NULL DEFAULT 'قيد التنفيذ',
        added_by TEXT NOT NULL,
        performer TEXT,
        city TEXT DEFAULT 'الإسكندرية',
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

    // كود احتياطي لإضافة العمود إذا كان الجدول موجودًا بالفعل
    try {
        $pdo->exec("ALTER TABLE daily_notes ADD COLUMN title TEXT NOT NULL DEFAULT 'بدون عنوان'");
    } catch (PDOException $e) {
        // تجاهل الخطأ إذا كان العمود موجودًا بالفعل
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

// --- بداية معالجة الطلبات ---

// 1. معالجة إضافة ملاحظة جديدة - تم التعديل مع إضافة الملفات
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_note'])) {
    $note_date = $_POST['note_date'];
    $title = $_POST['title'];
    $note_content = $_POST['note_content'];
    $performer = $_POST['performer'] ?? '';
    $city = $_POST['city'] ?? 'الإسكندرية';
    
    if (!empty($note_date) && !empty($title) && !empty($note_content)) {
        try {
$stmt = $pdo->prepare("INSERT INTO daily_notes (note_date, title, note_content, added_by, performer, city) VALUES (:note_date, :title, :note_content, :added_by, :performer, :city)");
$stmt->execute([':note_date' => $note_date, ':title' => $title, ':note_content' => $note_content, ':added_by' => $current_user, ':performer' => $performer, ':city' => $city]);
            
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
            
            $telegram_message = "<b>✅ ملاحظة جديدة أضيفت</b>\n\n" .
                                "<b>العنوان:</b> " . htmlspecialchars($title) . "\n" .
                                "<b>بواسطة:</b> " . htmlspecialchars($current_user) . "\n" .
                                "<b>القائم بالعمل:</b> " . htmlspecialchars($performer) . "\n" .
                                "<b>بتاريخ:</b> " . htmlspecialchars($note_date) . "\n\n" .
                                "<b>المدينة:</b> " . htmlspecialchars($city) . "\n" .
                                "<b>النص:</b>\n" . htmlspecialchars($note_content);
            
            // إضافة معلومات الملفات إلى رسالة التليجرام
            if (!empty($uploadedFiles)) {
                $telegram_message .= "\n📎 <b>الملفات المرفقة:</b> " . count($uploadedFiles) . " ملف(ات)";
            }
            
            sendTelegramMessage($telegram_message, $performer);

            header('Location: ' . $_SERVER['PHP_SELF']);
            exit();

        } catch (PDOException $e) {
            $message_display = '<div class="alert alert-danger">حدث خطأ: ' . $e->getMessage() . '</div>';
        }
    } else {
        $message_display = '<div class="alert alert-warning">الرجاء ملء جميع الحقول.</div>';
    }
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
                $telegram_message = "<b>📎 ملف جديد تم إضافته</b>\n\n" .
                                    "<b>الملاحظة:</b> " . htmlspecialchars($note['title']) . "\n" .
                                    "<b>اسم الملف:</b> " . htmlspecialchars($fileName) . "\n" .
                                    "<b>القائم بالعمل:</b> " . htmlspecialchars($note['performer']) . "\n" .
                                    "<b>أضيف بواسطة:</b> " . htmlspecialchars($current_user) . "\n" .
                                    "<b>الوقت:</b> " . date('Y-m-d H:i:s');
                
                sendTelegramMessage($telegram_message, $note['performer']);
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
                        
        }
    } catch (PDOException $e) {
        $_SESSION['message_display'] = '<div class="alert alert-danger">حدث خطأ في حذف الملف: ' . $e->getMessage() . '</div>';
    }
    
    header('Location: ' . $_SERVER['PHP_SELF']);
    exit();
}

// 2. معالجة تعديل ملاحظة
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_note'])) {
    $note_id = $_POST['edit_note_id'];
    $note_date = $_POST['edit_note_date'];
    $title = $_POST['edit_title'];
    $note_content = $_POST['edit_note_content'];
    $performer = $_POST['edit_performer'] ?? '';
    $city = $_POST['edit_city'] ?? 'الإسكندرية';
    
    if (!empty($note_id) && !empty($note_date) && !empty($title) && !empty($note_content)) {
        try {
$stmt = $pdo->prepare("UPDATE daily_notes SET note_date = :note_date, title = :title, note_content = :note_content, performer = :performer, city = :city WHERE id = :id");
$stmt->execute([':note_date' => $note_date, ':title' => $title, ':note_content' => $note_content, ':performer' => $performer, ':city' => $city, ':id' => $note_id]);

            $telegram_message = "<b>🔄 ملاحظة تم تعديلها</b>\n\n" .
                                "<b>العنوان الجديد:</b> " . htmlspecialchars($title) . "\n" .
                                "<b>التاريخ الجديد:</b> " . htmlspecialchars($note_date) . "\n" .
                                "<b>القائم بالعمل:</b> " . htmlspecialchars($performer) . "\n" .
                                "<b>بواسطة:</b> " . htmlspecialchars($current_user) . "\n\n" .
                                "<b>النص الجديد:</b>\n" . htmlspecialchars($note_content);
            sendTelegramMessage($telegram_message, $performer);

            $_SESSION['message_display'] = '<div class="alert alert-success">تم تعديل الملاحظة بنجاح.</div>';
            header('Location: ' . $_SERVER['PHP_SELF']);
            exit();

        } catch (PDOException $e) {
            $message_display = '<div class="alert alert-danger">حدث خطأ أثناء التعديل: ' . $e->getMessage() . '</div>';
        }
    } else {
         $message_display = '<div class="alert alert-warning">جميع الحقول (التاريخ، العنوان، المحتوى) مطلوبة.</div>';
    }
}

// 3. معالجة تغيير حالة الملاحظة إلى مكتملة
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['complete_note'])) {
    $note_id = $_POST['note_id'];
    try {
        $stmt_get = $pdo->prepare("SELECT title, performer FROM daily_notes WHERE id = :id");
        $stmt_get->execute([':id' => $note_id]);
        $note_data = $stmt_get->fetch(PDO::FETCH_ASSOC);

        $stmt = $pdo->prepare("UPDATE daily_notes SET status = 'تم التنفيذ' WHERE id = :id");
        $stmt->execute([':id' => $note_id]);

        $telegram_message = "<b>👍 مهمة تم إنجازها</b>\n\n" .
                                "<b>العنوان:</b> " . htmlspecialchars($note_data['title']) . "\n" .
                                "<b>القائم بالعمل:</b> " . htmlspecialchars($note_data['performer']) . "\n" .
                                "<b>بواسطة:</b> " . htmlspecialchars($current_user);
        sendTelegramMessage($telegram_message, $note_data['performer']);
        
        $_SESSION['message_display'] = '<div class="alert alert-info">تم تحديث حالة الملاحظة إلى مكتملة.</div>';
        header('Location: ' . $_SERVER['PHP_SELF']);
        exit();

    } catch (PDOException $e) {
        $message_display = '<div class="alert alert-danger">حدث خطأ: ' . $e->getMessage() . '</div>';
    }
}

// 4. معالجة إعادة تنشيط ملاحظة
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reactivate_note'])) {
    $note_id = $_POST['note_id'];
    try {
        $stmt_get = $pdo->prepare("SELECT title, performer FROM daily_notes WHERE id = :id");
        $stmt_get->execute([':id' => $note_id]);
        $note_data = $stmt_get->fetch(PDO::FETCH_ASSOC);

        $stmt = $pdo->prepare("UPDATE daily_notes SET status = 'قيد التنفيذ' WHERE id = :id");
        $stmt->execute([':id' => $note_id]);

        $telegram_message = "<b>🔄 مهمة تم إعادة تنشيطها</b>\n\n" .
                                "<b>العنوان:</b> " . htmlspecialchars($note_data['title']) . "\n" .
                                "<b>القائم بالعمل:</b> " . htmlspecialchars($note_data['performer']) . "\n" .
                                "<b>بواسطة:</b> " . htmlspecialchars($current_user);
        sendTelegramMessage($telegram_message, $note_data['performer']);
        
        $_SESSION['message_display'] = '<div class="alert alert-warning">تم إعادة تنشيط المهمة بنجاح.</div>';
        header('Location: ' . $_SERVER['PHP_SELF']);
        exit();

    } catch (PDOException $e) {
        $message_display = '<div class="alert alert-danger">حدث خطأ: ' . $e->getMessage() . '</div>';
    }
}

// 5. معالجة حذف ملاحظة - تم التعديل مع حذف الملفات
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_note'])) {
    $note_id = $_POST['note_id'];
    try {
        $stmt_get = $pdo->prepare("SELECT title, performer FROM daily_notes WHERE id = :id");
        $stmt_get->execute([':id' => $note_id]);
        $note_data = $stmt_get->fetch(PDO::FETCH_ASSOC);

        if ($note_data) {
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
            $folderPath = createNoteFolder($note_id, $note_data['title']);
            if (is_dir($folderPath) && count(scandir($folderPath)) == 2) { // فقط . و ..
                rmdir($folderPath);
            }
        }

        $stmt = $pdo->prepare("DELETE FROM daily_notes WHERE id = :id");
        $stmt->execute([':id' => $note_id]);


        $_SESSION['message_display'] = '<div class="alert alert-danger">تم حذف الملاحظة وجميع الملفات المرتبطة بها.</div>';
        header('Location: ' . $_SERVER['PHP_SELF']);
        exit();

    } catch (PDOException $e) {
        $message_display = '<div class="alert alert-danger">حدث خطأ: ' . $e->getMessage() . '</div>';
    }
}
// جلب قائمة المستخدمين من users.db
$users_db_file = 'users.db';
$registered_users = [];
try {
    $users_pdo = new PDO('sqlite:' . $users_db_file);
    $users_pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $stmt_users = $users_pdo->query("SELECT full_name FROM users ORDER BY full_name ASC");
    $registered_users = $stmt_users->fetchAll(PDO::FETCH_COLUMN);
} catch (PDOException $e) {
    // يمكنك التعامل مع الخطأ هنا، مثلاً تسجيله أو عرض رسالة
    error_log("خطأ في جلب المستخدمين من users.db: " . $e->getMessage());
}

// --- نهاية معالجة الطلبات ---

// --- بداية جلب كل الملاحظات لعرضها مع الملفات والبحث ---
$notes = [];
try {
    // بناء الاستعلام مع شروط البحث
    $sql = "SELECT n.*, COUNT(f.id) as file_count
            FROM daily_notes n
            LEFT JOIN note_files f ON n.id = f.note_id
            WHERE 1=1";
    
    $params = [];
    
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
    
    // إضافة فلتر القائم بالعمل
    if (!empty($performer_filter)) {
        $sql .= " AND n.performer LIKE :performer";
        $params[':performer'] = '%' . $performer_filter . '%';
    }
    // إضافة فلتر المدينة
if (!empty($city_filter)) {
    $sql .= " AND n.city = :city";
    $params[':city'] = $city_filter;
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
// --- نهاية جلب الملاحظات مع البحث ---

// --- بداية كود الإحصائية ---
$performer_stats = [];
try {
    // استعلام لجلب عدد المهام لكل قائم بالعمل مع تجميع حسب الحالة
    $stmt = $pdo->query("
        SELECT 
            performer,
            COUNT(*) as total_tasks,
            SUM(CASE WHEN status = 'تم التنفيذ' THEN 1 ELSE 0 END) as completed_tasks,
            SUM(CASE WHEN status = 'قيد التنفيذ' THEN 1 ELSE 0 END) as pending_tasks
        FROM daily_notes 
        WHERE performer IS NOT NULL AND performer != '' 
        GROUP BY performer 
        ORDER BY total_tasks DESC
    ");
    $performer_stats = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    // في حالة حدوث خطأ، نتجاهله ونعرض إحصائية فارغة
    $performer_stats = [];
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

// حساب إحصائيات إضافية
$completion_percentage = $total_all_tasks > 0 ? round(($total_completed / $total_all_tasks) * 100, 1) : 0;

// --- نهاية كود الإحصائية ---
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>إدارة المهام والملاحظات</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        body { background-color: #f8f9fa; }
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
        .file-info { flex-grow: 1; }
        .file-actions { margin-right: 10px; }
        .files-section { margin-top: 15px; }
        .upload-section { 
            background: #e9ecef; 
            padding: 15px; 
            border-radius: 5px; 
            margin-top: 10px; 
        }
        /* تخصيص لون زر اختيار الملفات */
input[type="file"]::-webkit-file-upload-button {
    background-color: #28a745; /* أخضر */
    color: white;
    border: none;
    padding: 8px 16px;
    border-radius: 4px;
    cursor: pointer;
    font-weight: bold;
}

input[type="file"]::-webkit-file-upload-button:hover {
    background-color: #218838; /* أخضر أغمق عند التمرير */
}

/* للمتصفحات الأخرى */
input[type="file"]::file-selector-button {
    background-color: #28a745;
    color: white;
    border: none;
    padding: 8px 16px;
    border-radius: 4px;
    cursor: pointer;
    font-weight: bold;
}

input[type="file"]::file-selector-button:hover {
    background-color: #218838;
}
    </style>
</head>
<body>

    <nav class="navbar navbar-expand-lg navbar-dark bg-dark mb-4">
        <div class="container-fluid">
            <a class="navbar-brand" href="index.php"><i class="fas fa-user-shield"></i>  إدارة المهام والملاحظات - مدير النظام </a>
            <div class="collapse navbar-collapse">
                <ul class="navbar-nav me-auto">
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
                                        <small><?php echo $completion_percentage; ?>% من الإجمالي</small>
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
                                                                 style="width: <?php echo $completion_rate; ?>%;" 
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
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- نموذج إضافة ملاحظة جديدة -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="card border-success">
                    <div class="card-header bg-success text-white">
                        <h5 class="mb-0"><i class="fas fa-plus-circle"></i> إضافة الملاحظات / المهام جديدة</h5>
                    </div>
                    <div class="card-body">
                        <form method="POST" enctype="multipart/form-data">
                            <div class="row">
                                <div class="col-md-3">
                                    <label for="note_date" class="form-label">التاريخ:</label>
                                    <input type="date" class="form-control" id="note_date" name="note_date" value="<?php echo date('Y-m-d'); ?>" required>
                                </div>
<div class="col-md-3">
    <label for="add_performer" class="form-label">القائم بالعمل:</label>
    <select class="form-control" id="add_performer" name="performer" required>
        <option value="">اختر القائم بالعمل</option>
        <?php foreach ($registered_users as $user): ?>
            <option value="<?php echo htmlspecialchars($user); ?>"><?php echo htmlspecialchars($user); ?></option>
        <?php endforeach; ?>
    </select>
                                </div>
                                <div class="col-md-6">
    <label for="city" class="form-label">المدينة <span class="text-danger">*</span></label>
    <select class="form-select" id="city" name="city" required>
        <option value="الإسكندرية" selected>الإسكندرية</option>
        <option value="القاهرة">القاهرة</option>
        <option value="برج العرب">برج العرب</option>
        <option value="أخرى">أخرى</option>
    </select>
</div>
                                <div class="col-md-6">
                                    <label for="title" class="form-label">عنوان المهمة:</label>
                                    <input type="text" class="form-control" id="title" name="title" required>
                                </div>
                            </div>
                            <div class="row mt-3">
                                <div class="col-12">
                                    <label for="note_content" class="form-label">تفاصيل المهمة:</label>
                                    <textarea class="form-control" id="note_content" name="note_content" rows="4" required></textarea>
                                </div>
                            </div>
                            <div class="row mt-3">
                                <div class="col-12">
                                    <label for="note_files" class="form-label">إرفاق ملفات (اختياري):</label>
                                    <input type="file" class="form-control" id="note_files" name="note_files[]" multiple 
                                           accept=".pdf,.doc,.docx,.txt,.jpg,.jpeg,.png,.gif,.zip,.rar,.xlsx,.xls">
                                    <small class="form-text text-muted">الملفات المسموحة: PDF, DOC, DOCX, TXT, JPG, PNG, GIF, ZIP, RAR, XLSX, XLS</small>
                                </div>
                            </div>
                            <div class="row mt-3">
                                <div class="col-12">
                                    <button type="submit" name="add_note" class="btn btn-success">
                                        <i class="fas fa-save"></i> إضافة الملاحظات / المهام
                                    </button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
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
    <label for="search_performer" class="form-label">فلترة حسب القائم بالعمل:</label>
    <select class="form-control" id="search_performer" name="performer">
        <option value="">جميع القائمين بالعمل</option>
        <?php foreach ($registered_users as $user): ?>
            <option value="<?php echo htmlspecialchars($user); ?>" 
                    <?php echo ($performer_filter === $user) ? 'selected' : ''; ?>>
                <?php echo htmlspecialchars($user); ?>
            </option>
        <?php endforeach; ?>
    </select>
                    </div>
                    <div class="col-md-2">
    <label for="search_city" class="form-label">المدينة</label>
    <select class="form-select" id="search_city" name="city">
        <option value="">جميع المدن</option>
        <option value="القاهرة" <?php echo ($city_filter === 'القاهرة') ? 'selected' : ''; ?>>القاهرة</option>
        <option value="برج العرب" <?php echo ($city_filter === 'برج العرب') ? 'selected' : ''; ?>>برج العرب</option>
        <option value="الإسكندرية" <?php echo ($city_filter === 'الإسكندرية') ? 'selected' : ''; ?>>الإسكندرية</option>
        <option value="أخرى" <?php echo ($city_filter === 'أخرى') ? 'selected' : ''; ?>>أخرى</option>
    </select>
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
    <button type="button" class="btn btn-success" onclick="printFilteredNotes()">
        <i class="fas fa-print"></i> طباعة النتائج
    </button>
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
        <!-- عرض الملاحظات -->
        <div class="row">
            <div class="col-12">
                <div class="card">
                    <div class="card-header bg-info text-white">
                        <h5 class="mb-0"><i class="fas fa-list"></i> قائمة المهام</h5>
                    </div>
                    <div class="card-body">
                        <?php if (empty($notes)): ?>
                            <div class="alert alert-info text-center">
                                <i class="fas fa-info-circle"></i> لا توجد مهام حالياً.
                            </div>
                        <?php else: ?>
                            <?php foreach ($notes as $note): ?>
                                <div class="card mb-3 <?php echo $note['status'] === 'تم التنفيذ' ? 'note-completed' : ''; ?>">
                                    <div class="card-body">
                                        <div class="row">
                                            <div class="col-md-8">
                                                <div class="note-title"><?php echo htmlspecialchars($note['title']); ?></div>
                                                <div class="note-content mt-2"><?php echo nl2br(htmlspecialchars($note['note_content'])); ?></div>
                                                
                                                <!-- عرض الملفات المرفقة -->
                                                <?php 
                                                $noteFiles = getNoteFiles($note['id']);
                                                if (!empty($noteFiles)): 
                                                ?>
                                                <div class="files-section">
                                                    <h6><i class="fas fa-paperclip"></i> الملفات المرفقة (<?php echo count($noteFiles); ?>):</h6>
                                                    <?php foreach ($noteFiles as $file): ?>
                                                        <div class="file-item">
                                                            <div class="file-info">
                                                                <i class="fas fa-file"></i>
                                                                <a href="<?php echo htmlspecialchars($file['file_path']); ?>" target="_blank">
                                                                    <?php echo htmlspecialchars($file['original_name']); ?>
                                                                </a>
                                                                <small class="text-muted">
                                                                    (<?php echo number_format($file['file_size'] / 1024, 1); ?> KB - 
                                                                    <?php echo date('Y-m-d H:i', strtotime($file['upload_date'])); ?>)
                                                                </small>
                                                            </div>
                                                            <div class="file-actions">
                                                                <form method="POST" style="display: inline;" onsubmit="return confirm('هل أنت متأكد من حذف هذا الملف؟');">
                                                                    <input type="hidden" name="file_id" value="<?php echo $file['id']; ?>">
                                                                    <button type="submit" name="delete_file" class="btn btn-sm btn-outline-danger">
                                                                        <i class="fas fa-trash"></i>
                                                                    </button>
                                                                </form>
                                                            </div>
                                                        </div>
                                                    <?php endforeach; ?>
                                                </div>
                                                <?php endif; ?>

                                                <!-- قسم رفع ملفات إضافية -->
                                                <div class="upload-section">
                                                    <form method="POST" enctype="multipart/form-data">
                                                        <input type="hidden" name="note_id" value="<?php echo $note['id']; ?>">
                                                        <div class="row">
                                                            <div class="col-md-8">
                                                                <input type="file" class="form-control form-control-sm" name="additional_files[]" multiple 
                                                                       accept=".pdf,.doc,.docx,.txt,.jpg,.jpeg,.png,.gif,.zip,.rar,.xlsx,.xls">
                                                            </div>
                                                            <div class="col-md-4">
                                                                <button type="submit" name="upload_files" class="btn btn-sm btn-outline-primary">
                                                                    <i class="fas fa-upload"></i> رفع ملفات
                                                                </button>
                                                            </div>
                                                        </div>
                                                    </form>
                                                </div>
                                            </div>
                                            <div class="col-md-4">
                                                <div class="text-end">
                                                    <small class="text-muted">
                                                        <i class="fas fa-calendar"></i> <?php echo htmlspecialchars($note['note_date']); ?><br>
                                                        <i class="fas fa-user"></i> <?php echo htmlspecialchars($note['performer'] ?? 'غير محدد'); ?><br>
                                                        <i class="fas fa-clock"></i> <?php echo date('Y-m-d H:i', strtotime($note['created_at'])); ?><br>
                                                        <i class="fas fa-user-edit"></i> <?php echo htmlspecialchars($note['added_by']); ?><br>
                                                        <i class="fas fa-city"></i> <?php echo htmlspecialchars($note['city'] ?? 'غير محدد'); ?>  
                                                    </small>
                                                </div>
                                                <div class="mt-2">
<div class="action-buttons mt-3">
    <?php if ($note['status'] === 'قيد التنفيذ'): ?>
        <form method="POST" style="display: inline;">
            <input type="hidden" name="note_id" value="<?php echo $note['id']; ?>">
            <button type="submit" name="complete_note" class="btn btn-sm btn-success" onclick="return confirm('هل تريد تحديث حالة هذه المهمة إلى مكتملة؟');">
                <i class="fas fa-check"></i> تم التنفيذ
            </button>
        </form>
    <?php else: ?>
        <form method="POST" style="display: inline;">
            <input type="hidden" name="note_id" value="<?php echo $note['id']; ?>">
            <button type="submit" name="reactivate_note" class="btn btn-sm btn-warning" onclick="return confirm('هل تريد إعادة تنشيط هذه المهمة؟');">
                <i class="fas fa-undo"></i> إعادة تنشيط
            </button>
        </form>
    <?php endif; ?>
    
    <!-- إضافة زر الطباعة هنا -->
    <a href="print_note.php?id=<?php echo $note['id']; ?>" target="_blank" class="btn btn-sm btn-outline-info">
        <i class="fas fa-print"></i> طباعة
    </a>
    
<button class="btn btn-sm btn-outline-primary" 
        data-bs-toggle="modal" 
        data-bs-target="#editModal"
        data-id="<?php echo $note['id']; ?>"
        data-date="<?php echo htmlspecialchars($note['note_date']); ?>"
        data-title="<?php echo htmlspecialchars($note['title']); ?>"
        data-content="<?php echo htmlspecialchars($note['note_content']); ?>"
        data-performer="<?php echo htmlspecialchars($note['performer']); ?>"
        data-city="<?php echo htmlspecialchars($note['city'] ?? 'الإسكندرية'); ?>">
    <i class="fas fa-edit"></i> تعديل
</button>
    
    <form method="POST" style="display: inline;">
        <input type="hidden" name="note_id" value="<?php echo $note['id']; ?>">
        <button type="submit" name="delete_note" class="btn btn-sm btn-outline-danger" onclick="return confirm('هل أنت متأكد من حذف هذه المهمة؟ سيتم حذف جميع الملفات المرتبطة بها أيضاً.');">
            <i class="fas fa-trash"></i> حذف
        </button>
    </form>
</div>
                                                    </form>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- نافذة تعديل الملاحظة -->
    <div class="modal fade" id="editModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">تعديل الملاحظات / المهام</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <input type="hidden" id="edit_note_id" name="edit_note_id">
                        <div class="mb-3">
                            <label for="edit_note_date" class="form-label">تاريخ الملاحظة</label>
                            <input type="date" class="form-control" name="edit_note_date" id="edit_note_date" required>
                        </div>
                        <div class="mb-3">
                            <label for="edit_title" class="form-label">عنوان الملاحظة</label>
                            <input type="text" class="form-control" name="edit_title" id="edit_title" required>
                        </div>
<div class="mb-3">
    <label for="edit_performer" class="form-label">القائم بالعمل</label>
    <select class="form-control" id="edit_performer" name="edit_performer" required>
        <option value="">اختر القائم بالعمل</option>
        <?php foreach ($registered_users as $user): ?>
            <option value="<?php echo htmlspecialchars($user); ?>"><?php echo htmlspecialchars($user); ?></option>
        <?php endforeach; ?>
    </select>
</div>
<div class="mb-3">
    <label for="edit_city" class="form-label">المدينة</label>
    <select class="form-select" id="edit_city" name="edit_city" required>
        <option value="الإسكندرية">الإسكندرية</option>
        <option value="القاهرة">القاهرة</option>
        <option value="برج العرب">برج العرب</option>
        <option value="أخرى">أخرى</option>
    </select>
</div>
                        <div class="mb-3">
                            <label for="edit_note_content" class="form-label">تفاصيل المهمة:</label>
                            <textarea class="form-control" id="edit_note_content" name="edit_note_content" rows="5" required></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">إلغاء</button>
                        <button type="submit" name="edit_note" class="btn btn-primary">حفظ التغييرات</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
document.addEventListener('DOMContentLoaded', function() {
    const editModal = document.getElementById('editModal');
    editModal.addEventListener('show.bs.modal', function (event) {
        const button = event.relatedTarget;
        
        // جلب البيانات من الـ data attributes
        const id = button.getAttribute('data-id');
        const date = button.getAttribute('data-date');
        const title = button.getAttribute('data-title');
        const content = button.getAttribute('data-content');
        const performer = button.getAttribute('data-performer');
        const city = button.getAttribute('data-city'); // إضافة هذا السطر
        
        // تحديث حقول الفورم
        document.getElementById('edit_note_id').value = id;
        document.getElementById('edit_note_date').value = date;
        document.getElementById('edit_title').value = title;
        document.getElementById('edit_note_content').value = content;
        document.getElementById('edit_performer').value = performer;
        document.getElementById('edit_city').value = city; // إضافة هذا السطر
    });
});
    </script>
<script>

function printFilteredNotes() {
    // جمع معايير البحث الحالية
    const search = document.getElementById('search').value;
    const status = document.getElementById('status').value;
    const performer = document.getElementById('search_performer').value;
    const dateFrom = document.getElementById('date_from').value;
    const dateTo = document.getElementById('date_to').value;
    const city = document.getElementById('search_city').value; // تم التحديث هنا
    
    // بناء URL للطباعة
    let printUrl = 'print_filtered_notes.php?';
    const params = [];
    
    if (search) params.push('search=' + encodeURIComponent(search));
    if (status) params.push('status=' + encodeURIComponent(status));
    if (performer) params.push('performer=' + encodeURIComponent(performer));
    if (dateFrom) params.push('date_from=' + encodeURIComponent(dateFrom));
    if (dateTo) params.push('date_to=' + encodeURIComponent(dateTo));
    if (city) params.push('city=' + encodeURIComponent(city)); // تم الإضافة هنا
    
    printUrl += params.join('&');
    
    // فتح صفحة الطباعة في نافذة جديدة
    window.open(printUrl, '_blank');
}

</script>
</body>
</html>

