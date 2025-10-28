<?php
// دالة إرسال رسائل تليجرام
function sendTelegramMessage($message, $inline_keyboard = null) {
    // !!! الصق رابط Google Apps Script الذي نسخته هنا !!!
    $webhookUrl = "https://script.google.com/macros/s/AKfycbyPw1Ub0chrL2kxqW9hi24HHgCCuEbFrXtF6adB63vVHYp-1O7z81H_nEcCq3KIfKkI9Q/exec";
    
    // تجهيز البيانات لإرسالها إلى سكريبت جوجل
    $data = [
        'message' => $message,
        'keyboard' => $inline_keyboard // أرسل الأزرار كما هي
    ];

    $post_fields = json_encode($data);

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $webhookUrl);
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $post_fields);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, array('Content-Type: application/json'));
    
    // تنفيذ الاتصال بالسكريبت
    $response = curl_exec($ch);
    
    // يمكنك تسجيل الاستجابة من السكريبت للتأكد من نجاح العملية
    // file_put_contents('google_script_log.txt', $response . "\n", FILE_APPEND);
    
    curl_close($ch);
    
    return $response;
}

// دالة إرسال إشعار عند رفع ملف جديد
function notifyFileUpload($fileName, $fileSize, $uploadTime) {
    $message = "📁 تم رفع ملف جديد!\n\n";
    $message .= "📄 اسم الملف: " . $fileName . "\n";
    $message .= "📊 حجم الملف: " . round($fileSize / 1024, 2) . " KB\n";
    $message .= "🕐 وقت الرفع: " . date('Y-m-d H:i:s', $uploadTime) . "\n";
    
    return sendTelegramMessage($message);
}

// دالة إرسال إشعار عند إضافة ملاحظة
function notifyNoteAdded($fileName, $noteContent, $addTime) {
    $message = "📝 تم إضافة ملاحظة جديدة!\n\n";
    $message .= "📄 الملف: " . $fileName . "\n";
    $message .= "💬 الملاحظة: " . $noteContent . "\n";
    $message .= "🕐 وقت الإضافة: " . date('Y-m-d H:i:s', $addTime) . "\n";
    
    return sendTelegramMessage($message);
}

// دالة إرسال إشعار عند حذف ملف
function notifyFileDeleted($fileName, $deleteTime) {
    $message = "🗑️ تم حذف ملف!\n\n";
    $message .= "📄 اسم الملف: " . $fileName . "\n";
    $message .= "🕐 وقت الحذف: " . date('Y-m-d H:i:s', $deleteTime) . "\n";
    
    return sendTelegramMessage($message);
}

// دالة إرسال تقرير يومي
function sendDailyReport() {
    $files = get_files();
    $totalFiles = count($files);
    $totalSize = 0;
    $todayFiles = 0;
    $today = date('Y-m-d');
    
    foreach ($files as $file) {
        $totalSize += $file['size'];
        if (date('Y-m-d', $file['timestamp']) === $today) {
            $todayFiles++;
        }
    }
    
    $message = "📊 التقرير اليومي لمدير الملفات\n\n";
    $message .= "📁 إجمالي الملفات: " . $totalFiles . "\n";
    $message .= "📄 ملفات اليوم: " . $todayFiles . "\n";
    $message .= "💾 إجمالي المساحة: " . round($totalSize / (1024 * 1024), 2) . " MB\n";
    $message .= "📅 التاريخ: " . date('Y-m-d H:i:s') . "\n";
    
    return sendTelegramMessage($message);
}
?>

