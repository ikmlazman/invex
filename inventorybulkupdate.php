<?php
session_start();
require_once 'connect.php';
invex_require_auth(['admin', 'employee']);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && isset($_POST['quantity']) && is_array($_POST['quantity'])) {
    $action = $_POST['action'];
    $quantities = $_POST['quantity'];
    $error = false;

    foreach ($quantities as $rawProductId => $rawQuantity) {
        $product_id = (int)$rawProductId;
        $quantity = (int)$rawQuantity;
        if ($product_id <= 0 || $quantity <= 0) {
            continue;
        }

        $stmt = $con->prepare("SELECT quantity_in_stock, product_name FROM product WHERE product_id = ?");
        if (!$stmt || !$stmt->bind_param("i", $product_id) || !$stmt->execute()) {
            echo "Error fetching data for product ID: " . htmlspecialchars((string)$product_id) . ".<br>";
            $error = true;
            break;
        }

        $res = $stmt->get_result();
        $row = $res ? $res->fetch_assoc() : null;
        if (!$row) {
            echo "Product not found (ID: " . htmlspecialchars((string)$product_id) . ").<br>";
            $error = true;
            break;
        }

        $current_stock = (int)$row['quantity_in_stock'];
        $product_name = (string)$row['product_name'];

        if ($action === 'add') {
            $new_stock = $current_stock + $quantity;
        } elseif ($action === 'deduct') {
            $new_stock = $current_stock - $quantity;
            if ($new_stock < 0) {
                echo "Error: Cannot deduct more than available stock for product: " . htmlspecialchars($product_name) . " (Product ID: $product_id).<br>";
                $error = true;
                break;
            }
        } else {
            echo "Invalid action.<br>";
            $error = true;
            break;
        }

        $updStmt = $con->prepare("UPDATE product SET quantity_in_stock = ? WHERE product_id = ?");
        if (!$updStmt || !$updStmt->bind_param("ii", $new_stock, $product_id) || !$updStmt->execute()) {
            echo "Error updating stock for product: " . htmlspecialchars($product_name) . " (Product ID: $product_id).<br>";
            $error = true;
            break;
        }

        invex_send_telegram_channel('admin', "Stock for product '$product_name' has been updated. New stock: $new_stock.");
    }

    if (!$error) {
        header('Location: inventorybulk.php');
        exit();
    }
} else {
    header('Location: inventorybulk.php');
    exit();
}
?>
