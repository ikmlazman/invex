<?php
session_start();
require_once 'connect.php';

if (!isset($_SESSION['role'])) {
    header('Location: /login');
    exit();
}

$user_role = $_SESSION['role'];
$currentUsername = $_SESSION['username'] ?? ucfirst($user_role);
$supplier_id = (int)($_SESSION['supplier_id'] ?? 1);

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

function invex_supplier_update_order($con, $orderId, $newStatus, $quickRemark, $currentUsername, $user_role, $supplier_id) {
    $orderId = (int)$orderId;
    if ($orderId <= 0) return false;

    $ordRes = invex_query($con, "SELECT o.*, p.product_name
                                 FROM orders o
                                 LEFT JOIN product p ON o.product_id = p.product_id
                                 WHERE o.order_id = $orderId");
    $orderRow = $ordRes ? invex_fetch_assoc($ordRes) : null;
    if (!$orderRow) return false;

    $wasAlreadyDone = ((int)($orderRow['is_done'] ?? 0) === 1 || strcasecmp($orderRow['status'] ?? '', 'Completed') === 0);
    $isNowDone = (strcasecmp($newStatus, 'Completed') === 0) ? 1 : 0;
    $safeStatus = invex_escape($con, $newStatus);
    $completedAtSql = $isNowDone ? ", `completed_at` = NOW()" : "";

    $updSql = "UPDATE `orders`
               SET `status` = '$safeStatus',
                   `is_done` = $isNowDone,
                   `updated_at` = NOW()
                   $completedAtSql
               WHERE `order_id` = $orderId";

    if (!invex_query($con, $updSql)) {
        return false;
    }

    $prodId = (int)$orderRow['product_id'];
    $ordQty = (int)$orderRow['order_quantity'];

    if ($isNowDone && !$wasAlreadyDone && $prodId > 0 && $ordQty > 0) {
        invex_query($con, "UPDATE `product` SET `quantity_in_stock` = `quantity_in_stock` + $ordQty, `last_restocked_date` = NOW() WHERE `product_id` = $prodId");
        invex_query($con, "UPDATE `supplier_stock` SET `quantity_in_stock` = CASE WHEN `quantity_in_stock` >= $ordQty THEN `quantity_in_stock` - $ordQty ELSE 0 END WHERE `product_id` = $prodId AND `supplier_id` = $supplier_id");
    }

    if ($quickRemark !== '' || $isNowDone) {
        $remarkText = $quickRemark !== '' ? $quickRemark : "Order ticked as Completed (Done) by $currentUsername.";
        $safeRemark = invex_escape($con, $remarkText);
        $safeUser = invex_escape($con, $currentUsername);
        $safeRole = invex_escape($con, $user_role);
        invex_query($con, "INSERT INTO `order_comments` (`order_id`, `author_name`, `author_role`, `comment_text`, `created_at`)
                           VALUES ($orderId, '$safeUser', '$safeRole', '$safeRemark', NOW())");
        invex_query($con, "UPDATE `orders` SET `supplier_comment` = '$safeRemark' WHERE `order_id` = $orderId");
    }

    return true;
}

// 1. Handle Bulk Order Tick / Bulk Status Update at Supplier
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['bulk_supplier_action'])) {
    $selectedIds = $_POST['order_ids'] ?? [];
    $bulkStatus = trim($_POST['bulk_status'] ?? 'Completed');
    $bulkComment = trim($_POST['bulk_comment'] ?? '');
    $redirectTarget = !empty($_POST['redirect_to']) ? $_POST['redirect_to'] : '/supplier_order';

    if (!is_array($selectedIds) || count($selectedIds) === 0) {
        $_SESSION['flash_error'] = "Bulk Order Action Error: Please tick at least one order checkbox.";
    } else {
        $updatedCount = 0;
        foreach ($selectedIds as $rawId) {
            $oid = (int)$rawId;
            if (invex_supplier_update_order($con, $oid, $bulkStatus, $bulkComment, $currentUsername, $user_role, $supplier_id)) {
                $updatedCount++;
            }
        }
        if ($updatedCount > 0) {
            invex_send_telegram_channel('order', "[Supplier Bulk Update] $updatedCount order(s) marked as '$bulkStatus' by $currentUsername.");
            invex_send_telegram_channel('supplier', "[Supplier Fulfillment] $updatedCount order(s) updated to '$bulkStatus' by $currentUsername.");
            if (strcasecmp($bulkStatus, 'Completed') === 0) {
                invex_send_telegram_channel('cafe', "[Cafe Restock] Supplier $currentUsername completed $updatedCount order(s) — inventory updated.");
            }
            $_SESSION['flash_success'] = "Bulk Order Update Complete: $updatedCount order(s) marked as '$bulkStatus'.";
        } else {
            $_SESSION['flash_error'] = "No orders could be updated.";
        }
    }
    header("Location: $redirectTarget");
    exit();
}

