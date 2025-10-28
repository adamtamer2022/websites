<?php
require_once 'config.php';
require_once 'telegram.php';
// معالجة رفع الملفات
$upload_message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['fileToUpload'])) {
    $file = $_FILES['fileToUpload'];
    
    if ($file['error'] === UPLOAD_ERR_OK) {
        $file_id = uniqid();
        $file_extension = pathinfo($file['name'], PATHINFO_EXTENSION);
        $stored_name = $file_id . '.' . $file_extension;
        $target_path = UPLOADS_PATH . '/' . $stored_name;
        
        if (move_uploaded_file($file['tmp_name'], $target_path)) {
            $files = get_files();
            $files[] = [
                'id' => $file_id,
                'name' => $file['name'],
                'stored_name' => $stored_name,
                'size' => $file['size'],
                'timestamp' => time(),
                'notes' => []
            ];
            save_files($files);
            $upload_message = 'تم رفع الملف بنجاح!';
            
            // إرسال إشعار تليجرام
            try {
                notifyFileUpload($file['name'], $file['size'], time());
            } catch (Exception $e) {
                // في حالة فشل إرسال الإشعار، لا نوقف العملية
                error_log("فشل في إرسال إشعار تليجرام: " . $e->getMessage());
            }
        } else {
            $upload_message = 'فشل في رفع الملف.';
        }
    } else {
        $upload_message = 'خطأ في رفع الملف.';
    }
}

// معالجة حذف الملفات
if (isset($_GET['delete']) && !empty($_GET['delete'])) {
    $file_id = $_GET['delete'];
    $files = get_files();
    
    foreach ($files as $index => $file) {
        if ($file['id'] === $file_id) {
            $file_path = UPLOADS_PATH . '/' . $file['stored_name'];
            if (file_exists($file_path)) {
                unlink($file_path);
            }
            
            // إرسال إشعار تليجرام قبل الحذف
            try {
                notifyFileDeleted($file['name'], time());
            } catch (Exception $e) {
                error_log("فشل في إرسال إشعار تليجرام: " . $e->getMessage());
            }
            
            unset($files[$index]);
            $files = array_values($files);
            save_files($files);
            header('Location: FileMng.php?deleted=1');
            exit;
        }
    }
}

// معالجة إضافة الملاحظات
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_note'])) {
    $file_id = $_POST['file_id'];
    $note_content = trim($_POST['note_content']);
    
    if (!empty($note_content)) {
        $files = get_files();
        foreach ($files as &$file) {
            if ($file['id'] === $file_id) {
                $note_id = uniqid();
                $file['notes'][] = [
                    'id' => $note_id,
                    'content' => $note_content,
                    'timestamp' => time()
                ];
                
                // إرسال إشعار تليجرام
                try {
                    notifyNoteAdded($file['name'], $note_content, time());
                } catch (Exception $e) {
                    error_log("فشل في إرسال إشعار تليجرام: " . $e->getMessage());
                }
                
                break;
            }
        }
        save_files($files);
        header('Location: FileMng.php?note_added=1');
        exit;
    }
}

// معالجة تعديل الملاحظات
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_note'])) {
    $file_id = $_POST['file_id'];
    $note_id = $_POST['note_id'];
    $note_content = trim($_POST['note_content']);
    
    if (!empty($note_content)) {
        $files = get_files();
        foreach ($files as &$file) {
            if ($file['id'] === $file_id) {
                foreach ($file['notes'] as &$note) {
                    if ($note['id'] === $note_id) {
                        $note['content'] = $note_content;
                        $note['edited_timestamp'] = time();
                        break;
                    }
                }
                break;
            }
        }
        save_files($files);
        header('Location: FileMng.php?note_edited=1');
        exit;
    }
}

// معالجة حذف الملاحظات
if (isset($_GET['delete_note']) && isset($_GET['file_id'])) {
    $file_id = $_GET['file_id'];
    $note_id = $_GET['delete_note'];
    
    $files = get_files();
    foreach ($files as &$file) {
        if ($file['id'] === $file_id) {
            foreach ($file['notes'] as $index => $note) {
                if ($note['id'] === $note_id) {
                    unset($file['notes'][$index]);
                    $file['notes'] = array_values($file['notes']);
                    break;
                }
            }
            break;
        }
    }
    save_files($files);
    header('Location: FileMng.php?note_deleted=1');
    exit;
}

$files = get_files();
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>مدير الملفات - مكتب المحاماة</title>
    <link rel="stylesheet" href="css/style.css">
