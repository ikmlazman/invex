<?php
ob_start();
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['role']) || $_SESSION['role'] != 'supplier') {
    header('Location: login1.php');
    exit();
}

require_once 'connect.php';
invex_load_fpdf();

date_default_timezone_set('Asia/Kuala_Lumpur');

$reportType = isset($_GET['report_type']) ? trim($_GET['report_type']) : 'orders';
if (!in_array($reportType, ['orders', 'inventory'], true)) {
    $reportType = 'orders';
}
$timeframe = isset($_GET['timeframe']) ? trim($_GET['timeframe']) : 'all';
$action = isset($_GET['action']) ? trim($_GET['action']) : 'view';
$specificDate = isset($_GET['specific_date']) ? trim($_GET['specific_date']) : '';

$supplierId = (int)($_SESSION['supplier_id'] ?? 1);
if ($supplierId <= 0) {
    $supplierId = 1;
}

$dateColumn = ($reportType === 'inventory') ? 'product.last_restocked_date' : 'orders.date_ordered';
$dateCondition = "1=1";
switch ($timeframe) {
    case 'day':
        $dateCondition = "DATE($dateColumn) = CURDATE()";
        break;
    case 'week':
        $dateCondition = "YEARWEEK($dateColumn, 1) = YEARWEEK(CURDATE(), 1)";
        break;
    case 'month':
        $dateCondition = "MONTH($dateColumn) = MONTH(CURDATE()) AND YEAR($dateColumn) = YEAR(CURDATE())";
        break;
    case 'year':
        $dateCondition = "YEAR($dateColumn) = YEAR(CURDATE())";
        break;
    case 'last_month':
        $dateCondition = "MONTH($dateColumn) = MONTH(CURDATE() - INTERVAL 1 MONTH) AND YEAR($dateColumn) = YEAR(CURDATE() - INTERVAL 1 MONTH)";
        break;
    case 'specific_date':
        if ($specificDate !== '') {
            $safeDate = invex_escape($con, $specificDate);
            $dateCondition = "DATE($dateColumn) = '$safeDate'";
        }
        break;
}

if ($reportType === 'orders') {
    $sql = "
        SELECT orders.*, 
               COALESCE(product.product_name, 'Product Item') AS product_name, 
               product.price_per_unit,
               COALESCE(supplier.supplier_name, product.supplier_name, 'General Supplier') AS supplier_name 
        FROM orders
        LEFT JOIN product ON orders.product_id = product.product_id
        LEFT JOIN supplier ON COALESCE(orders.supplier_id, product.supplier_id) = supplier.supplier_id
        WHERE (orders.supplier_id = $supplierId OR product.supplier_id = $supplierId OR orders.supplier_id IS NULL OR orders.supplier_id = 0)
          AND $dateCondition
        ORDER BY orders.order_id DESC
    ";
} else {
    $sql = "
        SELECT product.product_id,
               product.product_name,
               product.category,
               product.price_per_unit,
               product.last_restocked_date,
               COALESCE(ss.quantity_in_stock, product.quantity_in_stock, 0) AS supplier_qty
        FROM product
        LEFT JOIN supplier_stock ss ON product.product_id = ss.product_id AND ss.supplier_id = $supplierId
        ORDER BY product.product_id ASC
    ";
}

$result = invex_query($con, $sql);
$reportRows = [];
$totalValueRm = 0.0;
$doneCount = 0;

if ($result) {
    while ($r = invex_fetch_assoc($result)) {
        $reportRows[] = $r;
        if ($reportType === 'orders') {
            $totalValueRm += (float)($r['total_price'] ?? 0);
            if ((int)($r['is_done'] ?? 0) === 1 || strcasecmp((string)($r['status'] ?? ''), 'Completed') === 0) {
                $doneCount++;
            }
        } else {
            $qty = (int)($r['supplier_qty'] ?? 0);
            $totalValueRm += ($qty * (float)($r['price_per_unit'] ?? 0));
            if ($qty > 5) {
                $doneCount++;
            }
        }
    }
}

