<?php
session_start();
require_once 'connect.php';
invex_require_auth(['supplier']);

$supplierId = (int)($_SESSION['supplier_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['product_id'], $_POST['price_per_unit'])) {
    $productId = (int)$_POST['product_id'];
    $newPrice = (float)$_POST['price_per_unit'];

    if ($productId <= 0 || $newPrice < 0) {
        echo "<script>alert('Invalid product or price.'); window.location.href='supplier_dashboard.php';</script>";
        exit();
    }

    $stmt = $con->prepare("SELECT price_per_unit, product_name FROM product WHERE product_id = ? AND supplier_id = ?");
    $stmt->bind_param("ii", $productId, $supplierId);
    $stmt->execute();
    $result = $stmt->get_result();
    $product = $result->fetch_assoc();

    if ($product) {
        $currentPrice = (float)$product['price_per_unit'];
        $productName = $product['product_name'];

        if ($newPrice != $currentPrice) {
            $updateStmt = $con->prepare("UPDATE product SET price_per_unit = ? WHERE product_id = ? AND supplier_id = ?");
            $updateStmt->bind_param("dii", $newPrice, $productId, $supplierId);
            $updateStmt->execute();

            $change = ($newPrice > $currentPrice) ? 'increased' : 'decreased';
            $message = "The price of '$productName' (ID: $productId) has been $change to RM " . number_format($newPrice, 2) . ".";
            invex_send_telegram_channel('price', $message);

            echo "<script>alert('Price updated successfully.'); window.location.href='supplier_dashboard.php';</script>";
        } else {
            echo "<script>alert('No price change detected.'); window.location.href='supplier_dashboard.php';</script>";
        }
    } else {
        echo "<script>alert('Product not found or not assigned to your supplier account.'); window.location.href='supplier_dashboard.php';</script>";
    }
} else {
    header('Location: supplier_dashboard.php');
    exit();
}
?>
