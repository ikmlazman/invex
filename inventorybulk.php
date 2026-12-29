<?php
session_start();

// Ensure the user is an admin or employee
if (!isset($_SESSION['role']) || ($_SESSION['role'] != 'admin' && $_SESSION['role'] != 'employee')) {
    header('Location: login1.php');
    exit();
}

require_once 'connect.php';

function sendTelegramNotification($action, $product_name, $quantity, $current_stock, $new_stock, $supplier_name) {
    if ($action == 'add') {
        $message = "Stock Added: Product: $product_name (Supplier: $supplier_name) - Quantity Added: $quantity. Current Stock: $current_stock + $quantity = $new_stock.";
    } elseif ($action == 'deduct') {
        $message = "Stock Deducted: Product: $product_name (Supplier: $supplier_name) - Quantity Deducted: $quantity. Current Stock: $current_stock - $quantity = $new_stock.";
    } else {
        $message = "Invalid action performed for product: $product_name.";
    }

    invex_send_telegram_channel('admin', $message);
}

// Handle form submission for adding or deducting stock
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['quantity']) && isset($_POST['action'])) {
    $quantities = $_POST['quantity'];
    $action = $_POST['action'];
    $error = false;

    foreach ($quantities as $product_id => $quantity) {
        $product_id = (int)$product_id;
        $quantity = (int)$quantity;
        if ($quantity <= 0) {
            continue;
        }

        $sql = "SELECT quantity_in_stock, product_name, supplier_id FROM product WHERE product_id = $product_id";
        $res = invex_query($con, $sql);

        if ($res && ($row = invex_fetch_assoc($res))) {
            $current_stock = (int)$row['quantity_in_stock'];
            $product_name = $row['product_name'];
            $supplier_id = (int)$row['supplier_id'];

            $supplier_sql = "SELECT supplier_name FROM supplier WHERE supplier_id = $supplier_id";
            $supplier_result = invex_query($con, $supplier_sql);
            $supplier_name = 'General Supplier';
            if ($supplier_result && ($supplier_row = invex_fetch_assoc($supplier_result))) {
                $supplier_name = $supplier_row['supplier_name'];
            }

            if ($action == 'add') {
                $new_stock = $current_stock + $quantity;
            } elseif ($action == 'deduct') {
                $new_stock = $current_stock - $quantity;
                if ($new_stock < 0) {
                    echo "Error: Cannot deduct more than available stock for product: $product_name (Product ID: $product_id).<br>";
                    $error = true;
                    break;
                }
            } else {
                echo "Invalid action.<br>";
                $error = true;
                break;
            }

            $update_sql = "UPDATE product SET quantity_in_stock = $new_stock WHERE product_id = $product_id";
            if (!invex_query($con, $update_sql)) {
                echo "Error updating stock for product: $product_name (Product ID: $product_id).<br>";
                $error = true;
                break;
            }

            sendTelegramNotification($action, $product_name, $quantity, $current_stock, $new_stock, $supplier_name);
        }
    }

    if (!$error) {
        header('Location: inventorybulk.php');
        exit();
    }
}

// Fetch data from the database for displaying products
$sql = "SELECT p.product_id, p.product_name, p.quantity_in_stock, p.price_per_unit,
               COALESCE(s.supplier_name, p.supplier_name, 'General Supplier') AS supplier_name 
        FROM product p
        LEFT JOIN supplier s ON p.supplier_id = s.supplier_id
        ORDER BY p.product_id ASC";
$result = invex_query($con, $sql);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bulk Update Inventory - Invex</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="invex.css">
    <script>
        function confirmAction(action) {
            return confirm(`Are you sure you want to ${action} the entered quantities?`);
        }
    </script>
    <style>
        .toolbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
            margin-bottom: 20px;
        }
        .toolbar h2 {
            margin: 0;
            font-size: 1.5rem;
        }
        th, td {
            text-align: center;
            vertical-align: middle;
        }
    </style>
</head>
<body>
    <?php include 'navbar.php'; ?>

    <div class="container">
        <div class="invex-card">
            <div class="toolbar">
                <h2>Bulk Inventory Update</h2>
                <a href="<?php echo ($_SESSION['role'] == 'admin') ? 'admin_dashboard.php' : 'employee_dashboard.php'; ?>" class="btn btn-secondary">Back to Dashboard</a>
            </div>

            <form action="inventorybulk.php" method="post">
                <table>
                    <thead>
                        <tr>
                            <th>Product ID</th>
                            <th>Item Name</th>
                            <th>Quantity in Stock</th>
                            <th>Price per Unit (RM)</th>
                            <th>Supplier Name</th>
                            <th>Input Quantity</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($result): ?>
                            <?php while ($row = invex_fetch_assoc($result)): ?>
                                <tr>
                                    <td><strong>#<?php echo htmlspecialchars($row['product_id']); ?></strong></td>
                                    <td><strong><?php echo htmlspecialchars($row['product_name']); ?></strong></td>
                                    <td><?php echo htmlspecialchars($row['quantity_in_stock']); ?></td>
                                    <td>RM <?php echo number_format((float)$row['price_per_unit'], 2); ?></td>
                                    <td><?php echo htmlspecialchars($row['supplier_name']); ?></td>
                                    <td style="max-width: 180px;">
                                        <input type="number" name="quantity[<?php echo $row['product_id']; ?>]" class="form-control" placeholder="Enter quantity" min="0">
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
                <div class="d-flex justify-content-between mt-3">
                    <button type="submit" name="action" value="add" class="btn btn-success" onclick="return confirmAction('add');">+ Add Quantities</button>
                    <button type="submit" name="action" value="deduct" class="btn btn-danger" onclick="return confirmAction('deduct');">- Deduct Quantities</button>
                </div>
            </form>
        </div>
    </div>

    <footer>
        <p>© 2024 Invex. All rights reserved.</p>
    </footer>
</body>
</html>