$timestamp = date('d M Y, h:i A');
$fileBaseName = 'Invex_Supplier_' . ucfirst($reportType) . '_Report_' . ucfirst($timeframe) . '_' . date('Ymd');

// 1. Handle PDF Open Inline OR PDF Download
if ($action === 'download' || $action === 'open_pdf') {
    $pdf = new FPDF();
    $pdf->AddPage();

    $pdf->SetFont('Arial', 'B', 16);
    $pdf->Cell(0, 10, 'Invex Supplier Portal Report', 0, 1, 'C');
    $pdf->SetFont('Arial', 'B', 12);
    $titleText = ($reportType === 'orders') ? 'Supplier Orders & Fulfillment Report' : 'Supplier Warehouse Stock Report';
    $pdf->Cell(0, 7, $titleText . ' (' . strtoupper($timeframe) . ')', 0, 1, 'C');
    $pdf->SetFont('Arial', '', 10);
    $pdf->Cell(0, 7, 'Generated At: ' . $timestamp, 0, 1, 'C');
    $pdf->Ln(4);

    if ($reportType === 'orders') {
        $pdf->SetFont('Arial', 'B', 9);
        $pdf->Cell(18, 8, 'Order ID', 1, 0, 'C');
        $pdf->Cell(32, 8, 'Tracking', 1, 0, 'C');
        $pdf->Cell(50, 8, 'Product Name', 1, 0, 'C');
        $pdf->Cell(16, 8, 'Qty', 1, 0, 'C');
        $pdf->Cell(24, 8, 'Total (RM)', 1, 0, 'C');
        $pdf->Cell(26, 8, 'Tick / Status', 1, 0, 'C');
        $pdf->Cell(24, 8, 'Date', 1, 1, 'C');

        $pdf->SetFont('Arial', '', 9);
        if (count($reportRows) > 0) {
            foreach ($reportRows as $row) {
                $isDone = ((int)($row['is_done'] ?? 0) === 1 || strcasecmp((string)($row['status'] ?? ''), 'Completed') === 0);
                $st = $isDone ? '[DONE]' : (string)($row['status'] ?? 'Pending');
                $trk = !empty($row['tracking_code']) ? (string)$row['tracking_code'] : sprintf('TRK-%s-%04d', date('Y'), (int)$row['order_id']);
                $prodName = substr((string)($row['product_name'] ?? ''), 0, 25);
                $ordDate = substr((string)($row['date_ordered'] ?? date('Y-m-d')), 0, 10);

                $pdf->Cell(18, 8, '#' . (int)$row['order_id'], 1, 0, 'C');
                $pdf->Cell(32, 8, $trk, 1, 0, 'C');
                $pdf->Cell(50, 8, $prodName, 1, 0, 'L');
                $pdf->Cell(16, 8, (string)((int)($row['order_quantity'] ?? 0)), 1, 0, 'C');
                $pdf->Cell(24, 8, number_format((float)($row['total_price'] ?? 0), 2), 1, 0, 'R');
                $pdf->Cell(26, 8, $st, 1, 0, 'C');
                $pdf->Cell(24, 8, $ordDate, 1, 1, 'C');
            }
            $pdf->SetFont('Arial', 'B', 9);
            $pdf->Cell(140, 8, 'Total Order Value (' . count($reportRows) . ' orders, ' . $doneCount . ' Ticked Done)', 1, 0, 'R');
            $pdf->Cell(50, 8, 'RM ' . number_format($totalValueRm, 2), 1, 1, 'R');
        } else {
            $pdf->Cell(190, 10, 'No orders found for the selected timeframe.', 1, 1, 'C');
        }
    } else {
        $pdf->SetFont('Arial', 'B', 9);
        $pdf->Cell(20, 8, 'ID', 1, 0, 'C');
        $pdf->Cell(65, 8, 'Product Name', 1, 0, 'C');
        $pdf->Cell(35, 8, 'Category', 1, 0, 'C');
        $pdf->Cell(30, 8, 'Supplier Qty', 1, 0, 'C');
        $pdf->Cell(40, 8, 'Unit Price (RM)', 1, 1, 'C');

        $pdf->SetFont('Arial', '', 9);
        if (count($reportRows) > 0) {
            foreach ($reportRows as $row) {
                $pdf->Cell(20, 8, '#' . (int)$row['product_id'], 1, 0, 'C');
                $pdf->Cell(65, 8, substr((string)($row['product_name'] ?? ''), 0, 32), 1, 0, 'L');
                $pdf->Cell(35, 8, substr((string)($row['category'] ?? 'General'), 0, 18), 1, 0, 'C');
                $pdf->Cell(30, 8, (string)((int)($row['supplier_qty'] ?? 0)), 1, 0, 'C');
                $pdf->Cell(40, 8, number_format((float)($row['price_per_unit'] ?? 0), 2), 1, 1, 'R');
            }
        } else {
            $pdf->Cell(190, 10, 'No supplier stock records found.', 1, 1, 'C');
        }
    }

    $isInline = ($action === 'open_pdf');
    invex_stream_pdf($pdf, $fileBaseName . '.pdf', $isInline);
}

