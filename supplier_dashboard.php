<?php
session_start();
require_once 'connect.php';

if (!isset($_SESSION['logged_in']) || $_SESSION['role'] !== 'supplier') {
    header('Location: login1.php');
    exit();
}

$supplierId = isset($_SESSION['supplier_id']) ? (int)$_SESSION['supplier_id'] : 1;
$username = $_SESSION['username'];

$successMsg = '';
$errorMsg = '';

if (isset($_SESSION['flash_success'])) {
    $successMsg = $_SESSION['flash_success'];
    unset($_SESSION['flash_success']);
}
if (isset($_SESSION['flash_error'])) {
    $errorMsg = $_SESSION['flash_error'];
    unset($_SESSION['flash_error']);
}

$stmt = $con->prepare("SELECT p.product_name, ss.quantity_in_stock
                       FROM supplier_stock ss 
                       JOIN product p ON ss.product_id = p.product_id 
                       WHERE ss.supplier_id = ?");
$stmt->bind_param("i", $supplierId);
$stmt->execute();
$supplierStockResult = $stmt->get_result();

$productNames = [];
$stockQuantities = [];
$totalStockAvailable = 0;
while ($row = $supplierStockResult->fetch_assoc()) {
    $productNames[] = $row['product_name'];
    $stockQuantities[] = (int)$row['quantity_in_stock'];
    $totalStockAvailable += (int)$row['quantity_in_stock'];
}

$supplierStmt = $con->prepare("SELECT supplier_name FROM supplier WHERE supplier_id = ?");
$supplierStmt->bind_param("i", $supplierId);
$supplierStmt->execute();
$supplierResult = $supplierStmt->get_result();
$supplier = $supplierResult->fetch_assoc();
$supplierName = $supplier['supplier_name'] ?? $username;

// Handle Price Update with Validation & Error Handling
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['product_id'], $_POST['new_price'])) {
    $productId = (int)$_POST['product_id'];
    $newPrice = (float)$_POST['new_price'];

    if ($productId <= 0 || $newPrice < 0) {
        $errorMsg = "Validation Error: Please enter a valid non-negative price.";
    } else {
        $stmt = $con->prepare("SELECT product_name, price_per_unit FROM product WHERE product_id = ? AND supplier_id = ?");
        $stmt->bind_param("ii", $productId, $supplierId);
        $stmt->execute();
        $product = $stmt->get_result()->fetch_assoc();

        if ($product) {
            $currentPrice = (float)$product['price_per_unit'];
            $productName = $product['product_name'];

            if ($newPrice != $currentPrice) {
                $updateStmt = $con->prepare("UPDATE product SET price_per_unit = ? WHERE product_id = ? AND supplier_id = ?");
                $updateStmt->bind_param("dii", $newPrice, $productId, $supplierId);
                if ($updateStmt->execute()) {
                    $change = $newPrice > $currentPrice ? 'increased' : 'decreased';
                    $message = "Supplier '$supplierName' has updated the price of '$productName' (ID: $productId). The price has been $change to RM " . number_format($newPrice, 2) . ".";
                    invex_send_telegram_channel('price', $message);

                    $_SESSION['flash_success'] = "Price for '$productName' updated to RM " . number_format($newPrice, 2) . ".";
                    header("Location: supplier_dashboard.php");
                    exit();
                } else {
                    $errorMsg = "Database Error updating price: " . invex_error($con);
                }
            } else {
                $errorMsg = "Notice: New price is identical to the current price (RM " . number_format($currentPrice, 2) . ").";
            }
        } else {
            $errorMsg = "Product not found.";
        }
    }
}

$stmt = $con->prepare("SELECT * FROM `product` WHERE supplier_id = ?");
$stmt->bind_param("i", $supplierId);
$stmt->execute();
$result = $stmt->get_result();

$suppliedProducts = [];
while ($pRow = $result->fetch_assoc()) {
    $suppliedProducts[] = $pRow;
    if (!in_array($pRow['product_name'], $productNames, true)) {
        $productNames[] = $pRow['product_name'];
        $stockQuantities[] = (int)$pRow['quantity_in_stock'];
        $totalStockAvailable += (int)$pRow['quantity_in_stock'];
    }
}