</head>
<body>
    <div class="container">
        <header class="main-header">
            <h1>مدير الملفات</h1>
        </header>

        <main>
            <?php if ($upload_message): ?>
                <div class="message <?php echo strpos($upload_message, 'نجاح') !== false ? 'success' : 'error'; ?>">
                    <?php echo htmlspecialchars($upload_message); ?>
                </div>
            <?php endif; ?>

            <?php if (isset($_GET['deleted'])): ?>
                <div class="message success">تم حذف الملف بنجاح!</div>
            <?php endif; ?>

            <?php if (isset($_GET['note_added'])): ?>
                <div class="message success">تم إضافة الملاحظة بنجاح!</div>
            <?php endif; ?>

            <?php if (isset($_GET['note_edited'])): ?>
                <div class="message success">تم تعديل الملاحظة بنجاح!</div>
            <?php endif; ?>

            <?php if (isset($_GET['note_deleted'])): ?>
                <div class="message success">تم حذف الملاحظة بنجاح!</div>
            <?php endif; ?>

            <section class="upload-section">
                <h2>رفع ملف جديد</h2>
                <form method="POST" enctype="multipart/form-data">
                    <div class="form-group">
                        <label for="fileToUpload">اختر ملف:</label>
                        <input type="file" name="fileToUpload" id="fileToUpload" required>
                    </div>
                    <button type="submit" class="upload-btn">رفع الملف</button>
                </form>
            </section>

            <section class="files-section">
                <h2>الملفات المرفوعة (<?php echo count($files); ?> ملف)</h2>
                
                <?php if (empty($files)): ?>
                    <div class="no-files">
                        <p>لا توجد ملفات مرفوعة بعد.</p>
                        <p>استخدم النموذج أعلاه لرفع ملفك الأول.</p>
                    </div>
                <?php else: ?>
                    <div class="files-grid">
                        <?php foreach ($files as $file): ?>
                            <div class="file-card">
                                <div class="file-header">
                                    <h3><?php echo htmlspecialchars($file['name']); ?></h3>
                                    <div class="file-actions">
                                        <a href="view.php?id=<?php echo $file['id']; ?>" class="btn btn-view">معاينة</a>
                                        <a href="?delete=<?php echo $file['id']; ?>" 
                                           onclick="return confirm('هل أنت متأكد من حذف هذا الملف؟')" 
                                           class="btn btn-delete">حذف</a>
                                    </div>
                                </div>
                                
                                <div class="file-info">
                                    <p><strong>الحجم:</strong> <?php echo round($file['size'] / 1024, 2); ?> KB</p>
                                    <p><strong>تاريخ الرفع:</strong> <?php echo date('Y-m-d H:i:s', $file['timestamp']); ?></p>
                                </div>

                                <div class="file-notes">
                                    <h4>الملاحظات (<?php echo count($file['notes']); ?>):</h4>
                                    <?php if (!empty($file['notes'])): ?>
                                        <div class="notes-list">
                                            <?php foreach ($file['notes'] as $note): ?>
                                                <div class="note-item" id="note-<?php echo $note['id']; ?>">
                                                    <div class="note-content">
                                                        <p class="note-text"><?php echo nl2br(htmlspecialchars($note['content'])); ?></p>
                                                        <div class="note-meta">
                                                            <small><?php echo date('Y-m-d H:i', $note['timestamp']); ?></small>
                                                            <?php if (isset($note['edited_timestamp'])): ?>
                                                                <small class="edited">(تم التعديل: <?php echo date('Y-m-d H:i', $note['edited_timestamp']); ?>)</small>
                                                            <?php endif; ?>
                                                        </div>
                                                    </div>
                                                    <div class="note-actions">
                                                        <button onclick="editNote('<?php echo $note['id']; ?>', '<?php echo $file['id']; ?>')" class="btn btn-edit-note">تعديل</button>
                                                        <a href="?delete_note=<?php echo $note['id']; ?>&file_id=<?php echo $file['id']; ?>" 
                                                           onclick="return confirm('هل أنت متأكد من حذف هذه الملاحظة؟')" 
                                                           class="btn btn-delete-note">حذف</a>
                                                    </div>
                                                    
                                                    <!-- نموذج التعديل المخفي -->
                                                    <div class="edit-note-form" id="edit-form-<?php echo $note['id']; ?>" style="display: none;">
                                                        <form method="POST">
                                                            <input type="hidden" name="file_id" value="<?php echo $file['id']; ?>">
                                                            <input type="hidden" name="note_id" value="<?php echo $note['id']; ?>">
                                                            <textarea name="note_content" rows="3" required><?php echo htmlspecialchars($note['content']); ?></textarea>
                                                            <div class="edit-actions">
                                                                <button type="submit" name="edit_note" class="btn btn-save">حفظ</button>
                                                                <button type="button" onclick="cancelEdit('<?php echo $note['id']; ?>')" class="btn btn-cancel">إلغاء</button>
                                                            </div>
                                                        </form>
                                                    </div>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php else: ?>
                                        <p class="no-notes">لا توجد ملاحظات</p>
                                    <?php endif; ?>
                                    
                                    <form method="POST" class="add-note-form">
                                        <input type="hidden" name="file_id" value="<?php echo $file['id']; ?>">
                                        <textarea name="note_content" placeholder="أضف ملاحظة جديدة..." rows="3" required></textarea>
                                        <button type="submit" name="add_note" class="btn btn-note">إضافة ملاحظة</button>
                                    </form>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>
        </main>
    </div>

    <script>
    function editNote(noteId, fileId) {
        // إخفاء محتوى الملاحظة وإظهار نموذج التعديل
        document.getElementById('note-' + noteId).querySelector('.note-content').style.display = 'none';
        document.getElementById('note-' + noteId).querySelector('.note-actions').style.display = 'none';
        document.getElementById('edit-form-' + noteId).style.display = 'block';
    }

    function cancelEdit(noteId) {
        // إظهار محتوى الملاحظة وإخفاء نموذج التعديل
        document.getElementById('note-' + noteId).querySelector('.note-content').style.display = 'block';
        document.getElementById('note-' + noteId).querySelector('.note-actions').style.display = 'block';
        document.getElementById('edit-form-' + noteId).style.display = 'none';
    }
    </script>
</body>
</html>

