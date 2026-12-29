<?php
session_start();
require_once 'connect.php';
invex_require_auth(['admin', 'employee']);

if (isset($_GET['deleteproduct_id'])) {
    $product_id = (int)$_GET['deleteproduct_id'];
    if ($product_id <= 0) {
        die("Invalid product ID.");
    }

    // Delete records from supplier_stock table that reference the product
    $stmt = $con->prepare("DELETE FROM supplier_stock WHERE product_id = ?");
    if ($stmt) {
        $stmt->bind_param("i", $product_id);
        $stmt->execute();
    }

    // Now delete the product from the product table
    $stmt = $con->prepare("DELETE FROM product WHERE product_id = ?");
    if ($stmt && $stmt->bind_param("i", $product_id) && $stmt->execute()) {
        $actor = $_SESSION['username'] ?? 'Staff';
        invex_send_telegram_channel('cafe', "[Cafe Product Deleted] Product ID #$product_id deleted by $actor.");
        header('Location: /displayproduct');
        exit();
    } else {
        die("Error deleting product: " . invex_error($con));
    }
} else {
    die("No product ID specified.");
}
?>
