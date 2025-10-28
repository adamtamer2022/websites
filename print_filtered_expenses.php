<?php
session_start();

// إعدادات الاتصال بقاعدة البيانات
$db_file = 'expenses.db';

try {
    $pdo = new PDO('sqlite:' . $db_file);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("فشل الاتصال بقاعدة البيانات: " . $e->getMessage());
}

// استقبال معاملات الفلترة
$date_from = $_GET['date_from'] ?? '';
$date_to = $_GET['date_to'] ?? '';
$type = $_GET['type'] ?? '';
$payment_status = $_GET['payment_status'] ?? '';
$added_by = $_GET['added_by'] ?? '';

// بناء الاستعلام مع الفلاتر
$sql = "SELECT * FROM expenses WHERE 1=1";
$params = [];

if (!empty($date_from)) {
    $sql .= " AND expense_date >= :date_from";
    $params[':date_from'] = $date_from;
}

if (!empty($date_to)) {
    $sql .= " AND expense_date <= :date_to";
    $params[':date_to'] = $date_to;
}

if (!empty($type)) {
    $sql .= " AND type = :type";
    $params[':type'] = $type;
}

if (!empty($payment_status)) {
    $sql .= " AND payment_status = :payment_status";
    $params[':payment_status'] = $payment_status;
}

if (!empty($added_by)) {
    $sql .= " AND added_by = :added_by";
    $params[':added_by'] = $added_by;
}

$sql .= " ORDER BY expense_date DESC, id DESC";

// تنفيذ الاستعلام
try {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $expenses = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    die("خطأ في جلب البيانات: " . $e->getMessage());
}

// حساب الإحصائيات
$total_amount = 0;
$paid_amount = 0;
$pending_amount = 0;
$total_count = count($expenses);
$paid_count = 0;
$pending_count = 0;

foreach ($expenses as $expense) {
    $total_amount += $expense['amount'];
    if ($expense['payment_status'] === 'paid') {
        $paid_amount += $expense['amount'];
        $paid_count++;
    } else {
        $pending_amount += $expense['amount'];
        $pending_count++;
    }
}

// جلب قائمة المستخدمين للفلترة
$users_stmt = $pdo->query("SELECT DISTINCT added_by FROM expenses ORDER BY added_by");
$users = $users_stmt->fetchAll(PDO::FETCH_COLUMN);

?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>طباعة المصروفات المفلترة</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/4.7.0/css/font-awesome.min.css">
    <style>
        body {
            background-color: #fff;
            font-family: 'DejaVu Sans', 'Arial', sans-serif;
        }
        .print-container {
            max-width: 1200px;
            margin: 10px auto;
            padding: 15px;
        }
        .print-header {
            text-align: center;
            border-bottom: 2px solid #000;
            padding-bottom: 15px;
            margin-bottom: 20px;
        }
        .print-header img {
            max-width: 80px;
            margin-bottom: 10px;
        }
        .print-header h1 {
            margin: 0;
            font-weight: bold;
            font-size: 1.5rem;
            color: #000;
        }
        .filter-info {
            background-color: #f8f9fa;
            border: 1px solid #dee2e6;
            border-radius: 5px;
            padding: 15px;
            margin-bottom: 20px;
        }
        .stats-section {
            background-color: #e9ecef;
            border-radius: 5px;
            padding: 15px;
            margin-bottom: 20px;
        }
        .stats-row {
            display: flex;
            justify-content: space-between;
            margin-bottom: 10px;
        }
        .stats-item {
            text-align: center;
            flex: 1;
        }
        .stats-value {
            font-size: 1.2rem;
            font-weight: bold;
            color: #495057;
        }
        .stats-label {
            font-size: 0.9rem;
            color: #6c757d;
        }
        .table {
            font-size: 0.85rem;
        }
        .table th {
            background-color: #343a40;
            color: white;
            font-weight: bold;
            text-align: center;
            padding: 8px 5px;
        }
        .table td {
            padding: 6px 5px;
            vertical-align: middle;
        }
        .badge {
            font-size: 0.7rem;
        }
        .print-footer {
            text-align: center;
            margin-top: 30px;
            padding-top: 15px;
            border-top: 1px solid #dee2e6;
            font-size: 0.8rem;
            color: #6c757d;
        }
        
        /* إخفاء عناصر التحكم عند الطباعة */
        @media print {
            body {
                -webkit-print-color-adjust: exact;
                margin: 0;
                padding: 0;
                font-size: 11px;
            }
            .print-container {
                margin: 0;
                padding: 10px;
                width: 100%;
                max-width: none;
            }
            .no-print {
                display: none !important;
            }
            .table {
                font-size: 0.7rem;
            }
            .table th, .table td {
                padding: 3px 2px !important;
            }
            .print-header {
                margin-bottom: 15px;
                padding-bottom: 10px;
            }
            .filter-info, .stats-section {
                margin-bottom: 15px;
                padding: 10px;
            }
        }
        
        .no-data {
            text-align: center;
            padding: 50px;
            color: #6c757d;
        }
    </style>
