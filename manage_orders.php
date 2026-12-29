<?php
session_start();
require_once 'connect.php';

if (!isset($_SESSION['role'])) {
    header('Location: /login');
    exit();
}

$currentRole = $_SESSION['role'];
$currentUsername = $_SESSION['username'] ?? ucfirst($currentRole);
$is_admin = ($currentRole === 'admin');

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

// Telegram alerts are routed via invex_send_telegram_channel('order' | 'supplier' | 'cafe', ...)

// Helper function to update a single order's status / tick as done
function invex_process_order_status_change($con, $orderId, $newStatus, $commentText, $actorName, $actorRole) {
    $orderId = (int)$orderId;
    if ($orderId <= 0) return false;

    $ordRes = invex_query($con, "SELECT o.*, p.product_name, p.supplier_id AS prod_sup_id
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
    $supId = (int)($orderRow['supplier_id'] ?: ($orderRow['prod_sup_id'] ?? 1));

    if ($isNowDone && !$wasAlreadyDone && $prodId > 0 && $ordQty > 0) {
        invex_query($con, "UPDATE `product` SET `quantity_in_stock` = `quantity_in_stock` + $ordQty, `last_restocked_date` = NOW() WHERE `product_id` = $prodId");
        invex_query($con, "UPDATE `supplier_stock` SET `quantity_in_stock` = CASE WHEN `quantity_in_stock` >= $ordQty THEN `quantity_in_stock` - $ordQty ELSE 0 END WHERE `product_id` = $prodId AND `supplier_id` = $supId");
    }

    if ($commentText !== '' || $isNowDone) {
        $note = $commentText !== '' ? $commentText : "Order ticked as Done (Completed) by $actorName (" . ucfirst($actorRole) . ").";
        $safeNote = invex_escape($con, $note);
        $safeUser = invex_escape($con, $actorName);
        $safeRole = invex_escape($con, $actorRole);
        invex_query($con, "INSERT INTO `order_comments` (`order_id`, `author_name`, `author_role`, `comment_text`, `created_at`)
                           VALUES ($orderId, '$safeUser', '$safeRole', '$safeNote', NOW())");
        if ($actorRole === 'supplier') {
            invex_query($con, "UPDATE `orders` SET `supplier_comment` = '$safeNote' WHERE `order_id` = $orderId");
        } else {
            invex_query($con, "UPDATE `orders` SET `order_comment` = '$safeNote' WHERE `order_id` = $orderId");
        }
    }

    return true;
}

// 1. Handle Single or Bulk Tick Done / Status Update on Existing Orders
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['tick_single_done']) || isset($_POST['bulk_order_action']) || isset($_POST['update_single_status']))) {
    $redirectTarget = !empty($_POST['redirect_to']) ? $_POST['redirect_to'] : '/manage_orders';

    if (isset($_POST['tick_single_done'])) {
        $oid = (int)$_POST['tick_single_done'];
        $note = trim($_POST['quick_comment'] ?? '');
        if (invex_process_order_status_change($con, $oid, 'Completed', $note, $currentUsername, $currentRole)) {
            invex_send_telegram_channel('order', "[Order Done] Order #$oid has been marked Completed by $currentUsername ($currentRole).");
            invex_send_telegram_channel('cafe', "[Cafe Restock] Order #$oid completed by $currentUsername — inventory has been updated.");
            $_SESSION['flash_success'] = "Order #$oid has been ticked as Done (Completed) and inventory has been updated.";
        } else {
            $_SESSION['flash_error'] = "Failed to tick Order #$oid as Done.";
        }
        header("Location: $redirectTarget");
        exit();
    }

    if (isset($_POST['update_single_status'])) {
        $oid = (int)($_POST['order_id'] ?? 0);
        $st = trim($_POST['status'] ?? 'Pending');
        $note = trim($_POST['quick_comment'] ?? '');
        if (invex_process_order_status_change($con, $oid, $st, $note, $currentUsername, $currentRole)) {
            invex_send_telegram_channel('order', "[Order Status] Order #$oid updated to '$st' by $currentUsername ($currentRole).");
            if (strcasecmp($st, 'Completed') === 0) {
                invex_send_telegram_channel('cafe', "[Cafe Restock] Order #$oid completed — inventory updated.");
            }
            $_SESSION['flash_success'] = "Order #$oid status updated to '$st'.";
        } else {
            $_SESSION['flash_error'] = "Failed to update status for Order #$oid.";
        }
        header("Location: $redirectTarget");
        exit();
    }

    if (isset($_POST['bulk_order_action'])) {
        $selectedIds = $_POST['order_ids'] ?? [];
        $bulkStatus = trim($_POST['bulk_status'] ?? 'Completed');
        $bulkComment = trim($_POST['bulk_comment'] ?? '');

        if (!is_array($selectedIds) || count($selectedIds) === 0) {
            $_SESSION['flash_error'] = "Bulk Action Error: Please tick at least one order checkbox first.";
        } else {
            $updatedCount = 0;
            foreach ($selectedIds as $rawId) {
                $oid = (int)$rawId;
                if (invex_process_order_status_change($con, $oid, $bulkStatus, $bulkComment, $currentUsername, $currentRole)) {
                    $updatedCount++;
                }
            }
            if ($updatedCount > 0) {
                invex_send_telegram_channel('order', "[Bulk Order Update] $updatedCount order(s) marked as '$bulkStatus' by $currentUsername ($currentRole).");
                if (strcasecmp($bulkStatus, 'Completed') === 0) {
                    invex_send_telegram_channel('cafe', "[Cafe Restock] $updatedCount order(s) marked Completed — inventory updated.");
                }
                $_SESSION['flash_success'] = "Bulk Order Update Complete: $updatedCount order(s) marked as '$bulkStatus'.";
            } else {
                $_SESSION['flash_error'] = "No orders were updated.";
            }
        }
        header("Location: $redirectTarget");
        exit();
    }
}

