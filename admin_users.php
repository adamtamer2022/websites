<?php
session_start();
require_once 'user_management.php';
require_once 'notifications_User.php';

$userManager = new UserManager();

// التحقق من تسجيل الدخول والصلاحيات
if (!isset($_SESSION['user_id']) || !isset($_SESSION['session_token'])) {
    header('Location: login.php');
    exit;
}

$currentUser = $userManager->validateSession($_SESSION['session_token']);
if (!$currentUser || $currentUser['role'] !== 'admin') {
    header('Location: user_dashboard.php');
    exit;
}

$message = '';
$messageType = '';

// معالجة الطلبات
    if (isset($_POST['delete_user'])) {
        $userId = $_POST['user_id'];
        $result = $userManager->deleteUser($userId);
        
        if ($result['success']) {
            // إرسال إشعار تليجرام (اختياري)
            $userData = $userManager->getUserById($userId);
            if ($userData) {
                sendTelegramNotification('account_deleted', $userData);
            }
            $message = 'تم حذف المستخدم نهائياً';
            $messageType = 'success';
        } else {
            $message = $result['message'];
            $messageType = 'error';
        }
    }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['approve_user'])) {
        $userId = $_POST['user_id'];
        $result = $userManager->approveUser($userId);
        
        if ($result['success']) {
            // إرسال إشعار تليجرام
            $userData = $userManager->getUserById($userId);
            if ($userData) {
                sendTelegramNotification('account_approved', $userData);
            }
            $message = 'تم تأكيد الحساب بنجاح';
            $messageType = 'success';
        } else {
            $message = $result['message'];
            $messageType = 'error';
        }
    }
    
    if (isset($_POST['reject_user'])) {
        $userId = $_POST['user_id'];
        $reason = $_POST['rejection_reason'] ?? '';
        $result = $userManager->rejectUser($userId);
        
        if ($result['success']) {
            // إرسال إشعار تليجرام
            $userData = $userManager->getUserById($userId);
            if ($userData) {
                sendTelegramNotification('account_rejected', $userData, ['reason' => $reason]);
            }
            $message = 'تم رفض الحساب';
            $messageType = 'warning';
        } else {
            $message = $result['message'];
            $messageType = 'error';
        }
    }
    
    if (isset($_POST['suspend_user'])) {
        $userId = $_POST['user_id'];
        $reason = $_POST['suspension_reason'] ?? '';
        $result = $userManager->suspendUser($userId);
        
        if ($result['success']) {
            // إرسال إشعار تليجرام
            $userData = $userManager->getUserById($userId);
            if ($userData) {
                sendTelegramNotification('account_suspended', $userData, ['reason' => $reason]);
            }
            $message = 'تم تعليق الحساب';
            $messageType = 'warning';
        } else {
            $message = $result['message'];
            $messageType = 'error';
        }
    }
    
    if (isset($_POST['update_user'])) {
        $userId = $_POST['user_id'];
        $updateData = [
            'full_name' => $_POST['full_name'],
            'email' => $_POST['email'],
            'role' => $_POST['role'],
            'status' => $_POST['status']
        ];
        
        $result = $userManager->updateUser($userId, $updateData);
        $message = $result['message'];
        $messageType = $result['success'] ? 'success' : 'error';
    }
}

// جلب جميع المستخدمين
$users = $userManager->getAllUsers();
$activityLog = $userManager->getActivityLog(50);