// 2. Handle Single Order Tick as Done / Updating Single Order Status
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['tick_done']) || isset($_POST['update_status']))) {
    $orderId = (int)($_POST['order_id'] ?? 0);
    $newStatus = isset($_POST['tick_done']) ? 'Completed' : trim($_POST['status'] ?? 'Pending');
    $quickRemark = trim($_POST['supplier_comment'] ?? '');
    $redirectTarget = !empty($_POST['redirect_to']) ? $_POST['redirect_to'] : '/supplier_order';

    if (invex_supplier_update_order($con, $orderId, $newStatus, $quickRemark, $currentUsername, $user_role, $supplier_id)) {
        invex_send_telegram_channel('order', "[Order Status] Order #$orderId updated to '$newStatus' by supplier $currentUsername.");
        invex_send_telegram_channel('supplier', "[Supplier Fulfillment] Order #$orderId marked '$newStatus' by $currentUsername.");
        if (strcasecmp($newStatus, 'Completed') === 0) {
            invex_send_telegram_channel('cafe', "[Cafe Restock] Supplier $currentUsername completed Order #$orderId — inventory updated.");
        }
        $_SESSION['flash_success'] = (strcasecmp($newStatus, 'Completed') === 0)
            ? "Order #$orderId has been ticked as Done (Completed)!"
            : "Order #$orderId status updated to '$newStatus'.";
    } else {
        $_SESSION['flash_error'] = "Failed to update Order #$orderId.";
    }
    header("Location: $redirectTarget");
    exit();
}

// 3. Handle Adding a Comment to an Order
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_order_comment'])) {
    $orderId = (int)($_POST['order_id'] ?? 0);
    $commentText = trim($_POST['comment_text'] ?? '');
    $redirectTarget = !empty($_POST['redirect_to']) ? $_POST['redirect_to'] : '/supplier_order';

    if ($orderId <= 0 || $commentText === '') {
        $errorMsg = "Comment Error: Please enter a comment message before submitting.";
    } else {
        $safeText = invex_escape($con, $commentText);
        $safeUser = invex_escape($con, $currentUsername);
        $safeRole = invex_escape($con, $user_role);

        $insSql = "INSERT INTO `order_comments` (`order_id`, `author_name`, `author_role`, `comment_text`, `created_at`)
                   VALUES ($orderId, '$safeUser', '$safeRole', '$safeText', NOW())";
        if (invex_query($con, $insSql)) {
            invex_query($con, "UPDATE `orders` SET `supplier_comment` = '$safeText', `updated_at` = NOW() WHERE `order_id` = $orderId");
            invex_send_telegram_channel('order', "[Supplier Comment] Order #$orderId ($currentUsername): $commentText");
            $_SESSION['flash_success'] = "Comment posted on Order #$orderId.";
            header("Location: $redirectTarget");
            exit();
        } else {
            $errorMsg = "Database Error saving comment: " . invex_error($con);
        }
    }
}