// 2. Handle Adding a Comment to an Existing Order
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_order_comment'])) {
    $commentOrderId = (int)($_POST['order_id'] ?? 0);
    $commentText = trim($_POST['comment_text'] ?? '');
    $redirectTarget = !empty($_POST['redirect_to']) ? $_POST['redirect_to'] : '/manage_orders';

    if ($commentOrderId <= 0 || $commentText === '') {
        $errorMsg = "Comment Error: Please enter a valid message before submitting.";
    } else {
        $safeText = invex_escape($con, $commentText);
        $safeUser = invex_escape($con, $currentUsername);
        $safeRole = invex_escape($con, $currentRole);

        $insComment = "INSERT INTO `order_comments` (`order_id`, `author_name`, `author_role`, `comment_text`, `created_at`)
                       VALUES ($commentOrderId, '$safeUser', '$safeRole', '$safeText', NOW())";
        if (invex_query($con, $insComment)) {
            if ($currentRole === 'supplier') {
                invex_query($con, "UPDATE `orders` SET `supplier_comment` = '$safeText', `updated_at` = NOW() WHERE `order_id` = $commentOrderId");
            } else {
                invex_query($con, "UPDATE `orders` SET `order_comment` = '$safeText', `updated_at` = NOW() WHERE `order_id` = $commentOrderId");
            }
            invex_send_telegram_channel('order', "[Order Comment] Order #$commentOrderId ($currentUsername): $commentText");
            $_SESSION['flash_success'] = "Comment added to Order #$commentOrderId.";
            header("Location: $redirectTarget");
            exit();
        } else {
            $errorMsg = "Failed to save comment: " . invex_error($con);
        }
    }
}

