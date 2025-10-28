<?php
session_start();
// افتراض أن اسم المستخدم محفوظ في $_SESSION['username'] أو $_SESSION['user_name']
$current_user = isset($_SESSION['username']) ? $_SESSION['username'] : (isset($_SESSION['user_name']) ? $_SESSION['user_name'] : '');

// تحديد الصفحة المناسبة حسب المستخدم
$daily_notes_page = 'daily_notes_user.php'; // الصفحة الافتراضية

if ($current_user === 'طاهر الفحام -المحامي' || $current_user === 'Taher') {
    $daily_notes_page = 'daily_notes_user2.php';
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

// معالجة تسجيل الخروج
if (isset($_GET['logout'])) {
    $userManager->logoutUser($_SESSION['session_token']);
    session_destroy();
    header('Location: login.php');
    exit;
}

$username = $user['username'];
$fullName = $user['full_name'];
$userRole = $user['role'];
$user_initial = strtoupper(substr($fullName, 0, 1));
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>لوحة تحكم المستخدم - الشئون القانونية والإدارية </title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;700;900&display=swap" rel="stylesheet">
    <style>
        :root {
            --gold-primary: #FFC107;
            --gold-dark: #D4A017;
            --text-color-light: #f5f5f5;
            --text-color-dark: #333;
            --card-background: rgba(255, 255, 255, 0.95);
            --shadow-color: rgba(0, 0, 0, 0.1);
        }
        
        body {
            margin: 0;
            font-family: 'Cairo', sans-serif;
            background-image: url('https://github.com/adamtamer2022/image/blob/main/vecteezy_law-and-authority-lawyer-concept-judgment-gavel-hammer-in_27662789.jpg?raw=true');
            background-size: cover;
            background-position: center;
            background-attachment: fixed;
            color: var(--text-color-light);
        }
        
        header.main-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 12px 40px;
            background-color: var(--gold-primary);
            box-shadow: 0 2px 5px rgba(0,0,0,0.2);
        }
        
        .logo {
            padding: 8px 25px;
            font-weight: bold;
            font-size: 1.2em;
            color: var(--gold-primary);
            background-color: white;
            border-radius: 8px;
            border: 1px solid var(--gold-dark);
            cursor: pointer;
        }
        
        .user-info {
            display: flex;
            align-items: center;
            background-color: rgba(255, 255, 255, 0.8);
            padding: 5px 15px;
            border-radius: 50px;
            color: var(--text-color-dark);
            font-weight: bold;
        }
        
        .user-info .initial {
            width: 35px;
            height: 35px;
            border-radius: 50%;
            background-color: var(--gold-dark);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 10px;
            font-size: 1.1em;
        }
        
        .user-info .user-details {
            margin-left: 15px;
        }
        
        .user-info .user-name {
            font-size: 0.9em;
            margin-bottom: 2px;
        }
        
        .user-info .user-role {
            font-size: 0.75em;
            color: #666;
        }
        
        .dropdown {
            position: relative;
            margin-left: 10px;
        }
        
        .dropdown-toggle {
            cursor: pointer;
            padding: 5px;
        }
        
        .dropdown-menu {
            position: absolute;
            top: 100%;
            left: 0;
            background: white;
            border: 1px solid #ddd;
            border-radius: 5px;
            min-width: 150px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            display: none;
        }
        
        .dropdown-menu.show {
            display: block;
        }
        
        .dropdown-item {
            padding: 8px 15px;
            text-decoration: none;
            color: #333;
            display: block;
        }
        
        .dropdown-item:hover {
            background-color: #f8f9fa;
        }
        
        main {
            padding: 60px 20px;
            text-align: center;
        }
        
        .main-title {
            font-size: 3.5em;
            font-weight: 900;
            color: white;
            text-shadow: 2px 2px 10px rgba(0, 0, 0, 0.5);
            margin-bottom: 20px;
        }
        
        .welcome-message {
            font-size: 1.2em;
            color: white;
            text-shadow: 1px 1px 5px rgba(0, 0, 0, 0.5);
            margin-bottom: 50px;
        }
        
        .cards-container {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 40px;
            flex-wrap: wrap;
            margin-bottom: 50px;
        }
        
        .card {
            background-color: var(--card-background);
            backdrop-filter: blur(5px);
            border-radius: 20px;
            padding: 30px;
            width: 280px;
            text-align: center;
            color: var(--text-color-dark);
            box-shadow: 0 10px 25px var(--shadow-color);
            transition: transform 0.3s, box-shadow 0.3s;
            text-decoration: none;
        }
        
        .card:hover {
            transform: translateY(-15px);
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.2);
        }
        
        .card-icon {
            width: 80px;
            height: 80px;
            border-radius: 50%;
            background-color: var(--gold-primary);
            display: flex;
            justify-content: center;
            align-items: center;
            margin: 0 auto 20px auto;
            font-size: 2.5em;
            color: white;
            box-shadow: 0 5px 15px rgba(255, 193, 7, 0.5);
        }
        
        .card h3 {
            margin: 10px 0;
            font-size: 1.8em;
            font-weight: 700;
            color: var(--gold-dark);
        }
        
        .card p {
            font-size: 1em;
            line-height: 1.6;
            color: #555;
        }
        
        .status-badge {
            display: inline-block;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 0.7em;
            font-weight: 600;
            text-transform: uppercase;
        }
        
        .status-active {
            background-color: #d4edda;
            color: #155724;
        }
        
        .status-pending {
            background-color: #fff3cd;
            color: #856404;
        }
        
        .services-grid {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 40px;
            flex-wrap: wrap;
        }
        
        .service-card {
            background-color: var(--card-background);
            backdrop-filter: blur(5px);
            border-radius: 20px;
            padding: 30px;
            width: 280px;
            text-align: center;
            color: var(--text-color-dark);
            box-shadow: 0 10px 25px var(--shadow-color);
            transition: transform 0.3s, box-shadow 0.3s;
            text-decoration: none;
        }
        
        .service-card:hover {
            transform: translateY(-15px);
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.2);
        }
        
        .service-icon {
            width: 80px;
            height: 80px;
            border-radius: 50%;
            background-color: var(--gold-primary);
            display: flex;
            justify-content: center;
            align-items: center;
            margin: 0 auto 20px auto;
            font-size: 2.5em;
            color: white;
            box-shadow: 0 5px 15px rgba(255, 193, 7, 0.5);
        }
        
        .service-card h3 {
            margin: 10px 0;
            font-size: 1.8em;
            font-weight: 700;
            color: var(--gold-dark);
        }
        
        .service-card p {
            font-size: 1em;
            line-height: 1.6;
            color: #555;
        }
        
        .info-card {
            background-color: rgba(52, 152, 219, 0.1);
            border: 2px solid rgba(52, 152, 219, 0.3);
        }
        
        .info-card .service-icon {
            background-color: #3498db;
        }
        
        @media (max-width: 768px) {
            .main-title {
                font-size: 2.5em;
            }
            
            .cards-container, .services-grid {
                gap: 20px;
            }
            
            .card, .service-card {
                width: 100%;
                max-width: 300px;
            }
        }
    </style>
