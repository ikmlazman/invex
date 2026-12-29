<?php
session_start();
require_once 'connect.php';
invex_require_auth(['admin', 'employee']);

function sendTelegramNotification($message) {
    invex_send_telegram_channel('admin', $message);
}

function checkStockAndNotify($product_name, $quantity_in_stock, $supplier_name) {
    if ($quantity_in_stock > 10) {
        $message = "Product: $product_name (Supplier: $supplier_name) - In Stock: Sufficient stock available.";
    } elseif ($quantity_in_stock >= 1 && $quantity_in_stock <= 10) {
        $message = "Product: $product_name (Supplier: $supplier_name) - Low Stock: Only $quantity_in_stock items left!";
    } else {
        $message = "Product: $product_name (Supplier: $supplier_name) - Out of Stock: This item is currently unavailable!";
    }
    sendTelegramNotification($message);
}

if (isset($_POST['product_id']) && isset($_POST['quantity'])) {
    $product_id = (int)$_POST['product_id'];
    $quantity = (int)$_POST['quantity'];

    $stmt = $con->prepare("
        SELECT 
            product.product_name, 
            product.quantity_in_stock, 
            COALESCE(supplier.supplier_name, product.supplier_name, 'General Supplier') AS supplier_name 
        FROM product 
        LEFT JOIN supplier ON product.supplier_id = supplier.supplier_id 
        WHERE product.product_id = ?
    ");
    $stmt->bind_param("i", $product_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $product = $result->fetch_assoc();

    if ($product) {
        $currentQuantity = (int)$product['quantity_in_stock'];
        $productName = $product['product_name'];
        $supplierName = $product['supplier_name'];
        $newQuantity = $currentQuantity;

        if (isset($_POST['add'])) {
            $newQuantity = $currentQuantity + $quantity;
            $addedStockMessage = "Stock Added: $productName now has a new total of $newQuantity items (Supplier: $supplierName).";
            sendTelegramNotification($addedStockMessage);
        } elseif (isset($_POST['deduct'])) {
            $newQuantity = max(0, $currentQuantity - $quantity);
        }

        $updateStmt = $con->prepare("UPDATE product SET quantity_in_stock = ? WHERE product_id = ?");
        $updateStmt->bind_param("ii", $newQuantity, $product_id);
        $updateStmt->execute();

        checkStockAndNotify($productName, $newQuantity, $supplierName);
    }

    if ($_SESSION['role'] == 'employee') {
        header('Location: employee_dashboard.php');
    } elseif ($_SESSION['role'] == 'admin') {
        header('Location: admin_dashboard.php');
    }
    exit();
} else {
    if ($_SESSION['role'] == 'employee') {
        header('Location: employee_dashboard.php');
    } elseif ($_SESSION['role'] == 'admin') {
        header('Location: admin_dashboard.php');
    }
    exit();
}
?>
