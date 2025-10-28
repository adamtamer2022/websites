<?php
// نظام إدارة المستخدمين
class UserManager {
    public $db;
    
    public function __construct() {
        $this->initDatabase();
    }
   /**
 * حذف مستخدم نهائياً من قاعدة البيانات
 */
public function deleteUser($userId) {
    try {
        // التحقق من وجود المستخدم
$stmt = $this->db->prepare("SELECT * FROM users WHERE id = ?");
        $stmt->execute([$userId]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$user) {
            return ['success' => false, 'message' => 'المستخدم غير موجود'];
        }
        
        // منع حذف المدير الحالي لنفسه
        if (isset($_SESSION['user_id']) && $_SESSION['user_id'] == $userId) {
            return ['success' => false, 'message' => 'لا يمكنك حذف حسابك الخاص'];
        }
        
        // حذف المستخدم من قاعدة البيانات
        $stmt = $this->db->prepare("DELETE FROM users WHERE id = ?");
        $result = $stmt->execute([$userId]);
        
        if ($result) {
            // تسجيل العملية في سجل النشاط
            $this->logActivity($_SESSION['user_id'] ?? 0, 'delete_user', "تم حذف المستخدم: " . $user['username']);
            
            return ['success' => true, 'message' => 'تم حذف المستخدم بنجاح'];
        } else {
            return ['success' => false, 'message' => 'فشل في حذف المستخدم'];
        }
        
    } catch (PDOException $e) {
        error_log("خطأ في حذف المستخدم: " . $e->getMessage());
        return ['success' => false, 'message' => 'حدث خطأ في النظام'];
    }
} 
    private function initDatabase() {
        try {
            $this->db = new PDO('sqlite:users.db');
            $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            
            // إنشاء جدول المستخدمين
            $this->db->exec("CREATE TABLE IF NOT EXISTS users (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                username TEXT UNIQUE NOT NULL,
                email TEXT UNIQUE NOT NULL,
                password TEXT NOT NULL,
                full_name TEXT NOT NULL,
                role TEXT DEFAULT 'user',
                status TEXT DEFAULT 'pending',
                verification_token TEXT,
                reset_token TEXT,
                reset_token_expires DATETIME,
                created_at DATETIME DEFAULT (datetime('now','localtime')),
                updated_at DATETIME DEFAULT (datetime('now','localtime'))
            )");
            
            // إنشاء جدول جلسات المستخدمين
            $this->db->exec("CREATE TABLE IF NOT EXISTS user_sessions (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NOT NULL,
                session_token TEXT UNIQUE NOT NULL,
                expires_at DATETIME NOT NULL,
                created_at DATETIME DEFAULT (datetime('now','localtime')),
                FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
            )");
            
            // إنشاء جدول سجل النشاطات
            $this->db->exec("CREATE TABLE IF NOT EXISTS user_activity_log (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER,
                action TEXT NOT NULL,
                details TEXT,
                ip_address TEXT,
                user_agent TEXT,
                created_at DATETIME DEFAULT (datetime('now','localtime')),
                FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
            )");
            
            // إضافة مستخدم أدمن افتراضي إذا لم يكن موجود
            $this->createDefaultAdmin();
            
        } catch (PDOException $e) {
            die("خطأ في إنشاء قاعدة البيانات: " . $e->getMessage());
        }
    }
    
    private function createDefaultAdmin() {
        try {
            $stmt = $this->db->prepare("SELECT COUNT(*) FROM users WHERE role = 'admin'");
            $stmt->execute();
            $adminCount = $stmt->fetchColumn();
            
            if ($adminCount == 0) {
                $adminPassword = password_hash('admin123', PASSWORD_DEFAULT);
                $stmt = $this->db->prepare("INSERT INTO users (username, email, password, full_name, role, status) VALUES (?, ?, ?, ?, ?, ?)");
                $stmt->execute(['admin', 'admin@example.com', $adminPassword, 'مدير النظام', 'admin', 'active']);
            }
        } catch (PDOException $e) {
            // تجاهل الخطأ إذا كان المستخدم موجود
        }
    }
    
    // تسجيل مستخدم جديد
    public function registerUser($username, $email, $password, $fullName) {
        try {
            // التحقق من عدم وجود المستخدم
            if ($this->userExists($username, $email)) {
                return ['success' => false, 'message' => 'اسم المستخدم أو البريد الإلكتروني موجود بالفعل'];
            }
            
            $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
            $verificationToken = bin2hex(random_bytes(32));
            
            $stmt = $this->db->prepare("INSERT INTO users (username, email, password, full_name, verification_token) VALUES (?, ?, ?, ?, ?)");
            $stmt->execute([$username, $email, $hashedPassword, $fullName, $verificationToken]);
            
            $userId = $this->db->lastInsertId();
            
            // تسجيل النشاط
            $this->logActivity($userId, 'register', 'تسجيل مستخدم جديد');
            
            return [
                'success' => true, 
                'message' => 'تم التسجيل بنجاح، في انتظار تأكيد الحساب من الإدارة',
                'user_id' => $userId,
                'verification_token' => $verificationToken
            ];
            
        } catch (PDOException $e) {
            return ['success' => false, 'message' => 'خطأ في التسجيل: ' . $e->getMessage()];
        }
    }
    