</head>
<body>
    <header class="main-header">
        <div class="logo">
            <i class="fas fa-balance-scale"></i>  الشئون القانونية والإدارية
        </div>
        
        <div class="user-info">
            <div class="user-details">
                <div class="user-name"><?php echo htmlspecialchars($fullName); ?></div>
                <div class="user-role">
                    <?php echo $userRole === 'admin' ? 'مدير' : 'مستخدم'; ?>
                    <span class="status-badge status-<?php echo $user['status']; ?>">
                        <?php echo $user['status'] === 'active' ? 'نشط' : 'في الانتظار'; ?>
                    </span>
                </div>
            </div>
            <div class="initial"><?php echo $user_initial; ?></div>
            <div class="dropdown">
                <i class="fas fa-chevron-down dropdown-toggle"></i>
                <ul class="dropdown-menu">
                    <li><a class="dropdown-item" href="profile.php"><i class="fas fa-user"></i> الملف الشخصي</a></li>
                    <li><a class="dropdown-item" href="?logout"><i class="fas fa-sign-out-alt"></i> خروج</a></li>
                </ul>
            </div>
        </div>
    </header>

    <main>
        <h1 class="main-title">مرحباً بك</h1>
        <div class="welcome-message">
            أهلاً وسهلاً <?php echo htmlspecialchars($fullName); ?>، يمكنك الوصول إلى الخدمات المتاحة لك
        </div>
        
        </div>
        
        <!-- الخدمات المتاحة -->

        <div class="services-grid">
            <a href="profile.php" class="service-card">
                <div class="service-icon">
                    <i class="fas fa-user-circle"></i>
                </div>
                <h3>الملف الشخصي</h3>
                <p>عرض وتعديل معلوماتك الشخصية</p>
            </a>
            <?php if(isset($_SESSION['username']) && $_SESSION['username'] == 'Taher'): ?>
            <a href="contact_log.php" class="service-card">
                <div class="service-icon">
                    <i class="fas fa-phone"></i>
                </div>
                <h3>سجل الاتصال</h3>
                <p>إدارة وعرض جميع المكالمات والاتصالات</p>
            </a>
            <?php endif; ?>
            <a href="expenses_user.php" class="service-card">
                <div class="service-icon">
                    <i class="fas fa-money-bill-wave"></i>
                </div>
                <h3>مصروفات</h3>
                <p>متابعة وإدارة المصروفات</p>
            </a>
            
<a href="<?php echo $daily_notes_page; ?>" class="service-card">
    <div class="service-icon">
        <i class="fas fa-clipboard-list"></i>
    </div>
    <h3>ملاحظاتي اليومية</h3>
    <p>إدارة ومتابعة ملاحظاتك اليومية</p>
</a>
                     <?php if(isset($_SESSION['username']) && $_SESSION['username'] == 'Taher'): ?>
<a href="FileMng.php" class="card">                 
    <div class="card-icon"><i class="fas fa-file-alt"></i></div>                 
    <h3>مدير الملفات</h3>                 
    <p>إدارة وتنظيم جميع المستندات والملفات</p>              
</a>
<?php endif; ?>
            <?php if(isset($_SESSION['username']) && $_SESSION['username'] == 'Taher'): ?>
            <a href="user.php" class="service-card">
                <div class="service-icon">
                    <i class="fas fa-briefcase"></i>
                </div>
                <h3>سجل الماموريات</h3>
                <p>إدارة وعرض جميع الماموريات</p>
            </a>
            <?php endif; ?>

            <?php if(isset($_SESSION['username']) && $_SESSION['username'] == 'Taher'): ?>
            <a href="user_leaves.php" class="service-card">
                <div class="service-icon">
                    <i class="fas fa-calendar-alt"></i>
                </div>
                <h3>سجل الاجازات</h3>
                <p>إدارة وعرض جميع الاجازات</p>
            </a>
            <?php endif; ?>

        </div>
    </main>
    
    <script>
        document.querySelector('.dropdown-toggle').addEventListener('click', function() {
            document.querySelector('.dropdown-menu').classList.toggle('show');
        });
        
        // إغلاق القائمة عند النقر خارجها
        document.addEventListener('click', function(event) {
            if (!event.target.closest('.dropdown')) {
                document.querySelector('.dropdown-menu').classList.remove('show');
            }
        });
    </script>
</body>
</html>