// 3. Handle Creating a Single Order
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['make_order'])) {
    $product_id = (int)($_POST['product_id'] ?? 0);
    $quantity_ordered = (int)($_POST['order_quantity'] ?? 0);
    $order_comment = trim($_POST['order_comment'] ?? '');

    if ($product_id <= 0 || $quantity_ordered <= 0) {
        $errorMsg = "Validation Error: Please select a valid product and enter a quantity of at least 1.";
    } else {
        $prodRes = invex_query($con, "SELECT p.product_name, p.price_per_unit,
                                             COALESCE(s.supplier_name, p.supplier_name, 'General Supplier') AS supplier_name,
                                             COALESCE(s.supplier_id, p.supplier_id, 1) AS supplier_id
                                      FROM product p
                                      LEFT JOIN supplier s ON p.supplier_id = s.supplier_id
                                      WHERE p.product_id = $product_id");
        $product_data = $prodRes ? invex_fetch_assoc($prodRes) : null;

        if (!$product_data) {
            $errorMsg = "Order Error: Product ID #$product_id does not exist.";
        } else {
            $product_name = $product_data['product_name'];
            $price_per_unit = (float)$product_data['price_per_unit'];
            $supplier_name = $product_data['supplier_name'];
            $supplier_id = (int)$product_data['supplier_id'];

            $stockRes = invex_query($con, "SELECT quantity_in_stock FROM supplier_stock WHERE product_id = $product_id AND supplier_id = $supplier_id");
            $stock_result = $stockRes ? invex_fetch_assoc($stockRes) : null;

            if ($stock_result && $quantity_ordered > (int)$stock_result['quantity_in_stock']) {
                $available_stock = (int)$stock_result['quantity_in_stock'];
                $errorMsg = "Insufficient Supplier Stock: '$product_name' only has $available_stock units available from $supplier_name.";
            } else {
                $total_price = $price_per_unit * $quantity_ordered;
                $safeComment = invex_escape($con, $order_comment);
                $tempTracking = 'TRK-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(2)), 0, 4));

                $insert_order_sql = "
                    INSERT INTO `orders` (`product_id`, `order_quantity`, `total_price`, `supplier_id`, `date_ordered`, `status`, `is_done`, `tracking_code`, `order_comment`, `updated_at`) 
                    VALUES ($product_id, $quantity_ordered, $total_price, $supplier_id, NOW(), 'Pending', 0, '$tempTracking', '$safeComment', NOW())
                ";
                if (invex_query($con, $insert_order_sql)) {
                    $newOrderId = $con->insert_id ?? 0;
                    $finalTracking = ($newOrderId > 0) ? sprintf('TRK-%s-%04d', date('Y'), $newOrderId) : $tempTracking;
                    if ($newOrderId > 0) {
                        invex_query($con, "UPDATE `orders` SET `tracking_code` = '$finalTracking' WHERE `order_id` = $newOrderId");
                    }
                    if ($order_comment !== '' && $newOrderId > 0) {
                        $safeUser = invex_escape($con, $currentUsername);
                        $safeRole = invex_escape($con, $currentRole);
                        invex_query($con, "INSERT INTO `order_comments` (`order_id`, `author_name`, `author_role`, `comment_text`, `created_at`)
                                           VALUES ($newOrderId, '$safeUser', '$safeRole', '$safeComment', NOW())");
                    }
                    $orderMsg = "[New Order $finalTracking] '$product_name' (Qty: $quantity_ordered) | Supplier: $supplier_name | Total: RM " . number_format($total_price, 2) . " | By: $currentUsername";
                    invex_send_telegram_channel('order', $orderMsg);
                    invex_send_telegram_channel('supplier', "[Incoming Supplier Order $finalTracking] '$product_name' (Qty: $quantity_ordered) for $supplier_name | Total: RM " . number_format($total_price, 2));
                    $_SESSION['flash_success'] = "Order placed! Tracking Code: $finalTracking ($quantity_ordered x $product_name).";
                    header("Location: /manage_orders");
                    exit();
                } else {
                    $errorMsg = "Database Error: " . invex_error($con);
                }
            }
        }
    }
}

// 4. Handle Creating a Bulk Order (Ticked Products with Quantities)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['make_bulk_order'])) {
    $tickedProducts = $_POST['bulk_product_ids'] ?? [];
    $bulkQuantities = $_POST['bulk_quantities'] ?? [];
    $bulkNote = trim($_POST['bulk_order_comment'] ?? '');

    if (!is_array($tickedProducts) || count($tickedProducts) === 0) {
        $errorMsg = "Bulk Order Error: Please tick at least one product checkbox and enter a quantity.";
    } else {
        $createdOrders = [];
        $safeComment = invex_escape($con, $bulkNote);
        $safeUser = invex_escape($con, $currentUsername);
        $safeRole = invex_escape($con, $currentRole);

        foreach ($tickedProducts as $rawPid) {
            $pid = (int)$rawPid;
            $qty = isset($bulkQuantities[$pid]) ? (int)$bulkQuantities[$pid] : 0;
            if ($pid <= 0 || $qty <= 0) {
                continue;
            }

            $prodRes = invex_query($con, "SELECT p.product_name, p.price_per_unit,
                                                 COALESCE(s.supplier_name, p.supplier_name, 'General Supplier') AS supplier_name,
                                                 COALESCE(s.supplier_id, p.supplier_id, 1) AS supplier_id
                                          FROM product p
                                          LEFT JOIN supplier s ON p.supplier_id = s.supplier_id
                                          WHERE p.product_id = $pid");
            $pData = $prodRes ? invex_fetch_assoc($prodRes) : null;
            if (!$pData) continue;

            $totalPrice = (float)$pData['price_per_unit'] * $qty;
            $supId = (int)$pData['supplier_id'];
            $tempTrk = 'TRK-BLK-' . strtoupper(substr(bin2hex(random_bytes(2)), 0, 4));

            $insSql = "INSERT INTO `orders` (`product_id`, `order_quantity`, `total_price`, `supplier_id`, `date_ordered`, `status`, `is_done`, `tracking_code`, `order_comment`, `updated_at`)
                       VALUES ($pid, $qty, $totalPrice, $supId, NOW(), 'Pending', 0, '$tempTrk', '$safeComment', NOW())";
            if (invex_query($con, $insSql)) {
                $newOid = $con->insert_id ?? 0;
                $finalTrk = ($newOid > 0) ? sprintf('TRK-%s-%04d', date('Y'), $newOid) : $tempTrk;
                if ($newOid > 0) {
                    invex_query($con, "UPDATE `orders` SET `tracking_code` = '$finalTrk' WHERE `order_id` = $newOid");
                    if ($bulkNote !== '') {
                        invex_query($con, "INSERT INTO `order_comments` (`order_id`, `author_name`, `author_role`, `comment_text`, `created_at`)
                                           VALUES ($newOid, '$safeUser', '$safeRole', '$safeComment', NOW())");
                    }
                }
                $createdOrders[] = "$finalTrk ({$qty}x {$pData['product_name']})";
            }
        }

        if (count($createdOrders) > 0) {
            $summaryStr = implode(', ', $createdOrders);
            invex_send_telegram_channel('order', "[New Bulk Order] Placed by $currentUsername: $summaryStr");
            invex_send_telegram_channel('supplier', "[Incoming Bulk Supplier Order] Placed by $currentUsername: $summaryStr");
            $_SESSION['flash_success'] = "Bulk Order Created (" . count($createdOrders) . " items): " . $summaryStr;
            header("Location: /manage_orders");
            exit();
        } else {
            $errorMsg = "Bulk Order Error: Make sure you entered a quantity greater than 0 for each ticked product.";
        }
    }
}

// Fetch all orders
$sql = "
    SELECT 
        orders.*,
        product.product_name,
        (orders.order_quantity * COALESCE(product.price_per_unit, 0)) AS calculated_total,
        COALESCE(supplier.supplier_name, product.supplier_name, 'General Supplier') AS supplier_name
    FROM 
        orders
    LEFT JOIN 
        product ON orders.product_id = product.product_id
    LEFT JOIN 
        supplier ON orders.supplier_id = supplier.supplier_id
    ORDER BY orders.order_id DESC
";
$result = invex_query($con, $sql);
$ordersList = [];
$totalOrdersCount = 0;
$pendingOrdersCount = 0;
$completedOrdersCount = 0;

if ($result) {
    while ($row = invex_fetch_assoc($result)) {
        $ordersList[] = $row;
        $totalOrdersCount++;
        $st = $row['status'] ?? 'Pending';
        $done = (int)($row['is_done'] ?? 0);
        if ($done === 1 || strcasecmp($st, 'Completed') === 0) {
            $completedOrdersCount++;
        } else {
            $pendingOrdersCount++;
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

// Fetch available products
$productsCatalog = [];
$pRes = invex_query($con, "SELECT p.product_id, p.product_name, p.price_per_unit,
                                  COALESCE(s.supplier_name, p.supplier_name, 'General Supplier') AS supplier_name,
                                  COALESCE(ss.quantity_in_stock, p.quantity_in_stock, 0) AS supplier_available
                           FROM product p
                           LEFT JOIN supplier s ON p.supplier_id = s.supplier_id
                           LEFT JOIN supplier_stock ss ON p.product_id = ss.product_id AND p.supplier_id = ss.supplier_id
                           ORDER BY p.product_id ASC");
if ($pRes) {
    while ($pRow = invex_fetch_assoc($pRes)) {
        $productsCatalog[] = $pRow;
    }
}

function invex_tracking_step_index($status, $isDone) {
    if ($isDone || strcasecmp($status, 'Completed') === 0) return 4;
    if (strcasecmp($status, 'Shipped') === 0) return 3;
    if (strcasecmp($status, 'Processing') === 0) return 2;
    if (strcasecmp($status, 'Cancelled') === 0) return 0;
    return 1;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage &amp; Track Orders - Invex</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="invex.css?v=8">
    <style>
        .order-top-grid {
            display: grid;
            grid-template-columns: 380px 1fr;
            gap: 22px;
            margin-bottom: 24px;
            align-items: start;
        }
        .form-group {
            margin-bottom: 14px;
        }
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
        .done-check-badge {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 4px 10px;
            border-radius: 6px;
            background: #ecfdf5;
            color: #047857;
            border: 1px solid #a7f3d0;
            font-size: 0.78rem;
            font-weight: 700;
        }
        .tick-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 6px 12px;
            border-radius: 6px;
            font-size: 0.78rem;
            font-weight: 700;
            background: #059669;
            color: #ffffff;
            border: none;
            cursor: pointer;
        }
        .tick-btn:hover {
            background: #047857;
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
        .comment-box {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: 10px 12px;
            font-size: 0.82rem;
            text-align: left;
            min-width: 230px;
        }
        .comment-entry {
            padding: 4px 0;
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
            font-size: 0.68rem;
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
        @media (max-width: 992px) {
            .order-top-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
<?php include 'navbar.php'; ?>

<div class="container">
    <div class="page-header">
        <div>
            <h1>Manage &amp; Track Supplier Orders</h1>
            <p>Create single or bulk restock orders, tick completed orders as Done, track status, and exchange comments.</p>
        </div>
        <div>
            <a href="<?php echo $is_admin ? 'admin_dashboard.php' : 'employee_dashboard.php'; ?>" class="btn btn-secondary">Back to Dashboard</a>
        </div>
    </div>

    <?php if ($successMsg): ?>
        <div class="alert alert-success"><?php echo htmlspecialchars($successMsg); ?></div>
    <?php endif; ?>
    <?php if ($errorMsg): ?>
        <div class="alert alert-danger"><?php echo htmlspecialchars($errorMsg); ?></div>
    <?php endif; ?>

    <!-- Order Tracking KPI Summary -->
    <div class="kpi-grid">
        <div class="kpi-card">
            <div class="kpi-info">
                <div class="kpi-label">Total Orders Placed</div>
                <div class="kpi-value"><?php echo $totalOrdersCount; ?></div>
            </div>
        </div>
        <div class="kpi-card">
            <div class="kpi-info">
                <div class="kpi-label">In Progress / Pending</div>
                <div class="kpi-value"><?php echo $pendingOrdersCount; ?></div>
            </div>
        </div>
        <div class="kpi-card">
            <div class="kpi-info">
                <div class="kpi-label">Completed (Ticked Done)</div>
                <div class="kpi-value"><?php echo $completedOrdersCount; ?></div>
            </div>
        </div>
    </div>

    <div class="order-top-grid">
        <!-- Single Order Form -->
        <div class="invex-card" style="margin-bottom: 0;">
            <h2 style="font-size: 1.18rem; margin-bottom: 16px;">Create Single Order</h2>
            <form action="/manage_orders" method="post">
                <div class="form-group">
                    <label for="product_id">Select Product:</label>
                    <select name="product_id" id="product_id" class="form-control" required>
                        <option value="" disabled selected>Choose a product...</option>
                        <?php foreach ($productsCatalog as $prod): ?>
                            <option value="<?php echo (int)$prod['product_id']; ?>">
                                #<?php echo (int)$prod['product_id']; ?> — <?php echo htmlspecialchars($prod['product_name']); ?> (RM <?php echo number_format((float)$prod['price_per_unit'], 2); ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="order_quantity">Order Quantity:</label>
                    <input type="number" name="order_quantity" id="order_quantity" class="form-control" min="1" placeholder="Enter quantity (e.g. 10)" required>
                </div>
                <div class="form-group">
                    <label for="order_comment">Order Note / Comment:</label>
                    <textarea name="order_comment" id="order_comment" rows="2" class="form-control" placeholder="Optional instruction for supplier"></textarea>
                </div>
                <button type="submit" name="make_order" class="btn btn-primary" style="width: 100%;">Place Single Order</button>
            </form>
        </div>

        <!-- Bulk Order Creator Form (Tick Multiple Products) -->
        <div class="invex-card" style="margin-bottom: 0;">
            <h2 style="font-size: 1.18rem; margin-bottom: 6px;">Create Bulk Order (Tick Multiple Products)</h2>
            <p style="font-size: 0.84rem; color: #64748b; margin-bottom: 12px;">Tick the products you want to order in bulk, enter the quantity for each, and submit together.</p>
            <form action="/manage_orders" method="post">
                <table style="margin: 0 0 14px 0;">
                    <thead>
                        <tr>
                            <th style="width: 46px; text-align: center;">
                                <input type="checkbox" class="tick-checkbox" onclick="toggleAllCheckboxes(this, 'bulk-prod-cb')" title="Select All Products">
                            </th>
                            <th>ID &amp; Product</th>
                            <th>Supplier</th>
                            <th>Unit Price</th>
                            <th style="width: 140px;">Order Qty</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($productsCatalog as $prod):
                            $pid = (int)$prod['product_id'];
                        ?>
                        <tr>
                            <td style="text-align: center;">
                                <input type="checkbox" name="bulk_product_ids[]" value="<?php echo $pid; ?>" class="tick-checkbox bulk-prod-cb" id="bulk_cb_<?php echo $pid; ?>">
                            </td>
                            <td>
                                <label for="bulk_cb_<?php echo $pid; ?>" style="margin: 0; cursor: pointer;">
                                    <strong>#<?php echo $pid; ?> <?php echo htmlspecialchars($prod['product_name']); ?></strong>
                                </label>
                            </td>
                            <td><?php echo htmlspecialchars($prod['supplier_name']); ?></td>
                            <td>RM <?php echo number_format((float)$prod['price_per_unit'], 2); ?></td>
                            <td>
                                <input type="number" name="bulk_quantities[<?php echo $pid; ?>]" min="0" placeholder="Qty" class="form-control" style="padding: 6px 10px; font-size: 0.85rem;" oninput="if(this.value > 0) document.getElementById('bulk_cb_<?php echo $pid; ?>').checked = true;">
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <div style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
                    <input type="text" name="bulk_order_comment" placeholder="Optional bulk order note for suppliers..." style="flex: 1; min-width: 220px;">
                    <button type="submit" name="make_bulk_order" class="btn btn-primary">Place Bulk Order &amp; Generate Tracking</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Live Order Tracking, Bulk Tick-as-Done & Comments Table -->
    <div class="invex-card">
        <h2 style="font-size: 1.25rem; margin-bottom: 14px;">Live Order Tracking &amp; Bulk Order Tick Controls</h2>

        <?php if (count($ordersList) > 0): ?>
        <!-- Bulk Order Status & Tick Form -->
        <form id="bulkOrdersForm" method="POST" action="/manage_orders">
            <div class="bulk-action-bar">
                <div style="font-size: 0.86rem; font-weight: 700; color: #334155;">
                    Tick orders below to update status or mark as Done in bulk:
                </div>
                <div class="bulk-action-controls">
                    <select name="bulk_status" class="form-control" style="width: auto; padding: 7px 12px; font-size: 0.85rem;">
                        <option value="Completed">Tick Selected as Done (Completed)</option>
                        <option value="Processing">Mark Selected as Processing</option>
                        <option value="Shipped">Mark Selected as Shipped</option>
                        <option value="Pending">Mark Selected as Pending</option>
                    </select>
                    <input type="text" name="bulk_comment" placeholder="Optional bulk comment..." style="width: 210px; padding: 7px 11px; font-size: 0.85rem;">
                    <button type="submit" name="bulk_order_action" value="1" class="btn btn-primary">Apply to Ticked Orders</button>
                </div>
            </div>
        </form>

        <table>
            <thead>
                <tr>
                    <th style="width: 44px; text-align: center;">
                        <input type="checkbox" class="tick-checkbox" onclick="toggleAllCheckboxes(this, 'order-row-cb')" title="Select All Orders">
                    </th>
                    <th>Order &amp; Tracking</th>
                    <th>Supplier &amp; Product</th>
                    <th>Qty &amp; Total</th>
                    <th>Order Tracking Progress</th>
                    <th>Tick Status (Admin / Staff / Supplier)</th>
                    <th>Comments &amp; Remarks</th>
                    <?php if ($is_admin): ?><th>Actions</th><?php endif; ?>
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
                    $stepIdx = invex_tracking_step_index($status, $isDone);
                    $trackingCode = !empty($row['tracking_code']) ? $row['tracking_code'] : sprintf('TRK-%s-%04d', date('Y'), $oid);
                    $totalPrice = isset($row['total_price']) && (float)$row['total_price'] > 0 ? (float)$row['total_price'] : (float)$row['calculated_total'];
                    $thread = $commentsByOrder[$oid] ?? [];
                ?>
                <tr>
                    <td style="text-align: center;">
                        <input type="checkbox" name="order_ids[]" value="<?php echo $oid; ?>" form="bulkOrdersForm" class="tick-checkbox order-row-cb">
                    </td>
                    <td>
                        <div><strong>Order #<?php echo $oid; ?></strong></div>
                        <div style="margin-top: 4px;"><span class="tracking-code-pill"><?php echo htmlspecialchars($trackingCode); ?></span></div>
                        <div style="font-size: 0.75rem; color: #64748b; margin-top: 4px;"><?php echo htmlspecialchars($row['date_ordered']); ?></div>
                    </td>
                    <td>
                        <div><strong><?php echo htmlspecialchars($row['product_name'] ?? 'Product #' . $row['product_id']); ?></strong></div>
                        <div style="font-size: 0.82rem; color: #64748b;">Supplier: <?php echo htmlspecialchars($row['supplier_name']); ?></div>
                    </td>
                    <td>
                        <div><strong><?php echo (int)$row['order_quantity']; ?> units</strong></div>
                        <div style="font-size: 0.84rem; color: #4f46e5; font-weight: 700;">RM <?php echo number_format($totalPrice, 2); ?></div>
                    </td>
                    <td>
                        <div class="tracking-stepper">
                            <span class="track-step <?php echo $stepIdx >= 1 ? ($stepIdx > 1 ? 'completed' : 'current') : ''; ?>">1. Placed</span>
                            <span class="track-step <?php echo $stepIdx >= 2 ? ($stepIdx > 2 ? 'completed' : 'current') : ''; ?>">2. Processing</span>
                            <span class="track-step <?php echo $stepIdx >= 3 ? ($stepIdx > 3 ? 'completed' : 'current') : ''; ?>">3. Shipped</span>
                            <span class="track-step <?php echo $stepIdx >= 4 ? 'completed' : ''; ?>">4. Done</span>
                        </div>
                    </td>
                    <td>
                        <?php if ($isDone): ?>
                            <span class="done-check-badge">[DONE] Order Completed</span>
                            <?php if (!empty($row['completed_at'])): ?>
                                <div style="font-size: 0.72rem; color: #64748b; margin-top: 4px;">Done: <?php echo htmlspecialchars($row['completed_at']); ?></div>
                            <?php endif; ?>
                        <?php else: ?>
                            <div style="margin-bottom: 6px;">
                                <?php if (strcasecmp($status, 'Shipped') === 0): ?>
                                    <span class="status-pill in-stock">Shipped</span>
                                <?php elseif (strcasecmp($status, 'Processing') === 0): ?>
                                    <span class="status-pill low-stock">Processing</span>
                                <?php else: ?>
                                    <span class="status-pill low-stock">Pending</span>
                                <?php endif; ?>
                            </div>
                            <form method="POST" action="/manage_orders">
                                <button type="submit" name="tick_single_done" value="<?php echo $oid; ?>" class="tick-btn">
                                    Tick as Done
                                </button>
                            </form>
                        <?php endif; ?>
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

                            <form method="POST" action="/manage_orders" class="inline-comment-form">
                                <input type="hidden" name="order_id" value="<?php echo $oid; ?>">
                                <input type="text" name="comment_text" placeholder="Add a comment..." required>
                                <button type="submit" name="add_order_comment" class="btn btn-secondary">Comment</button>
                            </form>
                        </div>
                    </td>
                    <?php if ($is_admin): ?>
                    <td>
                        <a href="/delete_order?id=<?php echo $oid; ?>" class="btn btn-danger btn-sm" onclick="return confirm('Delete Order #<?php echo $oid; ?>?');">Delete</a>
                    </td>
                    <?php endif; ?>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php else: ?>
        <p class="text-muted">No orders have been placed yet.</p>
        <?php endif; ?>
    </div>
</div>

<footer>
    <p>© 2024 Invex. All rights reserved.</p>
</footer>

<script>
function toggleAllCheckboxes(masterCb, className) {
    var boxes = document.querySelectorAll('.' + className);
    for (var i = 0; i < boxes.length; i++) {
        boxes[i].checked = masterCb.checked;
    }
}
</script>
</body>
</html>
