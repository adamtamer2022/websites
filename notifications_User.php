<?php
// نظام إشعارات التليجرام المحسن
class TelegramNotifications {
    private $webhookUrl;
    
    public function __construct() {
        // استخدام نفس webhook URL الموجود في النظام
        $this->webhookUrl = "https://script.google.com/macros/s/AKfycbxDWLEDyJ9cXSa0hrk74RWo3ZjS6m0-9pXoeNrJoJ43BBIYItya1TNFVfB6JV7p8U_4vw/exec";
    }
    
    // إرسال إشعار تسجيل مستخدم جديد
    public function sendNewUserRegistration($userData) {
        $message = "🆕 <b>طلب تسجيل جديد</b>\n\n";
        $message .= "👤 <b>الاسم:</b> " . htmlspecialchars($userData['full_name']) . "\n";
        $message .= "🏷️ <b>اسم المستخدم:</b> " . htmlspecialchars($userData['username']) . "\n";
        $message .= "📧 <b>البريد الإلكتروني:</b> " . htmlspecialchars($userData['email']) . "\n";
        $message .= "🕐 <b>وقت التسجيل:</b> " . date('Y-m-d H:i:s') . "\n\n";
        $message .= "⏳ <b>الحالة:</b> في انتظار التأكيد\n";
        $message .= "🔗 يرجى مراجعة لوحة الإدارة لتأكيد الحساب";
        
        return $this->sendMessage($message);
    }
    
    // إرسال إشعار تأكيد حساب
    public function sendAccountApproval($userData) {
        $message = "✅ <b>تم تأكيد حساب جديد</b>\n\n";
        $message .= "👤 <b>الاسم:</b> " . htmlspecialchars($userData['full_name']) . "\n";
        $message .= "🏷️ <b>اسم المستخدم:</b> " . htmlspecialchars($userData['username']) . "\n";
        $message .= "📧 <b>البريد الإلكتروني:</b> " . htmlspecialchars($userData['email']) . "\n";
        $message .= "🕐 <b>وقت التأكيد:</b> " . date('Y-m-d H:i:s') . "\n";
        $message .= "🎉 <b>الحالة:</b> نشط - يمكن للمستخدم تسجيل الدخول الآن";
        
        return $this->sendMessage($message);
    }
    
    // إرسال إشعار رفض حساب
    public function sendAccountRejection($userData, $reason = '') {
        $message = "❌ <b>تم رفض طلب تسجيل</b>\n\n";
        $message .= "👤 <b>الاسم:</b> " . htmlspecialchars($userData['full_name']) . "\n";
        $message .= "🏷️ <b>اسم المستخدم:</b> " . htmlspecialchars($userData['username']) . "\n";
        $message .= "📧 <b>البريد الإلكتروني:</b> " . htmlspecialchars($userData['email']) . "\n";
        $message .= "🕐 <b>وقت الرفض:</b> " . date('Y-m-d H:i:s') . "\n";
        
        if (!empty($reason)) {
            $message .= "📝 <b>السبب:</b> " . htmlspecialchars($reason) . "\n";
        }
        
        return $this->sendMessage($message);
    }
    
    // إرسال إشعار تعليق حساب
    public function sendAccountSuspension($userData, $reason = '') {
        $message = "⚠️ <b>تم تعليق حساب مستخدم</b>\n\n";
        $message .= "👤 <b>الاسم:</b> " . htmlspecialchars($userData['full_name']) . "\n";
        $message .= "🏷️ <b>اسم المستخدم:</b> " . htmlspecialchars($userData['username']) . "\n";
        $message .= "📧 <b>البريد الإلكتروني:</b> " . htmlspecialchars($userData['email']) . "\n";
        $message .= "🕐 <b>وقت التعليق:</b> " . date('Y-m-d H:i:s') . "\n";
        
        if (!empty($reason)) {
            $message .= "📝 <b>السبب:</b> " . htmlspecialchars($reason) . "\n";
        }
        
        return $this->sendMessage($message);
    }
    
