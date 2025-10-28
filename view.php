<?php
require_once 'config.php';

$file_id = $_GET['id'] ?? null;
$files = get_files();
$current_file = null;

if ($file_id) {
    foreach ($files as $file) {
        if ($file['id'] === $file_id) {
            $current_file = $file;
            break;
        }
    }
}

if (!$current_file) {
    // Display a message if the file is not found
    echo '<!DOCTYPE html><html lang="ar" dir="rtl"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>خطأ</title><link rel="stylesheet" href="css/style.css"></head><body><div class="container"><header class="view-header"><h1>خطأ</h1><a href="index.php" class="btn btn-back">العودة إلى قائمة الملفات</a></header><main><div class="message error">الملف المطلوب غير موجود.</div></main></div></body></html>';
    exit;
}

$file_path = 'uploads/' . $current_file['stored_name'];
$file_extension = strtolower(pathinfo($current_file['name'], PATHINFO_EXTENSION));

// تحديد نوع الملف للمعاينة
$image_extensions = ['jpg', 'jpeg', 'png', 'gif', 'bmp', 'webp'];
$text_extensions = ['txt', 'php', 'html', 'css', 'js', 'json', 'xml', 'csv'];
$pdf_extensions = ['pdf'];

$is_image = in_array($file_extension, $image_extensions);
$is_text = in_array($file_extension, $text_extensions);
$is_pdf = in_array($file_extension, $pdf_extensions);
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>معاينة الملف - <?php echo htmlspecialchars($current_file['name']); ?></title>
    <link rel="stylesheet" href="css/style.css">
</head>
<body>
    <div class="container">
        <header class="view-header">
            <h1>معاينة الملف</h1>
            <a href="FileMng.php" class="btn btn-back">العودة إلى قائمة الملفات</a>
        </header>

        <main>
            <div class="file-details">
                <h2><?php echo htmlspecialchars($current_file['name']); ?></h2>
                <div class="file-meta">
                    <p><strong>الحجم:</strong> <?php echo round($current_file['size'] / 1024, 2); ?> KB</p>
                    <p><strong>تاريخ الرفع:</strong> <?php echo date('Y-m-d H:i:s', $current_file['timestamp']); ?></p>
                    <a href="<?php echo $file_path; ?>" download="<?php echo $current_file['name']; ?>" 
                       class="btn btn-download">تحميل الملف</a>
                </div>
            </div>

            <div class="file-preview">
                <?php if ($is_image): ?>
                    <h3>معاينة الصورة:</h3>
                    <div class="image-preview">
                        <img src="<?php echo $file_path; ?>" alt="<?php echo htmlspecialchars($current_file['name']); ?>">
                    </div>
                
                <?php elseif ($is_text): ?>
                    <h3>معاينة النص:</h3>
                    <div class="text-preview">
                        <?php
                        if (file_exists($file_path)) {
                            $content = file_get_contents($file_path);
                            echo '<pre>' . htmlspecialchars($content) . '</pre>';
                        } else {
                            echo '<p>لا يمكن قراءة محتوى الملف.</p>';
                        }
                        ?>
                    </div>
                
                <?php elseif ($is_pdf): ?>
                    <h3>معاينة PDF:</h3>
                    <div class="pdf-preview">
                        <?php
                        // إنشاء رابط كامل للملف
                        $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http';
                        $host = $_SERVER['HTTP_HOST'];
                        $script_path = dirname($_SERVER['SCRIPT_NAME']);
                        $file_url = $protocol . '://' . $host . $script_path . '/' . $file_path;
                        ?>
                        <iframe src="https://docs.google.com/viewer?embedded=true&hl=ar&url=<?php echo urlencode($file_url); ?>" 
                                frameborder="0" 
                                style="width:100%;min-height:600px;border:1px solid #ddd;">
                        </iframe>
                        <p style="margin-top: 10px; font-size: 14px; color: #666;">
                            إذا لم تظهر المعاينة، يمكنك 
                            <a href="<?php echo $file_path; ?>" target="_blank" style="color: #007cba;">فتح الملف في نافذة جديدة</a>
                        </p>
                    </div>
                
                <?php else: ?>
                    <h3>معاينة غير متاحة</h3>
                    <p>لا يمكن معاينة هذا النوع من الملفات. يمكنك تحميل الملف لعرضه.</p>
                <?php endif; ?>
            </div>

            <div class="file-notes-section">
                <h3>الملاحظات (<?php echo count($current_file['notes']); ?>):</h3>
                <?php if (!empty($current_file['notes'])): ?>
                    <div class="notes-display">
                        <?php foreach ($current_file['notes'] as $note): ?>
                            <div class="note-display">
                                <p><?php echo nl2br(htmlspecialchars($note['content'])); ?></p>
                                <small>تاريخ الإضافة: <?php echo date('Y-m-d H:i:s', $note['timestamp']); ?></small>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p class="no-notes">لا توجد ملاحظات لهذا الملف.</p>
                <?php endif; ?>
            </div>
        </main>
    </div>
</body>
</html>

