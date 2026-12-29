<?php
session_start();
require_once 'connect.php';

// Check if the user is logged in and is a supplier
if (!isset($_SESSION['role']) || $_SESSION['role'] != 'supplier') {
    header('Location: login1.php');
    exit();
}

$supplierId = (int)($_SESSION['supplier_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['product_id'], $_POST['price_per_unit'])) {
    $productId = (int)$_POST['product_id'];
    $newPrice = (float)$_POST['price_per_unit'];

    $stmt = $con->prepare("SELECT price_per_unit, product_name FROM product WHERE product_id = ? AND supplier_id = ?");
    $stmt->bind_param("ii", $productId, $supplierId);
    $stmt->execute();
    $result = $stmt->get_result();
    $product = $result->fetch_assoc();

    if ($product) {
        $currentPrice = (float)$product['price_per_unit'];
        $productName = $product['product_name'];

        if ($newPrice >= 0 && $newPrice != $currentPrice) {
            $updateStmt = $con->prepare("UPDATE product SET price_per_unit = ? WHERE product_id = ? AND supplier_id = ?");
            $updateStmt->bind_param("dii", $newPrice, $productId, $supplierId);
            $updateStmt->execute();

            $change = ($newPrice > $currentPrice) ? 'increased' : 'decreased';
            $message = "The price of '$productName' (ID: $productId) has been $change to RM " . number_format($newPrice, 2) . ".";
            invex_send_telegram_channel('price', $message);

            echo "<script>
                alert('Price updated successfully.');
                window.location.href = 'supplierPriceNotification.php';
            </script>";
            exit();
        } else {
            echo "<script>
                alert('No valid price change detected.');
            </script>";
        }
    } else {
        echo "<script>
            alert('Product not found or not assigned to your supplier account.');
        </script>";
    }
}

$stmt = $con->prepare("SELECT * FROM `product` WHERE supplier_id = ?");
$stmt->bind_param("i", $supplierId);
$stmt->execute();
$result = $stmt->get_result();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Supplier Price Management - Invex</title>
    <link rel="stylesheet" href="invex.css">
    <style>
        .page-toolbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }
        .page-toolbar h2 {
            margin: 0;
        }
    </style>
</head>
<body>
    <?php include 'navbar.php'; ?>

    <div class="container">
        <div class="invex-card">
            <div class="page-toolbar">
                <h2>Update Product Pricing</h2>
                <a href="supplier_dashboard.php" class="btn btn-secondary">Back to Dashboard</a>
            </div>
            <table>
                <thead>
                    <tr>
                        <th>Product ID</th>
                        <th>Product Name</th>
                        <th>Price per Unit (RM)</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while ($row = $result->fetch_assoc()): ?>
                        <tr>
                            <td><strong>#<?php echo htmlspecialchars($row['product_id']); ?></strong></td>
                            <td><?php echo htmlspecialchars($row['product_name']); ?></td>
                            <td>RM <?php echo number_format((float)$row['price_per_unit'], 2); ?></td>
                            <td>
                                <form method="POST" action="" style="display: flex; gap: 8px; max-width: 300px;">
                                    <input type="hidden" name="product_id" value="<?php echo htmlspecialchars($row['product_id']); ?>">
                                    <input type="number" step="0.01" min="0" name="price_per_unit" placeholder="New Price (RM)" required>
                                    <button type="submit" class="btn btn-primary">Update Price</button>
                                </form>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
    </div>

    <footer>
        <p>© 2024 Invex. All rights reserved.</p>
    </footer>
</body>
</html>
