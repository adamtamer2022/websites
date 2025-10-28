<?php
/**
 * نظام مراقبة مساحة التخزين لخادم InfinityFree
 * يراقب المساحة المستخدمة من 5 جيجا ويرسل إشعارات Telegram
 */

// إعدادات النظام
define('MAX_STORAGE_BYTES', 5 * 1024 * 1024 * 1024); // 5 جيجا بالبايت
define('STORAGE_LOG_FILE', __DIR__ . '/storage_log.json');
define('ROOT_PATH', $_SERVER['DOCUMENT_ROOT'] . '/main-files'); // مسار المجلد الرئيسي

/**
 * دالة حساب حجم مجلد بشكل تكراري
 */
function calculateDirectorySize($directory) {
    $size = 0;
    
    if (!is_dir($directory)) {
        return 0;
    }
    
    try {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS)
        );
        
        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $size += $file->getSize();
            }
        }
    } catch (Exception $e) {
        error_log("خطأ في حساب حجم المجلد: " . $e->getMessage());
        return 0;
    }
    
    return $size;
}

/**
 * دالة تحويل البايتات إلى وحدات قابلة للقراءة
 */
function formatBytes($bytes, $precision = 2) {
    $units = array('B', 'KB', 'MB', 'GB', 'TB');
    
    for ($i = 0; $bytes > 1024 && $i < count($units) - 1; $i++) {
        $bytes /= 1024;
    }
    
    return round($bytes, $precision) . ' ' . $units[$i];
}

/**
 * دالة الحصول على معلومات المساحة الحالية
 */
function getCurrentStorageInfo() {
    $usedBytes = calculateDirectorySize(ROOT_PATH);
    $remainingBytes = MAX_STORAGE_BYTES - $usedBytes;
    $usagePercentage = ($usedBytes / MAX_STORAGE_BYTES) * 100;
    
    return array(
        'used_bytes' => $usedBytes,
        'used_formatted' => formatBytes($usedBytes),
        'remaining_bytes' => max(0, $remainingBytes),
        'remaining_formatted' => formatBytes(max(0, $remainingBytes)),
        'total_bytes' => MAX_STORAGE_BYTES,
        'total_formatted' => formatBytes(MAX_STORAGE_BYTES),
        'usage_percentage' => round($usagePercentage, 2),
        'used_gb' => round($usedBytes / (1024 * 1024 * 1024), 2),
        'timestamp' => time()
    );
}

/**
 * دالة قراءة آخر حالة مسجلة
 */
function getLastStorageLog() {
    if (!file_exists(STORAGE_LOG_FILE)) {
        return null;
    }
    
    $content = file_get_contents(STORAGE_LOG_FILE);
    if ($content === false) {
        return null;
    }
    
    $data = json_decode($content, true);
    return $data ? $data : null;
}

/**
 * دالة حفظ حالة المساحة الحالية
 */
