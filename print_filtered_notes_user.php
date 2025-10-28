<?php
// إعدادات الاتصال بقاعدة البيانات
$db_file = 'daily_notes.db';

// استقبال معايير الفلترة من الـ URL
$search_query = isset($_GET['search']) ? trim($_GET['search']) : '';
$status_filter = isset($_GET['status']) ? $_GET['status'] : '';
$performer_filter = isset($_GET['performer']) ? $_GET['performer'] : '';
$date_from = isset($_GET['date_from']) ? $_GET['date_from'] : '';
$date_to = isset($_GET['date_to']) ? $_GET['date_to'] : '';
$city_filter = isset($_GET['city']) ? $_GET['city'] : '';

// جلب الملاحظات المفلترة من قاعدة البيانات
$notes = [];
try {
    $pdo = new PDO('sqlite:' . $db_file);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // بناء الاستعلام مع شروط البحث (نفس المنطق من daily_notes_admin.php)
    $sql = "SELECT n.*, COUNT(f.id) as file_count
            FROM daily_notes n
            LEFT JOIN note_files f ON n.id = f.note_id
            WHERE (n.performer LIKE '%طاهر%' OR n.performer LIKE '%الفحام%')";
            // إضافة فلتر القائم بالعمل
if (!empty($performer_filter)) {
    $sql .= " AND n.performer LIKE :performer";
    $params[':performer'] = '%' . $performer_filter . '%';
}

    $params = [];
    
    // إضافة شرط البحث في النص والعنوان
    if (!empty($search_query)) {
        $sql .= " AND (n.title LIKE :search OR n.note_content LIKE :search)";
        $params[':search'] = '%' . $search_query . '%';
    }
    
    // إضافة فلتر الحالة
    if (!empty($status_filter)) {
        $sql .= " AND n.status = :status";
        $params[':status'] = $status_filter;
    }
    
    // إضافة فلتر القائم بالعمل
    if (!empty($performer_filter)) {
        $sql .= " AND n.performer LIKE :performer";
        $params[':performer'] = '%' . $performer_filter . '%';
    }
    // إضافة فلتر المدينة
if (!empty($city_filter)) {
    $sql .= " AND n.city = :city";
    $params[':city'] = $city_filter;
}
    
    // إضافة فلتر التاريخ من
    if (!empty($date_from)) {
        $sql .= " AND n.note_date >= :date_from";
        $params[':date_from'] = $date_from;
    }
    
    // إضافة فلتر التاريخ إلى
    if (!empty($date_to)) {
        $sql .= " AND n.note_date <= :date_to";
        $params[':date_to'] = $date_to;
    }
    
    $sql .= " GROUP BY n.id ORDER BY n.note_date DESC, n.id DESC";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $notes = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
} catch (PDOException $e) {
    die("خطأ في جلب بيانات الملاحظات: " . $e->getMessage());
}

// إذا لم يتم العثور على أي ملاحظات
if (empty($notes)) {
    die('لا توجد ملاحظات تطابق معايير البحث المحددة.');
}