// إحصائيات سريعة
$totalUsers = count($users);
$pendingUsers = count(array_filter($users, function($user) { return $user['status'] === 'pending'; }));
$activeUsers = count(array_filter($users, function($user) { return $user['status'] === 'active'; }));
$suspendedUsers = count(array_filter($users, function($user) { return $user['status'] === 'suspended'; }));
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>إدارة المستخدمين - الشؤون الإدارية</title>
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
            --warning-color: #ffc107;
            --danger-color: #dc3545;
            --info-color: #17a2b8;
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
            max-width: 1200px;
            margin: 0 auto;
            padding: 20px;
        }
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .stat-card {
            background: white;
            padding: 20px;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            text-align: center;
        }
        
        .stat-card .icon {
            font-size: 2.5em;
            margin-bottom: 10px;
        }
        
        .stat-card .number {
            font-size: 2em;
            font-weight: 700;
            margin-bottom: 5px;
        }
        
        .stat-card .label {
            color: #666;
            font-size: 0.9em;
        }
        
        .stat-card.total { color: var(--info-color); }
        .stat-card.pending { color: var(--warning-color); }
        .stat-card.active { color: var(--success-color); }
        .stat-card.suspended { color: var(--danger-color); }
        
        .alert {
            padding: 15px;
            border-radius: 5px;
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
        
        .alert.warning {
            background: #fff3cd;
            color: #856404;
            border: 1px solid #ffeaa7;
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
            font-size: 1.5em;
            font-weight: 700;
            color: var(--text-color-dark);
        }
        
        .section-content {
            padding: 20px;
        }
        
        .table-responsive {
            overflow-x: auto;
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 20px;
        }
        
        th, td {
            padding: 12px;
            text-align: right;
            border-bottom: 1px solid #dee2e6;
        }
        
        th {
            background: #f8f9fa;
            font-weight: 600;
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
        
        .status-pending {
            background: #fff3cd;
            color: #856404;
        }
        
        .status-active {
            background: #d4edda;
            color: #155724;
        }
        
        .status-suspended {
            background: #f8d7da;
            color: #721c24;
        }
        
        .status-rejected {
            background: #f8d7da;
            color: #721c24;
        }
        
        .btn {
            display: inline-block;
            padding: 8px 16px;
            border: none;
            border-radius: 5px;
            text-decoration: none;
            font-size: 0.9em;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            margin: 2px;
        }
        
        .btn-success {
            background: var(--success-color);
            color: white;
        }
        
        .btn-warning {
            background: var(--warning-color);
            color: white;
        }
        
        .btn-danger {
            background: var(--danger-color);
            color: white;
        }
        
        .btn-info {
            background: var(--info-color);
            color: white;
        }
        
        .btn:hover {
            opacity: 0.8;
            transform: translateY(-1px);
        }
        
        .modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
        }
        
        .modal-content {
            background: white;
            margin: 5% auto;
            padding: 20px;
            border-radius: 10px;
            width: 90%;
            max-width: 500px;
            position: relative;
        }
        
        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            padding-bottom: 10px;
            border-bottom: 1px solid #dee2e6;
        }
        
        .modal-header h3 {
            margin: 0;
            color: var(--text-color-dark);
        }
        
        .close {
            font-size: 1.5em;
            cursor: pointer;
            color: #999;
        }
        
        .close:hover {
            color: #333;
        }
        
        .form-group {
            margin-bottom: 15px;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 5px;
            font-weight: 600;
        }
        
        .form-group input,
        .form-group select,
        .form-group textarea {
            width: 100%;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 5px;
            font-size: 1em;
        }
        
        .form-group textarea {
            resize: vertical;
            min-height: 80px;
        }
        
        @media (max-width: 768px) {
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }
            
            .container {
                padding: 10px;
            }
            
            .table-responsive {
                font-size: 0.9em;
            }
            
            th, td {
                padding: 8px;
            }
        }
    </style>
