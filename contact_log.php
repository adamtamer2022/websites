<?php
session_start();

// التحقق من تسجيل الدخول


$current_user = $_SESSION['filemanager']['logged'];

// دالة إرسال رسائل التليجرام
function sendTelegramMessage($message, $webhookUrl) {
    if (empty($webhookUrl)) {
        return false;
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
    
    $response = curl_exec($ch);
    curl_close($ch);
    
    return $response;
}

// الاتصال بقاعدة البيانات
try {
    $pdo = new PDO('sqlite:contact_log.db');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("فشل الاتصال بقاعدة البيانات: " . $e->getMessage());
}

// الحصول على معرف المستخدم الحالي
$current_user_id = 1; // قيمة افتراضية
try {
    $stmt = $pdo->prepare("SELECT id, telegram_webhook_url FROM users WHERE username = ?");
    $stmt->execute([$current_user]);
    $user_data = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($user_data) {
        $current_user_id = $user_data['id'];
        $current_user_webhook = $user_data['telegram_webhook_url'];
    } else {
        // إذا لم يوجد المستخدم في جدول users، أضفه
        $stmt = $pdo->prepare("INSERT INTO users (username, password_hash, is_admin) VALUES (?, ?, ?)");
        $stmt->execute([$current_user, password_hash('default', PASSWORD_DEFAULT), 0]);
        $current_user_id = $pdo->lastInsertId();
        $current_user_webhook = '';
    }
} catch (PDOException $e) {
    // في حالة الخطأ، استخدم القيم الافتراضية
    $current_user_webhook = '';
}
// التحقق من وجود عمود room_number وإضافته إذا لم يكن موجوداً
try {
    $stmt = $pdo->query("PRAGMA table_info(contact_log)");
    $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $room_number_exists = false;
    foreach ($columns as $column) {
        if ($column['name'] === 'room_number') {
            $room_number_exists = true;
            break;
        }
    }
    
    if (!$room_number_exists) {
        $pdo->exec("ALTER TABLE contact_log ADD COLUMN room_number VARCHAR(50)");
    }
} catch (PDOException $e) {
    // في حالة الخطأ، يمكن تجاهله إذا كان العمود موجوداً بالفعل
}
$message = '';

// معالجة التعديل - مفتوح للجميع
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_contact'])) {
    $id = $_POST['id'];
    $name = $_POST['name'];
    $phone1 = $_POST['phone1'];
    $phone2 = $_POST['phone2'];
    $job_title = $_POST['job_title'];
    $organization = $_POST['organization'];
    $meeting_times = $_POST['meeting_times'];
    $circle_number = $_POST['circle_number'];
    $session_times = $_POST['session_times'];
    $break_times = $_POST['break_times'];
    $room_number = $_POST['room_number'];
    
    if (!empty($name) && !empty($id)) {
        try {
            // تحديث البيانات بدون قيود المسؤول
$stmt = $pdo->prepare("UPDATE contact_log SET name = ?, phone1 = ?, phone2 = ?, job_title = ?, organization = ?, meeting_times = ?, circle_number = ?, session_times = ?, break_times = ?, room_number = ? WHERE id = ?");
$stmt->execute([$name, $phone1, $phone2, $job_title, $organization, $meeting_times, $circle_number, $session_times, $break_times, $room_number, $id]);
            header("Location: contact_log.php?status=edit_success");
            exit;
        } catch (PDOException $e) {
            $message = '<div class="alert alert-danger">حدث خطأ أثناء تحديث الإدخال: ' . $e->getMessage() . '</div>';
        }
    }
}

// معالجة الحذف - مفتوح للجميع
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_contact'])) {
    $id = $_POST['delete_id'];
    
    if (!empty($id)) {
        try {
            $stmt = $pdo->prepare("DELETE FROM contact_log WHERE id = ?");
            $stmt->execute([$id]);
            header("Location: contact_log.php?status=delete_success");
            exit;
        } catch (PDOException $e) {
            $message = '<div class="alert alert-danger">حدث خطأ أثناء حذف الإدخال: ' . $e->getMessage() . '</div>';
        }
    }
}

