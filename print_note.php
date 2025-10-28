<?php
// إعدادات الاتصال بقاعدة البيانات
$db_file = 'daily_notes.db';
$note_id = $_GET['id'] ?? null;
$note = null;

// التحقق من وجود ID للملاحظة
if (!$note_id) {
    die('رقم الملاحظة غير موجود.');
}

// جلب بيانات الملاحظة المحددة من قاعدة البيانات
try {
    $pdo = new PDO('sqlite:' . $db_file);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$stmt = $pdo->prepare("SELECT id, note_date, title, added_by, performer, status, created_at, note_content, city FROM daily_notes WHERE id = :id");
    $stmt->execute([':id' => $note_id]);
    $note = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    die("خطأ في جلب بيانات الملاحظة: " . $e->getMessage());
}

// إذا لم يتم العثور على الملاحظة، يتم إيقاف التنفيذ
if (!$note) {
    die('الملاحظة المطلوبة غير موجودة.');
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>طباعة ملاحظة - <?php echo htmlspecialchars($note['title']); ?></title>
    <!-- تم دمج الأنماط مباشرة في الصفحة لتقليل طلبات الشبكة -->
    <style>
        /* --- أنماط Bootstrap الأساسية المدمجة --- */
        /* تم تضمين الأنماط الأساسية اللازمة فقط من Bootstrap هنا لتقليل الحجم */
        :root { --bs-body-font-family: system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", "Noto Sans", "Liberation Sans", Arial, sans-serif, "Apple Color Emoji", "Segoe UI Emoji", "Segoe UI Symbol", "Noto Color Emoji"; --bs-body-font-size: 1rem; --bs-body-font-weight: 400; --bs-body-line-height: 1.5; --bs-body-color: #212529; --bs-body-bg: #fff; }
        *, *::before, *::after { box-sizing: border-box; }
        body { margin: 0; font-family: var(--bs-body-font-family); font-size: var(--bs-body-font-size); font-weight: var(--bs-body-font-weight); line-height: var(--bs-body-line-height); color: var(--bs-body-color); text-align: var(--bs-body-text-align); background-color: var(--bs-body-bg); -webkit-text-size-adjust: 100%; -webkit-tap-highlight-color: rgba(0, 0, 0, 0); }
        h2, h4 { margin-top: 0; margin-bottom: 0.5rem; font-weight: 500; line-height: 1.2; }
        h2 { font-size: calc(1.325rem + 0.9vw); }
        h4 { font-size: calc(1.275rem + 0.3vw); }
        p { margin-top: 0; margin-bottom: 1rem; }
        table { caption-side: bottom; border-collapse: collapse; }
        th { text-align: inherit; }
        tbody, td, th, tr { border-color: inherit; border-style: solid; border-width: 0; }
        .container { width: 100%; padding-right: var(--bs-gutter-x, 0.75rem); padding-left: var(--bs-gutter-x, 0.75rem); margin-right: auto; margin-left: auto; }
        @media (min-width: 768px) { .container { max-width: 720px; } }
        @media (min-width: 992px) { .container { max-width: 960px; } }
        .table { width: 100%; margin-bottom: 1rem; color: #212529; vertical-align: top; border-color: #dee2e6; }
        .table > :not(caption) > * > * { padding: 0.5rem 0.5rem; background-color: var(--bs-table-bg); border-bottom-width: 1px; }
        .table-bordered > :not(caption) > * > * { border-width: 1px 1px; }
        .btn { display: inline-block; font-weight: 400; line-height: 1.5; color: #212529; text-align: center; text-decoration: none; vertical-align: middle; cursor: pointer; -webkit-user-select: none; -moz-user-select: none; user-select: none; background-color: transparent; border: 1px solid transparent; padding: 0.375rem 0.75rem; font-size: 1rem; border-radius: 0.25rem; }
        .btn-primary { color: #fff; background-color: #0d6efd; border-color: #0d6efd; }
        .my-3 { margin-top: 1rem !important; margin-bottom: 1rem !important; }
        .text-center { text-align: center !important; }
        .bg-light { background-color: #f8f9fa !important; }
        .p-3 { padding: 1rem !important; }
        .rounded { border-radius: 0.25rem !important; }

        /* --- أنماط الطباعة المخصصة --- */
        body {
            background-color: #fff;
            font-family: 'Arial', sans-serif; /* استخدام خطوط النظام الأساسية للسرعة */
        }
        .print-container {
            max-width: 750px; /* تقليل العرض الأقصى */
            margin: 15px auto; /* تقليل الهامش العلوي والسفلي */
            padding: 25px; /* تقليل المسافة الداخلية */
            border: 1px solid #ccc;
        }
        .print-header {
            text-align: center;
            border-bottom: 1px solid #000; /* تقليل سمك الخط */
            padding-bottom: 15px; /* تقليل المسافة الداخلية السفلية */
            margin-bottom: 25px; /* تقليل الهامش السفلي */
        }
        .print-header img {
            max-width: 60px; /* تصغير حجم الشعار */
            margin-bottom: 8px;
        }
        .print-header h2 {
            margin: 0;
            font-weight: bold;
            font-size: 1.2rem; /* تصغير حجم الخط */
        }
        .note-section {
            margin-bottom: 20px; /* تقليل الهامش السفلي */
        }
        .note-section h4 {
            border-bottom: 1px solid #eee;
            padding-bottom: 8px; /* تقليل المسافة الداخلية السفلية */
            margin-bottom: 10px; /* تقليل الهامش السفلي */
            font-weight: bold;
            color: #333;
            font-size: 1.1rem; /* تصغير حجم الخط */
        }
        .note-details p {
            font-size: 1rem; /* تصغير حجم الخط */
            line-height: 1.5; /* تقليل ارتفاع السطر */
            white-space: normal; /* تغيير من pre-wrap للحفاظ على تنسيق النص ولكن بدون مسافات زائدة */
            word-wrap: break-word; /* لضمان عدم تجاوز الكلمات الطويلة للحدود */
        }
        .print-footer {
            text-align: center;
            margin-top: 30px; /* تقليل الهامش العلوي */
            padding-top: 15px; /* تقليل المسافة الداخلية العلوية */
            border-top: 1px solid #eee;
            font-size: 0.8rem; /* تصغير حجم الخط */
            color: #777;
        }
        .status-badge {
            display: inline-block;
            padding: 3px 8px; /* تقليل المسافة الداخلية */
            border-radius: 3px;
            font-weight: bold;
            margin-top: 5px; /* تقليل الهامش العلوي */
            font-size: 0.8rem; /* تصغير حجم الخط */
        }
        .status-completed {
            background-color: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        .status-pending {
            background-color: #fff3cd;
            color: #856404;
            border: 1px solid #ffeaa7;
        }
        /* إخفاء الأزرار عند الطباعة */
        @media print {
            body {
                -webkit-print-color-adjust: exact;
            }
            .print-container {
                border: none;
                margin: 0;
                padding: 0;
                width: 100%;
            }
            .no-print {
                display: none;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <!-- أزرار التحكم التي ستختفي عند الطباعة -->
        <div class="text-center my-3 no-print">
            <button onclick="window.print();" class="btn btn-primary">طباعة الآن</button>
        </div>

        <!-- الحاوية الرئيسية للطباعة -->
        <div class="print-container">
            <!-- رأس الصفحة (اللوجو واسم الموقع) -->
            <div class="print-header">
                <!-- تم تحويل الصورة إلى Base64 لتقليل طلبات الشبكة -->
                <img src="https://github.com/adamtamer2022/image/blob/main/Logo.png?raw=true" alt="شعار المكتب">
                <h2>الشئون القانونية والادارية</h2>
                <p style="margin: 10px 0; color: #666;">نظام الملاحظات والمهام اليومية</p>
            </div>

            <!-- قسم تفاصيل الملاحظة -->
            <div class="note-section">
                <h4>تفاصيل الملاحظات/المهام</h4>
                <table class="table table-bordered">
                    <tbody>
                        <tr>
                            <th style="width: 25%;">تاريخ الملاحظات/المهام:</th>
                            <td><?php echo htmlspecialchars($note['note_date']); ?></td>
                        </tr>
                        <tr>
                            <th>عنوان الملاحظات/المهام:</th>
                            <td><?php echo htmlspecialchars($note['title']); ?></td>
                        </tr>
                        <tr>
                            <th>أضيفت بواسطة:</th>
                            <td><?php echo htmlspecialchars($note["added_by"]); ?></td>
                        </tr>
                        <tr>
                            <th>القائم بالعمل:</th>
                            <td><?php echo htmlspecialchars($note["performer"] ?? ''); ?></td>
                        </tr>
                        <tr>
    <th>المدينة:</th>
    <td><?php echo htmlspecialchars($note['city'] ?? 'غير محدد'); ?></td>
</tr>
                        <tr>
                            <th>حالة المهمة:</th>
                            <td>
                                <span class="status-badge <?php echo ($note['status'] === 'تم التنفيذ') ? 'status-completed' : 'status-pending'; ?>">
                                    <?php echo htmlspecialchars($note['status']); ?>
                                </span>
                            </td>
                        </tr>
                        <tr>
                            <th>تاريخ الإنشاء:</th>
                            <td><?php echo htmlspecialchars($note['created_at']); ?></td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- قسم نص الملاحظة -->
            <div class="note-section">
                <h4>نص الملاحظة / المهمة</h4>
                <div class="note-details bg-light p-3 rounded">
                    <p><?php echo nl2br(htmlspecialchars($note['note_content'])); ?></p>
                </div>
            </div>
            <!-- قسم توقيع القائم بالعمل -->
            <div class="signature-section" style="margin-top: 50px; text-align: center;">
                <p style="font-weight: bold; margin-bottom: 50px;">توقيع القائم بالعمل:</p>
                <p style="border-top: 1px solid #000; width: 300px; margin: 0 auto;"></p>
            </div>
            <!-- تذييل الصفحة -->
            <div class="print-footer">
                <p>تمت طباعة هذه الوثيقة في تاريخ: <?php echo date('Y-m-d h:i A'); ?></p>
                <p>نظام إدارة الملاحظات والمهام اليومية</p>
            </div>
        </div>
    </div>
</body>
</html>