// 2. Handle CSV / Excel Export
if ($action === 'csv') {
    while (ob_get_level() > 0) {
        @ob_end_clean();
    }
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $fileBaseName . '.csv"');
    header('Cache-Control: private, max-age=0, must-revalidate');

    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");

    if ($reportType === 'orders') {
        fputcsv($out, ['Order ID', 'Tracking Code', 'Product Name', 'Quantity', 'Total Price (RM)', 'Fulfillment Status', 'Ticked Done', 'Supplier Comment', 'Date Ordered']);
        foreach ($reportRows as $row) {
            $isDone = ((int)($row['is_done'] ?? 0) === 1 || strcasecmp((string)($row['status'] ?? ''), 'Completed') === 0);
            $trk = !empty($row['tracking_code']) ? (string)$row['tracking_code'] : sprintf('TRK-%s-%04d', date('Y'), (int)$row['order_id']);
            fputcsv($out, [
                '#' . (int)$row['order_id'],
                $trk,
                (string)($row['product_name'] ?? ''),
                (int)($row['order_quantity'] ?? 0),
                number_format((float)($row['total_price'] ?? 0), 2, '.', ''),
                (string)($row['status'] ?? 'Pending'),
                $isDone ? 'YES (DONE)' : 'NO',
                (string)($row['supplier_comment'] ?? ($row['order_comment'] ?? '')),
                (string)($row['date_ordered'] ?? ''),
            ]);
        }
    } else {
        fputcsv($out, ['Product ID', 'Product Name', 'Category', 'Supplier Stock Quantity', 'Unit Price (RM)']);
        foreach ($reportRows as $row) {
            fputcsv($out, [
                '#' . (int)$row['product_id'],
                (string)($row['product_name'] ?? ''),
                (string)($row['category'] ?? 'General'),
                (int)($row['supplier_qty'] ?? 0),
                number_format((float)($row['price_per_unit'] ?? 0), 2, '.', ''),
            ]);
        }
    }
    fclose($out);
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Generate Supplier Report - Invex</title>
    <link rel="stylesheet" href="invex.css?v=8">
    <style>
        .report-filter-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 14px;
            margin-bottom: 16px;
        }
        .report-action-bar {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            align-items: center;
            justify-content: space-between;
            padding-top: 12px;
            border-top: 1px solid var(--invex-border);
        }
        .report-btn-group {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
        }
        @media print {
            .invex-sidebar, .invex-mobile-topbar, .report-filter-form, .page-header a, footer {
                display: none !important;
            }
            body.invex-has-sidebar {
                padding-left: 0 !important;
                background: #ffffff !important;
            }
            .invex-card {
                box-shadow: none !important;
                border: 1px solid #cbd5e1 !important;
            }
        }
    </style>
