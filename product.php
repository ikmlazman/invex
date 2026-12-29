<?php
session_start();
require_once 'connect.php';
invex_require_auth(['admin', 'employee']);

if (isset($_POST['submit'])) {
    $product_name = $_POST['product_name'];
    $category = $_POST['category'];
    $quantity_in_stock = $_POST['quantity_in_stock'];
    $supplier_id = $_POST['supplier_id'];
    $price_per_unit = $_POST['price_per_unit'];
    $last_restocked_date = $_POST['last_restocked_date'];
    $date_added = $_POST['date_added'];

    if (!empty($product_name) && !empty($category) && $quantity_in_stock !== ''
        && !empty($supplier_id) && !empty($price_per_unit) &&
        !empty($last_restocked_date) && !empty($date_added)) {

        $stmt = $con->prepare("INSERT INTO `product` 
            (product_name, category, quantity_in_stock, 
            supplier_id, price_per_unit, last_restocked_date, date_added) 
            VALUES (?, ?, ?, ?, ?, ?, ?)");
        
        $stmt->bind_param("sssssss", $product_name, $category, $quantity_in_stock, 
        $supplier_id, $price_per_unit, 
        $last_restocked_date, $date_added);
    
        if ($stmt->execute()) {
            $actor = $_SESSION['username'] ?? 'Staff';
            invex_send_telegram_channel('cafe', "[Cafe Product Added] '$product_name' ($category) | Stock: $quantity_in_stock | Price: RM $price_per_unit | By: $actor");
            header('Location: /displayproduct');
            exit();
        } else {
            die("Error: " . $stmt->error);
        }
    } else {
        echo "All fields are required!";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <title>Insert Product - Invex</title>
    <link rel="stylesheet" href="invex.css">
    <style>
        .form-wrapper {
            flex: 1;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 32px 16px;
        }
        .form-container {
            width: 100%;
            max-width: 540px;
            margin: 0 auto;
        }
        .form-group {
            margin-bottom: 16px;
        }
        .form-actions {
            display: flex;
            gap: 12px;
            margin-top: 20px;
        }
    </style>
</head>
<body>
    <?php include 'navbar.php'; ?>

    <div class="form-wrapper">
        <div class="form-container">
            <h2 style="text-align: center; margin-bottom: 24px;">Add New Product</h2>
            <form method="post">
                <div class="form-group">
                    <label>Product Name</label>
                    <input type="text" placeholder="Enter product name" name="product_name" required>
                </div>
                <div class="form-group">
                    <label>Category</label>
                    <select name="category" required>
                        <option value="Beverage">Beverage</option>
                        <option value="Food">Food</option>
                        <option value="Condiment">Condiment</option>
                        <option value="Other">Other</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Quantity in Stock</label>
                    <input type="number" placeholder="Enter quantity in stock" name="quantity_in_stock" required>
                </div>
                <div class="form-group">
                    <label>Supplier Name</label>
                    <select name="supplier_id" required>
                        <option value="" disabled selected>Select a supplier</option>
                        <?php
                        $result = invex_query($con, "SELECT supplier_id, supplier_name FROM supplier");
                        if ($result) {
                            while ($row = invex_fetch_assoc($result)) {
                                echo "<option value='" . $row['supplier_id'] . "'>" . htmlspecialchars($row['supplier_name']) . "</option>";
                            }
                        }
                        ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Price Per Unit (RM)</label>
                    <input type="text" placeholder="Enter price per unit" name="price_per_unit" required>
                </div>
                <div class="form-group">
                    <label>Last Restocked Date</label>
                    <input type="date" name="last_restocked_date" required>
                </div>
                <div class="form-group">
                    <label>Date Added</label>
                    <input type="date" name="date_added" required>
                </div>
                <div class="form-actions">
                    <button type="submit" class="btn btn-primary" name="submit" style="flex: 1;">Submit Product</button>
                    <a href="/displayproduct" class="btn btn-secondary">Cancel</a>
                </div>
            </form>
        </div>
    </div>

    <footer>
        <p>© 2024 Invex. All rights reserved.</p>
    </footer>
</body>
</html>
