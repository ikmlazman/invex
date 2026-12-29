<?php
session_start();
require_once 'connect.php';
invex_require_auth(['admin', 'employee']);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['product_id'])) {
    $product_id = (int)$_POST['product_id'];
    $order_quantity = max(1, (int)($_POST['order_quantity'] ?? 1));

    $prodStmt = $con->prepare("SELECT supplier_id, price_per_unit FROM product WHERE product_id = ?");
    $prodStmt->bind_param("i", $product_id);
    $prodStmt->execute();
    $prod = $prodStmt->get_result()->fetch_assoc();

    if (!$prod) {
        echo "Product not found.";
        exit();
    }

    $supplier_id = (int)($prod['supplier_id'] ?? 1);
    $total_price = (float)($prod['price_per_unit'] ?? 0) * $order_quantity;
    $status = 'Pending';

    $sql = "INSERT INTO orders (product_id, order_quantity, total_price, supplier_id, status) VALUES (?, ?, ?, ?, ?)";
    $stmt = $con->prepare($sql);
    $stmt->bind_param("iidis", $product_id, $order_quantity, $total_price, $supplier_id, $status);
    $stmt->execute();

    if ($stmt->affected_rows > 0) {
        $actor = $_SESSION['username'] ?? 'Staff';
        $msg = "[New Order] Product #$product_id (Qty: $order_quantity, Total: RM " . number_format($total_price, 2) . ") placed by $actor.";
        invex_send_telegram_channel('order', $msg);
        invex_send_telegram_channel('supplier', "[Incoming Supplier Order] Product #$product_id (Qty: $order_quantity) for Supplier #$supplier_id.");
        header("Location: /manage_orders");
        exit();
    } else {
        echo "Failed to create order.";
    }
} else {
    header("Location: /manage_orders");
    exit();
}
?>
