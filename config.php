<?php
// إعدادات النظام الأساسية
define("BASE_PATH", dirname(__FILE__));
define("DB_PATH", BASE_PATH . "/db");
define("UPLOADS_PATH", BASE_PATH . "/uploads");

// دوال قاعدة البيانات الأساسية
function read_json_file($filename) {
    if (!file_exists($filename)) {
        return [];
    }
    $content = file_get_contents($filename);
    $data = json_decode($content, true);
    return $data ? $data : [];
}

function write_json_file($filename, $data) {
    $dir = dirname($filename);
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    return file_put_contents($filename, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
}

function get_files() {
    return read_json_file(DB_PATH . "/files.json");
}

function save_files($files) {
    return write_json_file(DB_PATH . "/files.json", $files);
}

?>

