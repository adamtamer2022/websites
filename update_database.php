<?php
/**
 * سكريبت تحديث قاعدة البيانات - إضافة عمود المدينة
 * يجب تشغيل هذا الملف مرة واحدة فقط لإضافة عمود المدينة إلى الجدول
 */

// إعدادات قاعدة البيانات
$db_file = 'daily_notes.db';

echo "<h2>سكريبت تحديث قاعدة البيانات</h2>";
echo "<p>جاري إضافة عمود المدينة إلى جدول daily_notes...</p>";

try {
    // الاتصال بقاعدة البيانات
    $pdo = new PDO('sqlite:' . $db_file);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    echo "<p>✅ تم الاتصال بقاعدة البيانات بنجاح</p>";
    
    // التحقق من وجود عمود المدينة
    $stmt = $pdo->query("PRAGMA table_info(daily_notes)");
    $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $cityColumnExists = false;
    foreach ($columns as $column) {
        if ($column['name'] === 'city') {
            $cityColumnExists = true;
            break;
        }
    }
    
    if ($cityColumnExists) {
        echo "<p>⚠️ عمود المدينة موجود بالفعل في الجدول</p>";
    } else {
        // إضافة عمود المدينة
        $pdo->exec("ALTER TABLE daily_notes ADD COLUMN city TEXT DEFAULT 'الإسكندرية'");
        echo "<p>✅ تم إضافة عمود المدينة بنجاح</p>";
        echo "<p>📍 القيمة الافتراضية للمدينة: الإسكندرية</p>";
    }
    
    // عرض الخيارات المتاحة للمدن
    echo "<div style='background-color: #f8f9fa; padding: 15px; border-radius: 5px; margin: 20px 0;'>";
    echo "<h3>خيارات المدن المتاحة:</h3>";
    echo "<ul>";
    echo "<li><strong>الإسكندرية</strong> (القيمة الافتراضية)</li>";
    echo "<li><strong>القاهرة</strong></li>";
    echo "<li><strong>أخرى</strong></li>";
    echo "</ul>";
    echo "</div>";
    
    // عرض إحصائيات الجدول
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM daily_notes");
    $total = $stmt->fetch(PDO::FETCH_ASSOC)['total'];
    
    echo "<div style='background-color: #e9ecef; padding: 15px; border-radius: 5px; margin: 20px 0;'>";
    echo "<h3>إحصائيات الجدول:</h3>";
    echo "<p>إجمالي الملاحظات في الجدول: <strong>{$total}</strong></p>";
    
    if ($total > 0) {
        // عرض توزيع المدن
        $stmt = $pdo->query("SELECT city, COUNT(*) as count FROM daily_notes GROUP BY city");
        $cities = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        echo "<p>توزيع الملاحظات حسب المدينة:</p>";
        echo "<ul>";
        foreach ($cities as $city) {
            $cityName = $city['city'] ?? 'غير محدد';
            echo "<li>{$cityName}: {$city['count']} ملاحظة</li>";
        }
        echo "</ul>";
    }
    echo "</div>";
    
    // عرض بنية الجدول المحدثة
    echo "<div style='background-color: #d4edda; padding: 15px; border-radius: 5px; margin: 20px 0;'>";
    echo "<h3>بنية الجدول المحدثة:</h3>";
    $stmt = $pdo->query("PRAGMA table_info(daily_notes)");
    $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
    echo "<tr><th>اسم العمود</th><th>نوع البيانات</th><th>قيمة افتراضية</th></tr>";
    foreach ($columns as $column) {
        $defaultValue = $column['dflt_value'] ?? 'لا يوجد';
        echo "<tr>";
        echo "<td>{$column['name']}</td>";
        echo "<td>{$column['type']}</td>";
        echo "<td>{$defaultValue}</td>";
        echo "</tr>";
    }
    echo "</table>";
    echo "</div>";
    
    echo "<div style='background-color: #d1ecf1; padding: 15px; border-radius: 5px; margin: 20px 0;'>";
    echo "<h3>الخطوات التالية:</h3>";
    echo "<ol>";
    echo "<li>تم تحديث قاعدة البيانات بنجاح ✅</li>";
    echo "<li>يمكنك الآن تطبيق التعديلات على ملفات PHP من ملف التعديلات الشامل</li>";
    echo "<li>تأكد من اختبار جميع الوظائف بعد التطبيق</li>";
    echo "<li><strong>لا تقم بتشغيل هذا السكريبت مرة أخرى</strong> - يجب تشغيله مرة واحدة فقط</li>";
    echo "</ol>";
    echo "</div>";
    
    echo "<p style='color: green; font-weight: bold;'>🎉 تم تحديث قاعدة البيانات بنجاح!</p>";
    
} catch (PDOException $e) {
    echo "<p style='color: red;'>❌ حدث خطأ: " . $e->getMessage() . "</p>";
    echo "<p>تأكد من وجود ملف قاعدة البيانات 'daily_notes.db' في نفس مجلد هذا السكريبت</p>";
}

// إضافة زر للعودة إلى الصفحة الرئيسية
echo "<div style='margin-top: 30px; text-align: center;'>";
echo "<a href='daily_notes_admin.php' style='background-color: #007bff; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px;'>العودة إلى صفحة الإدارة</a>";
echo "</div>";
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تحديث قاعدة البيانات</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            margin: 20px;
            background-color: #f8f9fa;
        }
        .container {
            max-width: 800px;
            margin: 0 auto;
            background-color: white;
            padding: 20px;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        h2, h3 {
            color: #333;
        }
        table {
            margin: 10px 0;
        }
        th, td {
            padding: 8px 12px;
            text-align: right;
        }
        th {
            background-color: #f1f1f1;
        }
    </style>
</head>
<body>
    <div class="container">
        <!-- المحتوى يتم عرضه بواسطة PHP أعلاه -->
    </div>
</body>
</html>

