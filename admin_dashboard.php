<?php
session_start();

if (!isset($_SESSION['role']) || $_SESSION['role'] != 'admin') {
    header('Location: login1.php');
    exit();
}

require_once 'connect.php';

$flashSuccess = '';
$flashError = '';
if (isset($_SESSION['flash_success'])) {
    $flashSuccess = $_SESSION['flash_success'];
    unset($_SESSION['flash_success']);
}
if (isset($_SESSION['flash_error'])) {
    $flashError = $_SESSION['flash_error'];
    unset($_SESSION['flash_error']);
}

$sql = "
    SELECT 
        product.product_id,
        product.product_name,
        product.category,
        COALESCE(supplier.supplier_name, product.supplier_name, 'General Supplier') AS supplier_name,
        product.quantity_in_stock,
        product.price_per_unit
    FROM 
        product
    LEFT JOIN 
        supplier ON product.supplier_id = supplier.supplier_id
    ORDER BY product.product_id ASC
";
$result = invex_query($con, $sql);

$supplier_id = isset($_GET['supplier_id']) && is_numeric($_GET['supplier_id']) ? intval($_GET['supplier_id']) : 0;
$supplier_query = "SELECT username, supplier_name FROM supplier WHERE supplier_id = $supplier_id";
$supplier_result = invex_query($con, $supplier_query);
$supplier = invex_fetch_assoc($supplier_result);

$allProducts = [];
$lowStockProducts = [];
$totalProducts = 0;
$totalUnits = 0;
$lowStockCount = 0;
$outOfStockCount = 0;

if ($result) {
    while ($row = invex_fetch_assoc($result)) {
        $allProducts[] = $row;
        $qty = (int)$row['quantity_in_stock'];
        $totalProducts++;
        $totalUnits += $qty;
        if ($qty === 0) {
            $outOfStockCount++;
        } elseif ($qty <= 5) {
            $lowStockCount++;
        }
        if ($qty <= 5) {
            $lowStockProducts[] = $row;
        }
    }
}