// حساب إحصائيات سريعة
$total_notes = count($notes);
$completed_notes = count(array_filter($notes, function($note) { return $note['status'] === 'تم التنفيذ'; }));
$pending_notes = $total_notes - $completed_notes;
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>طباعة الملاحظات المفلترة</title>
    <style>
        /* --- أنماط Bootstrap الأساسية المدمجة --- */
        :root { --bs-body-font-family: system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", "Noto Sans", "Liberation Sans", Arial, sans-serif, "Apple Color Emoji", "Segoe UI Emoji", "Segoe UI Symbol", "Noto Color Emoji"; --bs-body-font-size: 1rem; --bs-body-font-weight: 400; --bs-body-line-height: 1.5; --bs-body-color: #212529; --bs-body-bg: #fff; }
        *, *::before, *::after { box-sizing: border-box; }
        body { margin: 0; font-family: var(--bs-body-font-family); font-size: var(--bs-body-font-size); font-weight: var(--bs-body-font-weight); line-height: var(--bs-body-line-height); color: var(--bs-body-color); text-align: var(--bs-body-text-align); background-color: var(--bs-body-bg); -webkit-text-size-adjust: 100%; -webkit-tap-highlight-color: rgba(0, 0, 0, 0); }
        h2, h4, h5 { margin-top: 0; margin-bottom: 0.5rem; font-weight: 500; line-height: 1.2; }
        h2 { font-size: calc(1.325rem + 0.9vw); }
        h4 { font-size: calc(1.275rem + 0.3vw); }
        h5 { font-size: 1.25rem; }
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
            font-family: 'Arial', sans-serif;
        }
        .print-container {
            max-width: 800px; /* تقليل العرض الأقصى */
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
        .filter-summary {
            background-color: #f8f9fa;
            padding: 10px; /* تقليل المسافة الداخلية */
            border-radius: 5px;
            margin-bottom: 20px; /* تقليل الهامش السفلي */
            border: 1px solid #dee2e6;
        }
        .filter-summary h5 {
            margin-bottom: 8px;
            color: #495057;
            font-size: 1rem; /* تصغير حجم الخط */
        }
        .filter-item {
            display: inline-block;
            background-color: #007bff;
            color: white;
            padding: 2px 6px; /* تقليل المسافة الداخلية */
            border-radius: 3px;
            margin: 1px; /* تقليل الهامش */
            font-size: 0.8rem; /* تصغير حجم الخط */
        }
        .stats-summary {
            background-color: #e9ecef;
            padding: 10px; /* تقليل المسافة الداخلية */
            border-radius: 5px;
            margin-bottom: 20px; /* تقليل الهامش السفلي */
            text-align: center;
        }
        .stats-item {
            display: inline-block;
            margin: 0 10px; /* تقليل الهامش */
            font-weight: bold;
            font-size: 0.9rem; /* تصغير حجم الخط */
        }
        .note-item {
            border: 1px solid #dee2e6;
            border-radius: 5px;
            margin-bottom: 15px; /* تقليل الهامش السفلي */
            padding: 10px; /* تقليل المسافة الداخلية */
            page-break-inside: avoid;
        }
        .note-header {
            border-bottom: 1px solid #eee;
            padding-bottom: 8px; /* تقليل المسافة الداخلية السفلية */
            margin-bottom: 10px; /* تقليل الهامش السفلي */
        }
        .note-title {
            font-weight: bold;
            font-size: 1rem; /* تصغير حجم الخط */
            color: #333;
        }
        .note-meta {
            font-size: 0.8rem; /* تصغير حجم الخط */
            color: #666;
            margin-top: 3px;
        }
        .note-content {
            line-height: 1.4; /* تقليل ارتفاع السطر */
            white-space: normal; /* تغيير من pre-wrap للحفاظ على تنسيق النص ولكن بدون مسافات زائدة */
            word-wrap: break-word; /* لضمان عدم تجاوز الكلمات الطويلة للحدود */
            margin-bottom: 8px;
            font-size: 0.9rem; /* تصغير حجم الخط */
        }
        .status-badge {
            display: inline-block;
            padding: 2px 6px; /* تقليل المسافة الداخلية */
            border-radius: 3px;
            font-weight: bold;
            font-size: 0.7rem; /* تصغير حجم الخط */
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
        .note-completed {
            opacity: 0.7;
        }
        .note-completed .note-title,
        .note-completed .note-content {
            text-decoration: line-through;
        }
        .print-footer {
            text-align: center;
            margin-top: 30px; /* تقليل الهامش العلوي */
            padding-top: 15px; /* تقليل المسافة الداخلية العلوية */
            border-top: 1px solid #eee;
            font-size: 0.8rem; /* تصغير حجم الخط */
            color: #777;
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
            .note-item {
                page-break-inside: avoid;
                break-inside: avoid;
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
            <!-- رأس الصفحة -->
            <div class="print-header">
                <img src="https://github.com/adamtamer2022/image/blob/main/Logo.png?raw=true" alt="شعار المكتب">
                <h2>الشئون القانونية والادارية</h2>
                <p style="margin: 10px 0; color: #666;">تقرير الملاحظات والمهام المفلترة</p>
            </div>

            <!-- ملخص معايير الفلترة -->
            <?php if (!empty($search_query) || !empty($status_filter) || !empty($performer_filter) || !empty($date_from) || !empty($date_to)): ?>
            <div class="filter-summary">
                <h5>معايير البحث والفلترة المطبقة:</h5>
                <?php if (!empty($search_query)): ?>
                    <span class="filter-item">البحث: "<?php echo htmlspecialchars($search_query); ?>"</span>
                <?php endif; ?>
                <?php if (!empty($status_filter)): ?>
                    <span class="filter-item">الحالة: <?php echo htmlspecialchars($status_filter); ?></span>
                <?php endif; ?>
                <?php if (!empty($performer_filter)): ?>
                    <span class="filter-item">القائم بالعمل: <?php echo htmlspecialchars($performer_filter); ?></span>
                <?php endif; ?>
<?php if (!empty($city_filter)): ?>
    <span class="badge bg-info">المدينة: <?php echo htmlspecialchars($city_filter); ?></span>
<?php endif; ?>
                <?php if (!empty($date_from)): ?>
                    <span class="filter-item">من تاريخ: <?php echo htmlspecialchars($date_from); ?></span>
                <?php endif; ?>
                <?php if (!empty($date_to)): ?>
                    <span class="filter-item">إلى تاريخ: <?php echo htmlspecialchars($date_to); ?></span>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <!-- ملخص الإحصائيات -->
            <div class="stats-summary">
                <div class="stats-item">إجمالي الملاحظات: <span style="color: #007bff;"><?php echo $total_notes; ?></span></div>
                <div class="stats-item">مكتملة: <span style="color: #28a745;"><?php echo $completed_notes; ?></span></div>
                <div class="stats-item">قيد التنفيذ: <span style="color: #ffc107;"><?php echo $pending_notes; ?></span></div>
            </div>

            <!-- قائمة الملاحظات -->
            <div class="notes-list">
                <?php foreach ($notes as $index => $note): ?>
                    <div class="note-item <?php echo $note['status'] === 'تم التنفيذ' ? 'note-completed' : ''; ?>">
                        <div class="note-header">
                            <div class="note-title"><?php echo ($index + 1) . '. ' . htmlspecialchars($note['title']); ?></div>
                            <div class="note-meta">
                                <strong>التاريخ:</strong> <?php echo htmlspecialchars($note['note_date']); ?> |
                                <strong>أضيفت بواسطة:</strong> <?php echo htmlspecialchars($note['added_by']); ?> |
                                <strong>القائم بالعمل:</strong> <?php echo htmlspecialchars($note['performer'] ?? 'غير محدد'); ?> |
                                <strong>المدينة:</strong> <?php echo htmlspecialchars($note['city'] ?? 'غير محدد'); ?> |
                                <strong>تاريخ الإنشاء:</strong> <?php echo htmlspecialchars($note['created_at']); ?>
                                <span class="status-badge <?php echo ($note['status'] === 'تم التنفيذ') ? 'status-completed' : 'status-pending'; ?>">
                                    <?php echo htmlspecialchars($note['status']); ?>
                                </span>
                                <?php if ($note['file_count'] > 0): ?>
                                    | <strong>الملفات المرفقة:</strong> <?php echo $note['file_count']; ?> ملف(ات)
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="note-content"><?php echo nl2br(htmlspecialchars($note['note_content'])); ?></div>
                    </div>
                <?php endforeach; ?>
            </div>

            <!-- تذييل الصفحة -->
            <div class="print-footer">
                <p>تمت طباعة هذا التقرير في تاريخ: <?php echo date('Y-m-d h:i A'); ?></p>
                <p>نظام إدارة الملاحظات والمهام اليومية</p>
                <p>إجمالي الملاحظات المعروضة: <?php echo $total_notes; ?> ملاحظة</p>
            </div>
        </div>
    </div>
</body>
</html>

