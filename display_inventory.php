<?php
session_start();
require_once 'connect.php';
invex_require_auth(['admin', 'employee', 'supplier']);

$sql = "SELECT * FROM product";
$result = invex_query($con, $sql);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inventory Table - Invex</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@4.0.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="invex.css">
</head>
<body>
<?php include 'navbar.php'; ?>

<div class="container">
    <div class="invex-card">
        <h2 class="text-center mb-4">Invex Inventory List</h2>
        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Item Name</th>
                    <th>Quantity</th>
                    <th>Price</th>
                    <th>Date Added</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($result && invex_num_rows($result) > 0): ?>
                    <?php while($row = invex_fetch_assoc($result)): ?>
                        <tr>
                            <td>#<?php echo $row['product_id']; ?></td>
                            <td><?php echo isset($row['item_name']) ? htmlspecialchars($row['item_name']) : htmlspecialchars($row['product_name'] ?? ''); ?></td>
                            <td><?php echo htmlspecialchars($row['quantity_in_stock']); ?></td>
                            <td>RM <?php echo number_format((float)$row['price_per_unit'], 2); ?></td>
                            <td><?php echo htmlspecialchars($row['date_added']); ?></td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="5" class="text-center">No data found</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<footer>
    <p>© 2024 Invex. All rights reserved.</p>
</footer>
</body>
</html>