</head>
<body>
    <div class="header">
        <div class="container">
            <h1><i class="fas fa-users-cog"></i> إدارة المستخدمين</h1>
            <div class="nav-links">
                <a href="index.php"><i class="fas fa-home"></i> الرئيسية</a>
            </div>
        </div>
    </div>
    
    <div class="container">
        <?php if (!empty($message)): ?>
            <div class="alert <?php echo $messageType; ?>">
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>
        
        <!-- إحصائيات سريعة -->
        <div class="stats-grid">
            <div class="stat-card total">
                <div class="icon"><i class="fas fa-users"></i></div>
                <div class="number"><?php echo $totalUsers; ?></div>
                <div class="label">إجمالي المستخدمين</div>
            </div>
            <div class="stat-card pending">
                <div class="icon"><i class="fas fa-clock"></i></div>
                <div class="number"><?php echo $pendingUsers; ?></div>
                <div class="label">في الانتظار</div>
            </div>
            <div class="stat-card active">
                <div class="icon"><i class="fas fa-check-circle"></i></div>
                <div class="number"><?php echo $activeUsers; ?></div>
                <div class="label">نشط</div>
            </div>
            <div class="stat-card suspended">
                <div class="icon"><i class="fas fa-ban"></i></div>
                <div class="number"><?php echo $suspendedUsers; ?></div>
                <div class="label">معلق</div>
            </div>
        </div>
        
        <!-- قائمة المستخدمين -->
        <div class="section">
            <div class="section-header">
                <h2><i class="fas fa-list"></i> قائمة المستخدمين</h2>
            </div>
            <div class="section-content">
                <div class="table-responsive">
                    <table>
                        <thead>
                            <tr>
                                <th>الاسم الكامل</th>
                                <th>اسم المستخدم</th>
                                <th>البريد الإلكتروني</th>
                                <th>الدور</th>
                                <th>الحالة</th>
                                <th>تاريخ التسجيل</th>
                                <th>الإجراءات</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($users as $user): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($user['full_name']); ?></td>
                                    <td><?php echo htmlspecialchars($user['username']); ?></td>
                                    <td><?php echo htmlspecialchars($user['email']); ?></td>
                                    <td><?php echo $user['role'] === 'admin' ? 'مدير' : 'مستخدم'; ?></td>
                                    <td>
                                        <span class="status-badge status-<?php echo $user['status']; ?>">
                                            <?php 
                                            switch($user['status']) {
                                                case 'active': echo 'نشط'; break;
                                                case 'pending': echo 'في الانتظار'; break;
                                                case 'suspended': echo 'معلق'; break;
                                                case 'rejected': echo 'مرفوض'; break;
                                                default: echo $user['status'];
                                            }
                                            ?>
                                        </span>
                                    </td>
                                    <td><?php echo date('Y-m-d H:i', strtotime($user['created_at'])); ?></td>
                                    <td>
                                        <?php if ($user['status'] === 'pending'): ?>
                                            <form method="POST" style="display: inline;">
                                                <input type="hidden" name="user_id" value="<?php echo $user['id']; ?>">
                                                <button type="submit" name="approve_user" class="btn btn-success" onclick="return confirm('هل تريد تأكيد هذا الحساب؟')">
                                                    <i class="fas fa-check"></i> تأكيد
                                                </button>
                                            </form>
                                            <button class="btn btn-warning" onclick="showRejectModal(<?php echo $user['id']; ?>)">
                                                <i class="fas fa-times"></i> رفض
                                            </button>
                                        <?php endif; ?>
                                        
                                        <?php if ($user['status'] === 'active' && $user['role'] !== 'admin'): ?>
                                            <button class="btn btn-danger" onclick="showSuspendModal(<?php echo $user['id']; ?>)">
                                                <i class="fas fa-ban"></i> تعليق
                                            </button>
                                        <?php endif; ?>
                                        
                                        <button class="btn btn-info" onclick="showEditModal(<?php echo htmlspecialchars(json_encode($user)); ?>)">
                                            <i class="fas fa-edit"></i> تعديل
                                        </button>
                                        <!-- زر الحذف - يضاف مع باقي الأزرار -->
<form method="POST" style="display: inline;">
    <input type="hidden" name="user_id" value="<?php echo $user['id']; ?>">
    <button type="submit" name="delete_user" class="btn btn-danger" 
            onclick="return confirm('تحذير: سيتم حذف المستخدم نهائياً ولا يمكن التراجع عن هذا الإجراء. هل أنت متأكد؟')">
        <i class="fas fa-trash"></i> حذف
    </button>
