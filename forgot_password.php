<?php
session_start();
require_once 'user_management.php';
require_once 'telegram_notifications.php';

$userManager = new UserManager();
$message = '';
$messageType = '';

// معالجة طلب إعادة تعيين كلمة المرور
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reset_request'])) {
    $email = trim($_POST['email']);
    
    if (!empty($email) && filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $result = $userManager->createPasswordResetToken($email);
        
        if ($result['success']) {
            // إرسال إشعار تليجرام
            $userData = $userManager->getUserById($result['user_id']);
            if ($userData) {
                $resetLink = 'https://test.geniusesacademy.org/Tamer-Web/reset_password.php?token=' . $result['reset_token']; // Replace with your actual domain
                sendTelegramNotification('password_reset_link', $userData, ['reset_link' => $resetLink, 'expires_at' => date('Y-m-d H:i:s', strtotime('+1 hour'))]);
            }
            
            $message = 'تم إرسال رابط إعادة تعيين كلمة المرور. يرجي  التواصل مع الإدارة.';
            $messageType = 'success';
            header("Location: forgot_password.php?status=success");
            exit();
        } else {
            $message = $result['message'];
            $messageType = 'error';
        }
    } else {
        $message = 'يرجى إدخال بريد إلكتروني صحيح';
        $messageType = 'error';
    }
}
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>نسيت كلمة المرور - الشؤون الإدارية</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --gold-primary: #FFC107;
            --gold-dark: #D4A017;
            --text-color-dark: #333;
            --error-color: #dc3545;
            --success-color: #28a745;
        }
        
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Cairo', sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        
        .forgot-container {
            background: white;
            border-radius: 20px;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.1);
            overflow: hidden;
            width: 100%;
            max-width: 450px;
            position: relative;
        }
        
        .forgot-header {
            background: var(--gold-primary);
            padding: 30px;
            text-align: center;
            color: white;
        }
        
        .logo {
            width: 80px;
            height: 80px;
            margin: 0 auto 15px;
            background: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2em;
            color: var(--gold-primary);
        }
        
        .forgot-header h1 {
            font-size: 1.8em;
            font-weight: 700;
            margin-bottom: 5px;
        }
        
        .forgot-header p {
            opacity: 0.9;
            font-size: 0.9em;
        }
        
        .forgot-form {
            padding: 40px 30px;
        }
        
        .form-group {
            margin-bottom: 25px;
            position: relative;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: var(--text-color-dark);
        }
        
        .form-group input {
            width: 100%;
            padding: 15px 20px;
            border: 2px solid #e9ecef;
            border-radius: 10px;
            font-size: 1em;
            transition: all 0.3s ease;
            background: #f8f9fa;
        }
        
        .form-group input:focus {
            outline: none;
            border-color: var(--gold-primary);
            background: white;
            box-shadow: 0 0 0 3px rgba(255, 193, 7, 0.1);
        }
        
        .form-group .input-icon {
            position: absolute;
            left: 15px;
            top: 50%;
            transform: translateY(-50%);
            color: #6c757d;
            margin-top: 15px;
        }
        
        .form-group input.with-icon {
            padding-left: 50px;
        }
        
        .reset-btn {
            width: 100%;
            padding: 15px;
            background: var(--gold-primary);
            color: white;
            border: none;
            border-radius: 10px;
            font-size: 1.1em;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            margin-bottom: 20px;
        }
        
        .reset-btn:hover {
            background: var(--gold-dark);
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(255, 193, 7, 0.3);
        }
        
        .reset-btn:active {
            transform: translateY(0);
        }
        
        .form-links {
            text-align: center;
            margin-top: 20px;
        }
        
        .form-links a {
            color: var(--gold-dark);
            text-decoration: none;
            font-weight: 600;
            margin: 0 10px;
            transition: color 0.3s ease;
        }
        
        .form-links a:hover {
            color: var(--gold-primary);
        }
        
        .alert {
            padding: 15px;
            border-radius: 10px;
            margin-bottom: 20px;
            font-weight: 600;
            text-align: center;
        }
        
        .alert.error {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        
        .alert.success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        
        .info-box {
            background: #e7f3ff;
            border: 1px solid #b3d9ff;
            border-radius: 10px;
            padding: 15px;
            margin-bottom: 20px;
            color: #0066cc;
            font-size: 0.9em;
            line-height: 1.5;
        }
        
        .info-box i {
            margin-left: 8px;
        }
        
        @media (max-width: 480px) {
            .forgot-container {
                margin: 10px;
            }
            
            .forgot-form {
                padding: 30px 20px;
            }
        }
    </style>
</head>
<body>
    <div class="forgot-container">
        <div class="forgot-header">
            <div class="logo">
                <i class="fas fa-key"></i>
            </div>
            <h1>نسيت كلمة المرور؟</h1>
            <p>إعادة تعيين كلمة المرور</p>
        </div>
        
        <div class="forgot-form">
            <?php if (!empty($message)): ?>
                <div class="alert <?php echo $messageType; ?>">
                    <?php echo htmlspecialchars($message); ?>
                </div>
            <?php endif; ?>
            
            <div class="info-box">
                <i class="fas fa-info-circle"></i>
                أدخل بريدك الإلكتروني وسنرسل لك رابط إعادة تعيين كلمة المرور. إذا لم تتلق الرسالة، يرجى التواصل مع الإدارة.
            </div>
            
            <form method="POST" action="">
                <div class="form-group">
                    <label for="email">البريد الإلكتروني</label>
                    <input type="email" id="email" name="email" class="with-icon" required value="<?php echo isset($_POST['email']) ? htmlspecialchars($_POST['email']) : ''; ?>">
                    <i class="fas fa-envelope input-icon"></i>
                </div>
                
                <button type="submit" name="reset_request" class="reset-btn">
                    <i class="fas fa-paper-plane"></i> إرسال رابط إعادة التعيين
                </button>
            </form>
            
            <div class="form-links">
                <a href="login.php">
                    <i class="fas fa-arrow-right"></i> العودة لتسجيل الدخول
                </a>
                <br><br>
                <a href="register.php">
                    <i class="fas fa-user-plus"></i> إنشاء حساب جديد
                </a>
            </div>
        </div>
    </div>
</body>
</html>

