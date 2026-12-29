<?php
session_start();
require_once 'connect.php';

if (!isset($_SESSION['role'])) {
    header('Location: login1.php');
    exit();
}

$is_admin = $_SESSION['role'] == 'admin';
$supplier_id = isset($_GET['supplier_id']) ? intval($_GET['supplier_id']) : 1;

function sendTelegramNotification($message) {
    invex_send_telegram_channel('supplier', $message);
}

$order_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$order = null;

if ($order_id) {
    $order_sql = "SELECT * FROM orders WHERE order_id = ?";
    $stmt = $con->prepare($order_sql);
    $stmt->bind_param("i", $order_id);
    $stmt->execute();
    $order_result = $stmt->get_result();

    if ($order_result->num_rows > 0) {
        $order = $order_result->fetch_assoc();
    }
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && $is_admin) {
    $order_id = intval($_POST['order_id']);
    $product_id = intval($_POST['product_id']);
    $supplier_id = intval($_POST['supplier_id']);
    $quantity_to_add = intval($_POST['quantity_to_add']);

    $stock_sql = "SELECT quantity_in_stock FROM product WHERE product_id = ?";
    $stmt = $con->prepare($stock_sql);
    $stmt->bind_param("i", $product_id);
    $stmt->execute();
    $stock_result = $stmt->get_result();
    $current_stock = (int)($stock_result->fetch_assoc()['quantity_in_stock'] ?? 0);

    $new_quantity_in_stock = $current_stock + $quantity_to_add;

    $update_order_sql = "UPDATE orders SET product_id = ?, supplier_id = ? WHERE order_id = ?";
    $update_stmt = $con->prepare($update_order_sql);
    $update_stmt->bind_param("iii", $product_id, $supplier_id, $order_id);
    $update_stmt->execute();

    $update_stock_sql = "UPDATE product SET quantity_in_stock = ? WHERE product_id = ?";
    $update_stock_stmt = $con->prepare($update_stock_sql);
    $update_stock_stmt->bind_param("ii", $new_quantity_in_stock, $product_id);
    $update_stock_stmt->execute();

    $notification_message = "Order Updated: Product ID $product_id has been added with $quantity_to_add units. New stock level: $new_quantity_in_stock.";
    sendTelegramNotification($notification_message);

    header("Location: manage_orders.php");
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Order - Invex</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@4.0.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="invex.css">
    <style>
        .form-wrapper {
            flex: 1;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 32px 16px;
        }
        .form-container {
            width: 100%;
            max-width: 520px;
            margin: 0 auto;
        }
    </style>
</head>
<body>
<?php include 'navbar.php'; ?>

<div class="form-wrapper">
    <div class="form-container">
        <h1 style="text-align: center; font-size: 1.75rem; margin-bottom: 24px;">Edit Order</h1>

        <?php if ($order): ?>
        <form action="edit_order.php" method="post">
            <input type="hidden" name="order_id" value="<?php echo htmlspecialchars($order['order_id']); ?>">
            <div class="form-group">
                <label for="product_id">Product ID:</label>
                <input type="number" class="form-control" id="product_id" name="product_id" value="<?php echo htmlspecialchars($order['product_id']); ?>" required>
            </div>
            <div class="form-group">
                <label for="supplier_id">Supplier:</label>
                <select class="form-control" id="supplier_id" name="supplier_id" required>
                    <?php
                    $supplier_sql = "SELECT supplier_id, supplier_name FROM supplier";
                    $supplier_result = invex_query($con, $supplier_sql);
                    if ($supplier_result) {
                        while ($row = invex_fetch_assoc($supplier_result)) {
                            echo "<option value='" . $row['supplier_id'] . "'"
                                . ($row['supplier_id'] == $order['supplier_id'] ? ' selected' : '') . ">"
                                . htmlspecialchars($row['supplier_name']) . "</option>";
                        }
                    }
                    ?>
                </select>
            </div>
            <div class="form-group">
                <label for="quantity_to_add">Quantity to Add:</label>
                <input type="number" class="form-control" id="quantity_to_add" name="quantity_to_add" min="1" required>
            </div>
            <div style="display: flex; gap: 10px; margin-top: 20px;">
                <button type="submit" class="btn btn-primary" style="flex: 1;">Update Order</button>
                <a href="manage_orders.php" class="btn btn-secondary">Cancel</a>
            </div>
        </form>
        <?php else: ?>
        <p class="text-center">No order found with the given ID.</p>
        <div style="text-align: center;">
            <a href="manage_orders.php" class="btn btn-primary">Back to Manage Orders</a>
        </div>
        <?php endif; ?>
    </div>
</div>

<footer>
    <p>© 2024 Invex. All rights reserved.</p>
</footer>
</body>
</html>
