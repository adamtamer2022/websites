<?php
// بدء الجلسة للوصول لبيانات المستخدم المسجل (اختياري الآن)
session_name('filemanager');
session_start();

// إعدادات الاتصال بقاعدة البيانات
$db_file = 'expenses.db';
$expense_id = $_GET['id'] ?? null;
$expense = null;

// التحقق من وجود ID للمصروف
if (!$expense_id) {
    die('رقم المصروف غير موجود.');
}

// جلب بيانات المصروف المحدد من قاعدة البيانات
try {
    $pdo = new PDO('sqlite:' . $db_file);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // التحقق من وجود الحقول الجديدة وإضافتها إذا لم تكن موجودة
    $stmt = $pdo->query("PRAGMA table_info(expenses)");
    $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $has_payment_status = false;
    $has_payment_date = false;
    
    foreach ($columns as $column) {
        if ($column['name'] === 'payment_status') {
            $has_payment_status = true;
        }
        if ($column['name'] === 'payment_date') {
            $has_payment_date = true;
        }
    }

    if (!$has_payment_status) {
        $pdo->exec("ALTER TABLE expenses ADD COLUMN payment_status TEXT DEFAULT 'pending'");
    }
    
    if (!$has_payment_date) {
        $pdo->exec("ALTER TABLE expenses ADD COLUMN payment_date DATETIME NULL");
    }
    
    $stmt = $pdo->prepare("SELECT * FROM expenses WHERE id = :id");
    $stmt->execute([':id' => $expense_id]);
    $expense = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    die("خطأ في جلب بيانات المصروف: " . $e->getMessage());
}

// إذا لم يتم العثور على المصروف، يتم إيقاف التنفيذ
if (!$expense) {
    die('المصروف المطلوب غير موجود.');
}

// إرسال إشعار تيليجرام عند الطباعة
function sendTelegramMessage($message, $inline_keyboard = null) {
    $webhookUrl = "https://script.google.com/macros/s/AKfycbxDWLEDyJ9cXSa0hrk74RWo3ZjS6m0-9pXoeNrJoJ43BBIYItya1TNFVfB6JV7p8U_4vw/exec";
    
    $data = [
        'message' => $message,
        'keyboard' => $inline_keyboard
    ];

    $post_fields = json_encode($data);

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $webhookUrl);
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $post_fields);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, array('Content-Type: application/json'));
    
    $response = curl_exec($ch);
    curl_close($ch);
}

