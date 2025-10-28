<?php
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}
require_once 'user_management.php';

$userManager = new UserManager();

// التحقق من تسجيل الدخول
if (!isset($_SESSION['user_id']) || !isset($_SESSION['session_token'])) {
    header('Location: login.php');
    exit;
}

// التحقق من صحة الجلسة
$user = $userManager->validateSession($_SESSION['session_token']);
if (!$user) {
    session_destroy();
    header('Location: login.php');
    exit;
}

$message = '';
$messageType = '';

// معالجة تحديث الملف الشخصي
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    $fullName = trim($_POST['full_name']);
    $email = trim($_POST['email']);
    
    if (!empty($fullName) && !empty($email) && filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $updateData = [
            'full_name' => $fullName,
            'email' => $email
        ];
        
        $result = $userManager->updateUser($user['id'], $updateData);
        $message = $result['message'];
        $messageType = $result['success'] ? 'success' : 'error';
        
        if ($result['success']) {
            // تحديث معلومات المستخدم في الجلسة
            $_SESSION['full_name'] = $fullName;
            $user['full_name'] = $fullName;
            $user['email'] = $email;
        }
    } else {
        $message = 'يرجى إدخال بيانات صحيحة';
        $messageType = 'error';
    }
}

// معالجة تغيير كلمة المرور
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_password'])) {
    $currentPassword = $_POST['current_password'];
    $newPassword = $_POST['new_password'];
    $confirmPassword = $_POST['confirm_password'];
    
    if (empty($currentPassword) || empty($newPassword) || empty($confirmPassword)) {
        $message = 'جميع حقول كلمة المرور مطلوبة';
        $messageType = 'error';
    } elseif (strlen($newPassword) < 6) {
        $message = 'كلمة المرور الجديدة يجب أن تكون 6 أحرف على الأقل';
        $messageType = 'error';
    } elseif ($newPassword !== $confirmPassword) {
        $message = 'كلمة المرور الجديدة وتأكيدها غير متطابقتين';
        $messageType = 'error';
    } else {
        // التحقق من كلمة المرور الحالية
        if (password_verify($currentPassword, $user['password'])) {
            // تحديث كلمة المرور
            $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);
            $updateData = ['password' => $hashedPassword];
            
            // تحديث مباشر في قاعدة البيانات
            try {
                $stmt = $userManager->db->prepare("UPDATE users SET password = ?, updated_at = datetime('now','localtime') WHERE id = ?");
                $stmt->execute([$hashedPassword, $user['id']]);
                
                // تسجيل النشاط - تم إزالة الاستدعاء لأن الدالة خاصة
                // يمكن إضافة تسجيل النشاط هنا إذا كانت هناك دالة عامة متاحة
                
                $message = 'تم تغيير كلمة المرور بنجاح';
                $messageType = 'success';
            } catch (PDOException $e) {
                $message = 'حدث خطأ في تغيير كلمة المرور';
                $messageType = 'error';
            }
        } else {
            $message = 'كلمة المرور الحالية غير صحيحة';
            $messageType = 'error';
        }
    }
}