// Fetch orders for supplier (or all orders for admin/employee)
if ($user_role === 'supplier') {
    $sql = "
        SELECT 
            orders.*,
            product.product_name,
            product.price_per_unit,
            (orders.order_quantity * COALESCE(product.price_per_unit, 0)) AS calculated_total,
            COALESCE(supplier.supplier_name, product.supplier_name, 'General Supplier') AS supplier_name
        FROM 
            orders
        JOIN 
            product ON orders.product_id = product.product_id
        LEFT JOIN 
            supplier ON product.supplier_id = supplier.supplier_id
        WHERE 
            (product.supplier_id = $supplier_id OR orders.supplier_id = $supplier_id)
        ORDER BY orders.order_id DESC
    ";
} else {
    $sql = "
        SELECT 
            orders.*,
            product.product_name,
            product.price_per_unit,
            (orders.order_quantity * COALESCE(product.price_per_unit, 0)) AS calculated_total,
            COALESCE(supplier.supplier_name, product.supplier_name, 'General Supplier') AS supplier_name
        FROM 
            orders
        LEFT JOIN 
            product ON orders.product_id = product.product_id
        LEFT JOIN 
            supplier ON product.supplier_id = supplier.supplier_id
        ORDER BY orders.order_id DESC
    ";
}

$result = invex_query($con, $sql);
$ordersList = [];
$totalOrders = 0;
$pendingOrders = 0;
$completedOrders = 0;

if ($result) {
    while ($row = invex_fetch_assoc($result)) {
        $ordersList[] = $row;
        $totalOrders++;
        $st = $row['status'] ?? 'Pending';
        $done = ((int)($row['is_done'] ?? 0) === 1 || strcasecmp($st, 'Completed') === 0);
        if ($done) {
            $completedOrders++;
        } else {
            $pendingOrders++;
        }
    }
}

// Fetch comments grouped by order_id
$commentsByOrder = [];
$cRes = invex_query($con, "SELECT * FROM `order_comments` ORDER BY `comment_id` ASC");
if ($cRes) {
    while ($cRow = invex_fetch_assoc($cRes)) {
        $oid = (int)$cRow['order_id'];
        $commentsByOrder[$oid][] = $cRow;
    }
}

