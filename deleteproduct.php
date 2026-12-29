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
        header('Location: displayproduct.php');
        exit();
    } else {
        die("Error deleting product: " . invex_error($con));
    }
} else {
    die("No product ID specified.");
}
?>