// معالجة إضافة إدخال جديد
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_contact'])) {
    $name = $_POST['name'];
    $phone1 = $_POST['phone1'];
    $phone2 = $_POST['phone2'];
    $job_title = $_POST['job_title'];
    $organization = $_POST['organization'];
    $meeting_times = $_POST['meeting_times'];
    $circle_number = $_POST['circle_number'];
    $session_times = $_POST['session_times'];
    $break_times = $_POST['break_times'];
    $room_number = $_POST['room_number'];

    
    if (!empty($name)) {
        try {
            // إدخال البيانات في قاعدة البيانات
$stmt = $pdo->prepare("INSERT INTO contact_log (name, phone1, phone2, job_title, organization, meeting_times, circle_number, session_times, break_times, room_number, added_by_user_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
$stmt->execute([$name, $phone1, $phone2, $job_title, $organization, $meeting_times, $circle_number, $session_times, $break_times, $room_number, $current_user_id]);

            // تجهيز رسالة التليجرام
            $telegram_message = "📞 *إدخال جديد في سجل الاتصال*\n\n";
            $telegram_message .= "👤 *الاسم:* " . htmlspecialchars($name) . "\n";
            if (!empty($phone1)) $telegram_message .= "📱 *التليفون 1:* " . htmlspecialchars($phone1) . "\n";
            if (!empty($phone2)) $telegram_message .= "📱 *التليفون 2:* " . htmlspecialchars($phone2) . "\n";
            if (!empty($job_title)) $telegram_message .= "💼 *الوظيفة:* " . htmlspecialchars($job_title) . "\n";
            if (!empty($organization)) $telegram_message .= "🏢 *الجهة:* " . htmlspecialchars($organization) . "\n";
            if (!empty($meeting_times)) $telegram_message .= "📅 *مواعيد الاطلاع:* " . htmlspecialchars($meeting_times) . "\n";
            if (!empty($circle_number)) $telegram_message .= "🔢 *رقم الدائرة:* " . htmlspecialchars($circle_number) . "\n";
            if (!empty($session_times)) $telegram_message .= "⏰ *مواعيد الجلسات:* " . htmlspecialchars($session_times) . "\n";
            if (!empty($break_times)) $telegram_message .= "☕ *يوم الراحة* " . htmlspecialchars($break_times) . "\n";
            if (!empty($room_number)) $telegram_message .= "🚪 *رقم الغرفة:* " . htmlspecialchars($room_number) . "\n";
            $telegram_message .= "👨‍💼 *أضيف بواسطة:* " . htmlspecialchars($current_user) . "\n";
            $telegram_message .= "🕐 *الوقت:* " . date('Y-m-d H:i:s');
            
            // إرسال إشعار للمستخدم الحالي (إذا كان له webhook)
            if (!empty($current_user_webhook)) {
                sendTelegramMessage($telegram_message, $current_user_webhook);
            }
            
            header('Location: contact_log.php?status=add_success');
            exit;
            
        } catch (PDOException $e) {
            $message = '<div class="alert alert-danger">حدث خطأ أثناء إضافة الإدخال: ' . $e->getMessage() . '</div>';
        }
    } else {
        $message = '<div class="alert alert-warning">الرجاء إدخال الاسم على الأقل.</div>';
    }
}

// معالجة البحث - عرض جميع الإدخالات للجميع
$search_query = '';
$contacts = [];

