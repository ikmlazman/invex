<?php
session_start();
require_once 'connect.php';

if (!isset($_SESSION['logged_in']) || $_SESSION['role'] !== 'supplier') {
    header('Location: /login');
    exit();
}

$supplierId = isset($_SESSION['supplier_id']) ? (int)$_SESSION['supplier_id'] : 1;
$message = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['product_id'], $_POST['quantity_in_stock'])) {
        $productId = (int)$_POST['product_id'];
        $stockQuantity = (int)$_POST['quantity_in_stock'];

        $stmt = $con->prepare("SELECT * FROM supplier_stock WHERE supplier_id = ? AND product_id = ?");
        $stmt->bind_param("ii", $supplierId, $productId);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows > 0) {
            $updateStmt = $con->prepare("UPDATE supplier_stock SET quantity_in_stock = ? WHERE supplier_id = ? AND product_id = ?");
            $updateStmt->bind_param("iii", $stockQuantity, $supplierId, $productId);
            $updateStmt->execute();
            $message = "Stock quantity updated successfully for product ID: $productId with quantity: $stockQuantity!";
            $supUser = $_SESSION['username'] ?? "Supplier #$supplierId";
            invex_send_telegram_channel('supplier', "[Supplier Stock Updated] $supUser updated Product #$productId available stock to $stockQuantity.");
        } else {
            $insertStmt = $con->prepare("INSERT INTO supplier_stock (supplier_id, product_id, quantity_in_stock) VALUES (?, ?, ?)");
            $insertStmt->bind_param("iii", $supplierId, $productId, $stockQuantity);
            $insertStmt->execute();
            $message = "Stock quantity added successfully for product ID: $productId with quantity: $stockQuantity!";
            $supUser = $_SESSION['username'] ?? "Supplier #$supplierId";
            invex_send_telegram_channel('supplier', "[Supplier Stock Added] $supUser added Product #$productId with available stock: $stockQuantity.");
        }
    }
}

if (isset($_GET['delete_id'])) {
    $deleteId = (int)$_GET['delete_id'];
    $deleteStmt = $con->prepare("DELETE FROM supplier_stock WHERE supplier_id = ? AND product_id = ?");
    $deleteStmt->bind_param("ii", $supplierId, $deleteId);
    $deleteStmt->execute();
    $message = "Stock entry deleted successfully for product ID: $deleteId!";
    $supUser = $_SESSION['username'] ?? "Supplier #$supplierId";
    invex_send_telegram_channel('supplier', "[Supplier Stock Removed] $supUser removed stock entry for Product #$deleteId.");
}

$productStmt = $con->prepare("SELECT * FROM product WHERE supplier_id = ?");
$productStmt->bind_param("i", $supplierId);
$productStmt->execute();
$productResult = $productStmt->get_result();

$stockStmt = $con->prepare("SELECT s.product_id, p.product_name, s.quantity_in_stock 
                            FROM supplier_stock s 
                            JOIN product p ON s.product_id = p.product_id 
                            WHERE s.supplier_id = ?");
$stockStmt->bind_param("i", $supplierId);
$stockStmt->execute();
$stockResult = $stockStmt->get_result();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Stock Availability Management - Invex</title>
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
        .low-stock td {
            background-color: #fef2f2 !important;
            color: #991b1b;
        }
        .stock-form {
            display: grid;
            grid-template-columns: 1fr 1fr auto;
            gap: 14px;
            align-items: end;
        }
        @media (max-width: 640px) {
            .stock-form {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
<?php include 'navbar.php'; ?>

<div class="container">
    <div class="page-toolbar">
        <h2>Manage Stock Availability</h2>
        <a href="/supplier" class="btn btn-secondary">Back to Dashboard</a>
    </div>

    <?php if ($message): ?>
        <script>
            alert('<?php echo addslashes($message); ?>');
        </script>
    <?php endif; ?>

    <div class="form-container">
        <form method="POST" action="/supplier_stock_entry" class="stock-form">
            <div>
                <label for="product_id">Select Product:</label>
                <select id="product_id" name="product_id" required>
                    <?php while ($product = $productResult->fetch_assoc()) { ?>
                        <option value="<?php echo $product['product_id']; ?>">
                            <?php echo htmlspecialchars($product['product_name']); ?>
                        </option>
                    <?php } ?>
                </select>
            </div>

            <div>
                <label for="quantity_in_stock">Stock Quantity:</label>
                <input type="number" id="quantity_in_stock" name="quantity_in_stock" min="0" placeholder="Enter quantity" required>
            </div>

            <div>
                <button type="submit" class="btn btn-primary">Update Stock</button>
            </div>
        </form>
    </div>

    <div class="invex-card">
        <h2>Stock Availability</h2>
        <table>
            <thead>
                <tr>
                    <th>Product ID</th>
                    <th>Product Name</th>
                    <th>Stock Quantity</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php while ($stock = $stockResult->fetch_assoc()) { ?>
                <tr class="<?php echo ($stock['quantity_in_stock'] < 10) ? 'low-stock' : ''; ?>">
                    <td><strong>#<?php echo $stock['product_id']; ?></strong></td>
                    <td><?php echo htmlspecialchars($stock['product_name']); ?></td>
                    <td><?php echo $stock['quantity_in_stock']; ?></td>
                    <td>
                        <a href="/supplier_stock_entry?delete_id=<?php echo $stock['product_id']; ?>" onclick="return confirm('Are you sure you want to delete this stock entry?');" class="btn btn-danger btn-sm">
                            Delete
                        </a>
                    </td>
                </tr>
                <?php } ?>
            </tbody>
        </table>
    </div>
</div>

<footer>
    <p>© 2024 Invex. All rights reserved.</p>
</footer>
</body>
</html>