$allOrders = [];
$ordRes = invex_query($con, "SELECT o.*,
                                    COALESCE(p.product_name, 'Item') AS product_name,
                                    COALESCE(s.supplier_name, p.supplier_name, 'General Supplier') AS supplier_name
                             FROM orders o
                             LEFT JOIN product p ON o.product_id = p.product_id
                             LEFT JOIN supplier s ON COALESCE(o.supplier_id, p.supplier_id) = s.supplier_id
                             ORDER BY o.order_id DESC");
$orderCount = 0;
$doneOrderCount = 0;
if ($ordRes) {
    while ($ordRow = invex_fetch_assoc($ordRes)) {
        $allOrders[] = $ordRow;
        $orderCount++;
        if ((int)($ordRow['is_done'] ?? 0) === 1 || strcasecmp($ordRow['status'] ?? '', 'Completed') === 0) {
            $doneOrderCount++;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - Invex</title>
    <link rel="stylesheet" href="invex.css?v=8">
    <style>
        .section-toolbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
            margin-bottom: 18px;
        }
        .section-toolbar h2 {
            margin: 0;
            font-size: 1.25rem;
        }
        .toolbar-actions {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }
        .action-cell {
            display: flex;
            gap: 8px;
            justify-content: center;
            flex-wrap: wrap;
        }
        .inline-stock-form {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 5px 7px;
            margin: 0;
            background-color: #f8fafc;
            border-radius: 8px;
            border: 1px solid var(--invex-border);
        }
        .inline-stock-form input[type="number"] {
            width: 70px;
            padding: 5px 8px;
            font-size: 0.84rem;
        }
        .inline-stock-form button {
            padding: 5px 11px;
            font-size: 0.8rem;
        }
        th, td {
            text-align: center;
        }
        .bulk-bar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 12px;
            background: #eef2ff;
            border: 1px solid #c7d2fe;
            border-radius: 10px;
            padding: 12px 16px;
            margin-bottom: 14px;
        }
        .bulk-bar-controls {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
        }
        .bulk-bar-controls select,
        .bulk-bar-controls input[type="text"] {
            margin: 0;
            padding: 8px 12px;
            font-size: 0.84rem;
            background: #ffffff;
            width: auto;
        }
        .tracking-steps {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            flex-wrap: wrap;
            font-size: 0.75rem;
            font-weight: 700;
        }
        .track-step {
            padding: 3px 8px;
            border-radius: 999px;
            border: 1px solid #cbd5e1;
            background: #f8fafc;
            color: #64748b;
        }
        .track-step.active {
            background: #eef2ff;
            border-color: #4f46e5;
            color: #4f46e5;
        }
        .track-step.done {
            background: #ecfdf5;
            border-color: #10b981;
            color: #047857;
        }
        .tracking-code-badge {
            display: inline-block;
            font-family: monospace;
            font-size: 0.78rem;
            font-weight: 700;
            padding: 3px 8px;
            border-radius: 6px;
            background: #eef2ff;
            color: #4f46e5;
            border: 1px solid #c7d2fe;
        }
        .tick-done-box {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 5px 10px;
            border-radius: 8px;
            font-weight: 700;
            font-size: 0.8rem;
            background: #ecfdf5;
            color: #047857;
            border: 1px solid #a7f3d0;
        }
        .order-chk {
            width: 18px;
            height: 18px;
            accent-color: #4f46e5;
            cursor: pointer;
        }
    </style>
</head>
<body>

    <?php include 'navbar.php'; ?>

    <div class="container">
        <div class="page-header">
            <div>
                <h1>Admin Dashboard</h1>
                <p>Welcome back, <strong><?php echo htmlspecialchars($_SESSION['username']); ?></strong>. Manage inventory, users, bulk orders, live order tracking, and workspace posts.</p>
            </div>
            <div class="toolbar-actions">
                <a href="posts.php" class="btn btn-secondary">Post Board</a>
                <a href="pos.php" class="btn btn-secondary">POS Terminal</a>
                <a href="product.php" class="btn btn-secondary">+ Add Product</a>
                <a href="manage_orders.php" class="btn btn-primary">Create / Bulk Orders</a>
            </div>
        </div>

        <?php if ($flashSuccess !== ''): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($flashSuccess); ?></div>
        <?php endif; ?>
        <?php if ($flashError !== ''): ?>
            <div class="alert alert-danger"><?php echo htmlspecialchars($flashError); ?></div>
        <?php endif; ?>

        <!-- KPI Summary Cards -->
        <div class="kpi-grid">
            <div class="kpi-card">
                <div class="kpi-info">
                    <div class="kpi-label">Total Products</div>
                    <div class="kpi-value"><?php echo $totalProducts; ?></div>
                </div>
            </div>
            <div class="kpi-card">
                <div class="kpi-info">
                    <div class="kpi-label">Total Units in Stock</div>
                    <div class="kpi-value"><?php echo $totalUnits; ?></div>
                </div>
            </div>
            <div class="kpi-card">
                <div class="kpi-info">
                    <div class="kpi-label">Low / Out of Stock</div>
                    <div class="kpi-value"><?php echo ($lowStockCount + $outOfStockCount); ?></div>
                </div>
            </div>
            <div class="kpi-card">
                <div class="kpi-info">
                    <div class="kpi-label">Orders (Done / Total)</div>
                    <div class="kpi-value"><?php echo $doneOrderCount . ' / ' . $orderCount; ?></div>
                </div>
            </div>
        </div>

        <!-- Live Order Tracking & Bulk Order Tick Controls -->
        <div class="invex-card" style="margin-bottom: 24px;">
            <div class="section-toolbar">
                <div>
                    <h2>Live Order Tracking & Bulk Order Tick Controls</h2>
                    <p style="margin:4px 0 0; font-size:0.86rem; color:var(--invex-text-muted);">
                        Track order delivery progress, tick single or bulk orders as Done (automatically restocking inventory), or leave order comments.
                    </p>
                </div>
                <div class="toolbar-actions">
                    <a href="manage_orders.php" class="btn btn-primary">+ Create Single or Bulk Order</a>
                </div>
            </div>

            <form method="POST" action="manage_orders.php" style="max-width:100%; padding:0; margin:0 0 12px 0; border:none; box-shadow:none; background:transparent;">
                <input type="hidden" name="redirect_to" value="admin_dashboard.php">
                <div class="bulk-bar">
                    <div style="display:flex; align-items:center; gap:10px;">
                        <input type="checkbox" id="select_all_admin_orders" class="order-chk" onclick="toggleAdminOrders(this)">
                        <label for="select_all_admin_orders" style="margin:0; font-size:0.88rem; font-weight:700; color:#1e1b4b; cursor:pointer;">
                            Select All Orders for Bulk Tick / Status Update
                        </label>
                    </div>
                    <div class="bulk-bar-controls">
                        <select name="bulk_status">
                            <option value="Completed">Tick Selected as Done (Completed)</option>
                            <option value="Processing">Mark Selected as Processing</option>
                            <option value="Shipped">Mark Selected as Shipped</option>
                            <option value="Pending">Reset Selected to Pending</option>
                        </select>
                        <input type="text" name="bulk_comment" placeholder="Optional bulk note / comment...">
                        <button type="submit" name="bulk_order_action" value="1" class="btn btn-success btn-sm">Apply to Ticked Orders</button>
                    </div>
                </div>

                <table>
                    <thead>
                        <tr>
                            <th style="width:42px;">Tick</th>
                            <th>Order & Tracking</th>
                            <th>Product & Supplier</th>
                            <th>Qty & Total</th>
                            <th>Tracking Progress</th>
                            <th>Tick Done / Quick Action</th>
                            <th>Order Comments</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($allOrders) > 0): ?>
                            <?php foreach ($allOrders as $ord):
                                $oid = (int)$ord['order_id'];
                                $st = trim($ord['status'] ?? 'Pending');
                                if ($st === '') $st = 'Pending';
                                $isDone = ((int)($ord['is_done'] ?? 0) === 1 || strcasecmp($st, 'Completed') === 0);
                                $trackCode = !empty($ord['tracking_code']) ? $ord['tracking_code'] : ('TRK-' . str_pad((string)$oid, 4, '0', STR_PAD_LEFT));

                                $step1 = 'done';
                                $step2 = (in_array(strtolower($st), ['processing', 'shipped', 'completed'], true) || $isDone) ? 'done' : 'active';
                                $step3 = (in_array(strtolower($st), ['shipped', 'completed'], true) || $isDone) ? 'done' : '';
                                $step4 = $isDone ? 'done' : '';
                            ?>
                            <tr>
                                <td>
                                    <input type="checkbox" name="order_ids[]" value="<?php echo $oid; ?>" class="order-chk admin-order-row-chk">
                                </td>
                                <td>
                                    <strong>#<?php echo $oid; ?></strong><br>
                                    <span class="tracking-code-badge"><?php echo htmlspecialchars($trackCode); ?></span><br>
                                    <small style="color:var(--invex-text-muted);"><?php echo htmlspecialchars($ord['order_date'] ?? ''); ?></small>
                                </td>
                                <td>
                                    <strong><?php echo htmlspecialchars($ord['product_name']); ?></strong><br>
                                    <small style="color:var(--invex-text-muted);">Supplier: <?php echo htmlspecialchars($ord['supplier_name']); ?></small>
                                </td>
                                <td>
                                    <strong><?php echo (int)$ord['order_quantity']; ?> units</strong><br>
                                    <small style="color:var(--invex-primary); font-weight:700;">RM <?php echo number_format((float)$ord['total_price'], 2); ?></small>
                                </td>
                                <td>
                                    <div class="tracking-steps">
                                        <span class="track-step <?php echo $step1; ?>">1. Placed</span>
                                        <span class="track-step <?php echo $step2; ?>">2. Processing</span>
                                        <span class="track-step <?php echo $step3; ?>">3. Shipped</span>
                                        <span class="track-step <?php echo $step4; ?>">4. Done</span>
                                    </div>
                                </td>
                                <td>
                                    <?php if ($isDone): ?>
                                        <div class="tick-done-box">[DONE] Ticked Complete</div>
                                    <?php else: ?>
                                        <button type="submit" name="tick_single_done" value="<?php echo $oid; ?>" class="btn btn-success btn-sm">
                                            [ ] Tick as Done
                                        </button>
                                    <?php endif; ?>
                                </td>
                                <td style="font-size:0.8rem; text-align:left; max-width:210px;">
                                    <?php if (!empty($ord['order_comment'])): ?>
                                        <div><strong>Team:</strong> <?php echo htmlspecialchars($ord['order_comment']); ?></div>
                                    <?php endif; ?>
                                    <?php if (!empty($ord['supplier_comment'])): ?>
                                        <div style="color:#047857;"><strong>Supplier:</strong> <?php echo htmlspecialchars($ord['supplier_comment']); ?></div>
                                    <?php endif; ?>
                                    <?php if (empty($ord['order_comment']) && empty($ord['supplier_comment'])): ?>
                                        <span style="color:var(--invex-text-muted);">No comments yet</span>
                                    <?php endif; ?>
                                    <div style="margin-top:4px;">
                                        <a href="manage_orders.php" style="font-size:0.76rem; font-weight:700; color:var(--invex-primary);">Add / View Thread</a>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="7" class="text-center text-muted">No orders placed yet. Click "+ Create Single or Bulk Order" to place an order.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </form>
        </div>

        <div class="invex-card">
            <div class="section-toolbar">
                <h2>Inventory Management</h2>
                <div class="toolbar-actions">
                    <a href="displayproduct.php" class="btn btn-secondary">Full Product Catalog</a>
                    <a href="inventorybulk.php" class="btn btn-ikmal">Bulk Update</a>
                </div>
            </div>

            <?php if (count($allProducts) > 0): ?>
            <table>
                <thead>
                    <tr>
                        <th>Product ID</th>
                        <th>Item Name</th>
                        <th>Quantity in Stock</th>
                        <th>Status</th>
                        <th>Price per Unit (RM)</th>
                        <th>Supplier Name</th>
                        <th>Quick Stock Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($allProducts as $row):
                        $qty = (int)$row['quantity_in_stock'];
                        if ($qty === 0) {
                            $statusClass = 'out-stock';
                            $statusLabel = 'Out of Stock';
                        } elseif ($qty <= 5) {
                            $statusClass = 'low-stock';
                            $statusLabel = 'Low Stock';
                        } else {
                            $statusClass = 'in-stock';
                            $statusLabel = 'In Stock';
                        }
                    ?>
                    <tr>
                        <td><strong>#<?php echo htmlspecialchars($row['product_id']); ?></strong></td>
                        <td><strong><?php echo htmlspecialchars($row['product_name']); ?></strong></td>
                        <td><?php echo $qty; ?></td>
                        <td><span class="status-pill <?php echo $statusClass; ?>"><?php echo $statusLabel; ?></span></td>
                        <td>RM <?php echo number_format((float)$row['price_per_unit'], 2); ?></td>
                        <td><?php echo htmlspecialchars($row['supplier_name']); ?></td>
                        <td>
                            <div class="action-cell">
                                <form action="update_inventory.php" method="post" class="inline-stock-form">
                                    <input type="hidden" name="product_id" value="<?php echo $row['product_id']; ?>">
                                    <input type="number" id="add_quantity_<?php echo $row['product_id']; ?>" name="quantity" min="1" placeholder="+ Qty" required>
                                    <button type="submit" name="add" class="btn btn-success">Add</button>
                                </form>

                                <form action="update_inventory.php" method="post" class="inline-stock-form">
                                    <input type="hidden" name="product_id" value="<?php echo $row['product_id']; ?>">
                                    <input type="number" id="deduct_quantity_<?php echo $row['product_id']; ?>" name="quantity" min="1" placeholder="- Qty" required>
                                    <button type="submit" name="deduct" class="btn btn-danger">Deduct</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php else: ?>
            <p class="text-center text-muted">No products found in the inventory.</p>
            <?php endif; ?>
        </div>
    </div>

    <footer>
        <p>© 2024 Invex. All rights reserved.</p>
    </footer>

<script>
function toggleAdminOrders(masterChk) {
    var boxes = document.querySelectorAll('.admin-order-row-chk');
    for (var i = 0; i < boxes.length; i++) {
        boxes[i].checked = masterChk.checked;
    }
}
</script>
   
</body>
</html>