// إرسال إشعار عند طباعة المصروف
if (isset($_GET['print_action']) && $_GET['print_action'] === 'notify') {
    // تحديد المستخدم الذي قام بالطباعة: إذا كان مسجل دخول، استخدم اسمه، وإلا استخدم 'مستخدم غير مسجل'
    $current_user = isset($_SESSION['filemanager']['logged']) ? $_SESSION['filemanager']['logged'] : 'مستخدم غير مسجل';
    
    $message = "🖨️ *تم طباعة سند صرف*\n\n";
    $message .= "📅 *تاريخ المصروف:* " . htmlspecialchars($expense['expense_date']) . "\n";
    $message .= "💰 *المبلغ:* " . number_format($expense['amount'], 2) . " ج.م\n";
    $message .= "📝 *البيان:* " . htmlspecialchars($expense['description']) . "\n";
    $message .= "🏷️ *النوع:* " . htmlspecialchars($expense['type']) . "\n";
    
    if (!empty($expense['case_link'])) {
        $message .= "⚖️ *القضية المرتبطة:* " . htmlspecialchars($expense['case_link']) . "\n";
    }
    
    // إضافة معلومات حالة الصرف
    $payment_status = $expense['payment_status'] ?? 'pending';
    $status_text = ($payment_status === 'paid') ? 'تم الصرف ✅' : 'في الانتظار ⏳';
    $message .= "📊 *حالة الصرف:* " . $status_text . "\n";
    
    if ($payment_status === 'paid' && !empty($expense['payment_date'])) {
        $message .= "📅 *تاريخ الصرف:* " . date('Y-m-d H:i', strtotime($expense['payment_date'])) . "\n";
    }
    
    $message .= "👤 *أضيف بواسطة:* " . htmlspecialchars($expense['added_by']) . "\n";
    $message .= "🖨️ *تمت الطباعة بواسطة:* " . $current_user . "\n";
    $message .= "⏰ *وقت الطباعة:* " . date('Y-m-d H:i:s');
    
    sendTelegramMessage($message);
    
    // إعادة توجيه لتجنب إرسال الإشعار مرة أخرى عند إعادة تحميل الصفحة
    header("Location: print_expense_updated.php?id=" . $expense_id);
    exit;
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>طباعة مصروف - <?php echo htmlspecialchars($expense['description']); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        /* تنسيقات خاصة بالطباعة */
        body {
            background-color: #fff;
            font-family: 'DejaVu Sans', 'Arial', sans-serif;
        }
        .print-container {
            max-width: 800px;
            margin: 10px auto;
            padding: 15px;
            border: 1px solid #ccc;
        }
        .print-header {
            text-align: center;
            border-bottom: 1px solid #000;
            padding-bottom: 8px;
            margin-bottom: 15px;
        }
        .print-header img {
            max-width: 60px;
            margin-bottom: 5px;
        }
        .print-header h2 {
            margin: 0;
            font-weight: bold;
            font-size: 1.2rem;
        }
        .expense-section {
            margin-bottom: 12px;
        }
        .expense-section h4 {
            border-bottom: 1px solid #eee;
            padding-bottom: 4px;
            margin-bottom: 8px;
            font-weight: bold;
            color: #333;
            font-size: 1rem;
        }
        .expense-details p {
            font-size: 0.9rem;
            line-height: 1.3;
            white-space: pre-wrap;
        }
        .print-footer {
            text-align: center;
            margin-top: 20px;
            padding-top: 8px;
            border-top: 1px solid #eee;
            font-size: 0.7rem;
            color: #777;
        }
        .approval-section {
            margin-top: 25px;
            padding: 15px 0;
            border-top: 1px solid #000;
            text-align: center;
        }
        .approval-section h3 {
            font-size: 1rem;
            font-weight: bold;
            margin-bottom: 20px;
            color: #000;
        }
        .signatures-section {
            display: flex;
            justify-content: space-between;
            margin-top: 25px;
            padding-top: 15px;
            border-top: 1px solid #000;
        }
        .signature-box {
            width: 48%; /* تقريبا نصف العرض لكل صندوق */
            text-align: center;
        }
        .signature-box h3 {
            font-size: 1rem;
            font-weight: bold;
            margin-bottom: 20px;
            color: #000;
        }
        /* إخفاء الأزرار عند الطباعة */
        @media print {
            body {
                -webkit-print-color-adjust: exact;
                margin: 0;
                padding: 0;
                box-sizing: border-box;
                font-size: 12px;
            }
            .print-container {
                border: none;
                margin: 0;
                padding: 10px;
                width: 100%;
                max-width: none;
            }
            .no-print {
                display: none;
            }
            .expense-section, .amount-highlight, .approval-section, .print-footer {
                margin-bottom: 8px;
            }
            .print-header {
                margin-bottom: 10px;
                padding-bottom: 5px;
            }
            .approval-section {
                margin-top: 15px;
                padding: 10px 0;
            }
            table {
                font-size: 0.8rem;
                width: 100%;
            }
            th, td {
                padding: 3px 5px !important;
            }
        }
        .amount-highlight {
            background-color: #fff3cd;
            border: 1px solid #ffc107;
            padding: 8px;
            border-radius: 5px;
            text-align: center;
            font-size: 1rem;
            font-weight: bold;
            margin: 10px 0;
        }
        .type-badge {
            display: inline-block;
            padding: 4px 8px;
            border-radius: 3px;
            font-weight: bold;
            margin-top: 5px;
            font-size: 0.8rem;
        }
        .type-case {
            background-color: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        .type-admin {
            background-color: #e2e3e5;
            color: #383d41;
            border: 1px solid #d6d8db;
        }
        .payment-status {
            padding: 5px;
            border-radius: 3px;
            margin: 8px 0;
            text-align: center;
            font-weight: bold;
            font-size: 0.9rem;
        }
        .payment-status.paid {
            background-color: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        .payment-status.pending {
            background-color: #fff3cd;
            color: #856404;
            border: 1px solid #ffeaa7;
        }
    </style>
</head>
<body>
    <div class="container">
        <!-- أزرار التحكم التي ستختفي عند الطباعة -->
        <div class="text-center my-3 no-print">
            <button onclick="printAndNotify();" class="btn btn-primary">
                <i class="fa fa-print"></i> طباعة الآن وإرسال إشعار
            </button>
        </div>

        <!-- الحاوية الرئيسية للطباعة -->
        <div class="print-container">
            <!-- رأس الصفحة (اللوجو واسم الموقع) -->
            <div class="print-header">
                <img src="https://github.com/adamtamer2022/image/blob/main/Logo.png?raw=true" alt="شعار المكتب">
                <h2>الشؤون الإدارية</h2>
                <p style="margin: 10px 0; color: #666;">سند صرف </p>
            </div>

            <!-- قسم حالة الصرف -->
            <?php 
            $payment_status = $expense['payment_status'] ?? 'pending';
            if ($payment_status === 'paid'): 
            ?>
            <div class="payment-status paid">
                ✅ تم الصرف
                <?php if (!empty($expense['payment_date'])): ?>
                    <br><small>بتاريخ: <?php echo date('Y-m-d H:i', strtotime($expense['payment_date'])); ?></small>
                <?php endif; ?>
            </div>
            <?php else: ?>
            <div class="payment-status pending">
                ⏳ في انتظار الصرف
            </div>
            <?php endif; ?>

            <!-- قسم تفاصيل المصروف -->
            <div class="expense-section">
                <h4>تفاصيل المصروف</h4>
                <table class="table table-bordered">
                    <tbody>
                        <tr>
                            <th style="width: 25%;">رقم المصروف:</th>
                            <td><?php echo htmlspecialchars($expense['id']); ?></td>
                        </tr>
                        <tr>
                            <th>تاريخ المصروف:</th>
                            <td><?php echo htmlspecialchars($expense['expense_date']); ?></td>
                        </tr>
                        <tr>
                            <th>نوع المصروف:</th>
                            <td>
                                <span class="type-badge <?php echo ($expense['type'] === 'قضية') ? 'type-case' : 'type-admin'; ?>">
                                    <?php echo htmlspecialchars($expense['type']); ?>
                                </span>
                            </td>
                        </tr>
                        <?php if (!empty($expense['case_link'])): ?>
                        <tr>
                            <th>القضية المرتبطة:</th>
                            <td><?php echo htmlspecialchars($expense['case_link']); ?></td>
                        </tr>
                        <?php endif; ?>
                        <tr>
                            <th>أضيف بواسطة:</th>
                            <td><?php echo htmlspecialchars($expense['added_by']); ?></td>
                        </tr>
                        <tr>
                            <th>تاريخ الإنشاء:</th>
                            <td><?php echo htmlspecialchars($expense['created_at']); ?></td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- قسم المبلغ (مميز) -->
            <div class="amount-highlight">
                <div>المبلغ المصروف</div>
                <div style="font-size: 1.3rem; color: #856404; margin-top: 5px;">
                    <?php echo number_format($expense['amount'], 2); ?> جنيه مصري
                </div>
                <div style="font-size: 0.8rem; margin-top: 3px;">
                    (<?php echo convertNumberToWords($expense['amount']); ?> جنيهاً مصرياً)
                </div>
            </div>

            <!-- قسم بيان المصروف -->
            <div class="expense-section">
                <h4>بيان المصروف</h4>
                <div class="expense-details bg-light p-3 rounded">
                    <p><?php echo nl2br(htmlspecialchars($expense['description'])); ?></p>
                </div>
            </div>

            <!-- قسم التوقيعات (طلب الصرف والاعتماد) -->
            <div class="signatures-section">
                <div class="signature-box request-box">
                    <h3>طالب الصرف</h3>
                    <div style="height: 40px; border-bottom: 1px solid #000; margin: 10px auto; width: 200px;"></div>
                    <p style="margin-top: 5px; font-size: 0.7rem; color: #666;">
                        توقيع طالب الصرف
                    </p>
                </div>
                <div class="signature-box approval-box">
                    <h3>يعتمد</h3>
                    <div style="height: 40px; border-bottom: 1px solid #000; margin: 10px auto; width: 200px;"></div>
                    <p style="margin-top: 5px; font-size: 0.7rem; color: #666;">
                        التوقيع والختم
                    </p>
                </div>
            </div>

            <!-- تذييل الصفحة -->
            <div class="print-footer">
                <p>تمت طباعة هذه الوثيقة في تاريخ: <?php echo date('Y-m-d h:i A'); ?></p>
                <p>نظام إدارة المصروفات اليومية</p>
            </div>
        </div>
    </div>

    <script>
        function printAndNotify() {
            // إرسال إشعار تيليجرام أولاً
            fetch('print_expense_updated.php?id=<?php echo $expense_id; ?>&print_action=notify')
                .then(() => {
                    // ثم طباعة الصفحة
                    window.print();
                })
                .catch(error => {
                    console.error('خطأ في إرسال الإشعار:', error);
                    // طباعة الصفحة حتى لو فشل الإشعار
                    window.print();
                });
        }

        // طباعة تلقائية عند تحميل الصفحة إذا كان هناك معامل auto_print في الرابط
        if (window.location.search.includes('auto_print=1')) {
            window.onload = function() {
                printAndNotify();
            };
        }
    </script>
</body>
</html>

<?php
// دالة لتحويل الأرقام إلى كلمات (اختيارية)
function convertNumberToWords($number) {
    $ones = array(
        0 => 'صفر', 1 => 'واحد', 2 => 'اثنان', 3 => 'ثلاثة', 4 => 'أربعة',
        5 => 'خمسة', 6 => 'ستة', 7 => 'سبعة', 8 => 'ثمانية', 9 => 'تسعة',
        10 => 'عشرة', 11 => 'أحد عشر', 12 => 'اثنا عشر', 13 => 'ثلاثة عشر',
        14 => 'أربعة عشر', 15 => 'خمسة عشر', 16 => 'ستة عشر', 17 => 'سبعة عشر',
        18 => 'ثمانية عشر', 19 => 'تسعة عشر'
    );
    
    $tens = array(
        2 => 'عشرون', 3 => 'ثلاثون', 4 => 'أربعون', 5 => 'خمسون',
        6 => 'ستون', 7 => 'سبعون', 8 => 'ثمانون', 9 => 'تسعون'
    );
    
    $hundreds = array(
        1 => 'مائة', 2 => 'مائتان', 3 => 'ثلاثمائة', 4 => 'أربعمائة',
        5 => 'خمسمائة', 6 => 'ستمائة', 7 => 'سبعمائة', 8 => 'ثمانمائة', 9 => 'تسعمائة'
    );
    
    $number = floor($number); // تجاهل الكسور للبساطة
    
    if ($number == 0) return $ones[0];
    if ($number < 20) return $ones[$number];
    if ($number < 100) {
        $ten = floor($number / 10);
        $one = $number % 10;
        return $tens[$ten] . ($one > 0 ? ' و' . $ones[$one] : '');
    }
    if ($number < 1000) {
        $hundred = floor($number / 100);
        $remainder = $number % 100;
        $result = $hundreds[$hundred];
        if ($remainder > 0) {
            $result .= ' و' . convertNumberToWords($remainder);
        }
        return $result;
    }
    
    // للأرقام الأكبر، نعيد الرقم كما هو
    return (string)$number;
}
?>