    // تسجيل الدخول
    public function loginUser($username, $password) {
        try {
            $stmt = $this->db->prepare("SELECT * FROM users WHERE (username = ? OR email = ?) AND status = 'active'");
            $stmt->execute([$username, $username]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($user && password_verify($password, $user['password'])) {
                // إنشاء جلسة جديدة
                $sessionToken = bin2hex(random_bytes(32));
                $expiresAt = date('Y-m-d H:i:s', strtotime('+30 days'));
                
                $stmt = $this->db->prepare("INSERT INTO user_sessions (user_id, session_token, expires_at) VALUES (?, ?, ?)");
                $stmt->execute([$user['id'], $sessionToken, $expiresAt]);
                
                // تسجيل النشاط
                $this->logActivity($user['id'], 'login', 'تسجيل دخول ناجح');
                
                return [
                    'success' => true,
                    'user' => $user,
                    'session_token' => $sessionToken
                ];
            } else {
                // تسجيل محاولة دخول فاشلة
                $this->logActivity(null, 'failed_login', 'محاولة دخول فاشلة: ' . $username);
                
                if ($user && $user['status'] == 'pending') {
                    return ['success' => false, 'message' => 'حسابك في انتظار التأكيد من الإدارة'];
                } elseif ($user && $user['status'] == 'suspended') {
                    return ['success' => false, 'message' => 'تم تعليق حسابك، يرجى التواصل مع الإدارة'];
                } else {
                    return ['success' => false, 'message' => 'اسم المستخدم أو كلمة المرور غير صحيحة'];
                }
            }
        } catch (PDOException $e) {
            return ['success' => false, 'message' => 'خطأ في تسجيل الدخول: ' . $e->getMessage()];
        }
    }
    
    // التحقق من صحة الجلسة
    public function validateSession($sessionToken) {
        try {
            $stmt = $this->db->prepare("
                SELECT u.*, s.expires_at 
                FROM users u 
                JOIN user_sessions s ON u.id = s.user_id 
                WHERE s.session_token = ? AND s.expires_at > datetime('now') AND u.status = 'active'
            ");
            $stmt->execute([$sessionToken]);
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            return false;
        }
    }
    
    // تسجيل الخروج
    public function logoutUser($sessionToken) {
        try {
            $stmt = $this->db->prepare("DELETE FROM user_sessions WHERE session_token = ?");
            $stmt->execute([$sessionToken]);
            return true;
        } catch (PDOException $e) {
            return false;
        }
    }
    
    // التحقق من وجود المستخدم
    private function userExists($username, $email) {
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM users WHERE username = ? OR email = ?");
        $stmt->execute([$username, $email]);
        return $stmt->fetchColumn() > 0;
    }
    
    // الحصول على جميع المستخدمين (للأدمن)
    public function getAllUsers() {
        try {
            $stmt = $this->db->prepare("SELECT id, username, email, full_name, role, status, created_at FROM users ORDER BY created_at DESC");
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            return [];
        }
    }
    
    // تأكيد حساب المستخدم (للأدمن)
    public function approveUser($userId) {
        try {
            $stmt = $this->db->prepare("UPDATE users SET status = 'active', updated_at = datetime('now','localtime') WHERE id = ?");
            $stmt->execute([$userId]);
            
            // تسجيل النشاط
            $this->logActivity($userId, 'approved', 'تم تأكيد الحساب من قبل الإدارة');
            
            return ['success' => true, 'message' => 'تم تأكيد الحساب بنجاح'];
        } catch (PDOException $e) {
            return ['success' => false, 'message' => 'خطأ في تأكيد الحساب: ' . $e->getMessage()];
        }
    }
    
    // رفض حساب المستخدم (للأدمن)
    public function rejectUser($userId) {
        try {
            $stmt = $this->db->prepare("UPDATE users SET status = 'rejected', updated_at = datetime('now','localtime') WHERE id = ?");
            $stmt->execute([$userId]);
            
            // تسجيل النشاط
            $this->logActivity($userId, 'rejected', 'تم رفض الحساب من قبل الإدارة');
            
            return ['success' => true, 'message' => 'تم رفض الحساب'];
        } catch (PDOException $e) {
            return ['success' => false, 'message' => 'خطأ في رفض الحساب: ' . $e->getMessage()];
        }
    }
    
    // تعليق حساب المستخدم
    public function suspendUser($userId) {
        try {
            $stmt = $this->db->prepare("UPDATE users SET status = 'suspended', updated_at = datetime('now','localtime') WHERE id = ?");
            $stmt->execute([$userId]);
            
            // حذف جميع جلسات المستخدم
            $stmt = $this->db->prepare("DELETE FROM user_sessions WHERE user_id = ?");
            $stmt->execute([$userId]);
            
            // تسجيل النشاط
            $this->logActivity($userId, 'suspended', 'تم تعليق الحساب من قبل الإدارة');
            
            return ['success' => true, 'message' => 'تم تعليق الحساب'];
        } catch (PDOException $e) {
            return ['success' => false, 'message' => 'خطأ في تعليق الحساب: ' . $e->getMessage()];
        }
    }
    
    // إنشاء رمز إعادة تعيين كلمة المرور
    public function createPasswordResetToken($email) {
        try {
            $stmt = $this->db->prepare("SELECT id FROM users WHERE email = ? AND status = 'active'");
            $stmt->execute([$email]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$user) {
                return ['success' => false, 'message' => 'البريد الإلكتروني غير موجود'];
            }
            
            $resetToken = bin2hex(random_bytes(32));
            $expiresAt = date('Y-m-d H:i:s', strtotime('+1 hour'));
            
            $stmt = $this->db->prepare("UPDATE users SET reset_token = ?, reset_token_expires = ?, updated_at = datetime('now','localtime') WHERE id = ?");
            $stmt->execute([$resetToken, $expiresAt, $user['id']]);
            
            // تسجيل النشاط
            $this->logActivity($user['id'], 'password_reset_requested', 'طلب إعادة تعيين كلمة المرور');
            
            return [
                'success' => true,
                'reset_token' => $resetToken,
                'user_id' => $user['id']
            ];
            
        } catch (PDOException $e) {
            return ['success' => false, 'message' => 'خطأ في إنشاء رمز إعادة التعيين: ' . $e->getMessage()];
        }
    }
    
    // إعادة تعيين كلمة المرور
    public function resetPassword($resetToken, $newPassword) {
        try {
            $stmt = $this->db->prepare("SELECT id FROM users WHERE reset_token = ? AND reset_token_expires > datetime('now') AND status = 'active'");
            $stmt->execute([$resetToken]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$user) {
                return ['success' => false, 'message' => 'رمز إعادة التعيين غير صحيح أو منتهي الصلاحية'];
            }
            
            $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);
            
            $stmt = $this->db->prepare("UPDATE users SET password = ?, reset_token = NULL, reset_token_expires = NULL, updated_at = datetime('now','localtime') WHERE id = ?");
            $stmt->execute([$hashedPassword, $user['id']]);
            
            // حذف جميع جلسات المستخدم لإجباره على تسجيل الدخول مرة أخرى
            $stmt = $this->db->prepare("DELETE FROM user_sessions WHERE user_id = ?");
            $stmt->execute([$user['id']]);
            
            // تسجيل النشاط
            $this->logActivity($user['id'], 'password_reset', 'تم إعادة تعيين كلمة المرور');
            
            return ['success' => true, 'message' => 'تم إعادة تعيين كلمة المرور بنجاح'];
            
        } catch (PDOException $e) {
            return ['success' => false, 'message' => 'خطأ في إعادة تعيين كلمة المرور: ' . $e->getMessage()];
        }
    }
    
    // تسجيل النشاط
    private function logActivity($userId, $action, $details = null) {
        try {
            $ipAddress = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
            $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? 'unknown';
            
            $stmt = $this->db->prepare("INSERT INTO user_activity_log (user_id, action, details, ip_address, user_agent) VALUES (?, ?, ?, ?, ?)");
            $stmt->execute([$userId, $action, $details, $ipAddress, $userAgent]);
        } catch (PDOException $e) {
            // تجاهل أخطاء تسجيل النشاط
        }
    }
    
    // الحصول على سجل النشاطات
    public function getActivityLog($limit = 100) {
        try {
            $stmt = $this->db->prepare("
                SELECT al.*, u.username, u.full_name 
                FROM user_activity_log al 
                LEFT JOIN users u ON al.user_id = u.id 
                ORDER BY al.created_at DESC 
                LIMIT ?
            ");
            $stmt->execute([$limit]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            return [];
        }
    }
    
    // الحصول على معلومات المستخدم
    public function getUserById($userId) {
        try {
            $stmt = $this->db->prepare("SELECT id, username, email, full_name, role, status, created_at FROM users WHERE id = ?");
            $stmt->execute([$userId]);
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            return false;
        }
    }
    
    // تحديث معلومات المستخدم
    public function updateUser($userId, $data) {
        try {
            $allowedFields = ['full_name', 'email', 'role', 'status'];
            $updateFields = [];
            $values = [];
            
            foreach ($data as $field => $value) {
                if (in_array($field, $allowedFields)) {
                    $updateFields[] = "$field = ?";
                    $values[] = $value;
                }
            }
            
            if (empty($updateFields)) {
                return ['success' => false, 'message' => 'لا توجد حقول صالحة للتحديث'];
            }
            
            $values[] = $userId;
            $sql = "UPDATE users SET " . implode(', ', $updateFields) . ", updated_at = datetime('now','localtime') WHERE id = ?";
            
            $stmt = $this->db->prepare($sql);
            $stmt->execute($values);
            
            // تسجيل النشاط
            $this->logActivity($userId, 'profile_updated', 'تم تحديث معلومات المستخدم');
            
            return ['success' => true, 'message' => 'تم تحديث المعلومات بنجاح'];
            
        } catch (PDOException $e) {
            return ['success' => false, 'message' => 'خطأ في التحديث: ' . $e->getMessage()];
        }
    }
}
?>

