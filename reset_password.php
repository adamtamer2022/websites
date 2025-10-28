<?php
session_start();
require_once 'user_management.php';
require_once 'telegram_notifications.php';

$userManager = new UserManager();
$message = '';
$messageType = '';
$validToken = false;

// التحقق من وجود رمز إعادة التعيين
if (isset($_GET['token']) && !empty($_GET['token'])) {
    $resetToken = $_GET['token'];
    
    // التحقق من صحة الرمز (بدون تغيير كلمة المرور)
    $stmt = $userManager->db->prepare("SELECT id, username, email, full_name FROM users WHERE reset_token = ? AND reset_token_expires > datetime('now') AND status = 'active'");
    $stmt->execute([$resetToken]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($user) {
        $validToken = true;
        error_log("Valid token found for user ID: " . $user["id"] . " in reset_password.php");
    } else {
        $message = 'رمز إعادة التعيين غير صحيح أو منتهي الصلاحية';
        $messageType = 'error';
        error_log("Invalid or expired reset token: " . $resetToken . " in reset_password.php");
    }
} else {
    $message = 'رمز إعادة التعيين مطلوب';
    $messageType = 'error';
}

// معالجة إعادة تعيين كلمة المرور
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["reset_password"]) && $validToken) {
    error_log("POST request received for password reset in reset_password.php");
    $newPassword = $_POST["new_password"];
    $confirmPassword = $_POST["confirm_password"];
    
    if (empty($newPassword) || empty($confirmPassword)) {
        $message = 'جميع الحقول مطلوبة';
        $messageType = 'error';
    } elseif (strlen($newPassword) < 6) {
        $message = 'كلمة المرور يجب أن تكون 6 أحرف على الأقل';
        $messageType = 'error';
    } elseif ($newPassword !== $confirmPassword) {
        $message = 'كلمة المرور وتأكيد كلمة المرور غير متطابقتين';
        $messageType = 'error';
    } else {
        $result = $userManager->resetPassword($resetToken, $newPassword);
        if (!$result['success']) {
            error_log("Password reset failed in userManager: " . $result['message'] . " for token: " . $resetToken);
        }
        
        if ($result["success"]) {
            // إرسال إشعار تليجرام
            if ($user) {
                sendTelegramNotification("password_reset_success", $user);
            }
            
            $message = "تم إعادة تعيين كلمة المرور بنجاح. يمكنك الآن تسجيل الدخول بكلمة المرور الجديدة.";
            $messageType = "success";
            $validToken = false; // منع إعادة الاستخدام
            error_log("Password reset successful. Redirecting to login.php");
            header("Location: login.php?reset=success");
            exit();
        } else {
            $message = $result["message"];
            $messageType = "error";
            error_log("Password reset failed in reset_password.php: " . $result['message']);
        }
    }
}
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>إعادة تعيين كلمة المرور - الشؤون الإدارية</title>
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
        
        .reset-container {
            background: white;
            border-radius: 20px;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.1);
            overflow: hidden;
            width: 100%;
            max-width: 450px;
            position: relative;
        }
        
        .reset-header {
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
        
        .reset-header h1 {
            font-size: 1.8em;
            font-weight: 700;
            margin-bottom: 5px;
        }
        
        .reset-header p {
            opacity: 0.9;
            font-size: 0.9em;
        }
        
        .reset-form {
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
        
        .reset-btn:disabled {
            background: #6c757d;
            cursor: not-allowed;
            transform: none;
            box-shadow: none;
        }
        
        .form-links {
            text-align: center;
            margin-top: 20px;
        }
        
        .form-links a {
            color: var(--gold-dark);
            text-decoration: none;
            font-weight: 600;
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
        
        .password-requirements {
            font-size: 0.85em;
            color: #6c757d;
            margin-top: 5px;
        }
        
        .password-strength {
            margin-top: 5px;
            height: 4px;
            background: #e9ecef;
            border-radius: 2px;
            overflow: hidden;
        }
        
        .password-strength-bar {
            height: 100%;
            width: 0%;
            transition: all 0.3s ease;
            border-radius: 2px;
        }
        
        .strength-weak { background: #dc3545; width: 25%; }
        .strength-fair { background: #ffc107; width: 50%; }
        .strength-good { background: #17a2b8; width: 75%; }
        .strength-strong { background: #28a745; width: 100%; }
        
        @media (max-width: 480px) {
            .reset-container {
                margin: 10px;
            }
            
            .reset-form {
                padding: 30px 20px;
            }
        }
    </style>
</head>
<body>
    <div class="reset-container">
        <div class="reset-header">
            <div class="logo">
                <i class="fas fa-lock"></i>
            </div>
            <h1>إعادة تعيين كلمة المرور</h1>
            <p>أدخل كلمة المرور الجديدة</p>
        </div>
        
        <div class="reset-form">
            <?php if (!empty($message)): ?>
                <div class="alert <?php echo $messageType; ?>">
                    <?php echo htmlspecialchars($message); ?>
                </div>
            <?php endif; ?>
            
            <?php if ($validToken): ?>
                <form method="POST" action="">
                    <div class="form-group">
                        <label for="new_password">كلمة المرور الجديدة</label>
                        <input type="password" id="new_password" name="new_password" class="with-icon" required>
                        <i class="fas fa-lock input-icon"></i>
                        <div class="password-requirements">
                            يجب أن تكون كلمة المرور 6 أحرف على الأقل
                        </div>
                        <div class="password-strength">
                            <div class="password-strength-bar" id="strengthBar"></div>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label for="confirm_password">تأكيد كلمة المرور</label>
                        <input type="password" id="confirm_password" name="confirm_password" class="with-icon" required>
                        <i class="fas fa-lock input-icon"></i>
                    </div>
                    
                    <button type="submit" name="reset_password" class="reset-btn" id="resetBtn">
                        <i class="fas fa-check"></i> تعيين كلمة المرور الجديدة
                    </button>
                </form>
            <?php endif; ?>
            
            <div class="form-links">
                <a href="login.php">
                    <i class="fas fa-arrow-right"></i> العودة لتسجيل الدخول
                </a>
            </div>
        </div>
    </div>
    
    <script>
        const newPasswordInput = document.getElementById('new_password');
        const confirmPasswordInput = document.getElementById('confirm_password');
        const strengthBar = document.getElementById('strengthBar');
        const resetBtn = document.getElementById('resetBtn');
        
        // تقييم قوة كلمة المرور
        function checkPasswordStrength(password) {
            let strength = 0;
            
            if (password.length >= 6) strength += 1;
            if (password.length >= 8) strength += 1;
            if (/[a-z]/.test(password)) strength += 1;
            if (/[A-Z]/.test(password)) strength += 1;
            if (/[0-9]/.test(password)) strength += 1;
            if (/[^A-Za-z0-9]/.test(password)) strength += 1;
            
            return Math.min(strength, 4);
        }
        
        // تحديث شريط قوة كلمة المرور
        function updatePasswordStrength() {
            const password = newPasswordInput.value;
            const strength = checkPasswordStrength(password);
            
            strengthBar.className = 'password-strength-bar';
            
            if (password.length === 0) {
                strengthBar.style.width = '0%';
            } else if (strength === 1) {
                strengthBar.classList.add('strength-weak');
            } else if (strength === 2) {
                strengthBar.classList.add('strength-fair');
            } else if (strength === 3) {
                strengthBar.classList.add('strength-good');
            } else {
                strengthBar.classList.add('strength-strong');
            }
        }
        
        // التحقق من تطابق كلمات المرور
        function checkPasswordMatch() {
            const password = newPasswordInput.value;
            const confirmPassword = confirmPasswordInput.value;
            
            if (confirmPassword.length > 0) {
                if (password === confirmPassword) {
                    confirmPasswordInput.style.borderColor = '#28a745';
                    resetBtn.disabled = false;
                } else {
                    confirmPasswordInput.style.borderColor = '#dc3545';
                    resetBtn.disabled = true;
                }
            } else {
                confirmPasswordInput.style.borderColor = '#e9ecef';
                resetBtn.disabled = password.length < 6;
            }
        }
        
        // إضافة مستمعي الأحداث
        if (newPasswordInput) {
            newPasswordInput.addEventListener('input', function() {
                updatePasswordStrength();
                checkPasswordMatch();
            });
        }
        
        if (confirmPasswordInput) {
            confirmPasswordInput.addEventListener('input', checkPasswordMatch);
        }
    </script>
</body>
</html>

