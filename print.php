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

// التحقق من وجود معرف التصريح
if (!isset($_GET["id"]) || !is_numeric($_GET["id"])) {
    die("معرف التصريح غير صحيح");
}

$permit_id = $_GET["id"];

// إعدادات قاعدة البيانات
$db_file = "mission_permits.db";

try {
    $pdo = new PDO("sqlite:" . $db_file);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // جلب بيانات التصريح
    $stmt = $pdo->prepare("SELECT * FROM mission_permits WHERE id = ?");
    $stmt->execute([$permit_id]);
    $permit = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$permit) {
        die("التصريح غير موجود");
    }
    
    // التحقق من أن المستخدم الحالي هو صاحب المأمورية أو مدير
    $users_pdo = new PDO('sqlite:users.db');
    $users_pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $user_stmt = $users_pdo->prepare("SELECT role FROM users WHERE full_name = ?");
    $user_stmt->execute([$current_user]);
    $user_data = $user_stmt->fetch(PDO::FETCH_ASSOC);
    $is_admin = ($user_data && $user_data['role'] === 'admin');
    
        // تحديث حالة التصريح إلى "تم التنفيذ" وتاريخ ووقت الانتهاء عند الطباعة
    if ($permit["status"] !== "تم التنفيذ") {
        $current_date = date("Y-m-d");
        $current_time = date("H:i");

        // التحقق مما إذا كانت end_date و end_time فارغة قبل التحديث
        $update_end_date = $permit["end_date"];
        $update_end_time = $permit["end_time"];

        if (empty($update_end_date)) {
            $update_end_date = $current_date;
        }
        if (empty($update_end_time)) {
            $update_end_time = $current_time;
        }

        $update_stmt = $pdo->prepare("UPDATE mission_permits SET status = ?, end_date = ?, end_time = ? WHERE id = ?");
        $update_stmt->execute(["تم التنفيذ", $update_end_date, $update_end_time, $permit_id]);
        // تحديث بيانات التصريح بعد التحديث في قاعدة البيانات
        $permit["status"] = "تم التنفيذ";
        $permit["end_date"] = $update_end_date;
        $permit["end_time"] = $update_end_time;
    }

    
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

// تنسيق الوقت (12 ساعة مع صباحاً/مساءً)
function formatArabicTime($time) {
    if (empty($time)) return "غير محدد";
    return date("h:i A", strtotime($time));
}