$username = $user['username'];
$fullName = $user['full_name'];
$email = $user['email'];
$userRole = $user['role'];
$status = $user['status'];
$createdAt = $user['created_at'];
$user_initial = strtoupper(substr($fullName, 0, 1));
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>الملف الشخصي - الشؤون الإدارية</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --gold-primary: #FFC107;
            --gold-dark: #D4A017;
            --text-color-dark: #333;
            --success-color: #28a745;
            --error-color: #dc3545;
        }
        
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Cairo', sans-serif;
            background: #f8f9fa;
            color: var(--text-color-dark);
        }
        
        .header {
            background: var(--gold-primary);
            color: white;
            padding: 20px 0;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        
        .header .container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 0 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .header h1 {
            font-size: 1.8em;
            font-weight: 700;
        }
        
        .header .nav-links a {
            color: white;
            text-decoration: none;
            margin-left: 20px;
            padding: 8px 16px;
            border-radius: 5px;
            transition: background 0.3s;
        }
        
        .header .nav-links a:hover {
            background: rgba(255,255,255,0.2);
        }
        
        .container {
            max-width: 800px;
            margin: 0 auto;
            padding: 20px;
        }
        
        .profile-card {
            background: white;
            border-radius: 15px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
            overflow: hidden;
            margin-bottom: 30px;
        }
        
        .profile-header {
            background: linear-gradient(135deg, var(--gold-primary), var(--gold-dark));
            color: white;
            padding: 30px;
            text-align: center;
            position: relative;
        }
        
        .profile-avatar {
            width: 100px;
            height: 100px;
            border-radius: 50%;
            background: white;
            color: var(--gold-primary);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 3em;
            font-weight: 700;
            margin: 0 auto 20px;
            border: 4px solid rgba(255,255,255,0.3);
        }
        
        .profile-name {
            font-size: 1.8em;
            font-weight: 700;
            margin-bottom: 5px;
        }
        
        .profile-role {
            opacity: 0.9;
            font-size: 1.1em;
        }
        
        .profile-content {
            padding: 30px;
        }
        
        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .info-item {
            background: #f8f9fa;
            padding: 20px;
            border-radius: 10px;
            border-right: 4px solid var(--gold-primary);
        }
        
        .info-item .label {
            font-weight: 600;
            color: #666;
            font-size: 0.9em;
            margin-bottom: 5px;
        }
        
        .info-item .value {
            font-size: 1.1em;
            color: var(--text-color-dark);
        }
        
        .status-badge {
            display: inline-block;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 0.8em;
            font-weight: 600;
            text-transform: uppercase;
        }
        
        .status-active {
            background: #d4edda;
            color: #155724;
        }
        
        .status-pending {
            background: #fff3cd;
            color: #856404;
        }
        
        .section {
            background: white;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            margin-bottom: 30px;
            overflow: hidden;
        }
        
        .section-header {
            background: #f8f9fa;
            padding: 20px;
            border-bottom: 1px solid #dee2e6;
        }
        
        .section-header h2 {
            font-size: 1.3em;
            font-weight: 700;
            color: var(--text-color-dark);
        }
        
        .section-content {
            padding: 30px;
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: var(--text-color-dark);
        }
        
        .form-group input {
            width: 100%;
            padding: 12px 15px;
            border: 2px solid #e9ecef;
            border-radius: 8px;
            font-size: 1em;
            transition: all 0.3s ease;
        }
        
        .form-group input:focus {
            outline: none;
            border-color: var(--gold-primary);
            box-shadow: 0 0 0 3px rgba(255, 193, 7, 0.1);
        }
        
        .btn {
            display: inline-block;
            padding: 12px 24px;
            border: none;
            border-radius: 8px;
            font-size: 1em;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
        }
        
        .btn-primary {
            background: var(--gold-primary);
            color: white;
        }
        
        .btn-primary:hover {
            background: var(--gold-dark);
            transform: translateY(-2px);
        }
        
        .btn-secondary {
            background: #6c757d;
            color: white;
        }
        
        .btn-secondary:hover {
            background: #5a6268;
        }
        
        .alert {
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-weight: 600;
        }
        
        .alert.success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        
        .alert.error {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        
        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
        }
        
        @media (max-width: 768px) {
            .container {
                padding: 10px;
            }
            
            .form-row {
                grid-template-columns: 1fr;
            }
            
            .info-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <div class="header">
        <div class="container">
            <h1><i class="fas fa-user-circle"></i> الملف الشخصي</h1>
            <div class="nav-links">
                <?php if ($userRole === 'admin'): ?>
                    <a href="index.php"><i class="fas fa-home"></i> الرئيسية</a>
                <?php else: ?>
                    <a href="user_dashboard.php"><i class="fas fa-home"></i> لوحة التحكم</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <div class="container">
        <?php if (!empty($message)): ?>
            <div class="alert <?php echo $messageType; ?>">
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>
        
        <!-- بطاقة الملف الشخصي -->
        <div class="profile-card">
            <div class="profile-header">
                <div class="profile-avatar">
                    <?php echo $user_initial; ?>
                </div>
                <div class="profile-name"><?php echo htmlspecialchars($fullName); ?></div>
                <div class="profile-role">
                    <?php echo $userRole === 'admin' ? 'مدير النظام' : 'مستخدم'; ?>
                    <span class="status-badge status-<?php echo $status; ?>">
                        <?php echo $status === 'active' ? 'نشط' : 'في الانتظار'; ?>
                    </span>
                </div>
            </div>
            
            <div class="profile-content">
                <div class="info-grid">
                    <div class="info-item">
                        <div class="label">اسم المستخدم</div>
                        <div class="value"><?php echo htmlspecialchars($username); ?></div>
                    </div>
                    <div class="info-item">
                        <div class="label">البريد الإلكتروني</div>
                        <div class="value"><?php echo htmlspecialchars($email); ?></div>
                    </div>
                    <div class="info-item">
                        <div class="label">تاريخ التسجيل</div>
                        <div class="value"><?php echo date('Y-m-d', strtotime($createdAt)); ?></div>
                    </div>
                    <div class="info-item">
                        <div class="label">نوع الحساب</div>
                        <div class="value"><?php echo $userRole === 'admin' ? 'مدير' : 'مستخدم'; ?></div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- تحديث المعلومات الشخصية -->
        <div class="section">
            <div class="section-header">
                <h2><i class="fas fa-edit"></i> تحديث المعلومات الشخصية</h2>
            </div>
            <div class="section-content">
                <form method="POST" action="">
                    <div class="form-row">
                        <div class="form-group">
                            <label for="full_name">الاسم الكامل</label>
                            <input type="text" id="full_name" name="full_name" value="<?php echo htmlspecialchars($fullName); ?>" required>
                        </div>
                        <div class="form-group">
                            <label for="email">البريد الإلكتروني</label>
                            <input type="email" id="email" name="email" value="<?php echo htmlspecialchars($email); ?>" required>
                        </div>
                    </div>
                    <button type="submit" name="update_profile" class="btn btn-primary">
                        <i class="fas fa-save"></i> حفظ التغييرات
                    </button>
                </form>
            </div>
        </div>
        
        <!-- تغيير كلمة المرور -->
        <div class="section">
            <div class="section-header">
                <h2><i class="fas fa-lock"></i> تغيير كلمة المرور</h2>
            </div>
            <div class="section-content">
                <form method="POST" action="">
                    <div class="form-group">
                        <label for="current_password">كلمة المرور الحالية</label>
                        <input type="password" id="current_password" name="current_password" required>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="new_password">كلمة المرور الجديدة</label>
                            <input type="password" id="new_password" name="new_password" required>
                        </div>
                        <div class="form-group">
                            <label for="confirm_password">تأكيد كلمة المرور الجديدة</label>
                            <input type="password" id="confirm_password" name="confirm_password" required>
                        </div>
                    </div>
                    <button type="submit" name="change_password" class="btn btn-secondary">
                        <i class="fas fa-key"></i> تغيير كلمة المرور
                    </button>
                </form>
            </div>
        </div>
    </div>
    
    <script>
        // التحقق من تطابق كلمات المرور
        document.getElementById('confirm_password').addEventListener('input', function() {
            const newPassword = document.getElementById('new_password').value;
            const confirmPassword = this.value;
            
            if (newPassword !== confirmPassword) {
                this.style.borderColor = '#dc3545';
            } else {
                this.style.borderColor = '#28a745';
            }
        });
    </script>
</body>
</html>