    // إرسال إشعار محاولة دخول فاشلة
    public function sendFailedLoginAttempt($username, $ipAddress = '') {
        $message = "🚨 <b>محاولة دخول فاشلة</b>\n\n";
        $message .= "👤 <b>اسم المستخدم:</b> " . htmlspecialchars($username) . "\n";
        $message .= "🕐 <b>الوقت:</b> " . date('Y-m-d H:i:s') . "\n";
        
        if (!empty($ipAddress)) {
            $message .= "🌐 <b>عنوان IP:</b> " . htmlspecialchars($ipAddress) . "\n";
        }
        
        $message .= "⚠️ يرجى التحقق من أمان النظام";
        
        return $this->sendMessage($message);
    }
    
    // إرسال إشعار طلب إعادة تعيين كلمة المرور
    public function sendPasswordResetRequest($userData) {
        $message = "🔑 <b>طلب إعادة تعيين كلمة المرور</b>\n\n";
        $message .= "👤 <b>الاسم:</b> " . htmlspecialchars($userData['full_name']) . "\n";
        $message .= "🏷️ <b>اسم المستخدم:</b> " . htmlspecialchars($userData['username']) . "\n";
        $message .= "📧 <b>البريد الإلكتروني:</b> " . htmlspecialchars($userData['email']) . "\n";
        $message .= "🕐 <b>وقت الطلب:</b> " . date('Y-m-d H:i:s') . "\n";
        $message .= "⏰ <b>صالح لمدة:</b> ساعة واحدة";
        
        return $this->sendMessage($message);
    }
    
    // إرسال رابط إعادة تعيين كلمة المرور مباشرة (إضافة جديدة)
    public function sendPasswordResetLink($userData, $resetLink, $expiresAt = null) {
        $message = "🔐 <b>رابط إعادة تعيين كلمة المرور</b>\n\n";
        $message .= "👤 <b>الاسم:</b> " . htmlspecialchars($userData['full_name']) . "\n";
        $message .= "🏷️ <b>اسم المستخدم:</b> " . htmlspecialchars($userData['username']) . "\n";
        $message .= "📧 <b>البريد الإلكتروني:</b> " . htmlspecialchars($userData['email']) . "\n\n";
        
        $message .= "🔗 <b>رابط إعادة التعيين:</b>\n";
        $message .= $resetLink . "\n\n";
        
        if ($expiresAt) {
            $message .= "⏰ <b>صالح حتى:</b> " . $expiresAt . "\n";
        } else {
            $message .= "⏰ <b>صالح لمدة:</b> 24 ساعة\n";
        }
        
        $message .= "🕐 <b>تم الإنشاء:</b> " . date('Y-m-d H:i:s') . "\n\n";
        $message .= "⚠️ <b>تنبيه:</b> لا تشارك هذا الرابط مع أي شخص آخر";
        
        return $this->sendMessage($message);
    }
    
    // إرسال إشعار نجاح إعادة تعيين كلمة المرور
    public function sendPasswordResetSuccess($userData) {
        $message = "✅ <b>تم إعادة تعيين كلمة المرور</b>\n\n";
        $message .= "👤 <b>الاسم:</b> " . htmlspecialchars($userData['full_name']) . "\n";
        $message .= "🏷️ <b>اسم المستخدم:</b> " . htmlspecialchars($userData['username']) . "\n";
        $message .= "📧 <b>البريد الإلكتروني:</b> " . htmlspecialchars($userData['email']) . "\n";
        $message .= "🕐 <b>وقت التغيير:</b> " . date('Y-m-d H:i:s') . "\n";
        $message .= "🔒 تم إنهاء جميع الجلسات النشطة للأمان";
        
        return $this->sendMessage($message);
    }
    
    // إرسال إشعار تسجيل دخول جديد
    public function sendNewLogin($userData, $ipAddress = '') {
        $message = "🔓 <b>تسجيل دخول جديد</b>\n\n";
        $message .= "👤 <b>الاسم:</b> " . htmlspecialchars($userData['full_name']) . "\n";
        $message .= "🏷️ <b>اسم المستخدم:</b> " . htmlspecialchars($userData['username']) . "\n";
        $message .= "🕐 <b>وقت الدخول:</b> " . date('Y-m-d H:i:s') . "\n";
        
        if (!empty($ipAddress)) {
            $message .= "🌐 <b>عنوان IP:</b> " . htmlspecialchars($ipAddress) . "\n";
        }
        
        return $this->sendMessage($message);
    }
    