if (isset($_GET['search']) && trim($_GET['search']) !== '') {
    $search_query = trim($_GET['search']);
    
    try {
        // إعداد استعلام البحث في جميع الإدخالات
        $search_sql = "SELECT cl.*, u.username as added_by_username FROM contact_log cl 
                       LEFT JOIN users u ON cl.added_by_user_id = u.id 
                       WHERE (cl.name LIKE :search OR 
                              cl.phone1 LIKE :search OR 
                              cl.phone2 LIKE :search OR 
                              cl.job_title LIKE :search OR 
                              cl.organization LIKE :search OR 
                              cl.meeting_times LIKE :search OR 
                              cl.circle_number LIKE :search OR 
                              cl.session_times LIKE :search OR 
                              cl.break_times LIKE :search OR 
                              cl.room_number LIKE :search)

                       ORDER BY cl.created_at DESC";
        
        $stmt = $pdo->prepare($search_sql);
        $search_param = '%' . $search_query . '%';
        $stmt->bindParam(':search', $search_param);
        $stmt->execute();
        $contacts = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
    } catch (PDOException $e) {
        $message = '<div class="alert alert-danger">حدث خطأ أثناء البحث: ' . $e->getMessage() . '</div>';
    }
} else {
    // عرض جميع الإدخالات للجميع
    try {
        $stmt = $pdo->query("SELECT cl.*, u.username as added_by_username FROM contact_log cl 
                            LEFT JOIN users u ON cl.added_by_user_id = u.id 
                            ORDER BY cl.created_at DESC");
        $contacts = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        $message = '<div class="alert alert-danger">حدث خطأ أثناء جلب البيانات: ' . $e->getMessage() . '</div>';
    }
}

// جلب بيانات إدخال معين للتعديل - مفتوح للجميع
$edit_contact = null;
if (isset($_GET['edit']) && is_numeric($_GET['edit'])) {
    $edit_id = $_GET['edit'];
    try {
        $stmt = $pdo->prepare("SELECT * FROM contact_log WHERE id = ?");
        $stmt->execute([$edit_id]);
        $edit_contact = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        $message = '<div class="alert alert-danger">حدث خطأ أثناء جلب بيانات الإدخال: ' . $e->getMessage() . '</div>';
    }
}
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>سجل الاتصال</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <style>
        body {
            background-color: #f8f9fa;
            font-family: 'Cairo', sans-serif;
        }
        .container {
            max-width: 1400px;
        }
        .card-header {
            font-weight: bold;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }
        .search-box {
            background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 20px;
        }
        .contact-card {
            border-left: 4px solid #007bff;
            transition: all 0.3s ease;
        }
        .contact-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
        }
        .user-badge {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 3px 8px;
            border-radius: 15px;
            font-size: 0.7em;
        }
        .edit-form {
            background: linear-gradient(135deg, #ffecd2 0%, #fcb69f 100%);
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 20px;
        }
        .action-buttons {
            display: flex;
            gap: 5px;
        }
    </style>
</head>
<body>

<nav class="navbar navbar-expand-lg navbar-dark bg-dark mb-4">
    <div class="container-fluid">
        <a class="navbar-brand" href="index.php">
            <i class="fas fa-scale-balanced"></i> سجل الاتصال   
        </a>
        <div class="navbar-nav ms-auto">
            <span class="navbar-text me-3">
                مرحباً، <?php echo htmlspecialchars($current_user); ?>
            </span>
        </div>
    </div>
</nav>

<div class="container">
    <?php
    if (isset($_GET["status"])) {
        if ($_GET["status"] === "add_success") {
            echo '<div class="alert alert-success">تم إضافة الإدخال بنجاح.</div>';
        } elseif ($_GET["status"] === "edit_success") {
            echo '<div class="alert alert-success">تم تحديث الإدخال بنجاح.</div>';
        } elseif ($_GET["status"] === "delete_success") {
            echo '<div class="alert alert-success">تم حذف الإدخال بنجاح.</div>';
        }
    }
    if ($message): ?>
        <?php echo $message; ?>
    <?php endif; ?>

    <!-- صندوق البحث -->
    <div class="search-box">
        <h4 class="text-white mb-3"><i class="fas fa-search"></i> البحث في سجل الاتصال</h4>
        <form method="GET" class="row g-3">
            <div class="col-md-10">
                <input type="text" class="form-control" name="search" 
                       placeholder="ابحث بالاسم، التليفون، الوظيفة، الجهة، أو أي معلومة أخرى..." 
                       value="<?php echo htmlspecialchars($search_query); ?>">
            </div>
            <div class="col-md-2">
                <button type="submit" class="btn btn-light w-100">
                    <i class="fas fa-search"></i> بحث
                </button>
            </div>
        </form>
        <?php if ($search_query): ?>
            <div class="mt-2">
                <a href="contact_log.php" class="btn btn-outline-light btn-sm">
                    <i class="fas fa-times"></i> مسح البحث
                </a>
            </div>
        <?php endif; ?>
    </div>

    <!-- نموذج التعديل -->
    <?php if ($edit_contact): ?>
    <div class="edit-form">
        <h4 class="text-dark mb-3"><i class="fas fa-edit"></i> تعديل الإدخال</h4>
        <form method="POST">
            <input type="hidden" name="id" value="<?php echo $edit_contact['id']; ?>">
            <div class="row g-3">
                <div class="col-md-6">
                    <label for="edit_name" class="form-label">الاسم *</label>
                    <input type="text" class="form-control" id="edit_name" name="name" 
                           value="<?php echo htmlspecialchars($edit_contact['name']); ?>" required>
                </div>
                <div class="col-md-3">
                    <label for="edit_phone1" class="form-label">التليفون 1</label>
                    <input type="text" class="form-control" id="edit_phone1" name="phone1"
                           value="<?php echo htmlspecialchars($edit_contact['phone1']); ?>">
                </div>
                <div class="col-md-3">
                    <label for="edit_phone2" class="form-label">التليفون 2</label>
                    <input type="text" class="form-control" id="edit_phone2" name="phone2"
                           value="<?php echo htmlspecialchars($edit_contact['phone2']); ?>">
                </div>
                <div class="col-md-6">
                    <label for="edit_job_title" class="form-label">الوظيفة</label>
                    <input type="text" class="form-control" id="edit_job_title" name="job_title"
                           value="<?php echo htmlspecialchars($edit_contact['job_title']); ?>">
                </div>
                <div class="col-md-6">
                    <label for="edit_organization" class="form-label">الجهة التابع لها</label>
                    <input type="text" class="form-control" id="edit_organization" name="organization"
                           value="<?php echo htmlspecialchars($edit_contact['organization']); ?>">
                </div>
                <div class="col-md-4">
                    <label for="edit_meeting_times" class="form-label">مواعيد الاطلاع</label>
                    <input type="text" class="form-control" id="edit_meeting_times" name="meeting_times"
                           value="<?php echo htmlspecialchars($edit_contact['meeting_times']); ?>">
                </div>
                <div class="col-md-4">
                    <label for="edit_circle_number" class="form-label">رقم الدائرة</label>
                    <input type="text" class="form-control" id="edit_circle_number" name="circle_number"
                           value="<?php echo htmlspecialchars($edit_contact['circle_number']); ?>">
                </div>
                <!-- أضف هذا الحقل مع باقي الحقول -->
<div class="col-md-4">
    <label for="edit_room_number" class="form-label">رقم الغرفة</label>
    <input type="text" class="form-control" id="edit_room_number" name="room_number"
           value="<?php echo htmlspecialchars($edit_contact['room_number']); ?>">
</div>
                <div class="col-md-4">
                    <label for="edit_session_times" class="form-label">مواعيد الجلسات</label>
                    <input type="text" class="form-control" id="edit_session_times" name="session_times"
                           value="<?php echo htmlspecialchars($edit_contact['session_times']); ?>">
                </div>
                <div class="col-md-12">
                    <label for="edit_break_times" class="form-label">يوم الراحة</label>
                    <input type="text" class="form-control" id="edit_break_times" name="break_times"
                           value="<?php echo htmlspecialchars($edit_contact['break_times']); ?>">
                </div>
                <div class="col-12">
                    <button type="submit" name="edit_contact" class="btn btn-success me-2">
                        <i class="fas fa-save"></i> حفظ التغييرات
                    </button>
                    <a href="contact_log.php" class="btn btn-secondary">
                        <i class="fas fa-times"></i> إلغاء
                    </a>
                </div>
            </div>
        </form>
    </div>
    <?php endif; ?>

    <!-- نموذج إضافة إدخال جديد -->
    <?php if (!$edit_contact): ?>
    <div class="card mb-4">
        <div class="card-header">
            <i class="fas fa-plus"></i> إضافة إدخال جديد في سجل الاتصال
        </div>
        <div class="card-body">
            <form method="POST">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="name" class="form-label">الاسم *</label>
                        <input type="text" class="form-control" id="name" name="name" required>
                    </div>
                    <div class="col-md-3">
                        <label for="phone1" class="form-label">التليفون 1</label>
                        <input type="text" class="form-control" id="phone1" name="phone1">
                    </div>
                    <div class="col-md-3">
                        <label for="phone2" class="form-label">التليفون 2</label>
                        <input type="text" class="form-control" id="phone2" name="phone2">
                    </div>
                    <div class="col-md-6">
                        <label for="job_title" class="form-label">الوظيفة</label>
                        <input type="text" class="form-control" id="job_title" name="job_title">
                    </div>
                    <div class="col-md-6">
                        <label for="organization" class="form-label">الجهة التابع لها</label>
                        <input type="text" class="form-control" id="organization" name="organization">
                    </div>
                    <div class="col-md-4">
                        <label for="meeting_times" class="form-label">مواعيد الاطلاع</label>
                        <input type="text" class="form-control" id="meeting_times" name="meeting_times">
                    </div>
                    <div class="col-md-4">
                        <label for="circle_number" class="form-label">رقم الدائرة</label>
                        <input type="text" class="form-control" id="circle_number" name="circle_number">
                    </div>
                    <!-- أضف هذا الحقل مع باقي الحقول -->
<div class="col-md-4">
    <label for="room_number" class="form-label">رقم الغرفة</label>
    <input type="text" class="form-control" id="room_number" name="room_number">
</div>
                    <div class="col-md-4">
                        <label for="session_times" class="form-label">مواعيد الجلسات</label>
                        <input type="text" class="form-control" id="session_times" name="session_times">
                    </div>
                    <div class="col-md-12">
                        <label for="break_times" class="form-label">يوم الراحة</label>
                        <input type="text" class="form-control" id="break_times" name="break_times">
                    </div>
                    <div class="col-12">
                        <button type="submit" name="add_contact" class="btn btn-primary">
                            <i class="fas fa-save"></i> حفظ الإدخال
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <!-- عرض النتائج -->
    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span>
                <i class="fas fa-list"></i> 
                <?php if ($search_query): ?>
                    نتائج البحث عن "<?php echo htmlspecialchars($search_query); ?>"
                <?php else: ?>
                    جميع الإدخالات
                <?php endif; ?>
                (<?php echo count($contacts); ?> إدخال)
            </span>
            <span class="badge bg-success">مفتوح للجميع</span>
        </div>
        <div class="card-body">
            <?php if (empty($contacts)): ?>
                <div class="text-center py-4">
                    <i class="fas fa-inbox fa-3x text-muted mb-3"></i>
                    <h5 class="text-muted">
                        <?php if ($search_query): ?>
                            لا توجد نتائج للبحث المطلوب
                        <?php else: ?>
                            لا توجد إدخالات في سجل الاتصال
                        <?php endif; ?>
                    </h5>
                </div>
            <?php else: ?>
                <div class="row">
                    <?php foreach ($contacts as $contact): ?>
                        <div class="col-md-6 col-lg-4 mb-3">
                            <div class="card contact-card h-100">
                                <div class="card-body">
                                    <div class="d-flex justify-content-between align-items-start mb-2">
                                        <h6 class="card-title text-primary mb-0">
                                            <i class="fas fa-user"></i> <?php echo htmlspecialchars($contact['name']); ?>
                                        </h6>
                                        <div class="action-buttons">
                                            <a href="?edit=<?php echo $contact['id']; ?>" class="btn btn-sm btn-outline-warning" title="تعديل">
                                                <i class="fas fa-edit"></i>
                                            </a>
                                            <button type="button" class="btn btn-sm btn-outline-danger" 
                                                    onclick="confirmDelete(<?php echo $contact['id']; ?>, '<?php echo htmlspecialchars($contact['name']); ?>')" title="حذف">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </div>
                                    </div>
                                    
                                    <?php if (!empty($contact['phone1'])): ?>
                                        <p class="card-text mb-1">
                                            <i class="fas fa-phone text-success"></i> 
                                            <strong>تليفون 1:</strong> <?php echo htmlspecialchars($contact['phone1']); ?>
                                        </p>
                                    <?php endif; ?>
                                    
                                    <?php if (!empty($contact['phone2'])): ?>
                                        <p class="card-text mb-1">
                                            <i class="fas fa-phone text-info"></i> 
                                            <strong>تليفون 2:</strong> <?php echo htmlspecialchars($contact['phone2']); ?>
                                        </p>
                                    <?php endif; ?>
                                    
                                    <?php if (!empty($contact['job_title'])): ?>
                                        <p class="card-text mb-1">
                                            <i class="fas fa-briefcase text-warning"></i> 
                                            <strong>الوظيفة:</strong> <?php echo htmlspecialchars($contact['job_title']); ?>
                                        </p>
                                    <?php endif; ?>
                                    
                                    <?php if (!empty($contact['organization'])): ?>
                                        <p class="card-text mb-1">
                                            <i class="fas fa-building text-secondary"></i> 
                                            <strong>الجهة:</strong> <?php echo htmlspecialchars($contact['organization']); ?>
                                        </p>
                                    <?php endif; ?>
                                    
                                    <?php if (!empty($contact['meeting_times'])): ?>
                                        <p class="card-text mb-1">
                                            <i class="fas fa-calendar text-primary"></i> 
                                            <strong>مواعيد الاطلاع:</strong> <?php echo htmlspecialchars($contact['meeting_times']); ?>
                                        </p>
                                    <?php endif; ?>
                                    
                                    <?php if (!empty($contact['circle_number'])): ?>
                                        <p class="card-text mb-1">
                                            <i class="fas fa-hashtag text-danger"></i> 
                                            <strong>رقم الدائرة:</strong> <?php echo htmlspecialchars($contact['circle_number']); ?>
                                        </p>
                                    <?php endif; ?>
                                    <!-- أضف هذا مع باقي المعلومات المعروضة -->
<?php if (!empty($contact['room_number'])): ?>
    <p class="card-text mb-1">
        <i class="fas fa-door-open text-info"></i> 
        <strong>رقم الغرفة:</strong> <?php echo htmlspecialchars($contact['room_number']); ?>
    </p>
<?php endif; ?>
                                    
                                    <?php if (!empty($contact['session_times'])): ?>
                                        <p class="card-text mb-1">
                                            <i class="fas fa-clock text-success"></i> 
                                            <strong>مواعيد الجلسات:</strong> <?php echo htmlspecialchars($contact['session_times']); ?>
                                        </p>
                                    <?php endif; ?>
                                    
                                    <?php if (!empty($contact['break_times'])): ?>
                                        <p class="card-text mb-1">
                                            <i class="fas fa-coffee text-brown"></i> 
                                            <strong> يوم الراحة:</strong> <?php echo htmlspecialchars($contact['break_times']); ?>
                                        </p>
                                    <?php endif; ?>
                                    
                                    <hr>
                                    <div class="d-flex justify-content-between align-items-center">
                                        <small class="text-muted">
                                            <i class="fas fa-calendar-plus"></i> 
                                            أضيف في: <?php echo date('Y-m-d H:i', strtotime($contact['created_at'])); ?>
                                        </small>
                                        <?php if (!empty($contact['added_by_username'])): ?>
                                            <span class="user-badge">
                                                <i class="fas fa-user-plus"></i> <?php echo htmlspecialchars($contact['added_by_username']); ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Modal تأكيد الحذف -->
<div class="modal fade" id="deleteModal" tabindex="-1" aria-labelledby="deleteModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="deleteModalLabel">تأكيد الحذف</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                هل أنت متأكد من حذف الإدخال الخاص بـ <strong id="contactName"></strong>؟
                <br><br>
                <div class="alert alert-warning">
                    <i class="fas fa-exclamation-triangle"></i>
                    لا يمكن التراجع عن هذا الإجراء!
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">إلغاء</button>
                <form method="POST" style="display: inline;">
                    <input type="hidden" name="delete_id" id="deleteContactId">
                    <button type="submit" name="delete_contact" class="btn btn-danger">
                        <i class="fas fa-trash"></i> حذف نهائياً
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
function confirmDelete(contactId, contactName) {
    document.getElementById('contactName').textContent = contactName;
    document.getElementById('deleteContactId').value = contactId;
    
    var deleteModal = new bootstrap.Modal(document.getElementById('deleteModal'));
    deleteModal.show();
}

// تحسين تجربة المستخدم - إخفاء الرسائل التلقائي
document.addEventListener('DOMContentLoaded', function() {
    const alerts = document.querySelectorAll('.alert');
    alerts.forEach(function(alert) {
        setTimeout(function() {
            alert.style.transition = 'opacity 0.5s';
            alert.style.opacity = '0';
            setTimeout(function() {
                alert.remove();
            }, 500);
        }, 5000);
    });
});
</script>

</body>
</html>