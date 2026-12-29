<?php
session_start();
require_once 'connect.php';
invex_require_auth(['admin', 'employee']);
$product_id = intval($_GET['updateproduct_id'] ?? 0);

// Fetch product data
$stmt = $con->prepare("SELECT * FROM `product` WHERE product_id = ?");
$row = [];
if ($stmt && $stmt->bind_param("i", $product_id) && $stmt->execute()) {
    $res = $stmt->get_result();
    $row = $res ? ($res->fetch_assoc() ?: []) : [];
}

$product_name = $row['product_name'] ?? '';
$category = $row['category'] ?? '';
$quantity_in_stock = $row['quantity_in_stock'] ?? '';
$price_per_unit = $row['price_per_unit'] ?? '';
$last_restocked_date = $row['last_restocked_date'] ?? '';
$date_added = $row['date_added'] ?? '';

if (isset($_POST['submit'])) {
    $product_name = trim($_POST['product_name'] ?? '');
    $category = trim($_POST['category'] ?? '');
    $quantity_in_stock = $_POST['quantity_in_stock'] ?? '';
    $price_per_unit = $_POST['price_per_unit'] ?? '';
    $last_restocked_date = trim($_POST['last_restocked_date'] ?? '');
    $date_added = trim($_POST['date_added'] ?? '');

    if ($product_name !== '' && $category !== '' && $quantity_in_stock !== ''
        && $price_per_unit !== '' && $last_restocked_date !== ''
        && $date_added !== '') {

        $qtyInt = (int)$quantity_in_stock;
        $priceFloat = (float)$price_per_unit;
        $upd = $con->prepare("UPDATE `product` SET product_name = ?, category = ?, quantity_in_stock = ?, price_per_unit = ?, last_restocked_date = ?, date_added = ? WHERE product_id = ?");

        if ($upd && $upd->bind_param("ssidssi", $product_name, $category, $qtyInt, $priceFloat, $last_restocked_date, $date_added, $product_id) && $upd->execute()) {
            $actor = $_SESSION['username'] ?? 'Staff';
            invex_send_telegram_channel('cafe', "[Cafe Product Updated] #$product_id '$product_name' ($category) | Stock: $qtyInt | Price: RM " . number_format($priceFloat, 2) . " | By: $actor");
            header('Location: /displayproduct');
            exit();
        } else {
            die("Error updating record: " . invex_error($con));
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
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@4.0.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="invex.css">
    <title>Update Product - Invex</title>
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
    </style>
</head>
<body>
    <?php include 'navbar.php'; ?>

    <div class="form-wrapper">
        <div class="form-container">
            <h2 style="text-align: center; margin-bottom: 24px;">Update Product</h2>
            <form method="post">
                <div class="form-group">
                    <label>Product Name</label>
                    <input type="text" class="form-control" placeholder="Enter product name" name="product_name" autocomplete="off" value="<?php echo htmlspecialchars($product_name); ?>">
                </div>
                <div class="form-group">
                    <label>Category</label>
                    <select name="category" class="form-control" required>
                        <option value="Beverage" <?php echo strtolower($category) == 'beverage' ? 'selected' : ''; ?>>Beverage</option>
                        <option value="Food" <?php echo strtolower($category) == 'food' ? 'selected' : ''; ?>>Food</option>
                        <option value="Condiment" <?php echo strtolower($category) == 'condiment' ? 'selected' : ''; ?>>Condiment</option>
                        <option value="Other" <?php echo strtolower($category) == 'other' ? 'selected' : ''; ?>>Other</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Quantity in Stock</label>
                    <input type="text" class="form-control" placeholder="Enter quantity in stock" name="quantity_in_stock" autocomplete="off" value="<?php echo htmlspecialchars($quantity_in_stock); ?>">
                </div>              
                <div class="form-group">
                    <label>Price Per Unit (RM)</label>
                    <input type="text" class="form-control" placeholder="Enter price per unit" name="price_per_unit" autocomplete="off" value="<?php echo htmlspecialchars($price_per_unit); ?>">
                </div>
                <div class="form-group">
                    <label>Last Restocked Date</label>
                    <input type="date" class="form-control" name="last_restocked_date" autocomplete="off" value="<?php echo !empty($last_restocked_date) ? date('Y-m-d', strtotime($last_restocked_date)) : ''; ?>">
                </div>
                <div class="form-group">
                    <label>Date Added</label>
                    <input type="date" class="form-control" name="date_added" autocomplete="off" value="<?php echo !empty($date_added) ? date('Y-m-d', strtotime($date_added)) : ''; ?>">
                </div>
                <div style="display: flex; gap: 10px; margin-top: 20px;">
                    <button type="submit" class="btn btn-primary" name="submit" style="flex: 1;">Update Product</button>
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
