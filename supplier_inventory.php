<?php
session_start();
require_once 'connect.php';

if (!isset($_SESSION['logged_in']) || $_SESSION['role'] !== 'supplier') {
    header('Location: /login');
    exit();
}

$supplierId = (int)($_SESSION['supplier_id'] ?? 1);
$username = $_SESSION['username'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_item'])) {
    $productName = trim($_POST['product_name']);
    $pricePerUnit = trim($_POST['price']);
    $quantityInStock = trim($_POST['quantity_in_stock']);
    $category = trim($_POST['category']);
    $dateAdded = date('Y-m-d H:i:s');

    if (empty($productName) || empty($pricePerUnit) || $quantityInStock === '' || empty($category)) {
        echo "<script>alert('All fields must be filled.');</script>";
    } else {
        $con->begin_transaction();

        try {
            $insertProductStmt = $con->prepare("INSERT INTO product (product_name, price_per_unit, category, supplier_id, quantity_in_stock, date_added) VALUES (?, ?, ?, ?, ?, ?)");
            $insertProductStmt->bind_param("sdsiis", $productName, $pricePerUnit, $category, $supplierId, $quantityInStock, $dateAdded);
            $insertProductStmt->execute();
            $productId = $insertProductStmt->insert_id;
            $insertProductStmt->close();

            $stockStmt = $con->prepare("INSERT INTO supplier_stock (supplier_id, product_id, quantity_in_stock, date_added) VALUES (?, ?, ?, ?)");
            $stockStmt->bind_param("iiis", $supplierId, $productId, $quantityInStock, $dateAdded);
            $stockStmt->execute();
            $stockStmt->close();

            $con->commit();
            invex_send_telegram_channel('supplier', "[Supplier Product Added] $username added '$productName' ($category) | Stock: $quantityInStock | Price: RM $pricePerUnit");
            header("Location: /supplier_inventory");
            exit();
        } catch (Exception $e) {
            $con->rollback();
            echo "<script>alert('Error occurred while adding the product: {$e->getMessage()}');</script>";
        }
    }
}

if (isset($_GET['delete_id'])) {
    $deleteId = (int)$_GET['delete_id'];

    $stmt = $con->prepare("SELECT supplier_stock_id FROM supplier_stock WHERE supplier_stock_id = ? AND supplier_id = ?");
    $stmt->bind_param("ii", $deleteId, $supplierId);
    $stmt->execute();
    $stmt->store_result();

    if ($stmt->num_rows > 0) {
        $stmt->close();

        $deleteStmt = $con->prepare("DELETE FROM supplier_stock WHERE supplier_stock_id = ?");
        $deleteStmt->bind_param("i", $deleteId);
        $deleteStmt->execute();
        $deleteStmt->close();
        invex_send_telegram_channel('supplier', "[Supplier Stock Deleted] $username removed inventory entry #$deleteId.");
        header("Location: /supplier_inventory");
        exit();
    } else {
        echo "<script>alert('Product not found or unauthorized deletion.');</script>";
        $stmt->close();
    }
}

$inventoryStmt = $con->prepare("
    SELECT ss.supplier_stock_id, p.product_name, p.price_per_unit,
           ss.quantity_in_stock, ss.date_added, p.category, s.supplier_name
    FROM supplier_stock ss
    JOIN product p ON ss.product_id = p.product_id
    LEFT JOIN supplier s ON p.supplier_id = s.supplier_id
    WHERE ss.supplier_id = ?
");
$inventoryStmt->bind_param("i", $supplierId);
$inventoryStmt->execute();
$inventoryResult = $inventoryStmt->get_result();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Supplier Inventory - Invex</title>
    <link rel="stylesheet" href="invex.css">
    <style>
        .page-toolbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }
        .page-toolbar h1 {
            margin: 0;
            font-size: 1.75rem;
        }
        .form-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 14px;
            margin-bottom: 16px;
        }
    </style>
</head>
<body>
    <?php include 'navbar.php'; ?>

    <div class="container">
        <div class="page-toolbar">
            <h1>Welcome, <?php echo htmlspecialchars($username); ?></h1>
            <a href="/supplier" class="btn btn-secondary">Back to Dashboard</a>
        </div>

        <div class="form-container">
            <h2>Add New Inventory Item</h2>
            <form method="POST" action="">
                <div class="form-grid">
                    <div>
                        <label>Product Name</label>
                        <input type="text" name="product_name" placeholder="Product Name" required>
                    </div>
                    <div>
                        <label>Price per Unit (RM)</label>
                        <input type="number" step="0.01" name="price" placeholder="Price per Unit" required>
                    </div>
                    <div>
                        <label>Quantity in Stock</label>
                        <input type="number" name="quantity_in_stock" placeholder="Quantity in Stock" required>
                    </div>
                    <div>
                        <label>Category</label>
                        <select name="category" required>
                            <option value="Beverage">Beverage</option>
                            <option value="Food">Food</option>
                            <option value="Condiment">Condiment</option>
                            <option value="Other">Others</option>
                        </select>
                    </div>
                </div>
                <button type="submit" name="add_item" class="btn btn-primary">Add Item</button>
            </form>
        </div>

        <div class="invex-card">
            <h2>Your Inventory</h2>
            <table>
                <thead>
                    <tr>
                        <th>Stock ID</th>
                        <th>Product Name</th>
                        <th>Price</th>
                        <th>Quantity</th>
                        <th>Category</th>
                        <th>Date Added</th>
                        <th>Supplier Name</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while ($row = $inventoryResult->fetch_assoc()) { ?>
                        <tr>
                            <td><strong>#<?php echo $row['supplier_stock_id']; ?></strong></td>
                            <td><?php echo htmlspecialchars($row['product_name']); ?></td>
                            <td>RM <?php echo number_format((float)$row['price_per_unit'], 2); ?></td>
                            <td><?php echo $row['quantity_in_stock']; ?></td>
                            <td><?php echo htmlspecialchars($row['category']); ?></td>
                            <td><?php echo $row['date_added']; ?></td>
                            <td><?php echo htmlspecialchars($row['supplier_name'] ?? $username); ?></td>
                            <td>
                                <a href="?delete_id=<?php echo $row['supplier_stock_id']; ?>" class="btn btn-danger btn-sm">Delete</a>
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
