<?php 
session_start();
require_once 'connect.php';
invex_require_auth(['admin', 'employee', 'supplier']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Products - Invex</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@4.0.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="invex.css">
    <style>
        .toolbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
            margin-bottom: 20px;
        }
        .toolbar h1 {
            margin: 0;
            font-size: 1.65rem;
        }
        .ops-group {
            display: inline-flex;
            gap: 8px;
        }
        th, td {
            text-align: center;
        }
    </style>
</head>
<body>

<?php include 'navbar.php'; ?>

<div class="container">
    <div class="invex-card">
        <div class="toolbar">
            <h1>Product Inventory Catalog</h1>
            <div style="display: flex; gap: 10px;">
                <a href="product.php" class="btn btn-primary">+ Add Product</a>
                <?php 
                if (isset($_SESSION['role']) && $_SESSION['role'] === 'admin') {
                    echo '<a href="admin_dashboard.php" class="btn btn-secondary">Back to Admin Dashboard</a>';
                } else {
                    echo '<a href="employee_dashboard.php" class="btn btn-secondary">Back to User Dashboard</a>';
                }
                ?>
            </div>
        </div>

        <table>
            <thead>
                <tr>
                    <th scope="col">#</th>
                    <th scope="col">Product Name</th>
                    <th scope="col">Category</th>
                    <th scope="col">Quantity In Stock</th>
                    <th scope="col">Supplier Name</th>
                    <th scope="col">Price Per Unit</th>
                    <th scope="col">Last Restocked Date</th>
                    <th scope="col">Date Added</th>
                    <th scope="col">Operations</th>
                </tr>
            </thead>
            <tbody>
            <?php
            $sql = "
                SELECT p.*, COALESCE(s.supplier_name, p.supplier_name, 'General Supplier') AS resolved_supplier_name
                FROM product p
                LEFT JOIN supplier s ON p.supplier_id = s.supplier_id
                ORDER BY p.product_id ASC
            ";
            $result = invex_query($con, $sql);
            if ($result) {
                while ($row = invex_fetch_assoc($result)) {
                    echo '<tr>
                        <th scope="row">#' . $row['product_id'] . '</th>
                        <td><strong>' . htmlspecialchars($row['product_name']) . '</strong></td>
                        <td>' . htmlspecialchars($row['category']) . '</td>
                        <td>' . htmlspecialchars($row['quantity_in_stock']) . '</td>
                        <td>' . htmlspecialchars($row['resolved_supplier_name']) . '</td>
                        <td>RM ' . number_format((float)$row['price_per_unit'], 2) . '</td>
                        <td>' . htmlspecialchars($row['last_restocked_date']) . '</td>
                        <td>' . htmlspecialchars($row['date_added']) . '</td>
                        <td>
                            <div class="ops-group">
                                <a href="updateproduct.php?updateproduct_id=' . $row['product_id'] . '" class="btn btn-primary btn-sm">Update</a>
                                <a href="deleteproduct.php?deleteproduct_id=' . $row['product_id'] . '" class="btn btn-danger btn-sm">Delete</a>
                            </div>
                        </td>
                    </tr>';
                }
            }
            ?>
            </tbody>
        </table>
    </div>
</div>

<footer>
    <p>© 2024 Invex. All rights reserved.</p>
</footer>

</body>
</html>
