<?php
session_start();

// التحقق من تسجيل الدخول
if (!isset($_SESSION['full_name'])) {
    header('Location: login.php');
    exit();
}

$current_user = $_SESSION['full_name'];

// إعدادات الاتصال بقاعدة البيانات
$db_file = 'leave_requests.db';

// استقبال معايير الفلترة من الـ URL
$search_query = isset($_GET['search']) ? trim($_GET['search']) : '';
$status_filter = isset($_GET['status']) ? $_GET['status'] : '';
$leave_type_filter = isset($_GET['leave_type']) ? $_GET['leave_type'] : '';
$department_filter = isset($_GET['department']) ? $_GET['department'] : '';
$date_from = isset($_GET['date_from']) ? $_GET['date_from'] : '';
$date_to = isset($_GET['date_to']) ? $_GET['date_to'] : '';
$created_by_filter = isset($_GET['created_by']) ? $_GET['created_by'] : '';
$year_filter = isset($_GET["year"]) ? $_GET["year"] : "";


// جلب طلبات الإجازات المفلترة من قاعدة البيانات
$leaves = [];
try {
    $pdo = new PDO('sqlite:' . $db_file);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // بناء الاستعلام مع شروط البحث
    $sql = "SELECT * FROM leave_requests WHERE 1=1";
    $params = [];
    
    // إضافة شرط البحث في الاسم ونوع الإجازة والقسم
    if (!empty($search_query)) {
        $sql .= " AND (employee_name LIKE :search OR leave_type LIKE :search OR department LIKE :search)";
        $params[':search'] = '%' . $search_query . '%';
    }
    
    // إضافة فلتر الحالة
    if (!empty($status_filter)) {
        $sql .= " AND status = :status";
        $params[':status'] = $status_filter;
    }
    
    // إضافة فلتر نوع الإجازة
    if (!empty($leave_type_filter)) {
        $sql .= " AND leave_type = :leave_type";
        $params[':leave_type'] = $leave_type_filter;
    }
    
    // إضافة فلتر القسم
    if (!empty($department_filter)) {
        $sql .= " AND department = :department";
        $params[':department'] = $department_filter;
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
    // إضافة فلتر السنة 
if (!empty($year_filter)) {
    $sql .= " AND strftime(\"%Y\", start_date) = :year_filter";
    $params[":year_filter"] = $year_filter;
}

    $sql .= " ORDER BY created_at DESC";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $leaves = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // دالة حساب الرصيد المتبقي للموظف
    function getEmployeeLeaveBalance($employee_name, $pdo) {
        try {
            $stmt = $pdo->prepare("SELECT SUM(number_of_days) as used_days FROM leave_requests WHERE employee_name = ? AND status != 'مرفوض'");
            $stmt->execute([$employee_name]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            $used_days = $result['used_days'] ?? 0;
            return 30 - $used_days; // 30 يوم هو الحد الأقصى السنوي
        } catch (PDOException $e) {
            return 30;
        }
    }

} catch (PDOException $e) {
    die("خطأ في جلب بيانات طلبات الإجازات: " . $e->getMessage());
}

// إذا لم يتم العثور على أي طلبات إجازات
if (empty($leaves)) {
    die('لا توجد طلبات إجازات تطابق معايير البحث المحددة.');
}

// حساب إحصائيات سريعة
$total_leaves = count($leaves);
$approved_leaves = count(array_filter($leaves, function($leave) { return $leave['status'] === 'موافق عليه'; }));
$pending_leaves = count(array_filter($leaves, function($leave) { return $leave['status'] === 'قيد المراجعة'; }));
$rejected_leaves = count(array_filter($leaves, function($leave) { return $leave['status'] === 'مرفوض'; }));
$total_days = array_sum(array_column($leaves, 'number_of_days'));
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>طباعة طلبات الإجازات المفلترة</title>
    <style>
        /* أنماط Bootstrap الأساسية المدمجة */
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

        /* أنماط الطباعة المخصصة */
        body {
            background-color: #fff;
            font-family: 'Arial', sans-serif;
        }
        
        .print-container {
            max-width: 900px;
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
            background-color: #28a745;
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
        
        .status-approved {
            background-color: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        
        .status-pending {
            background-color: #fff3cd;
            color: #856404;
            border: 1px solid #ffeaa7;
        }
        
        .status-rejected {
            background-color: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        
        .print-footer {
            text-align: center;
            margin-top: 50px;
            padding-top: 20px;
            border-top: 1px solid #eee;
            font-size: 0.9rem;
            color: #777;
        }
        
        /* إخفاء الأزرار عند الطباعة */
        @media print {
            body {
                -webkit-print-color-adjust: exact;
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
            .table {
                page-break-inside: avoid;
                break-inside: avoid;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <!-- أزرار التحكم التي ستختفي عند الطباعة -->
        <div class="text-center my-3 no-print">
            <button onclick="window.print();" class="btn btn-primary">طباعة الآن</button>
        </div>

        <!-- الحاوية الرئيسية للطباعة -->
        <div class="print-container">
            <!-- رأس الصفحة -->
            <div class="print-header">
                <img src="https://github.com/adamtamer2022/image/blob/main/Logo.png?raw=true" alt="شعار المكتب">
                <h2>نظام طلبات الإجازات</h2>
                <p style="margin: 10px 0; color: #666;">تقرير طلبات الإجازات المفلترة</p>
            </div>

            <!-- ملخص معايير الفلترة -->
            <?php if (!empty($search_query) || !empty($status_filter) || !empty($leave_type_filter) || !empty($department_filter) || !empty($date_from) || !empty($date_to) || !empty($created_by_filter)): ?>
            <div class="filter-summary">
                <h5>معايير البحث والفلترة المطبقة:</h5>
                <?php if (!empty($search_query)): ?>
                    <span class="filter-item">البحث: "<?php echo htmlspecialchars($search_query); ?>"</span>
                <?php endif; ?>
                <?php if (!empty($status_filter)): ?>
                    <span class="filter-item">الحالة: <?php echo htmlspecialchars($status_filter); ?></span>
                <?php endif; ?>
                <?php if (!empty($leave_type_filter)): ?>
                    <span class="filter-item">نوع الإجازة: <?php echo htmlspecialchars($leave_type_filter); ?></span>
                <?php endif; ?>
                <?php if (!empty($department_filter)): ?>
                    <span class="filter-item">القسم: <?php echo htmlspecialchars($department_filter); ?></span>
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
                <?php if (!empty($year_filter)): ?>
    <span class="filter-item">السنة: <?php echo htmlspecialchars($year_filter); ?></span>
<?php endif; ?>
            </div>
            <?php endif; ?>

            <!-- ملخص الإحصائيات -->
            <div class="stats-summary">
                <div class="stats-item">إجمالي الطلبات: <span style="color: #007bff;"><?php echo $total_leaves; ?></span></div>
                <div class="stats-item">موافق عليها: <span style="color: #28a745;"><?php echo $approved_leaves; ?></span></div>
                <div class="stats-item">قيد المراجعة: <span style="color: #ffc107;"><?php echo $pending_leaves; ?></span></div>
                <div class="stats-item">مرفوضة: <span style="color: #dc3545;"><?php echo $rejected_leaves; ?></span></div>
                <div class="stats-item">إجمالي الأيام: <span style="color: #6f42c1;"><?php echo $total_days; ?></span></div>
            </div>

            <!-- جدول طلبات الإجازات -->
            <table class="table table-bordered">
                <thead>
                    <tr>
                        <th>الرقم</th>
                        <th>اسم الموظف</th>
                        <th>القسم</th>
                        <th>نوع الإجازة</th>
                        <th>تاريخ البداية</th>
                        <th>تاريخ النهاية</th>
                        <th>عدد الأيام</th>
                        <th>الحالة</th>
                        <th>أنشأ بواسطة</th>
                        <th>تاريخ الإنشاء</th>
                        <th>صافي الرصيد</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($leaves as $leave): ?>
                        <tr>
                            <td><?php echo $leave['id']; ?></td>
                            <td><?php echo htmlspecialchars($leave['employee_name']); ?></td>
                            <td><?php echo htmlspecialchars($leave['department']); ?></td>
                            <td><?php echo htmlspecialchars($leave['leave_type']); ?></td>
                            <td><?php echo $leave['start_date']; ?></td>
                            <td><?php echo $leave['end_date']; ?></td>
                            <td><?php echo $leave['number_of_days']; ?> يوم</td>
                            <td>
                                <?php
                                $status_class = '';
                                switch ($leave['status']) {
                                    case 'قيد المراجعة':
                                        $status_class = 'status-pending';
                                        break;
                                    case 'موافق عليه':
                                        $status_class = 'status-approved';
                                        break;
                                    case 'مرفوض':
                                        $status_class = 'status-rejected';
                                        break;
                                }
                                ?>
                                <span class="status-badge <?php echo $status_class; ?>">
                                    <?php echo $leave['status']; ?>
                                </span>
                            </td>
                            <td><?php echo htmlspecialchars($leave["created_by"]); ?></td>
                            <td><?php echo date("Y-m-d H:i", strtotime($leave["created_at"])); ?></td>
                            <td><?php echo getEmployeeLeaveBalance($leave["employee_name"], $pdo); ?> يوم</td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <!-- تذييل الصفحة -->
            <div class="print-footer">
                <p>تمت طباعة هذا التقرير في تاريخ: <?php echo date('Y-m-d h:i A'); ?></p>
                <p>نظام طلبات الإجازات</p>
                <p>إجمالي الطلبات المعروضة: <?php echo $total_leaves; ?> طلب | إجمالي الأيام: <?php echo $total_days; ?> يوم</p>
            </div>
        </div>
    </div>
</body>
</html>

