<?php
require_once 'config.php';
require_once 'telegram.php';

// سكريبت إرسال التقرير اليومي
// يمكن تشغيله عبر cron job أو يدوياً

echo "إرسال التقرير اليومي...\n";

try {
    $response = sendDailyReport();
    echo "تم إرسال التقرير بنجاح!\n";
    echo "استجابة الخادم: " . $response . "\n";
} catch (Exception $e) {
    echo "فشل في إرسال التقرير: " . $e->getMessage() . "\n";
}

echo "انتهى السكريبت.\n";
?>