function invex_supplier_step_index($status, $isDone) {
    if ($isDone || strcasecmp($status, 'Completed') === 0) return 4;
    if (strcasecmp($status, 'Shipped') === 0) return 3;
    if (strcasecmp($status, 'Processing') === 0) return 2;
    return 1;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Incoming Orders &amp; Bulk Fulfillment - Invex</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="invex.css?v=8">
    <style>
        .tracking-code-pill {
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
        .tracking-stepper {
            display: flex;
            align-items: center;
            gap: 5px;
            margin-top: 6px;
            flex-wrap: wrap;
        }
        .track-step {
            display: inline-flex;
            align-items: center;
            font-size: 0.71rem;
            font-weight: 700;
            padding: 2px 8px;
            border-radius: 999px;
            background: #f1f5f9;
            color: #94a3b8;
            border: 1px solid #e2e8f0;
        }
        .track-step.completed {
            background: #ecfdf5;
            color: #047857;
            border-color: #a7f3d0;
        }
        .track-step.current {
            background: #eef2ff;
            color: #4f46e5;
            border-color: #c7d2fe;
        }
        .tick-done-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 7px 14px;
            border-radius: 8px;
            font-size: 0.82rem;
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
        .done-badge {
            display: inline-flex;
            align-items: center;
            padding: 6px 12px;
            border-radius: 8px;
            background: #ecfdf5;
            color: #047857;
            border: 1px solid #a7f3d0;
            font-size: 0.82rem;
            font-weight: 700;
        }
        .bulk-action-bar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 12px;
            padding: 14px 16px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            margin-bottom: 14px;
        }
        .bulk-action-controls {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }
        .tick-checkbox {
            width: 18px;
            height: 18px;
            accent-color: #4f46e5;
            cursor: pointer;
        }
        .status-update-form {
            display: flex;
            align-items: center;
            gap: 6px;
            margin-top: 8px;
        }
        .status-update-form select {
            padding: 5px 8px;
            font-size: 0.8rem;
            width: auto;
        }
        .status-update-form button {
            padding: 5px 10px;
            font-size: 0.78rem;
        }
        .comment-box {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: 10px 12px;
            font-size: 0.82rem;
            text-align: left;
            min-width: 240px;
        }
        .comment-entry {
            padding: 5px 0;
            border-bottom: 1px dashed #e2e8f0;
        }
        .comment-entry:last-of-type {
            border-bottom: none;
        }
        .comment-author {
            font-weight: 700;
            color: #0f172a;
        }
        .comment-role {
            font-size: 0.7rem;
            text-transform: uppercase;
            padding: 1px 6px;
            border-radius: 4px;
            background: #e2e8f0;
            color: #475569;
            font-weight: 700;
            margin-left: 4px;
        }
        .inline-comment-form {
            display: flex;
            gap: 6px;
            margin-top: 8px;
        }
        .inline-comment-form input[type="text"] {
            padding: 5px 9px;
            font-size: 0.8rem;
        }
        .inline-comment-form button {
            padding: 5px 10px;
            font-size: 0.78rem;
            white-space: nowrap;
        }
    </style>
</head>
<body>
<?php include 'navbar.php'; ?>

<div class="container">
    <div class="page-header">
        <div>
            <h1>Incoming Orders &amp; Bulk Order Fulfillment</h1>
            <p>Track incoming café orders, tick single or bulk orders as Done, update shipment stages, and leave comments.</p>
        </div>
        <div>
            <a href="<?php echo ($user_role === 'admin') ? 'admin_dashboard.php' : (($user_role === 'employee') ? 'employee_dashboard.php' : 'supplier_dashboard.php'); ?>" class="btn btn-secondary">Back to Dashboard</a>
        </div>
    </div>

    <?php if ($successMsg): ?>
        <div class="alert alert-success"><?php echo htmlspecialchars($successMsg); ?></div>
    <?php endif; ?>
    <?php if ($errorMsg): ?>
        <div class="alert alert-danger"><?php echo htmlspecialchars($errorMsg); ?></div>
    <?php endif; ?>

    <!-- Supplier Order KPI Cards -->
    <div class="kpi-grid">
        <div class="kpi-card">
            <div class="kpi-info">
                <div class="kpi-label">Total Orders</div>
                <div class="kpi-value"><?php echo $totalOrders; ?></div>
            </div>
        </div>
        <div class="kpi-card">
            <div class="kpi-info">
                <div class="kpi-label">Pending / In Progress</div>
                <div class="kpi-value"><?php echo $pendingOrders; ?></div>
            </div>
        </div>
        <div class="kpi-card">
            <div class="kpi-info">
                <div class="kpi-label">Ticked Done (Completed)</div>
                <div class="kpi-value"><?php echo $completedOrders; ?></div>
            </div>
        </div>
    </div>

    <div class="invex-card">
        <h2 style="font-size: 1.25rem; margin-bottom: 14px;">Order Fulfillment &amp; Bulk Order Tick List</h2>

        <?php if (count($ordersList) === 0): ?>
            <p class="text-muted">No incoming orders found for your account.</p>
        <?php else: ?>
        <!-- Supplier Bulk Order Fulfillment Bar -->
        <form id="supplierBulkForm" method="POST" action="/supplier_order">
            <div class="bulk-action-bar">
                <div style="font-size: 0.86rem; font-weight: 700; color: #334155;">
                    Bulk Order Handler — Tick multiple orders below to process together:
                </div>
                <div class="bulk-action-controls">
                    <select name="bulk_status" class="form-control" style="width: auto; padding: 7px 12px; font-size: 0.85rem;">
                        <option value="Completed">Tick Selected Orders as Done (Completed)</option>
                        <option value="Shipped">Mark Selected Orders as Shipped</option>
                        <option value="Processing">Mark Selected Orders as Processing</option>
                        <option value="Pending">Mark Selected Orders as Pending</option>
                    </select>
                    <input type="text" name="bulk_comment" placeholder="Optional bulk delivery note..." style="width: 220px; padding: 7px 11px; font-size: 0.85rem;">
                    <button type="submit" name="bulk_supplier_action" value="1" class="btn btn-primary">Apply Bulk Update</button>
                </div>
            </div>
        </form>

        <table>
            <thead>
                <tr>
                    <th style="width: 44px; text-align: center;">
                        <input type="checkbox" class="tick-checkbox" onclick="toggleAllSupplierOrders(this)" title="Select All Orders">
                    </th>
                    <th>Order &amp; Tracking</th>
                    <th>Product Details</th>
                    <th>Qty &amp; Total</th>
                    <th>Current Status &amp; Progress</th>
                    <th>Tick Done / Update Status</th>
                    <th>Comments &amp; Notes</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($ordersList as $row):
                    $oid = (int)$row['order_id'];
                    $status = $row['status'] ?? 'Pending';
                    $isDone = ((int)($row['is_done'] ?? 0) === 1 || strcasecmp($status, 'Completed') === 0);
                    if ($isDone) {
                        $status = 'Completed';
                    }
                    $stepIdx = invex_supplier_step_index($status, $isDone);
                    $trkCode = !empty($row['tracking_code']) ? $row['tracking_code'] : sprintf('TRK-%s-%04d', date('Y'), $oid);
                    $totalPrice = isset($row['total_price']) && (float)$row['total_price'] > 0 ? (float)$row['total_price'] : (float)$row['calculated_total'];
                    $thread = $commentsByOrder[$oid] ?? [];
                ?>
                <tr>
                    <td style="text-align: center;">
                        <input type="checkbox" name="order_ids[]" value="<?php echo $oid; ?>" form="supplierBulkForm" class="tick-checkbox sup-order-cb">
                    </td>
                    <td>
                        <div><strong>Order #<?php echo $oid; ?></strong></div>
                        <div style="margin-top: 4px;"><span class="tracking-code-pill"><?php echo htmlspecialchars($trkCode); ?></span></div>
                        <div style="font-size: 0.75rem; color: #64748b; margin-top: 4px;"><?php echo htmlspecialchars($row['date_ordered']); ?></div>
                    </td>
                    <td>
                        <div><strong><?php echo htmlspecialchars($row['product_name'] ?? 'Product #' . $row['product_id']); ?></strong></div>
                        <div style="font-size: 0.8rem; color: #64748b;">ID: #<?php echo (int)$row['product_id']; ?> | RM <?php echo number_format((float)($row['price_per_unit'] ?? 0), 2); ?>/unit</div>
                        <?php if ($user_role !== 'supplier'): ?>
                            <div style="font-size: 0.8rem; color: #4f46e5;">Supplier: <?php echo htmlspecialchars($row['supplier_name']); ?></div>
                        <?php endif; ?>
                    </td>
                    <td>
                        <div><strong><?php echo (int)$row['order_quantity']; ?> units</strong></div>
                        <div style="font-size: 0.85rem; color: #4f46e5; font-weight: 700;">RM <?php echo number_format($totalPrice, 2); ?></div>
                    </td>
                    <td>
                        <?php if ($isDone): ?>
                            <span class="status-pill in-stock">Completed (Done)</span>
                        <?php elseif (strcasecmp($status, 'Shipped') === 0): ?>
                            <span class="status-pill in-stock">Shipped</span>
                        <?php elseif (strcasecmp($status, 'Processing') === 0): ?>
                            <span class="status-pill low-stock">Processing</span>
                        <?php else: ?>
                            <span class="status-pill low-stock">Pending</span>
                        <?php endif; ?>

                        <div class="tracking-stepper">
                            <span class="track-step <?php echo $stepIdx >= 1 ? ($stepIdx > 1 ? 'completed' : 'current') : ''; ?>">1. Placed</span>
                            <span class="track-step <?php echo $stepIdx >= 2 ? ($stepIdx > 2 ? 'completed' : 'current') : ''; ?>">2. Processing</span>
                            <span class="track-step <?php echo $stepIdx >= 3 ? ($stepIdx > 3 ? 'completed' : 'current') : ''; ?>">3. Shipped</span>
                            <span class="track-step <?php echo $stepIdx >= 4 ? 'completed' : ''; ?>">4. Done</span>
                        </div>
                    </td>
                    <td>
                        <?php if (!$isDone): ?>
                            <form method="POST" action="/supplier_order" style="margin-bottom: 6px;">
                                <input type="hidden" name="order_id" value="<?php echo $oid; ?>">
                                <button type="submit" name="tick_done" value="1" class="tick-done-btn" onclick="return confirm('Mark Order #<?php echo $oid; ?> as Done (Completed)?');">
                                    Tick Order as Done
                                </button>
                            </form>
                        <?php else: ?>
                            <div class="done-badge">[DONE] Order Ticked Done</div>
                        <?php endif; ?>

                        <form method="POST" action="/supplier_order" class="status-update-form">
                            <input type="hidden" name="order_id" value="<?php echo $oid; ?>">
                            <select name="status" class="form-control">
                                <option value="Pending" <?php echo strcasecmp($status, 'Pending') === 0 ? 'selected' : ''; ?>>Pending</option>
                                <option value="Processing" <?php echo strcasecmp($status, 'Processing') === 0 ? 'selected' : ''; ?>>Processing</option>
                                <option value="Shipped" <?php echo strcasecmp($status, 'Shipped') === 0 ? 'selected' : ''; ?>>Shipped</option>
                                <option value="Completed" <?php echo $isDone ? 'selected' : ''; ?>>Completed (Done)</option>
                            </select>
                            <button type="submit" name="update_status" value="1" class="btn btn-secondary">Save Status</button>
                        </form>
                    </td>
                    <td>
                        <div class="comment-box">
                            <?php if (!empty($row['order_comment']) && count($thread) === 0): ?>
                                <div class="comment-entry">
                                    <span class="comment-author">Order Note</span>:
                                    <span><?php echo htmlspecialchars($row['order_comment']); ?></span>
                                </div>
                            <?php endif; ?>
                            <?php if (!empty($row['supplier_comment']) && count($thread) === 0): ?>
                                <div class="comment-entry">
                                    <span class="comment-author">Supplier</span>:
                                    <span><?php echo htmlspecialchars($row['supplier_comment']); ?></span>
                                </div>
                            <?php endif; ?>
                            <?php foreach ($thread as $c): ?>
                                <div class="comment-entry">
                                    <span class="comment-author"><?php echo htmlspecialchars($c['author_name']); ?></span>
                                    <span class="comment-role"><?php echo htmlspecialchars($c['author_role']); ?></span>:
                                    <span><?php echo htmlspecialchars($c['comment_text']); ?></span>
                                </div>
                            <?php endforeach; ?>
                            <?php if (empty($row['order_comment']) && empty($row['supplier_comment']) && count($thread) === 0): ?>
                                <div style="color: #94a3b8; font-size: 0.78rem;">No comments yet.</div>
                            <?php endif; ?>

                            <form method="POST" action="/supplier_order" class="inline-comment-form">
                                <input type="hidden" name="order_id" value="<?php echo $oid; ?>">
                                <input type="text" name="comment_text" placeholder="Write a comment or delivery note..." required>
                                <button type="submit" name="add_order_comment" class="btn btn-primary">Post</button>
                            </form>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>
</div>

<footer>
    <p>© 2024 Invex. All rights reserved.</p>
</footer>

<script>
function toggleAllSupplierOrders(masterCb) {
    var boxes = document.querySelectorAll('.sup-order-cb');
    for (var i = 0; i < boxes.length; i++) {
        boxes[i].checked = masterCb.checked;
    }
}
</script>
</body>
</html>
