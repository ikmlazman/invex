<?php
ob_start();
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['role']) || !in_array($_SESSION['role'], ['admin', 'employee'])) {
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

$table = ($reportType === 'inventory') ? 'product' : 'orders';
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
               COALESCE(product.product_name, 'Deleted Product') AS product_name, 
               product.quantity_in_stock, 
               product.price_per_unit, 
               product.last_restocked_date,
               COALESCE(orders.supplier_id, product.supplier_id, 1) AS supplier_id, 
               COALESCE(supplier.supplier_name, product.supplier_name, 'General Supplier') AS supplier_name 
        FROM orders
        LEFT JOIN product ON orders.product_id = product.product_id
        LEFT JOIN supplier ON COALESCE(orders.supplier_id, product.supplier_id) = supplier.supplier_id
        WHERE $dateCondition
        ORDER BY orders.order_id DESC
    ";
} else {
    $sql = "
        SELECT product.*, 
               COALESCE(supplier.supplier_name, product.supplier_name, 'General Supplier') AS supplier_name 
        FROM product
        LEFT JOIN supplier ON product.supplier_id = supplier.supplier_id
        WHERE $dateCondition
        ORDER BY product.product_id ASC
    ";
}

$result = invex_query($con, $sql);
$reportRows = [];
$totalAmountRm = 0.0;
$completedCount = 0;

if ($result) {
    while ($r = invex_fetch_assoc($result)) {
        $reportRows[] = $r;
        if ($reportType === 'orders') {
            $totalAmountRm += (float)($r['total_price'] ?? 0);
            if ((int)($r['is_done'] ?? 0) === 1 || strcasecmp((string)($r['status'] ?? ''), 'Completed') === 0) {
                $completedCount++;
            }
        } else {
            $totalAmountRm += ((float)($r['price_per_unit'] ?? 0) * (int)($r['quantity_in_stock'] ?? 0));
            if ((int)($r['quantity_in_stock'] ?? 0) > 5) {
                $completedCount++;
            }
        }
    }
}

$currentDateTime = date('d F Y, h:i A');
$fileBaseName = 'Invex_' . ucfirst($reportType) . '_Report_' . ucfirst($timeframe) . '_' . date('Ymd');

