<?php
session_start();
require_once 'connect.php';
invex_require_auth(['admin']);

if (isset($_GET['id'])) {
    $order_id = (int)$_GET['id'];
    if ($order_id <= 0) {
        echo "Invalid order ID.";
        exit();
    }

    $product_sql = "SELECT product_id FROM orders WHERE order_id = ?";
    $stmt = $con->prepare($product_sql);
    $stmt->bind_param("i", $order_id);
    $stmt->execute();
    $product_result = $stmt->get_result();
    $product = $product_result->fetch_assoc();

    if ($product) {
        $product_id = (int)$product['product_id'];

        $delete_sql = "DELETE FROM orders WHERE order_id = ?";
        $delete_stmt = $con->prepare($delete_sql);
        $delete_stmt->bind_param("i", $order_id);
        $delete_stmt->execute();

        if ($delete_stmt->affected_rows > 0) {
            $message = "[Order Deleted] Order ID $order_id has been deleted for Product ID $product_id.";
            invex_send_telegram_channel('order', $message);
            invex_send_telegram_channel('supplier', $message);
            header("Location: /manage_orders");
            exit();
        } else {
            echo "Error deleting the order. Please try again.";
        }
    } else {
        echo "Order not found.";
    }
} else {
    echo "Invalid request: No order ID provided.";
}
?>