// إضافة توقيت الطباعة بوقت الجهاز للمستخدمين فقط
$print_timestamp = "";
if (!$is_admin && $permit["created_by"] === $current_user) {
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
    <title>تصريح قيام بمأمورية</title>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@300;400;600;700;800&display=swap" rel="stylesheet">
    <style>
        @page {
            size: A4;
            margin: 2mm;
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
            line-height: 1.4;
            font-size: 14px;
        }
        
.print-container {
    width: 100%;
    background: white;
    position: relative;
    display: flex;
    flex-direction: column;
    border: 2px solid #000;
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
                radial-gradient(circle at 20% 20%, rgba(74, 144, 226, 0.02) 0%, transparent 50%),
                radial-gradient(circle at 80% 80%, rgba(45, 206, 137, 0.02) 0%, transparent 50%);
            pointer-events: none;
            z-index: 1;
        }
        
        .content-wrapper {
            position: relative;
            z-index: 2;
            padding: 15px;
            flex: 1;
            display: flex;
            flex-direction: column;
        }
        
.header {
    background: white;
    color: black;
    padding: 3px;
    margin: -15px -15px 5px -15px;
    text-align: center;
    position: relative;
    border-bottom: 2px solid #000;
}
        
        .logo-section {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 12px;
            margin-bottom: 2px;
        }
        
.logo {
    width: 80px;
    height: 80px;
    background: rgba(0,0,0,0.05);
    border: 2px solid rgba(0,0,0,0.1);
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    box-shadow: 0 3px 10px rgba(0,0,0,0.1);
}
        
        .logo img {
            width: 70px;
            height: 70px;
            object-fit: contain;
            filter: brightness(1.2);
        }
        
        .company-info {
            flex: 1;
        }
        
        .company-name {
            font-size: 14.5px;
            font-weight: 800;
            margin-bottom: 4px;
            text-shadow: 2px 2px 4px rgba(0,0,0,0.3);
        }
        
        .company-subtitle {
            font-size: 10px;
            font-weight: 400;
            margin-bottom: 2px;
            opacity: 0.95;
        }
        
        .company-address {
            font-size: 10px;
            opacity: 0.9;
            margin-bottom: 1px;
        }
        
        /* عنوان التصريح */
        .permit-title {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            text-align: center;
            font-size: 12px;
            font-weight: 700;
            padding: 4px 15px;
            border-radius: 20px;
            margin: 6px auto;
            display: inline-block;
            width: fit-content;
            position: relative;
            left: 50%;
            transform: translateX(-50%);
            box-shadow: 0 3px 10px rgba(102, 126, 234, 0.3);
        }
        
        /* محتوى النموذج */
        .form-content {
            flex: 1;
            display: flex;
            flex-direction: column;
            gap: 4px;
        }
        
        .form-section {
            background: linear-gradient(135deg, rgba(74, 144, 226, 0.03) 0%, rgba(45, 206, 137, 0.03) 100%);
            padding: 6px;
            border-radius: 8px;
            border-right: 2px solid #4a90e2;
            border: 1px solid rgba(74, 144, 226, 0.1);
        }
        
        .form-row {
            display: flex;
            align-items: center;
            margin-bottom: 3px;
            padding: 2px 0;
        }
        
        .form-row:last-child {
            margin-bottom: 0;
        }
        
        .form-label {
            font-weight: 700;
            color: #2c3e50;
            min-width: 100px;
            font-size: 12px;
            position: relative;
        }
        
        .form-label::before {
            content: '◆';
            color: #4a90e2;
            margin-left: 4px;
            font-size: 8px;
        }
        
        .form-value {
            flex: 1;
            background: white;
            padding: 5px 10px;
            border-radius: 4px;
            border: 1px solid #e3f2fd;
            font-weight: 600;
            color: #34495e;
            text-align: center;
            min-height: 24px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 12px;
        }
        
        /* تنسيق خاص للتواريخ */
        .dates-section {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 4px;
            margin: 4px 0;
        }
        
        .date-section {
            background: linear-gradient(135deg, rgba(45, 206, 137, 0.05) 0%, rgba(74, 144, 226, 0.05) 100%);
            padding: 8px;
            border-radius: 6px;
            border: 1px solid rgba(45, 206, 137, 0.2);
        }
        
        .date-title {
            font-weight: 700;
            color: #2c3e50;
            text-align: center;
            margin-bottom: 6px;
            font-size: 12px;
            padding-bottom: 3px;
            border-bottom: 1px solid rgba(0,0,0,0.1);
        }
        
        .date-field {
            display: flex;
            align-items: center;
            gap: 5px;
            margin-bottom: 4px;
        }
        
        .date-field:last-child {
            margin-bottom: 0;
        }
        
        .date-label {
            font-weight: 600;
            color: #2c3e50;
            font-size: 11px;
            min-width: 45px;
        }
        
        .date-value, .time-value {
            background: white;
            padding: 3px 8px;
            border-radius: 3px;
            border: 1px solid #e0e0e0;
            font-weight: 600;
            text-align: center;
            min-width: 60px;
            font-size: 11px;
        }
        
        /* قسم التوقيعات */
        .signatures-section {
            margin-top: 5px;
            background: linear-gradient(135deg, rgba(102, 126, 234, 0.03) 0%, rgba(118, 75, 162, 0.03) 100%);
            border-radius: 8px;
            border: 1px solid rgba(102, 126, 234, 0.1);
            padding: 5px;
        }
        
        .signatures-title {
            text-align: center;
            font-size: 12px;
            font-weight: 700;
            color: #2c3e50;
            margin-bottom: 8px;
            padding-bottom: 4px;
            border-bottom: 1px solid #667eea;
            position: relative;
        }
        
        .signatures {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 6px;
        }
        
        .signature-box {
            text-align: center;
            background: white;
            padding: 4px;
            border-radius: 4px;
            border: 1px solid rgba(0,0,0,0.05);
        }
        
        .signature-title {
            font-weight: 600;
            color: #2c3e50;
            margin-bottom: 5px;
            font-size: 10px;
        }
        
        .signature-line {
            border-bottom: 1px dotted #bdc3c7;
            height: 15px;
            display: flex;
            align-items: flex-end;
            justify-content: center;
            padding-bottom: 2px;
            font-weight: 600;
            color: #34495e;
            font-size: 10px;
        }
        
        /* طابع زمني للطباعة */
        .print-timestamp {
            position: absolute;
            bottom: 8px;
            right: 15px;
            font-size: 9px;
            color: #7f8c8d;
            background: rgba(255,255,255,0.9);
            padding: 3px 6px;
            border-radius: 10px;
            border: 1px solid rgba(0,0,0,0.1);
        }
        
        /* زر الطباعة */
        .print-button {
            position: fixed;
            top: 20px;
            left: 20px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 20px;
            cursor: pointer;
            font-family: 'Cairo', Arial, sans-serif;
            font-size: 13px;
            font-weight: 600;
            z-index: 1000;
            box-shadow: 0 3px 10px rgba(102, 126, 234, 0.4);
            transition: all 0.3s ease;
        }
        
        .print-button:hover {
            transform: translateY(-1px);
            box-shadow: 0 5px 15px rgba(102, 126, 234, 0.5);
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
    border: 2px solid #000;
    margin: 0 auto;
}

            
            .header {
                margin: -15px -15px 15px -15px;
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
            .date-section {
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
        }
/* تحديث حاوية الباركود */
.barcode-container {
    display: flex;
    flex-direction: row;
    justify-content: space-between;
    align-items: center; /* محاذاة في المنتصف عمودياً */
    width: 100%;
    padding: 0 4px;
    height: 100%; /* ضمان استخدام المساحة المتاحة فقط */
    overflow: hidden; /* إخفاء أي زيادات */
}

/* تنسيق الباركود نفسه (SVG) */
#departmentBarcode {
    max-height: 22px !important; /* تحديد أقصى ارتفاع للباركود */
    width: auto !important;      /* العرض يتغير تلقائياً */
    max-width: 65%;             /* لا يأخذ أكثر من ثلثي المساحة */
}

/* تنسيق الاسم */
.barcode-name {
    font-weight: 700;
    color: #2c3e50;
    font-size: 10px;      /* تصغير الخط قليلاً */
    line-height: 1;
    text-align: right;
    white-space: nowrap; /* منع نزول الاسم لسطر جديد */
    overflow: hidden;
    text-overflow: ellipsis;
}

/* تحسينات خاصة بالطباعة لضمان الحجم */
@media print {
    #departmentBarcode {
        max-height: 20px !important; /* ارتفاع أصغر قليلاً في الطباعة */
    }
    .signature-box {
        overflow: hidden; /* ضمان عدم خروج المحتوى عن المربع */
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
                        <div class="company-address">مدينة برج العرب الجديدة - المنطقة الصناعية الرابعة بلوك 32</div>
                    </div>
                </div>
            </div>
            
            <div class="permit-title">تصريح قيام بمأمورية</div>
            
            <div class="form-content">
                <div class="form-section">
                    <div class="form-row">
                        <div class="form-label">الاسم</div>
                        <div class="form-value"><?php echo htmlspecialchars($permit['name']); ?></div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-label">نوع المأمورية</div>
                        <div class="form-value"><?php echo htmlspecialchars($permit['mission_type']); ?></div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-label">جهة المأمورية</div>
                        <div class="form-value"><?php echo htmlspecialchars($permit['mission_destination']); ?></div>
                    </div>
                </div>
                
                <div class="dates-section">
                    <div class="date-section">
                        <div class="date-title">تاريخ البداية</div>
                        <div class="date-field">
                            <span class="date-label">التاريخ:</span>
                            <span class="date-value"><?php echo formatArabicDate($permit['start_date']); ?></span>
                        </div>
                        <div class="date-field">
                            <span class="date-label">الساعة:</span>
                            <span class="time-value"><?php echo formatArabicTime($permit['start_time']); ?></span>
                        </div>
                    </div>
                    
                    <div class="date-section">
                        <div class="date-title">تاريخ الانتهاء</div>
                        <div class="date-field">
                            <span class="date-label">التاريخ:</span>
                            <span class="date-value"><?php echo formatArabicDate($permit['end_date']); ?></span>
                        </div>
                        <div class="date-field">
                            <span class="date-label">الساعة:</span>
                            <span class="time-value"><?php echo formatArabicTime($permit['end_time']); ?></span>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="signatures-section">
                <div class="signatures-title">التوقيعات والاعتمادات</div>
                <div class="signatures">
                    <div class="signature-box">
                        <div class="signature-title">توقيع القائم بالمأمورية</div>
                        <div class="signature-line">
                            <?php echo htmlspecialchars($permit['performer_signature']); ?>
                        </div>
                    </div>
                    
<div class="signature-box">
    <div class="signature-title">رئيس القسم</div>
    <div class="signature-line" data-department-head="<?php echo htmlspecialchars($permit['department_head']); ?>">
        <div class="barcode-container">
            <svg id="departmentBarcode"></svg>
            <div class="barcode-name" id="barcodeNameDisplay"></div>
        </div>
    </div>
</div>
                    
                    <div class="signature-box">
                        <div class="signature-title">المدير المسئول</div>
                        <div class="signature-line">
                            <?php echo htmlspecialchars($permit['responsible_manager']); ?>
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
    <script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.5/dist/JsBarcode.all.min.js"></script>
<script>
function generateBarcode() {
        const departmentHead = document.querySelector('[data-department-head]')?.getAttribute('data-department-head') || '';
        
        if (departmentHead && departmentHead.trim() !== "") {
            // تحويل النص إلى أرقام
            const barcodeValue = departmentHead
                .split('')
                .map(char => char.charCodeAt(0))
                .join('')
                .substring(0, 12); // نكتفي بأول 12 رقم لضمان عدم طول الباركود
            
            JsBarcode("#departmentBarcode", barcodeValue, {
                format: "CODE128",
                width: 1.2,       // تم التصغير من 2 إلى 1.2 ليصبح أرفع
                height: 25,       // تم التقليل من 40 إلى 25 ليناسب المربع
                displayValue: false,
                lineColor: "#000",
                margin: 0         // إزالة الهوامش الجانبية
            });
            
            document.getElementById("barcodeNameDisplay").textContent = departmentHead;
        } else {
            document.getElementById("departmentBarcode").style.display = "none";
            document.getElementById("barcodeNameDisplay").style.display = "none";
            // إعادة الخط المنقط في حالة عدم وجود اسم
             const signatureContainer = document.querySelector('#departmentBarcode').closest('.signature-line');
            if (signatureContainer) {
                signatureContainer.style.borderBottom = "1px dotted #bdc3c7";
                signatureContainer.style.height = "15px";
            }
        }
    }
    
    // توليد الباركود عند تحميل الصفحة
    window.addEventListener('DOMContentLoaded', generateBarcode);
</script>
</body>
</html