<?php
// سكريبت تهيئة قاعدة البيانات
require_once 'user_management.php';

echo "بدء تهيئة قاعدة البيانات...\n";

try {
    // إنشاء مدير المستخدمين (سيقوم بإنشاء قاعدة البيانات والجداول تلقائياً)
    $userManager = new UserManager();
    
    echo "تم إنشاء قاعدة البيانات والجداول بنجاح.\n";
    
    // التحقق من وجود مستخدم أدمن
    $adminExists = $userManager->db->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn();
    
    if ($adminExists == 0) {
        echo "إنشاء مستخدم أدمن افتراضي...\n";
        
        // إنشاء مستخدم أدمن افتراضي
        $adminData = [
            'username' => 'admin',
            'email' => 'admin@example.com',
            'password' => 'admin123',
            'full_name' => 'مدير النظام',
            'role' => 'admin',
            'status' => 'active'
        ];
        
        $result = $userManager->registerUser($adminData);
        
        if ($result['success']) {
            echo "تم إنشاء مستخدم الأدمن بنجاح.\n";
            echo "اسم المستخدم: admin\n";
            echo "كلمة المرور: admin123\n";
        } else {
            echo "خطأ في إنشاء مستخدم الأدمن: " . $result['message'] . "\n";
        }
    } else {
        echo "مستخدم أدمن موجود بالفعل.\n";
    }
    
    // إحصائيات قاعدة البيانات
    $totalUsers = $userManager->db->query("SELECT COUNT(*) FROM users")->fetchColumn();
    $activeUsers = $userManager->db->query("SELECT COUNT(*) FROM users WHERE status = 'active'")->fetchColumn();
    $pendingUsers = $userManager->db->query("SELECT COUNT(*) FROM users WHERE status = 'pending'")->fetchColumn();
    
    echo "\n=== إحصائيات قاعدة البيانات ===\n";
    echo "إجمالي المستخدمين: $totalUsers\n";
    echo "المستخدمون النشطون: $activeUsers\n";
    echo "المستخدمون في الانتظار: $pendingUsers\n";
    
    echo "\nتم إكمال تهيئة قاعدة البيانات بنجاح! ✅\n";
    
} catch (Exception $e) {
    echo "خطأ في تهيئة قاعدة البيانات: " . $e->getMessage() . "\n";
    exit(1);
}
?>