// 1. Handle PDF Open Inline OR PDF Download
if ($action === 'download' || $action === 'open_pdf') {
    $pdf = new FPDF();
    $pdf->AddPage();
    $pdf->SetFont('Arial', 'B', 16);

    $reportTitle = ($reportType === 'orders') ? 'Invex Orders & Tracking Report' : 'Invex Stock Inventory Report';
    $pdf->Cell(0, 10, $reportTitle, 0, 1, 'C');
    $pdf->SetFont('Arial', '', 10);
    $pdf->Cell(0, 7, "Generated on: $currentDateTime (Malaysia/Kuala Lumpur) | Filter: " . strtoupper($timeframe), 0, 1, 'C');

    if ($timeframe === 'specific_date' && $specificDate !== '') {
        $pdf->SetFont('Arial', 'I', 10);
        $pdf->Cell(0, 7, "Specific Date: " . $specificDate, 0, 1, 'C');
    }
    $pdf->Ln(4);

    if ($reportType === 'orders') {
        $pdf->SetFont('Arial', 'B', 9);
        $pdf->Cell(16, 8, 'ID', 1, 0, 'C');
        $pdf->Cell(30, 8, 'Tracking', 1, 0, 'C');
        $pdf->Cell(42, 8, 'Product', 1, 0, 'C');
        $pdf->Cell(34, 8, 'Supplier', 1, 0, 'C');
        $pdf->Cell(14, 8, 'Qty', 1, 0, 'C');
        $pdf->Cell(22, 8, 'Total (RM)', 1, 0, 'C');
        $pdf->Cell(32, 8, 'Status / Tick', 1, 1, 'C');

        $pdf->SetFont('Arial', '', 9);
        if (count($reportRows) > 0) {
            foreach ($reportRows as $row) {
                $isDone = ((int)($row['is_done'] ?? 0) === 1 || strcasecmp((string)($row['status'] ?? ''), 'Completed') === 0);
                $st = $isDone ? '[DONE] Completed' : (string)($row['status'] ?? 'Pending');
                $trk = !empty($row['tracking_code']) ? (string)$row['tracking_code'] : sprintf('TRK-%s-%04d', date('Y'), (int)$row['order_id']);
                $prodName = substr((string)($row['product_name'] ?? 'Item'), 0, 22);
                $supName = substr((string)($row['supplier_name'] ?? 'Supplier'), 0, 18);

                $pdf->Cell(16, 8, '#' . (int)$row['order_id'], 1, 0, 'C');
                $pdf->Cell(30, 8, $trk, 1, 0, 'C');
                $pdf->Cell(42, 8, $prodName, 1, 0, 'L');
                $pdf->Cell(34, 8, $supName, 1, 0, 'L');
                $pdf->Cell(14, 8, (string)((int)($row['order_quantity'] ?? 0)), 1, 0, 'C');
                $pdf->Cell(22, 8, number_format((float)($row['total_price'] ?? 0), 2), 1, 0, 'R');
                $pdf->Cell(32, 8, $st, 1, 1, 'C');
            }
            $pdf->SetFont('Arial', 'B', 9);
            $pdf->Cell(136, 8, 'Total Order Value (' . count($reportRows) . ' orders, ' . $completedCount . ' Done)', 1, 0, 'R');
            $pdf->Cell(54, 8, 'RM ' . number_format($totalAmountRm, 2), 1, 1, 'R');
        } else {
            $pdf->Cell(190, 10, 'No order records found for the selected timeframe.', 1, 1, 'C');
        }
    } else {
        $pdf->SetFont('Arial', 'B', 9);
        $pdf->Cell(18, 8, 'ID', 1, 0, 'C');
        $pdf->Cell(54, 8, 'Product Name', 1, 0, 'C');
        $pdf->Cell(40, 8, 'Supplier', 1, 0, 'C');
        $pdf->Cell(18, 8, 'Stock', 1, 0, 'C');
        $pdf->Cell(25, 8, 'Unit (RM)', 1, 0, 'C');
        $pdf->Cell(35, 8, 'Last Updated', 1, 1, 'C');

        $pdf->SetFont('Arial', '', 9);
        if (count($reportRows) > 0) {
            foreach ($reportRows as $row) {
                $prodName = substr((string)($row['product_name'] ?? ''), 0, 28);
                $supName = substr((string)($row['supplier_name'] ?? 'General Supplier'), 0, 20);
                $lastDate = substr((string)($row['last_restocked_date'] ?? date('Y-m-d')), 0, 16);

                $pdf->Cell(18, 8, '#' . (int)$row['product_id'], 1, 0, 'C');
                $pdf->Cell(54, 8, $prodName, 1, 0, 'L');
                $pdf->Cell(40, 8, $supName, 1, 0, 'L');
                $pdf->Cell(18, 8, (string)((int)($row['quantity_in_stock'] ?? 0)), 1, 0, 'C');
                $pdf->Cell(25, 8, number_format((float)($row['price_per_unit'] ?? 0), 2), 1, 0, 'R');
                $pdf->Cell(35, 8, $lastDate, 1, 1, 'C');
            }
            $pdf->SetFont('Arial', 'B', 9);
            $pdf->Cell(130, 8, 'Total Estimated Stock Valuation (' . count($reportRows) . ' products)', 1, 0, 'R');
            $pdf->Cell(60, 8, 'RM ' . number_format($totalAmountRm, 2), 1, 1, 'R');
        } else {
            $pdf->Cell(190, 10, 'No inventory records found for the selected timeframe.', 1, 1, 'C');
        }
    }

    $isInline = ($action === 'open_pdf');
    invex_stream_pdf($pdf, $fileBaseName . '.pdf', $isInline);
}