    // إرسال تقرير يومي عن النشاط
    public function sendDailyActivityReport($stats) {
        $message = "📊 <b>تقرير النشاط اليومي</b>\n\n";
        $message .= "📅 <b>التاريخ:</b> " . date('Y-m-d') . "\n\n";
        
        if (isset($stats['new_registrations'])) {
            $message .= "🆕 <b>تسجيلات جديدة:</b> " . $stats['new_registrations'] . "\n";
        }
        
        if (isset($stats['approved_accounts'])) {
            $message .= "✅ <b>حسابات تم تأكيدها:</b> " . $stats['approved_accounts'] . "\n";
        }
        
        if (isset($stats['login_attempts'])) {
            $message .= "🔓 <b>محاولات تسجيل دخول:</b> " . $stats['login_attempts'] . "\n";
        }
        
        if (isset($stats['failed_logins'])) {
            $message .= "🚨 <b>محاولات دخول فاشلة:</b> " . $stats['failed_logins'] . "\n";
        }
        
        if (isset($stats['password_resets'])) {
            $message .= "🔑 <b>إعادة تعيين كلمات مرور:</b> " . $stats['password_resets'] . "\n";
        }
        
        if (isset($stats['active_users'])) {
            $message .= "👥 <b>المستخدمون النشطون:</b> " . $stats['active_users'] . "\n";
        }
        
        return $this->sendMessage($message);
    }
    
    // الدالة الأساسية لإرسال الرسائل
    private function sendMessage($message, $keyboard = null) {
        try {
            $data = [
                'message' => $message,
                'keyboard' => $keyboard
            ];
            
            $postFields = json_encode($data);
            
            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, $this->webhookUrl);
            curl_setopt($ch, CURLOPT_POST, 1);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $postFields);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_HTTPHEADER, array('Content-Type: application/json'));
            curl_setopt($ch, CURLOPT_TIMEOUT, 15);
            
            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            
            return [
                'success' => $httpCode === 200,
                'response' => $response,
                'http_code' => $httpCode
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }
    
    // إرسال رسالة مخصصة
    public function sendCustomMessage($message, $keyboard = null) {
        return $this->sendMessage($message, $keyboard);
    }
}

// دالة مساعدة للاستخدام السريع
function sendTelegramNotification($type, $data, $extra = []) {
    $telegram = new TelegramNotifications();
    
    switch ($type) {
        case 'new_registration':
            return $telegram->sendNewUserRegistration($data);
            
        case 'account_approved':
            return $telegram->sendAccountApproval($data);
            
        case 'account_rejected':
            $reason = isset($extra['reason']) ? $extra['reason'] : '';
            return $telegram->sendAccountRejection($data, $reason);
            
        case 'account_suspended':
            $reason = isset($extra['reason']) ? $extra['reason'] : '';
            return $telegram->sendAccountSuspension($data, $reason);
            
        case 'failed_login':
            $ipAddress = isset($extra['ip']) ? $extra['ip'] : '';
            return $telegram->sendFailedLoginAttempt($data, $ipAddress);
            
        case 'password_reset_request':
            return $telegram->sendPasswordResetRequest($data);
            
        // حالة جديدة لإرسال رابط إعادة التعيين
        case 'password_reset_link':
            $resetLink = isset($extra['reset_link']) ? $extra['reset_link'] : '';
            $expiresAt = isset($extra['expires_at']) ? $extra['expires_at'] : null;
            return $telegram->sendPasswordResetLink($data, $resetLink, $expiresAt);
            
        case 'password_reset_success':
            return $telegram->sendPasswordResetSuccess($data);
            
        case 'new_login':
            $ipAddress = isset($extra['ip']) ? $extra['ip'] : '';
            return $telegram->sendNewLogin($data, $ipAddress);
            
        case 'daily_report':
            return $telegram->sendDailyActivityReport($data);
            
        case 'custom':
            $keyboard = isset($extra['keyboard']) ? $extra['keyboard'] : null;
            return $telegram->sendCustomMessage($data, $keyboard);
            
        default:
            return ['success' => false, 'error' => 'نوع الإشعار غير معروف'];
    }
}
?>