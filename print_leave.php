<?php
session_start();
// استخدام وقت الجهاز بدلاً من وقت محدد
date_default_timezone_set(date_default_timezone_get());
// التحقق من تسجيل الدخول
if (!isset($_SESSION["full_name"])) {
    header("Location: login.php");
    exit();
}

$current_user = $_SESSION["full_name"];

// التحقق من وجود معرف طلب الإجازة
if (!isset($_GET["id"]) || !is_numeric($_GET["id"])) {
    die("معرف طلب الإجازة غير صحيح");
}

$leave_id = $_GET["id"];

// إعدادات قاعدة البيانات
$db_file = "leave_requests.db";

try {
    $pdo = new PDO("sqlite:" . $db_file);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // جلب بيانات طلب الإجازة
    $stmt = $pdo->prepare("SELECT * FROM leave_requests WHERE id = ?");
    $stmt->execute([$leave_id]);
    $leave = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$leave) {
        die("طلب الإجازة غير موجود");
    }
    
    // التحقق من أن المستخدم الحالي هو صاحب الطلب أو مدير
    $users_pdo = new PDO("sqlite:users.db");
    $users_pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $user_stmt = $users_pdo->prepare("SELECT role FROM users WHERE full_name = ?");
    $user_stmt->execute([$current_user]);
    $user_data = $user_stmt->fetch(PDO::FETCH_ASSOC);
    $is_admin = ($user_data && $user_data["role"] === "admin");
    
    // دالة حساب الرصيد المتبقي للموظف
    function getEmployeeLeaveBalance($employee_name, $pdo) {
        try {
            $stmt = $pdo->prepare("SELECT SUM(number_of_days) as used_days FROM leave_requests WHERE employee_name = ? AND status != 'مرفوض'");
            $stmt->execute([$employee_name]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            $used_days = $result["used_days"] ?? 0;
            return 30 - $used_days; // 30 يوم هو الحد الأقصى السنوي
        } catch (PDOException $e) {
            return 30;
        }
    }
    
    // دالة حساب إجمالي الرصيد المستخدم
    function getEmployeeUsedDays($employee_name, $pdo) {
        try {
            $stmt = $pdo->prepare("SELECT SUM(number_of_days) as used_days FROM leave_requests WHERE employee_name = ? AND status != 'مرفوض'");
            $stmt->execute([$employee_name]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            return $result["used_days"] ?? 0;
        } catch (PDOException $e) {
            return 0;
        }
    }
    
    // حساب الرصيد
    $used_days = getEmployeeUsedDays($leave["employee_name"], $pdo);
    $remaining_balance = getEmployeeLeaveBalance($leave["employee_name"], $pdo);
    
} catch (PDOException $e) {
    die("خطأ في الاتصال بقاعدة البيانات: " . $e->getMessage());
}

// تنسيق التاريخ
function formatArabicDate($date) {
    if (empty($date)) return "غير محدد";
    $timestamp = strtotime($date);
    $day = date("d", $timestamp);
    $month = date("m", $timestamp);
    $year = date("Y", $timestamp);
    return "$day / $month / $year";
}

// إضافة توقيت الطباعة بوقت الجهاز للمستخدمين فقط
$print_timestamp = "";
if (!$is_admin && $leave["created_by"] === $current_user) {
    // استخدام وقت الجهاز الحالي
    $current_datetime = new DateTime();
    $print_timestamp = "تم الطباعة في: " . $current_datetime->format("d/m/Y h:i A");
}
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>طلب إجازة</title>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@300;400;600;700;800&display=swap" rel="stylesheet">
    <style>
        @page {
            size: A4;
            margin: 1mm;
        }
        
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Cairo', Arial, sans-serif;
            background: white;
            color: #2c3e50;
            line-height: 1.2;
            font-size: 10px; /* Reduced from 14px */
        }
        
        .print-container {
            width: 100%;
            background: white;
            position: relative;
            display: flex;
            flex-direction: column;
            border: 1px solid #000; /* Reduced border */
            margin: 0 auto;
        }
        
        /* خلفية مائية دقيقة */
        .print-container::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: 
                radial-gradient(circle at 20% 20%, rgba(40, 167, 69, 0.01) 0%, transparent 50%), /* Lighter */
                radial-gradient(circle at 80% 80%, rgba(255, 193, 7, 0.01) 0%, transparent 50%); /* Lighter */
            pointer-events: none;
            z-index: 1;
        }
        
        .content-wrapper {
            position: relative;
            z-index: 2;
            padding: 8px; /* Reduced from 15px */
            flex: 1;
            display: flex;
            flex-direction: column;
        }
        
        .header {
            background: white;
            color: black;
            padding: 2px; /* Reduced from 3px */
            margin: -8px -8px 3px -8px; /* Reduced margins */
            text-align: center;
            position: relative;
            border-bottom: 1px solid #000; /* Reduced border */
        }
        
        .logo-section {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px; /* Reduced from 12px */
            margin-bottom: 1px; /* Reduced from 2px */
        }
        
        .logo {
            width: 60px; /* Reduced from 80px */
            height: 60px; /* Reduced from 80px */
            background: rgba(0,0,0,0.03); /* Lighter */
            border: 1px solid rgba(0,0,0,0.05); /* Lighter */
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 2px 5px rgba(0,0,0,0.05); /* Lighter */
        }
        
        .logo img {
            width: 50px; /* Reduced from 70px */
            height: 50px; /* Reduced from 70px */
            object-fit: contain;
            filter: brightness(1.1); /* Slightly less bright */
        }
        
        .company-info {
            flex: 1;
        }
        
        .company-name {
            font-size: 11px; /* Reduced from 14.5px */
            font-weight: 800;
            margin-bottom: 2px; /* Reduced from 4px */
            text-shadow: 1px 1px 2px rgba(0,0,0,0.2); /* Lighter */
        }
        
        .company-subtitle {
            font-size: 8px; /* Reduced from 10px */
            font-weight: 400;
            margin-bottom: 1px; /* Reduced from 2px */
            opacity: 0.9;
        }
        
        .company-address {
            font-size: 8px; /* Reduced from 10px */
            opacity: 0.85;
            margin-bottom: 0px; /* Reduced from 1px */
        }
        
        /* معلومات الرصيد */
        .balance-info {
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: linear-gradient(135deg, rgba(40, 167, 69, 0.05) 0%, rgba(255, 193, 7, 0.05) 100%); /* Lighter */
            padding: 5px 8px; /* Reduced from 8px 15px */
            border-radius: 5px; /* Reduced from 8px */
            margin: 3px 0; /* Reduced from 5px */
            border: 1px solid rgba(40, 167, 69, 0.1); /* Lighter */
        }
        
        .balance-item {
            text-align: center;
            flex: 1;
        }
        
        .balance-label {
            font-size: 8px; /* Reduced from 10px */
            color: #777; /* Darker */
            margin-bottom: 1px; /* Reduced from 2px */
        }
        
        .balance-value {
            font-size: 10px; /* Reduced from 12px */
            font-weight: 700;
            color: #2c3e50;
        }
        
        /* عنوان الطلب */
        .permit-title {
            background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
            color: white;
            text-align: center;
            font-size: 10px; /* Reduced from 12px */
            font-weight: 700;
            padding: 3px 10px; /* Reduced from 4px 15px */
            border-radius: 15px; /* Reduced from 20px */
            margin: 4px auto; /* Reduced from 6px */
            display: inline-block;
            width: fit-content;
            position: relative;
            left: 50%;
            transform: translateX(-50%);
            box-shadow: 0 2px 5px rgba(40, 167, 69, 0.2); /* Lighter */
        }
        
        /* محتوى النموذج */
        .form-content {
            flex: 1;
            display: flex;
            flex-direction: column;
            gap: 2px; /* Reduced from 4px */
        }
        
        .form-section {
            background: linear-gradient(135deg, rgba(40, 167, 69, 0.02) 0%, rgba(255, 193, 7, 0.02) 100%); /* Lighter */
            padding: 4px; /* Reduced from 6px */
            border-radius: 5px; /* Reduced from 8px */
            border-right: 1px solid #28a745; /* Reduced border */
            border: 1px solid rgba(40, 167, 69, 0.05); /* Lighter */
        }
        
        .form-row {
            display: flex;
            align-items: center;
            margin-bottom: 2px; /* Reduced from 3px */
            padding: 1px 0; /* Reduced from 2px */
        }
        
        .form-row:last-child {
            margin-bottom: 0;
        }
        
        .form-label {
            font-weight: 700;
            color: #2c3e50;
            min-width: 80px; /* Reduced from 100px */
            font-size: 10px; /* Reduced from 12px */
            position: relative;
        }
        
        .form-label::before {
            content: '◆';
            color: #28a745;
            margin-left: 2px; /* Reduced from 4px */
            font-size: 6px; /* Reduced from 8px */
        }
        
        .form-value {
            flex: 1;
            background: white;
            padding: 3px 5px; /* Reduced from 5px 10px */
            border-radius: 3px; /* Reduced from 4px */
            border: 1px solid #e8f5e8;
            font-weight: 600;
            color: #34495e;
            text-align: center;
            min-height: 20px; /* Reduced from 24px */
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 10px; /* Reduced from 12px */
        }
        
        /* تنسيق خاص للتواريخ */
        .dates-section {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 2px; /* Reduced from 4px */
            margin: 2px 0; /* Reduced from 4px */
        }
        
        .date-section {
            background: linear-gradient(135deg, rgba(255, 193, 7, 0.02) 0%, rgba(40, 167, 69, 0.02) 100%); /* Lighter */
            padding: 5px; /* Reduced from 8px */
            border-radius: 4px; /* Reduced from 6px */
            border: 1px solid rgba(255, 193, 7, 0.1); /* Lighter */
        }
        
        .date-title {
            font-weight: 700;
            color: #2c3e50;
            text-align: center;
            margin-bottom: 3px; /* Reduced from 6px */
            font-size: 10px; /* Reduced from 12px */
            padding-bottom: 2px; /* Reduced from 3px */
            border-bottom: 1px solid rgba(0,0,0,0.05); /* Lighter */
        }
        
        .date-field {
            display: flex;
            align-items: center;
            gap: 3px; /* Reduced from 5px */
            margin-bottom: 2px; /* Reduced from 4px */
        }
        
        .date-field:last-child {
            margin-bottom: 0;
        }
        
        .date-label {
            font-weight: 600;
            color: #2c3e50;
            font-size: 9px; /* Reduced from 11px */
            min-width: 35px; /* Reduced from 45px */
        }
        
        .date-value {
            background: white;
            padding: 2px 4px; /* Reduced from 3px 8px */
            border-radius: 2px; /* Reduced from 3px */
            border: 1px solid #e0e0e0;
            font-weight: 600;
            text-align: center;
            min-width: 50px; /* Reduced from 60px */
            font-size: 9px; /* Reduced from 11px */
        }
        
        /* قسم التوقيعات */
        .signatures-section {
            margin-top: 3px; /* Reduced from 5px */
            background: linear-gradient(135deg, rgba(40, 167, 69, 0.02) 0%, rgba(255, 193, 7, 0.02) 100%); /* Lighter */
            border-radius: 5px; /* Reduced from 8px */
            border: 1px solid rgba(40, 167, 69, 0.05); /* Lighter */
            padding: 3px; /* Reduced from 5px */
        }
        
        .signatures-title {
            text-align: center;
            font-size: 10px; /* Reduced from 12px */
            font-weight: 700;
            color: #2c3e50;
            margin-bottom: 5px; /* Reduced from 8px */
            padding-bottom: 2px; /* Reduced from 4px */
            border-bottom: 1px solid #28a745; /* Reduced border */
            position: relative;
        }
        
        .signatures {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 4px; /* Reduced from 6px */
        }
        
        .signature-box {
            text-align: center;
            background: white;
            padding: 2px; /* Reduced from 4px */
            border-radius: 3px; /* Reduced from 4px */
            border: 1px solid rgba(0,0,0,0.03); /* Lighter */
        }
        
        .signature-title {
            font-weight: 600;
            color: #2c3e50;
            margin-bottom: 3px; /* Reduced from 5px */
            font-size: 8px; /* Reduced from 10px */
        }
        
        .signature-line {
            border-bottom: 1px dotted #bdc3c7;
            height: 12px; /* Reduced from 15px */
            display: flex;
            align-items: flex-end;
            justify-content: center;
            padding-bottom: 1px; /* Reduced from 2px */
            font-weight: 600;
            color: #34495e;
            font-size: 8px; /* Reduced from 10px */
        }
        
        /* طابع زمني للطباعة */
        .print-timestamp {
            position: absolute;
            bottom: 5px; /* Reduced from 8px */
            right: 8px; /* Reduced from 15px */
            font-size: 7px; /* Reduced from 9px */
            color: #7f8c8d;
            background: rgba(255,255,255,0.8); /* Lighter */
            padding: 2px 4px; /* Reduced from 3px 6px */
            border-radius: 8px; /* Reduced from 10px */
            border: 1px solid rgba(0,0,0,0.05); /* Lighter */
        }
        
        /* زر الطباعة */
        .print-button {
            position: fixed;
            top: 10px; /* Reduced from 20px */
            left: 10px; /* Reduced from 20px */
            background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
            color: white;
            border: none;
            padding: 5px 10px; /* Reduced from 10px 20px */
            border-radius: 15px; /* Reduced from 20px */
            cursor: pointer;
            font-family: 'Cairo', Arial, sans-serif;
            font-size: 10px; /* Reduced from 13px */
            font-weight: 600;
            z-index: 1000;
            box-shadow: 0 2px 5px rgba(40, 167, 69, 0.2); /* Lighter */
            transition: all 0.3s ease;
        }
        
        .print-button:hover {
            transform: translateY(-1px);
            box-shadow: 0 3px 8px rgba(40, 167, 69, 0.3); /* Lighter */
        }
        
        /* تحسينات الطباعة */
        @media print {
            body {
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
                margin: 0;
                padding: 0;
            }
            
            .no-print {
                display: none !important;
            }
            
            .print-container {
                width: 100%;
                background: white;
                position: relative;
                display: flex;
                flex-direction: column;
                border: 1px solid #000; /* Reduced border */
                margin: 0 auto;
            }
            
            .header {
                margin: -8px -8px 8px -8px; /* Reduced margins */
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
            
            .permit-title {
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
            
            .form-section,
            .signatures-section,
            .signature-box,
            .date-section,
            .balance-info {
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
        }
    </style>
</head>
<body>
    <button class="print-button no-print" onclick="window.print()">🖨️ طباعة</button>
    
    <div class="print-container">
        <div class="content-wrapper">
            <div class="header">
                <div class="logo-section">
                    <div class="logo">
                        <img src="https://github.com/adamtamer2022/image/blob/main/logo(Alex-Upscale).png?raw=true" alt="شعار الشركة" onerror="this.style.display='none'">
                    </div>
                    <div class="company-info">
                        <div class="company-name">شركــــة الإسكندريــــة</div>
                        <div class="company-subtitle">لإستخلاص الزيوت النباتية ( ش.م.م )</div>
                        <div class="company-address">مدينة برج العرب الجديدة - المنطقة الصناعية الرابعة</div>
                    </div>
                </div>
            </div>
            
            <!-- معلومات الرصيد -->
            <div class="balance-info">
                <div class="balance-item">
                    <div class="balance-label">إجمالي الرصيد</div>
                    <div class="balance-value"><?php echo $used_days; ?> يوم</div>
                </div>
                <div class="balance-item">
                    <div class="balance-label">صافي الرصيد</div>
                    <div class="balance-value"><?php echo $remaining_balance; ?> يوم</div>
                </div>
                <div class="balance-item">
                    <div class="balance-label">الحد الأقصى</div>
                    <div class="balance-value">30 يوم</div>
                </div>
            </div>
            
            <div class="permit-title">طلب إجازة</div>
            
            <div class="form-content">
                <div class="form-section">
                    <div class="form-row">
                        <div class="form-label">السيد/مدير</div>
                        <div class="form-value"><?php echo htmlspecialchars($leave['manager_name']); ?></div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-label">مقدمة لكم</div>
                        <div class="form-value"><?php echo htmlspecialchars($leave['employee_name']); ?></div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-label">القسم</div>
                        <div class="form-value"><?php echo htmlspecialchars($leave['department']); ?></div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-label">برجاء الموافقة على قيامي بإجازة</div>
                        <div class="form-value"><?php echo htmlspecialchars($leave['leave_type']); ?></div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-label">لمدة</div>
                        <div class="form-value"><?php echo $leave['number_of_days']; ?> يوم</div>
                    </div>
                    
                    <?php if (!empty($leave['substitute_employee'])): ?>
                    <div class="form-row">
                        <div class="form-label">وسيقوم بعملي أثناء الإجازة السيد</div>
                        <div class="form-value"><?php echo htmlspecialchars($leave['substitute_employee']); ?></div>
                    </div>
                    <?php endif; ?>
                </div>
                
                <div class="dates-section">
                    <div class="date-section">
                        <div class="date-title">من يوم</div>
                        <div class="date-field">
                            <span class="date-label">التاريخ:</span>
                            <span class="date-value"><?php echo formatArabicDate($leave['start_date']); ?></span>
                        </div>
                    </div>
                    
                    <div class="date-section">
                        <div class="date-title">إلى يوم</div>
                        <div class="date-field">
                            <span class="date-label">التاريخ:</span>
                            <span class="date-value"><?php echo formatArabicDate($leave['end_date']); ?></span>
                        </div>
                    </div>
                </div>
                            
            <div class="signatures-section">
                <div class="signatures-title">التوقيعات والاعتمادات</div>
                <div class="signatures">
                    <div class="signature-box">
                        <div class="signature-title">مقدم الطلب</div>
                        <div class="signature-line">
                            <?php echo htmlspecialchars($leave['applicant_signature']); ?>
                        </div>
                    </div>
                    
                    <div class="signature-box">
                        <div class="signature-title">القائم بالعمل</div>
                        <div class="signature-line">
                        </div>
                    </div>
                    
                    <div class="signature-box">
                        <div class="signature-title">رئيس القسم</div>
                        <div class="signature-line">
                            <?php echo htmlspecialchars($leave['department_head_approval']); ?>
                        </div>
                    </div>
                </div>
            </div>
            
            <?php if (!empty($print_timestamp)): ?>
            <div class="print-timestamp">
                <?php echo $print_timestamp; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>
    
    <script>
        // تحسين تجربة الطباعة
        window.onbeforeprint = function() {
            document.body.classList.add('printing');
        }
        
        window.onafterprint = function() {
            document.body.classList.remove('printing');
        }
        
        // تحسين عرض الشعار
        document.addEventListener('DOMContentLoaded', function() {
            const logo = document.querySelector('.logo img');
            if (logo) {
                logo.onload = function() {
                    this.style.opacity = '1';
                }
                logo.style.opacity = '0';
                logo.style.transition = 'opacity 0.5s ease';
            }
        });
    </script>
</body>
</html>