</form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        
        <!-- سجل النشاطات -->
        <div class="section">
            <div class="section-header">
                <h2><i class="fas fa-history"></i> سجل النشاطات الأخيرة</h2>
            </div>
            <div class="section-content">
                <div class="table-responsive">
                    <table>
                        <thead>
                            <tr>
                                <th>المستخدم</th>
                                <th>النشاط</th>
                                <th>التفاصيل</th>
                                <th>عنوان IP</th>
                                <th>التوقيت</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($activityLog as $activity): ?>
                                <tr>
                                    <td><?php echo $activity['username'] ? htmlspecialchars($activity['full_name']) : 'غير معروف'; ?></td>
                                    <td><?php echo htmlspecialchars($activity['action']); ?></td>
                                    <td><?php echo htmlspecialchars($activity['details'] ?? '-'); ?></td>
                                    <td><?php echo htmlspecialchars($activity['ip_address']); ?></td>
                                    <td><?php echo date('Y-m-d H:i:s', strtotime($activity['created_at'])); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
    
    <!-- نافذة رفض المستخدم -->
    <div id="rejectModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3>رفض طلب التسجيل</h3>
                <span class="close" onclick="closeModal('rejectModal')">&times;</span>
            </div>
            <form method="POST">
                <input type="hidden" name="user_id" id="rejectUserId">
                <div class="form-group">
                    <label for="rejection_reason">سبب الرفض (اختياري):</label>
                    <textarea name="rejection_reason" id="rejection_reason" placeholder="اكتب سبب رفض الطلب..."></textarea>
                </div>
                <button type="submit" name="reject_user" class="btn btn-warning">رفض الطلب</button>
                <button type="button" class="btn" onclick="closeModal('rejectModal')">إلغاء</button>
            </form>
        </div>
    </div>
    
    <!-- نافذة تعليق المستخدم -->
    <div id="suspendModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3>تعليق الحساب</h3>
                <span class="close" onclick="closeModal('suspendModal')">&times;</span>
            </div>
            <form method="POST">
                <input type="hidden" name="user_id" id="suspendUserId">
                <div class="form-group">
                    <label for="suspension_reason">سبب التعليق (اختياري):</label>
                    <textarea name="suspension_reason" id="suspension_reason" placeholder="اكتب سبب تعليق الحساب..."></textarea>
                </div>
                <button type="submit" name="suspend_user" class="btn btn-danger">تعليق الحساب</button>
                <button type="button" class="btn" onclick="closeModal('suspendModal')">إلغاء</button>
            </form>
        </div>
    </div>
    
    <!-- نافذة تعديل المستخدم -->
    <div id="editModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3>تعديل معلومات المستخدم</h3>
                <span class="close" onclick="closeModal('editModal')">&times;</span>
            </div>
            <form method="POST">
                <input type="hidden" name="user_id" id="editUserId">
                <div class="form-group">
                    <label for="edit_full_name">الاسم الكامل:</label>
                    <input type="text" name="full_name" id="edit_full_name" required>
                </div>
                <div class="form-group">
                    <label for="edit_email">البريد الإلكتروني:</label>
                    <input type="email" name="email" id="edit_email" required>
                </div>
                <div class="form-group">
                    <label for="edit_role">الدور:</label>
                    <select name="role" id="edit_role">
                        <option value="user">مستخدم</option>
                        <option value="admin">مدير</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="edit_status">الحالة:</label>
                    <select name="status" id="edit_status">
                        <option value="pending">في الانتظار</option>
                        <option value="active">نشط</option>
                        <option value="suspended">معلق</option>
                        <option value="rejected">مرفوض</option>
                    </select>
                </div>
                <button type="submit" name="update_user" class="btn btn-success">حفظ التغييرات</button>
                <button type="button" class="btn" onclick="closeModal('editModal')">إلغاء</button>
            </form>
        </div>
    </div>
    
    <script>
        function showRejectModal(userId) {
            document.getElementById('rejectUserId').value = userId;
            document.getElementById('rejectModal').style.display = 'block';
        }
        
        function showSuspendModal(userId) {
            document.getElementById('suspendUserId').value = userId;
            document.getElementById('suspendModal').style.display = 'block';
        }
        
        function showEditModal(userData) {
            document.getElementById('editUserId').value = userData.id;
            document.getElementById('edit_full_name').value = userData.full_name;
            document.getElementById('edit_email').value = userData.email;
            document.getElementById('edit_role').value = userData.role;
            document.getElementById('edit_status').value = userData.status;
            document.getElementById('editModal').style.display = 'block';
        }
        
        function closeModal(modalId) {
            document.getElementById(modalId).style.display = 'none';
        }
        
        // إغلاق النافذة عند النقر خارجها
        window.onclick = function(event) {
            if (event.target.classList.contains('modal')) {
                event.target.style.display = 'none';
            }
        }
    </script>
</body>
</html>

