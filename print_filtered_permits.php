<?php
session_start();

// التحقق من تسجيل الدخول
if (!isset($_SESSION['full_name'])) {
    header('Location: login.php');
    exit();
}

$current_user = $_SESSION['full_name'];

// إعدادات الاتصال بقاعدة البيانات
$db_file = 'mission_permits.db';

// استقبال معايير الفلترة من الـ URL
$search_query = isset($_GET['search']) ? trim($_GET['search']) : '';
$status_filter = isset($_GET['status']) ? $_GET['status'] : '';
$mission_type_filter = isset($_GET['mission_type']) ? $_GET['mission_type'] : '';
$destination_filter = isset($_GET['destination']) ? $_GET['destination'] : '';
$date_from = isset($_GET['date_from']) ? $_GET['date_from'] : '';
$date_to = isset($_GET['date_to']) ? $_GET['date_to'] : '';
$created_by_filter = isset($_GET['created_by']) ? $_GET['created_by'] : '';

// جلب التصاريح المفلترة من قاعدة البيانات
$permits = [];
try {
    $pdo = new PDO('sqlite:' . $db_file);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // بناء الاستعلام مع شروط البحث
    $sql = "SELECT * FROM mission_permits WHERE 1=1";
    $params = [];
    
    // إضافة شرط البحث في الاسم ونوع المأمورية والوجهة
    if (!empty($search_query)) {
        $sql .= " AND (name LIKE :search OR mission_type LIKE :search OR mission_destination LIKE :search)";
        $params[':search'] = '%' . $search_query . '%';
    }
    
    // إضافة فلتر الحالة
    if (!empty($status_filter)) {
        $sql .= " AND status = :status";
        $params[':status'] = $status_filter;
    }
    
    // إضافة فلتر نوع المأمورية
    if (!empty($mission_type_filter)) {
        $sql .= " AND mission_type LIKE :mission_type";
        $params[':mission_type'] = '%' . $mission_type_filter . '%';
    }
    
    // إضافة فلتر الوجهة
    if (!empty($destination_filter)) {
        $sql .= " AND mission_destination LIKE :destination";
        $params[':destination'] = '%' . $destination_filter . '%';
    }
    
    // إضافة فلتر من أنشأ بواسطة
    if (!empty($created_by_filter)) {
        $sql .= " AND created_by = :created_by";
        $params[':created_by'] = $created_by_filter;
    }
    
    // إضافة فلتر التاريخ من
    if (!empty($date_from)) {
        $sql .= " AND start_date >= :date_from";
        $params[':date_from'] = $date_from;
    }
    
    // إضافة فلتر التاريخ إلى
    if (!empty($date_to)) {
        $sql .= " AND start_date <= :date_to";
        $params[':date_to'] = $date_to;
    }
    
    $sql .= " ORDER BY created_at DESC";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $permits = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
} catch (PDOException $e) {
    die("خطأ في جلب بيانات التصاريح: " . $e->getMessage());
}

// إذا لم يتم العثور على أي تصاريح
if (empty($permits)) {
    die('لا توجد تصاريح تطابق معايير البحث المحددة.');
}

// حساب إحصائيات سريعة
$total_permits = count($permits);
$completed_permits = count(array_filter($permits, function($permit) { return $permit['status'] === 'تم التنفيذ'; }));
$pending_permits = $total_permits - $completed_permits;