// Fetch incoming orders for this supplier
$ordersSql = "
    SELECT o.*, p.product_name, p.price_per_unit,
           (o.order_quantity * COALESCE(p.price_per_unit, 0)) AS calculated_total
    FROM orders o 
    JOIN product p ON o.product_id = p.product_id 
    WHERE (p.supplier_id = $supplierId OR o.supplier_id = $supplierId)
    ORDER BY o.order_id DESC
";
$orderRes = invex_query($con, $ordersSql);
$supplierOrders = [];
$pendingOrdersCount = 0;
$completedOrdersCount = 0;
if ($orderRes) {
    while ($oRow = invex_fetch_assoc($orderRes)) {
        $supplierOrders[] = $oRow;
        $done = ((int)($oRow['is_done'] ?? 0) === 1 || strcasecmp($oRow['status'] ?? '', 'Completed') === 0);
        if ($done) {
            $completedOrdersCount++;
        } else {
            $pendingOrdersCount++;
        }
    }
}
$orderCount = count($supplierOrders);

if (isset($_POST['fetch_orders']) && $_POST['fetch_orders'] === 'true') {
    echo json_encode($supplierOrders);
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Supplier Dashboard - Invex</title>
    <link rel="stylesheet" href="invex.css?v=7">
    <style>
        .chart-container {
            display: grid;
            grid-template-columns: 320px 1fr;
            gap: 28px;
            align-items: center;
        }
        .chart-box {
            display: flex;
            justify-content: center;
            align-items: center;
            background: #f8fafc;
            border: 1px solid var(--invex-border);
            border-radius: 12px;
            padding: 16px;
        }
        .inline-price-form {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            max-width: 320px;
            margin: 0 auto;
        }
        .inline-price-form input[type="number"] {
            width: 150px;
        }
        .tracking-code-pill {
            display: inline-block;
            font-family: monospace;
            font-size: 0.76rem;
            font-weight: 700;
            padding: 2px 7px;
            border-radius: 5px;
            background: #eef2ff;
            color: #4f46e5;
            border: 1px solid #c7d2fe;
        }
        .tick-done-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 5px;
            padding: 6px 12px;
            border-radius: 7px;
            font-size: 0.8rem;
            font-weight: 700;
            background: #059669;
            color: #ffffff;
            border: none;
            cursor: pointer;
            transition: all 0.15s ease;
        }
        .tick-done-btn:hover {
            background: #047857;
        }
        .tick-done-btn svg, .done-badge svg {
            width: 15px;
            height: 15px;
            stroke: currentColor;
            stroke-width: 2.5;
            fill: none;
        }
        .done-badge {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 5px 10px;
            border-radius: 7px;
            background: #ecfdf5;
            color: #047857;
            border: 1px solid #a7f3d0;
            font-size: 0.8rem;
            font-weight: 700;
        }
        th, td {
            text-align: center;
        }
        @media (max-width: 860px) {
            .chart-container {
                grid-template-columns: 1fr;
            }
        }
    </style>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body>
    
    <?php include 'navbar.php'; ?>

    <div class="container">
        <div class="page-header">
            <div>
                <h1>Welcome, <?php echo htmlspecialchars($supplierName); ?></h1>
                <p>Manage your product pricing, stock availability, and tick incoming café orders as Done.</p>
            </div>
            <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                <a href="posts.php" class="btn btn-secondary">Post Board</a>
                <a href="supplier_order.php" class="btn btn-secondary">Full Order Tracking (<?php echo $orderCount; ?>)</a>
                <a href="supplier_stock_entry.php" class="btn btn-secondary">Update Stock Entry</a>
                <a href="supplier_inventory.php" class="btn btn-primary">+ Add New Item</a>
            </div>
        </div>

        <?php if ($successMsg): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($successMsg); ?></div>
        <?php endif; ?>
        <?php if ($errorMsg): ?>
            <div class="alert alert-danger"><?php echo htmlspecialchars($errorMsg); ?></div>
        <?php endif; ?>

        <!-- KPI Summary Cards -->
        <div class="kpi-grid">
            <div class="kpi-card">
                <div class="kpi-info">
                    <div class="kpi-label">Supplied Products</div>
                    <div class="kpi-value"><?php echo count($suppliedProducts); ?></div>
                </div>
            </div>
            <div class="kpi-card">
                <div class="kpi-info">
                    <div class="kpi-label">Available Stock Units</div>
                    <div class="kpi-value"><?php echo $totalStockAvailable; ?></div>
                </div>
            </div>
            <div class="kpi-card">
                <div class="kpi-info">
                    <div class="kpi-label">Pending Orders</div>
                    <div class="kpi-value"><?php echo $pendingOrdersCount; ?></div>
                </div>
            </div>
            <div class="kpi-card">
                <div class="kpi-info">
                    <div class="kpi-label">Ticked Done Orders</div>
                    <div class="kpi-value"><?php echo $completedOrdersCount; ?></div>
                </div>
            </div>
        </div>

        <!-- Incoming Orders & Quick Tick-as-Done + Bulk Order Handler (Visible Directly on Supplier Dashboard) -->
        <div class="invex-card">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 14px; flex-wrap: wrap; gap: 10px;">
                <h2 style="margin: 0; font-size: 1.25rem;">Incoming Café Orders &amp; Bulk Order Handler</h2>
                <a href="supplier_order.php" class="btn btn-secondary">Open Detailed Order Tracker &amp; Comments</a>
            </div>
            <?php if (count($supplierOrders) > 0): ?>
            <form id="dashSupplierBulkForm" method="POST" action="supplier_order.php" style="margin-bottom: 12px;">
                <input type="hidden" name="redirect_to" value="supplier_dashboard.php">
                <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; padding: 12px 14px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px;">
                    <span style="font-size: 0.85rem; font-weight: 700; color: #334155;">Tick multiple orders below for Bulk Order fulfillment:</span>
                    <div style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
                        <select name="bulk_status" class="form-control" style="width: auto; padding: 6px 10px; font-size: 0.84rem;">
                            <option value="Completed">Tick Selected as Done (Completed)</option>
                            <option value="Shipped">Mark Selected as Shipped</option>
                            <option value="Processing">Mark Selected as Processing</option>
                        </select>
                        <input type="text" name="bulk_comment" placeholder="Optional bulk delivery note..." style="width: 190px; padding: 6px 10px; font-size: 0.84rem;">
                        <button type="submit" name="bulk_supplier_action" value="1" class="btn btn-primary">Apply Bulk Update</button>
                    </div>
                </div>
            </form>
            <table>
                <thead>
                    <tr>
                        <th style="width: 42px; text-align: center;">
                            <input type="checkbox" style="width: 17px; height: 17px; accent-color: #4f46e5; cursor: pointer;" onclick="var cbs=document.querySelectorAll('.dash-sup-cb');for(var i=0;i<cbs.length;i++)cbs[i].checked=this.checked;">
                        </th>
                        <th>Order &amp; Tracking</th>
                        <th>Date Ordered</th>
                        <th>Product Name</th>
                        <th>Quantity</th>
                        <th>Total Price</th>
                        <th>Status</th>
                        <th>Tick Done &amp; Comment</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($supplierOrders as $ord):
                        $oid = (int)$ord['order_id'];
                        $st = $ord['status'] ?? 'Pending';
                        $isDone = ((int)($ord['is_done'] ?? 0) === 1 || strcasecmp($st, 'Completed') === 0);
                        if ($isDone) $st = 'Completed';
                        $trk = !empty($ord['tracking_code']) ? $ord['tracking_code'] : sprintf('TRK-%s-%04d', date('Y'), $oid);
                        $tot = isset($ord['total_price']) && (float)$ord['total_price'] > 0 ? (float)$ord['total_price'] : (float)$ord['calculated_total'];
                    ?>
                    <tr>
                        <td style="text-align: center;">
                            <input type="checkbox" name="order_ids[]" value="<?php echo $oid; ?>" form="dashSupplierBulkForm" class="dash-sup-cb" style="width: 17px; height: 17px; accent-color: #4f46e5; cursor: pointer;">
                        </td>
                        <td>
                            <strong>#<?php echo $oid; ?></strong><br>
                            <span class="tracking-code-pill"><?php echo htmlspecialchars($trk); ?></span>
                        </td>
                        <td><?php echo htmlspecialchars($ord['date_ordered']); ?></td>
                        <td><strong><?php echo htmlspecialchars($ord['product_name']); ?></strong></td>
                        <td><?php echo (int)$ord['order_quantity']; ?> units</td>
                        <td>RM <?php echo number_format($tot, 2); ?></td>
                        <td>
                            <?php if ($isDone): ?>
                                <span class="status-pill in-stock">Completed (Done)</span>
                            <?php elseif (strcasecmp($st, 'Shipped') === 0): ?>
                                <span class="status-pill in-stock">Shipped</span>
                            <?php elseif (strcasecmp($st, 'Processing') === 0): ?>
                                <span class="status-pill low-stock">Processing</span>
                            <?php else: ?>
                                <span class="status-pill low-stock">Pending</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if (!$isDone): ?>
                                <form method="POST" action="supplier_order.php" style="display: flex; gap: 6px; justify-content: center; align-items: center; flex-wrap: wrap;">
                                    <input type="hidden" name="order_id" value="<?php echo $oid; ?>">
                                    <input type="hidden" name="redirect_to" value="supplier_dashboard.php">
                                    <input type="text" name="supplier_comment" placeholder="Optional delivery note..." style="width: 170px; padding: 5px 8px; font-size: 0.8rem;">
                                    <button type="submit" name="tick_done" value="1" class="tick-done-btn">
                                        Tick Done
                                    </button>
                                </form>
                            <?php else: ?>
                                <div class="done-badge">
                                    Done (Completed)
                                </div>
                                <?php if (!empty($ord['supplier_comment'])): ?>
                                    <div style="font-size: 0.75rem; color: #64748b; margin-top: 3px;">"<?php echo htmlspecialchars($ord['supplier_comment']); ?>"</div>
                                <?php endif; ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php else: ?>
                <p class="text-muted">No incoming orders placed yet.</p>
            <?php endif; ?>
        </div>

        <!-- Pie chart & Stock summary -->
        <div class="invex-card">
            <h2 style="margin-bottom: 18px; font-size: 1.25rem;">Stock Availability Overview</h2>
            <div class="chart-container">
                <div class="chart-box">
                    <canvas id="supplierStockChart" width="280" height="280"></canvas>
                </div>

                <table class="stock-table" style="margin: 0;">
                    <thead>
                        <tr>
                            <th>Product Name</th>
                            <th>Quantity In Stock</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($productNames) > 0): ?>
                            <?php foreach ($productNames as $index => $productName) { ?>
                            <tr>
                                <td><?php echo htmlspecialchars($productName); ?></td>
                                <td><strong><?php echo htmlspecialchars($stockQuantities[$index]); ?></strong></td>
                            </tr>
                            <?php } ?>
                        <?php else: ?>
                            <tr><td colspan="2">No stock records found yet.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="invex-card">
            <h2 style="font-size: 1.25rem;">Product List &amp; Pricing</h2>
            <table>
                <thead>
                    <tr>
                        <th>Product ID</th>
                        <th>Product Name</th>
                        <th>Price (RM)</th>
                        <th>Update Price</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($suppliedProducts) > 0): ?>
                        <?php foreach ($suppliedProducts as $row) { ?>
                        <tr>
                            <td><strong>#<?php echo $row['product_id']; ?></strong></td>
                            <td><?php echo htmlspecialchars($row['product_name']); ?></td>
                            <td>RM <?php echo number_format((float)$row['price_per_unit'], 2); ?></td>
                            <td>
                                <form method="POST" action="supplier_dashboard.php" class="inline-price-form">
                                    <input type="hidden" name="product_id" value="<?php echo $row['product_id']; ?>">
                                    <input type="number" name="new_price" step="0.01" min="0" required placeholder="New Price (RM)">
                                    <button type="submit" class="btn btn-primary">Update Price</button>
                                </form>
                            </td>
                        </tr>
                        <?php } ?>
                    <?php else: ?>
                        <tr><td colspan="4">No products assigned to this supplier yet.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <footer>
        <p>© 2024 Invex. All rights reserved.</p>
    </footer>

<script>
const ctx = document.getElementById('supplierStockChart').getContext('2d');
const supplierStockChart = new Chart(ctx, {
    type: 'pie',
    data: {
        labels: <?php echo json_encode($productNames); ?>,
        datasets: [{
            label: 'Stock Availability',
            data: <?php echo json_encode($stockQuantities); ?>,
            backgroundColor: [
                '#4f46e5', '#0284c7', '#059669', '#d97706', '#e11d48', '#7c3aed'
            ],
        }]
    },
    options: {
        responsive: false,
        plugins: {
            legend: {
                position: 'top',
            },
            title: {
                display: true,
                text: 'Stock Availability per Product'
            }
        }
    }
});
</script>
</body>
</html>