</head>
<body>
    <div class="container-fluid">
        <!-- أزرار التحكم -->
        <div class="text-center my-3 no-print">
            <button onclick="window.print();" class="btn btn-primary">
                <i class="fa fa-print"></i> طباعة الآن
            </button>
            <button onclick="window.close();" class="btn btn-secondary">
                <i class="fa fa-times"></i> إغلاق
            </button>
        </div>

        <!-- الحاوية الرئيسية للطباعة -->
        <div class="print-container">
            <!-- رأس الصفحة -->
            <div class="print-header">
                <img src="https://github.com/adamtamer2022/image/blob/main/Logo.png?raw=true" alt="شعار المكتب">
                <h1>الشؤون الإدارية</h1>
                <p style="margin: 10px 0; color: #666; font-size: 1.1rem;">تقرير المصروفات المفلترة</p>
                <p style="margin: 5px 0; color: #999; font-size: 0.9rem;">تاريخ الطباعة: <?php echo date('Y-m-d H:i:s'); ?></p>
            </div>

            <!-- معلومات الفلترة المطبقة -->
            <div class="filter-info">
                <h5><i class="fa fa-filter"></i> الفلاتر المطبقة:</h5>
                <div class="row">
                    <div class="col-md-6">
                        <p><strong>من تاريخ:</strong> <?php echo $date_from ?: 'غير محدد'; ?></p>
                        <p><strong>إلى تاريخ:</strong> <?php echo $date_to ?: 'غير محدد'; ?></p>
                    </div>
                    <div class="col-md-6">
                        <p><strong>نوع المصروف:</strong> <?php echo $type ?: 'جميع الأنواع'; ?></p>
                        <p><strong>حالة الصرف:</strong> 
                            <?php 
                            if ($payment_status === 'paid') echo 'تم الصرف';
                            elseif ($payment_status === 'pending') echo 'في الانتظار';
                            else echo 'جميع الحالات';
                            ?>
                        </p>
                        <p><strong>أضيف بواسطة:</strong> <?php echo $added_by ?: 'جميع المستخدمين'; ?></p>
                    </div>
                </div>
            </div>

            <!-- قسم الإحصائيات -->
            <div class="stats-section">
                <h5><i class="fa fa-bar-chart"></i> إحصائيات النتائج:</h5>
                <div class="stats-row">
                    <div class="stats-item">
                        <div class="stats-value"><?php echo $total_count; ?></div>
                        <div class="stats-label">إجمالي المصروفات</div>
                    </div>
                    <div class="stats-item">
                        <div class="stats-value"><?php echo number_format($total_amount, 2); ?> ج.م</div>
                        <div class="stats-label">إجمالي المبلغ</div>
                    </div>
                    <div class="stats-item">
                        <div class="stats-value"><?php echo $paid_count; ?></div>
                        <div class="stats-label">تم الصرف</div>
                    </div>
                    <div class="stats-item">
                        <div class="stats-value"><?php echo number_format($paid_amount, 2); ?> ج.م</div>
                        <div class="stats-label">مبلغ مصروف</div>
                    </div>
                    <div class="stats-item">
                        <div class="stats-value"><?php echo $pending_count; ?></div>
                        <div class="stats-label">في الانتظار</div>
                    </div>
                    <div class="stats-item">
                        <div class="stats-value"><?php echo number_format($pending_amount, 2); ?> ج.م</div>
                        <div class="stats-label">مبلغ معلق</div>
                    </div>
                </div>
            </div>

            <!-- جدول المصروفات -->
            <?php if (empty($expenses)): ?>
                <div class="no-data">
                    <i class="fa fa-exclamation-triangle" style="font-size: 3rem; color: #ffc107;"></i>
                    <h4>لا توجد مصروفات تطابق الفلاتر المحددة</h4>
                    <p>يرجى تعديل معايير البحث والمحاولة مرة أخرى</p>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-bordered table-striped">
                        <thead>
                            <tr>
                                <th style="width: 8%;">#</th>
                                <th style="width: 10%;">التاريخ</th>
                                <th style="width: 12%;">المبلغ</th>
                                <th style="width: 25%;">البيان</th>
                                <th style="width: 10%;">النوع</th>
                                <th style="width: 15%;">القضية</th>
                                <th style="width: 12%;">أضيف بواسطة</th>
                                <th style="width: 8%;">الحالة</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($expenses as $index => $expense): ?>
                                <tr>
                                    <td class="text-center"><?php echo $index + 1; ?></td>
                                    <td><?php echo htmlspecialchars($expense['expense_date']); ?></td>
                                    <td class="text-end"><?php echo number_format($expense['amount'], 2); ?> ج.م</td>
                                    <td><?php echo htmlspecialchars($expense['description']); ?></td>
                                    <td>
                                        <span class="badge <?php echo ($expense['type'] === 'قضية') ? 'bg-success' : 'bg-secondary'; ?>">
                                            <?php echo htmlspecialchars($expense['type']); ?>
                                        </span>
                                    </td>
                                    <td><?php echo htmlspecialchars($expense['case_link'] ?? '---'); ?></td>
                                    <td><?php echo htmlspecialchars($expense['added_by']); ?></td>
                                    <td class="text-center">
                                        <?php if ($expense['payment_status'] === 'paid'): ?>
                                            <span class="badge bg-success">تم</span>
                                        <?php else: ?>
                                            <span class="badge bg-warning text-dark">معلق</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>

            <!-- تذييل الصفحة -->
            <div class="print-footer">
                <p>نظام إدارة المصروفات اليومية - الشؤون الإدارية</p>
                <p>تم إنشاء هذا التقرير في: <?php echo date('Y-m-d H:i:s'); ?></p>
            </div>
        </div>
    </div>

    <script>
        // طباعة تلقائية إذا لم تكن هناك فلاتر (طباعة الكل)
        if (window.location.search === '') {
            window.onload = function() {
                window.print();
            };
        }
    </script>
</body>
</html>