// حساب إجمالي قيمة المأمورات
$total_mission_value = 0;
foreach ($permits as $permit) {
    $total_mission_value += floatval($permit['mission_value']);
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>طباعة تصاريح المأمورية المفلترة</title>
    <style>
        :root { 
            --bs-body-font-family: 'Arial', sans-serif;
            --bs-body-font-size: 1rem; 
            --bs-body-font-weight: 400; 
            --bs-body-line-height: 1.5; 
            --bs-body-color: #212529; 
            --bs-body-bg: #fff; 
        }
        
        *, *::before, *::after { box-sizing: border-box; }
        
        body { 
            margin: 0; 
            font-family: var(--bs-body-font-family); 
            font-size: var(--bs-body-font-size); 
            font-weight: var(--bs-body-font-weight); 
            line-height: var(--bs-body-line-height); 
            color: var(--bs-body-color); 
            background-color: var(--bs-body-bg); 
        }
        
        h2, h4, h5 { 
            margin-top: 0; 
            margin-bottom: 0.5rem; 
            font-weight: 500; 
            line-height: 1.2; 
        }
        
        h2 { font-size: calc(1.325rem + 0.9vw); }
        h4 { font-size: calc(1.275rem + 0.3vw); }
        h5 { font-size: 1.25rem; }
        
        p { margin-top: 0; margin-bottom: 1rem; }
        
        table { 
            caption-side: bottom; 
            border-collapse: collapse; 
            width: 100%;
        }
        
        th { text-align: inherit; }
        
        tbody, td, th, tr { 
            border-color: inherit; 
            border-style: solid; 
            border-width: 0; 
        }
        
        .container { 
            width: 100%; 
            padding-right: 0.75rem; 
            padding-left: 0.75rem; 
            margin-right: auto; 
            margin-left: auto; 
        }
        
        .table { 
            width: 100%; 
            margin-bottom: 1rem; 
            color: #212529; 
            vertical-align: top; 
            border-color: #dee2e6; 
        }
        
        .table > :not(caption) > * > * { 
            padding: 0.5rem 0.5rem; 
            background-color: var(--bs-table-bg); 
            border-bottom-width: 1px; 
        }
        
        .table-bordered > :not(caption) > * > * { 
            border-width: 1px 1px; 
        }
        
        .btn { 
            display: inline-block; 
            font-weight: 400; 
            line-height: 1.5; 
            color: #212529; 
            text-align: center; 
            text-decoration: none; 
            vertical-align: middle; 
            cursor: pointer; 
            background-color: transparent; 
            border: 1px solid transparent; 
            padding: 0.375rem 0.75rem; 
            font-size: 1rem; 
            border-radius: 0.25rem; 
        }
        
        .btn-primary { 
            color: #fff; 
            background-color: #0d6efd; 
            border-color: #0d6efd; 
        }
        
        .my-3 { margin-top: 1rem !important; margin-bottom: 1rem !important; }
        .text-center { text-align: center !important; }
        .bg-light { background-color: #f8f9fa !important; }
        .p-3 { padding: 1rem !important; }
        .rounded { border-radius: 0.25rem !important; }

        body {
            background-color: #fff;
            font-family: 'Arial', sans-serif;
        }
        
        .print-container {
            max-width: 1100px;
            margin: 20px auto;
            padding: 40px;
            border: 1px solid #ccc;
        }
        
        .print-header {
            text-align: center;
            border-bottom: 2px solid #000;
            padding-bottom: 20px;
            margin-bottom: 40px;
        }
        
        .print-header img {
            max-width: 70px;
            margin-bottom: 10px;
        }
        
        .print-header h2 {
            margin: 0;
            font-weight: bold;
        }
        
        .filter-summary {
            background-color: #f8f9fa;
            padding: 15px;
            border-radius: 5px;
            margin-bottom: 30px;
            border: 1px solid #dee2e6;
        }
        
        .filter-summary h5 {
            margin-bottom: 10px;
            color: #495057;
        }
        
        .filter-item {
            display: inline-block;
            background-color: #007bff;
            color: white;
            padding: 3px 8px;
            border-radius: 3px;
            margin: 2px;
            font-size: 0.9rem;
        }
        
        .stats-summary {
            background-color: #e9ecef;
            padding: 15px;
            border-radius: 5px;
            margin-bottom: 30px;
            text-align: center;
        }
        
        .stats-item {
            display: inline-block;
            margin: 0 15px;
            font-weight: bold;
        }
        
        .total-value-box {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 20px;
            border-radius: 10px;
            margin: 20px 0;
            text-align: center;
            box-shadow: 0 4px 15px rgba(0,0,0,0.2);
        }
        
        .total-value-box h3 {
            margin: 0;
            font-size: 1.5rem;
            font-weight: bold;
        }
        
        .total-value-box .amount {
            font-size: 2.5rem;
            font-weight: bold;
            margin: 10px 0;
        }
        
        .table-bordered {
            border: 1px solid #dee2e6;
        }
        
        .table-bordered th,
        .table-bordered td {
            border: 1px solid #dee2e6;
            padding: 8px;
            text-align: center;
        }
        
        .table thead th {
            background-color: #6c757d;
            color: white;
            font-weight: bold;
        }
        
        .status-badge {
            display: inline-block;
            padding: 3px 8px;
            border-radius: 3px;
            font-weight: bold;
            font-size: 0.8rem;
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
        
        .print-footer {
            text-align: center;
            margin-top: 50px;
            padding-top: 20px;
            border-top: 1px solid #eee;
            font-size: 0.9rem;
            color: #777;
        }
        
        @media print {
            body {
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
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
            .table thead {
                display: table-header-group;
            }
            .table tbody tr {
                page-break-inside: avoid;
            }
            .total-value-box {
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
                page-break-inside: avoid;
                page-break-before: avoid;
            }
            .stats-summary {
                page-break-after: avoid;
            }
            .print-footer {
                page-break-before: avoid;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="text-center my-3 no-print">
            <button onclick="window.print();" class="btn btn-primary">طباعة الآن</button>
        </div>

        <div class="print-container">
            <div class="print-header">
                <img src="https://github.com/adamtamer2022/image/blob/main/Logo.png?raw=true" alt="شعار المكتب">
                <h2>نظام تصاريح المأمورية</h2>
                <p style="margin: 10px 0; color: #666;">تقرير تصاريح المأمورية المفلترة</p>
            </div>

            <?php if (!empty($search_query) || !empty($status_filter) || !empty($mission_type_filter) || !empty($destination_filter) || !empty($date_from) || !empty($date_to) || !empty($created_by_filter)): ?>
            <div class="filter-summary">
                <h5>معايير البحث والفلترة المطبقة:</h5>
                <?php if (!empty($search_query)): ?>
                    <span class="filter-item">البحث: "<?php echo htmlspecialchars($search_query); ?>"</span>
                <?php endif; ?>
                <?php if (!empty($status_filter)): ?>
                    <span class="filter-item">الحالة: <?php echo htmlspecialchars($status_filter); ?></span>
                <?php endif; ?>
                <?php if (!empty($mission_type_filter)): ?>
                    <span class="filter-item">نوع المأمورية: <?php echo htmlspecialchars($mission_type_filter); ?></span>
                <?php endif; ?>
                <?php if (!empty($destination_filter)): ?>
                    <span class="filter-item">الوجهة: <?php echo htmlspecialchars($destination_filter); ?></span>
                <?php endif; ?>
                <?php if (!empty($created_by_filter)): ?>
                    <span class="filter-item">أنشأ بواسطة: <?php echo htmlspecialchars($created_by_filter); ?></span>
                <?php endif; ?>
                <?php if (!empty($date_from)): ?>
                    <span class="filter-item">من تاريخ: <?php echo htmlspecialchars($date_from); ?></span>
                <?php endif; ?>
                <?php if (!empty($date_to)): ?>
                    <span class="filter-item">إلى تاريخ: <?php echo htmlspecialchars($date_to); ?></span>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <div class="stats-summary">
                <div class="stats-item">إجمالي التصاريح: <span style="color: #007bff;"><?php echo $total_permits; ?></span></div>
                <div class="stats-item">مكتملة: <span style="color: #28a745;"><?php echo $completed_permits; ?></span></div>
                <div class="stats-item">قيد التنفيذ: <span style="color: #ffc107;"><?php echo $pending_permits; ?></span></div>
            </div>
            <div class="total-value-box">
                <h3>إجمالي قيمة المأمورات</h3>
                <div class="amount"><?php echo number_format($total_mission_value, 2); ?> ج.م</div>
                <p style="margin: 0; font-size: 0.9rem;">المبلغ الإجمالي لجميع المأمورات المعروضة (<?php echo $total_permits; ?> مأمورية)</p>
            </div>
            <table class="table table-bordered">
                <thead>
                    <tr>
                        <th>الرقم</th>
                        <th>الاسم</th>
                        <th>نوع المأمورية</th>
                        <th>جهة المأمورية</th>
                        <th>تاريخ البداية</th>
                        <th>تاريخ النهاية</th>
                        <th>قيمة المأمورية</th>
                        <th>الحالة</th>
                        <th>أنشأ بواسطة</th>
                        <th>تاريخ الإنشاء</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($permits as $permit): ?>
                        <tr>
                            <td><?php echo $permit['id']; ?></td>
                            <td><?php echo htmlspecialchars($permit['name']); ?></td>
                            <td><?php echo htmlspecialchars($permit['mission_type']); ?></td>
                            <td><?php echo htmlspecialchars($permit['mission_destination']); ?></td>
                            <td><?php echo $permit["start_date"] . " " . date("h:i A", strtotime($permit["start_time"])); ?></td>
                            <td>
                                <?php 
                                if (!empty($permit["end_date"]) && !empty($permit["end_time"])) {
                                    echo $permit["end_date"] . " " . date("h:i A", strtotime($permit["end_time"]));
                                } else {
                                    echo "غير محدد";
                                }
                                ?>
                            </td>
                            <td style="font-weight: bold; color: #007bff;">
                                <?php echo number_format(floatval($permit['mission_value']), 2); ?> ج.م
                            </td>
                            <td>
                                <span class="status-badge <?php echo $permit['status'] === 'تم التنفيذ' ? 'status-completed' : 'status-pending'; ?>">
                                    <?php echo $permit['status']; ?>
                                </span>
                            </td>
                            <td><?php echo htmlspecialchars($permit['created_by']); ?></td>
                            <td><?php echo date('Y-m-d H:i', strtotime($permit['created_at'])); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>



            <div class="print-footer">
                <p>تمت طباعة هذا التقرير في تاريخ: <?php echo date('Y-m-d h:i A'); ?></p>
                <p>نظام تصاريح المأمورية</p>
                <p>إجمالي التصاريح المعروضة: <?php echo $total_permits; ?> تصريح | إجمالي القيمة: <?php echo number_format($total_mission_value, 2); ?> ج.م</p>
            </div>
        </div>
    </div>
</body>
</html>