function saveStorageLog($storageInfo) {
    $logData = array(
        'storage_info' => $storageInfo,
        'last_notification_gb' => getLastNotificationGB(),
        'updated_at' => date('Y-m-d H:i:s')
    );
    
    return file_put_contents(STORAGE_LOG_FILE, json_encode($logData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
}

/**
 * دالة الحصول على آخر جيجا تم إرسال إشعار عنه
 */
function getLastNotificationGB() {
    $log = getLastStorageLog();
    return $log ? (isset($log['last_notification_gb']) ? $log['last_notification_gb'] : 0) : 0;
}

/**
 * دالة تحديث آخر جيجا تم إرسال إشعار عنه
 */
function updateLastNotificationGB($gb) {
    $log = getLastStorageLog();
    if (!$log) {
        $log = array();
    }
    
    $log['last_notification_gb'] = $gb;
    $log['updated_at'] = date('Y-m-d H:i:s');
    
    return file_put_contents(STORAGE_LOG_FILE, json_encode($log, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
}

/**
 * دالة التحقق من ضرورة إرسال إشعار
 */
function shouldSendNotification($currentGB) {
    $lastNotificationGB = getLastNotificationGB();
    $currentGBFloor = floor($currentGB);
    
    // إرسال إشعار إذا تجاوزنا جيجا جديد
    return $currentGBFloor > $lastNotificationGB;
}

/**
 * دالة إرسال رسالة Telegram (نفس الدالة الموجودة في الكود الأصلي)
 */
function sendTelegramMessage($message, $inline_keyboard = null) {
    // رابط Google Apps Script
    $webhookUrl = "https://script.google.com/macros/s/AKfycbxDWLEDyJ9cXSa0hrk74RWo3ZjS6m0-9pXoeNrJoJ43BBIYItya1TNFVfB6JV7p8U_4vw/exec";

    // تجهيز البيانات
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
    
    return $response;
}

/**
 * دالة إرسال إشعار مساحة التخزين
 */
function sendStorageNotification($storageInfo) {
    $usedGB = $storageInfo['used_gb'];
    $currentGBFloor = floor($usedGB);
    
    if (!shouldSendNotification($usedGB)) {
        return false;
    }
    
    // إنشاء رسالة الإشعار
    $message = "🚨 <b>تنبيه مساحة التخزين</b> 🚨\n\n";
    $message .= "📊 <b>تم تجاوز {$currentGBFloor} جيجابايت!</b>\n\n";
    $message .= "📈 <b>المساحة المستخدمة:</b> " . $storageInfo['used_formatted'] . " ({$storageInfo['usage_percentage']}%)\n";
    $message .= "📉 <b>المساحة المتبقية:</b> " . $storageInfo['remaining_formatted'] . "\n";
    $message .= "💾 <b>إجمالي المساحة:</b> " . $storageInfo['total_formatted'] . "\n\n";
    $message .= "⏰ <b>وقت الفحص:</b> " . date('Y-m-d H:i:s') . "\n";
    
    // إضافة شريط تقدم بصري
    $progressBar = createProgressBar($storageInfo['usage_percentage']);
    $message .= "\n📊 " . $progressBar;
    
    // إرسال الرسالة
    $result = sendTelegramMessage($message);
    
    if ($result) {
        // تحديث آخر إشعار تم إرساله
        updateLastNotificationGB($currentGBFloor);
        return true;
    }
    
    return false;
}

/**
 * دالة إنشاء شريط تقدم بصري
 */
function createProgressBar($percentage, $length = 10) {
    $filled = round(($percentage / 100) * $length);
    $empty = $length - $filled;
    
    $bar = str_repeat('█', $filled) . str_repeat('░', $empty);
    return $bar . " {$percentage}%";
}

/**
 * دالة المراقبة الرئيسية
 */
function monitorStorage() {
    try {
        // الحصول على معلومات المساحة الحالية
        $currentInfo = getCurrentStorageInfo();
        
        // حفظ المعلومات في السجل
        saveStorageLog($currentInfo);
        
        // التحقق من ضرورة إرسال إشعار
        if (shouldSendNotification($currentInfo['used_gb'])) {
            $notificationSent = sendStorageNotification($currentInfo);
            
            if ($notificationSent) {
                echo "تم إرسال إشعار للجيجا رقم " . floor($currentInfo['used_gb']) . "\n";
            } else {
                echo "فشل في إرسال الإشعار\n";
            }
        } else {
            echo "لا حاجة لإرسال إشعار. المساحة المستخدمة: " . $currentInfo['used_formatted'] . "\n";
        }
        
        return $currentInfo;
        
    } catch (Exception $e) {
        error_log("خطأ في مراقبة المساحة: " . $e->getMessage());
        return false;
    }
}

// إذا تم استدعاء الملف مباشرة، قم بتشغيل المراقبة
if (basename(__FILE__) == basename($_SERVER['SCRIPT_NAME'])) {
    echo "بدء مراقبة مساحة التخزين...\n";
    $result = monitorStorage();
    
    if ($result) {
        echo "تم الانتهاء من المراقبة بنجاح\n";
        echo "المساحة المستخدمة: " . $result['used_formatted'] . "\n";
        echo "المساحة المتبقية: " . $result['remaining_formatted'] . "\n";
    } else {
        echo "حدث خطأ أثناء المراقبة\n";
    }
}
?>

