<?php
/**
 * API لتوفير بيانات مساحة التخزين للواجهة
 */

// تعيين headers للـ CORS والـ JSON
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// التعامل مع طلبات OPTIONS
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// تضمين ملف مراقبة المساحة
require_once 'storage_monitor.php';

try {
    // الحصول على معلومات المساحة الحالية
    $storageInfo = getCurrentStorageInfo();
    
    // الحصول على آخر سجل
    $lastLog = getLastStorageLog();
    
    // تجهيز البيانات للإرسال
    $response = array(
        'success' => true,
        'data' => array(
            'used_bytes' => $storageInfo['used_bytes'],
            'used_formatted' => $storageInfo['used_formatted'],
            'remaining_bytes' => $storageInfo['remaining_bytes'],
            'remaining_formatted' => $storageInfo['remaining_formatted'],
            'total_bytes' => $storageInfo['total_bytes'],
            'total_formatted' => $storageInfo['total_formatted'],
            'usage_percentage' => $storageInfo['usage_percentage'],
            'used_gb' => $storageInfo['used_gb'],
            'last_notification_gb' => getLastNotificationGB(),
            'updated_at' => date('Y-m-d H:i:s'),
            'status' => getStorageStatus($storageInfo['usage_percentage']),
            'next_notification_gb' => floor($storageInfo['used_gb']) + 1
        ),
        'timestamp' => time()
    );
    
    // حفظ المعلومات الجديدة
    saveStorageLog($storageInfo);
    
    echo json_encode($response, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    
} catch (Exception $e) {
    // في حالة حدوث خطأ
    $errorResponse = array(
        'success' => false,
        'error' => 'حدث خطأ في جلب بيانات المساحة',
        'message' => $e->getMessage(),
        'timestamp' => time()
    );
    
    http_response_code(500);
    echo json_encode($errorResponse, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
}

/**
 * دالة تحديد حالة المساحة
 */
function getStorageStatus($percentage) {
    if ($percentage >= 90) {
        return array(
            'level' => 'critical',
            'text' => 'حرج',
            'color' => '#f44336'
        );
    } elseif ($percentage >= 80) {
        return array(
            'level' => 'warning',
            'text' => 'تحذير',
            'color' => '#FF9800'
        );
    } elseif ($percentage >= 60) {
        return array(
            'level' => 'caution',
            'text' => 'انتباه',
            'color' => '#FFC107'
        );
    } else {
        return array(
            'level' => 'good',
            'text' => 'جيد',
            'color' => '#4CAF50'
        );
    }
}
?>