// 2. Handle CSV / Excel Download
if ($action === 'csv') {
    while (ob_get_level() > 0) {
        @ob_end_clean();
    }
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $fileBaseName . '.csv"');
    header('Cache-Control: private, max-age=0, must-revalidate');

    $out = fopen('php://output', 'w');
    // UTF-8 BOM for Microsoft Excel compatibility
    fwrite($out, "\xEF\xBB\xBF");

    if ($reportType === 'orders') {
        fputcsv($out, ['Order ID', 'Tracking Code', 'Product Name', 'Supplier Name', 'Quantity', 'Total Price (RM)', 'Status', 'Ticked Done', 'Order Comment', 'Supplier Comment', 'Date Ordered']);
        foreach ($reportRows as $row) {
            $isDone = ((int)($row['is_done'] ?? 0) === 1 || strcasecmp((string)($row['status'] ?? ''), 'Completed') === 0);
            $trk = !empty($row['tracking_code']) ? (string)$row['tracking_code'] : sprintf('TRK-%s-%04d', date('Y'), (int)$row['order_id']);
            fputcsv($out, [
                '#' . (int)$row['order_id'],
                $trk,
                (string)($row['product_name'] ?? ''),
                (string)($row['supplier_name'] ?? ''),
                (int)($row['order_quantity'] ?? 0),
                number_format((float)($row['total_price'] ?? 0), 2, '.', ''),
                (string)($row['status'] ?? 'Pending'),
                $isDone ? 'YES (DONE)' : 'NO',
                (string)($row['order_comment'] ?? ''),
                (string)($row['supplier_comment'] ?? ''),
                (string)($row['date_ordered'] ?? ''),
            ]);
        }
    } else {
        fputcsv($out, ['Product ID', 'Product Name', 'Category', 'Supplier Name', 'Quantity In Stock', 'Price Per Unit (RM)', 'Total Stock Value (RM)', 'Last Restocked Date']);
        foreach ($reportRows as $row) {
            $qty = (int)($row['quantity_in_stock'] ?? 0);
            $price = (float)($row['price_per_unit'] ?? 0);
            fputcsv($out, [
                '#' . (int)$row['product_id'],
                (string)($row['product_name'] ?? ''),
                (string)($row['category'] ?? 'General'),
                (string)($row['supplier_name'] ?? ''),
                $qty,
                number_format($price, 2, '.', ''),
                number_format($qty * $price, 2, '.', ''),
                (string)($row['last_restocked_date'] ?? ''),
            ]);
        }
    }
    fclose($out);
    exit();
}

