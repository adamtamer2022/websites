<?php
// هذا الملف يحتوي فقط على دالة إرسال الإشعارات

function sendTelegramMessage($message, $inline_keyboard = null) {
    // !!! رابط Google Apps Script الخاص بك !!!
    $webhookUrl = "https://script.google.com/macros/s/AKfycbw2ujJKJK5Sv4OOZt9sq2e05OD3aTFcqN3JyxFpV4DpSb0vFK1L4zMrDoNkAty9XGtK/exec";

    $data = [
        'message' => $message,
        'keyboard' => $inline_keyboard
    ];

    $post_fields = json_encode($data );

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $webhookUrl);
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $post_fields);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, array('Content-Type: application/json'));
    
    $response = curl_exec($ch);
    curl_close($ch);
}
?>