</head>
<body>
<?php include 'navbar.php'; ?>

<div class="container">
    <div class="page-header">
        <div>
            <h1>Supplier Order &amp; Stock Reports</h1>
            <p>Generate, open in browser, print, or download PDF and Excel (CSV) reports for your fulfilled orders and warehouse stock.</p>
        </div>
        <div>
            <a href="supplier_dashboard.php" class="btn btn-secondary">Back to Dashboard</a>
        </div>
    </div>

    <!-- Summary KPI Cards -->
    <div class="kpi-grid">
        <div class="kpi-card">
            <div class="kpi-info">
                <div class="kpi-label">Report Type</div>
                <div class="kpi-value" style="font-size:1.35rem;"><?php echo $reportType === 'orders' ? 'Orders & Fulfillment' : 'Warehouse Stock'; ?></div>
            </div>
        </div>
        <div class="kpi-card">
            <div class="kpi-info">
                <div class="kpi-label">Total Records</div>
                <div class="kpi-value"><?php echo count($reportRows); ?></div>
            </div>
        </div>
        <div class="kpi-card">
            <div class="kpi-info">
                <div class="kpi-label"><?php echo $reportType === 'orders' ? 'Ticked Done' : 'Healthy Stock Items'; ?></div>
                <div class="kpi-value"><?php echo $doneCount; ?></div>
            </div>
        </div>
        <div class="kpi-card">
            <div class="kpi-info">
                <div class="kpi-label">Total Value (RM)</div>
                <div class="kpi-value" style="font-size:1.35rem;">RM <?php echo number_format($totalValueRm, 2); ?></div>
            </div>
        </div>
    </div>

    <div class="invex-card">
        <?php if (isset($_SESSION['message'])): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($_SESSION['message']); unset($_SESSION['message']); ?></div>
        <?php elseif (isset($_SESSION['error'])): ?>
            <div class="alert alert-danger"><?php echo htmlspecialchars($_SESSION['error']); unset($_SESSION['error']); ?></div>
        <?php endif; ?>

        <form method="get" action="report_supplier.php" class="report-filter-form" style="max-width:100%; margin:0 0 22px 0; padding:18px; background:#f8fafc; border:1px solid var(--invex-border); box-shadow:none;">
            <div class="report-filter-grid">
                <div>
                    <label for="report_type">Report Type</label>
                    <select name="report_type" id="report_type">
                        <option value="orders" <?php echo $reportType === 'orders' ? 'selected' : ''; ?>>Orders &amp; Fulfillment</option>
                        <option value="inventory" <?php echo $reportType === 'inventory' ? 'selected' : ''; ?>>Supplier Warehouse Stock</option>
                    </select>
                </div>

                <div>
                    <label for="timeframe">Timeframe Filter</label>
                    <select name="timeframe" id="timeframe">
                        <option value="all" <?php echo $timeframe === 'all' ? 'selected' : ''; ?>>All Time</option>
                        <option value="day" <?php echo $timeframe === 'day' ? 'selected' : ''; ?>>Today</option>
                        <option value="week" <?php echo $timeframe === 'week' ? 'selected' : ''; ?>>This Week</option>
                        <option value="month" <?php echo $timeframe === 'month' ? 'selected' : ''; ?>>This Month</option>
                        <option value="year" <?php echo $timeframe === 'year' ? 'selected' : ''; ?>>This Year</option>
                        <option value="last_month" <?php echo $timeframe === 'last_month' ? 'selected' : ''; ?>>Last Month</option>
                        <option value="specific_date" <?php echo $timeframe === 'specific_date' ? 'selected' : ''; ?>>Specific Date</option>
                    </select>
                </div>

                <div>
                    <label for="specific_date">Specific Date (Optional)</label>
                    <input type="date" name="specific_date" id="specific_date" value="<?php echo htmlspecialchars($specificDate); ?>">
                </div>
            </div>

            <div class="report-action-bar">
                <div class="report-btn-group">
                    <button type="submit" name="action" value="view" class="btn btn-primary">
                        View / Refresh Table
                    </button>
                    <button type="submit" name="action" value="open_pdf" formtarget="_blank" class="btn btn-ikmal">
                        Open PDF in Browser
                    </button>
                    <button type="submit" name="action" value="download" class="btn btn-success">
                        Download PDF File
                    </button>
                    <button type="submit" name="action" value="csv" class="btn btn-secondary">
                        Download Excel (CSV)
                    </button>
                    <button type="button" onclick="window.print();" class="btn btn-secondary">
                        Print Report
                    </button>
                </div>
            </div>
        </form>

        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; margin-bottom:12px;">
            <h3 style="margin:0; font-size:1.05rem;">
                <?php echo $reportType === 'orders' ? 'Supplier Orders & Fulfillment Preview' : 'Supplier Stock Preview'; ?>
            </h3>
            <span style="font-size:0.82rem; color:var(--invex-text-muted);">Report Generated At: <?php echo htmlspecialchars($timestamp); ?></span>
        </div>

        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <?php if ($reportType === 'orders'): ?>
                            <th>Order ID</th>
                            <th>Tracking Code</th>
                            <th>Product Name</th>
                            <th>Quantity</th>
                            <th>Total Price</th>
                            <th>Fulfillment Status</th>
                            <th>Comment / Note</th>
                            <th>Date Ordered</th>
                        <?php else: ?>
                            <th>Product ID</th>
                            <th>Product Name</th>
                            <th>Category</th>
                            <th>Warehouse Stock Qty</th>
                            <th>Unit Price (RM)</th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($reportRows) > 0): ?>
                        <?php foreach ($reportRows as $row): ?>
                            <tr>
                                <?php if ($reportType === 'orders'):
                                    $isDone = ((int)($row['is_done'] ?? 0) === 1 || strcasecmp((string)($row['status'] ?? ''), 'Completed') === 0);
                                    $st = $isDone ? '[DONE] Completed' : (string)($row['status'] ?? 'Pending');
                                    $stClass = $isDone ? 'in-stock' : 'low-stock';
                                    $trk = !empty($row['tracking_code']) ? (string)$row['tracking_code'] : sprintf('TRK-%s-%04d', date('Y'), (int)$row['order_id']);
                                    $comment = !empty($row['supplier_comment']) ? $row['supplier_comment'] : ($row['order_comment'] ?? '-');
                                ?>
                                    <td><strong>#<?php echo (int)$row['order_id']; ?></strong></td>
                                    <td><code><?php echo htmlspecialchars($trk); ?></code></td>
                                    <td><strong><?php echo htmlspecialchars((string)($row['product_name'] ?? '')); ?></strong></td>
                                    <td><?php echo (int)($row['order_quantity'] ?? 0); ?></td>
                                    <td>RM <?php echo number_format((float)($row['total_price'] ?? 0), 2); ?></td>
                                    <td><span class="status-pill <?php echo $stClass; ?>"><?php echo htmlspecialchars($st); ?></span></td>
                                    <td><?php echo htmlspecialchars((string)$comment); ?></td>
                                    <td><?php echo htmlspecialchars((string)($row['date_ordered'] ?? '')); ?></td>
                                <?php else: ?>
                                    <td><strong>#<?php echo (int)$row['product_id']; ?></strong></td>
                                    <td><strong><?php echo htmlspecialchars((string)($row['product_name'] ?? '')); ?></strong></td>
                                    <td><?php echo htmlspecialchars((string)($row['category'] ?? 'General')); ?></td>
                                    <td><strong><?php echo (int)($row['supplier_qty'] ?? 0); ?></strong></td>
                                    <td>RM <?php echo number_format((float)($row['price_per_unit'] ?? 0), 2); ?></td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="8" class="text-center text-muted">No data found for the selected timeframe.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<footer>
    <p>© 2024 Invex. All rights reserved.</p>
</footer>
</body>
</html>