// 3. Handle Delete Orders for Timeframe
if ($action === 'delete' && $reportType === 'orders') {
    $deleteSql = "DELETE FROM orders WHERE $dateCondition";
    if (invex_query($con, $deleteSql)) {
        $_SESSION['message'] = 'Order report records for the selected timeframe were deleted.';
    } else {
        $_SESSION['error'] = 'Error deleting data: ' . invex_error($con);
    }
    header("Location: report.php");
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Generate Report - Invex</title>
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
            .invex-sidebar, .invex-mobile-topbar, .report-filter-form, .page-header button, .page-header a, footer {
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
            <h1>System Reports &amp; Exports</h1>
            <p>Generate, open in browser, print, or download PDF and Excel (CSV) reports for orders, tracking statuses, and stock inventory.</p>
        </div>
        <div>
            <?php $redirectUrl = ($_SESSION['role'] === 'employee') ? 'employee_dashboard.php' : 'admin_dashboard.php'; ?>
            <a href="<?php echo $redirectUrl; ?>" class="btn btn-secondary">Back to Dashboard</a>
        </div>
    </div>

    <!-- Report Summary KPIs -->
    <div class="kpi-grid">
        <div class="kpi-card">
            <div class="kpi-info">
                <div class="kpi-label">Report Category</div>
                <div class="kpi-value" style="font-size:1.35rem;"><?php echo $reportType === 'orders' ? 'Orders & Tracking' : 'Stock Inventory'; ?></div>
            </div>
        </div>
        <div class="kpi-card">
            <div class="kpi-info">
                <div class="kpi-label">Matching Records</div>
                <div class="kpi-value"><?php echo count($reportRows); ?></div>
            </div>
        </div>
        <div class="kpi-card">
            <div class="kpi-info">
                <div class="kpi-label"><?php echo $reportType === 'orders' ? 'Completed (Done)' : 'Healthy Stock Items'; ?></div>
                <div class="kpi-value"><?php echo $completedCount; ?></div>
            </div>
        </div>
        <div class="kpi-card">
            <div class="kpi-info">
                <div class="kpi-label"><?php echo $reportType === 'orders' ? 'Total Order Value' : 'Total Stock Value'; ?></div>
                <div class="kpi-value" style="font-size:1.35rem;">RM <?php echo number_format($totalAmountRm, 2); ?></div>
            </div>
        </div>
    </div>

    <div class="invex-card">
        <?php if (isset($_SESSION['message'])): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($_SESSION['message']); unset($_SESSION['message']); ?></div>
        <?php elseif (isset($_SESSION['error'])): ?>
            <div class="alert alert-danger"><?php echo htmlspecialchars($_SESSION['error']); unset($_SESSION['error']); ?></div>
        <?php endif; ?>

        <form method="get" action="report.php" class="report-filter-form" style="max-width:100%; margin:0 0 22px 0; padding:18px; background:#f8fafc; border:1px solid var(--invex-border); box-shadow:none;">
            <div class="report-filter-grid">
                <div>
                    <label for="report_type">Report Type</label>
                    <select name="report_type" id="report_type">
                        <option value="orders" <?php echo $reportType === 'orders' ? 'selected' : ''; ?>>Orders &amp; Tracking Report</option>
                        <option value="inventory" <?php echo $reportType === 'inventory' ? 'selected' : ''; ?>>Stock Inventory Report</option>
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
                <?php if ($reportType === 'orders' && $_SESSION['role'] === 'admin'): ?>
                <div>
                    <button type="submit" name="action" value="delete" class="btn btn-danger btn-sm" onclick="return confirm('Delete filtered order records?');">
                        Clear Filtered Orders
                    </button>
                </div>
                <?php endif; ?>
            </div>
        </form>

        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; margin-bottom:12px;">
            <h3 style="margin:0; font-size:1.05rem;">
                <?php echo $reportType === 'orders' ? 'Orders & Fulfillment Tracking Preview' : 'Current Stock Inventory Preview'; ?>
            </h3>
            <span style="font-size:0.82rem; color:var(--invex-text-muted);">Generated on: <?php echo htmlspecialchars($currentDateTime); ?></span>
        </div>

        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <?php if ($reportType === 'orders'): ?>
                            <th>Order ID</th>
                            <th>Tracking Code</th>
                            <th>Product &amp; Supplier</th>
                            <th>Qty</th>
                            <th>Total Price</th>
                            <th>Tick / Status</th>
                            <th>Latest Comment</th>
                            <th>Date Ordered</th>
                        <?php else: ?>
                            <th>Product ID</th>
                            <th>Product Name</th>
                            <th>Supplier</th>
                            <th>Quantity In Stock</th>
                            <th>Price Per Unit</th>
                            <th>Last Restocked Date</th>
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
                                    <td>
                                        <strong><?php echo htmlspecialchars((string)($row['product_name'] ?? '')); ?></strong><br>
                                        <small class="text-muted"><?php echo htmlspecialchars((string)($row['supplier_name'] ?? '')); ?></small>
                                    </td>
                                    <td><strong><?php echo (int)($row['order_quantity'] ?? 0); ?></strong></td>
                                    <td>RM <?php echo number_format((float)($row['total_price'] ?? 0), 2); ?></td>
                                    <td><span class="status-pill <?php echo $stClass; ?>"><?php echo htmlspecialchars($st); ?></span></td>
                                    <td><?php echo htmlspecialchars((string)$comment); ?></td>
                                    <td><?php echo htmlspecialchars((string)($row['date_ordered'] ?? '')); ?></td>
                                <?php else: ?>
                                    <td><strong>#<?php echo (int)$row['product_id']; ?></strong></td>
                                    <td><strong><?php echo htmlspecialchars((string)($row['product_name'] ?? '')); ?></strong></td>
                                    <td><?php echo htmlspecialchars((string)($row['supplier_name'] ?? 'General Supplier')); ?></td>
                                    <td><?php echo (int)($row['quantity_in_stock'] ?? 0); ?></td>
                                    <td>RM <?php echo number_format((float)($row['price_per_unit'] ?? 0), 2); ?></td>
                                    <td><?php echo htmlspecialchars((string)($row['last_restocked_date'] ?? '')); ?></td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="8" class="text-center text-muted">No records found for the selected timeframe. Try selecting "All Time" above.</td>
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
