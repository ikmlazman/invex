<?php
session_start();
require_once 'connect.php';

$role = isset($_SESSION['role']) ? $_SESSION['role'] : null;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Manual - Invex</title>
    <link rel="stylesheet" href="invex.css?v=6">
    <style>
        .manual-section {
            margin-bottom: 20px;
            padding: 24px;
            background-color: #ffffff;
            border: 1px solid var(--invex-border);
            border-radius: 12px;
            box-shadow: var(--invex-shadow-sm);
        }
        .manual-section h2 {
            color: #4f46e5;
            font-size: 1.25rem;
            margin-bottom: 10px;
        }
        .manual-section p {
            color: #475569;
            margin-bottom: 12px;
        }
        .manual-section ul {
            list-style-type: disc;
            padding-left: 22px;
            color: #334155;
            margin: 0;
        }
        .manual-section ul li {
            margin-bottom: 8px;
        }
    </style>
</head>
<body>
    <?php include 'navbar.php'; ?>

    <div class="container">
        <div class="page-header">
            <div>
                <h1>Invex User Manual</h1>
                <p>Complete operational guide for Administrators, Employees, and Suppliers.</p>
            </div>
        </div>

        <?php if ($role === 'admin' || !$role): ?>
            <div class="manual-section">
                <h2>Admin User Manual</h2>
                <p><strong>Overview:</strong> This section provides guidelines for system administrators.</p>
                <ul>
                    <li><strong>Manage Inventory:</strong> Access the full catalog of products, add new products, or run bulk stock updates.</li>
                    <li><strong>POS &amp; Post Board:</strong> Process counter sales via POS Terminal and publish announcements on the Post Board.</li>
                    <li><strong>Manage Users:</strong> Add, edit, or delete Supplier, Employee, and Admin accounts.</li>
                    <li><strong>Manage Orders &amp; Reports:</strong> Create supplier restock orders with Telegram alerts and download PDF reports.</li>
                </ul>
            </div>
        <?php endif; ?>

        <?php if ($role === 'employee' || !$role): ?>
            <div class="manual-section">
                <h2>Employee User Manual</h2>
                <p><strong>Overview:</strong> This section provides guidelines for employees on managing daily operations.</p>
                <ul>
                    <li><strong>Update Stock &amp; POS:</strong> Record new stock levels or complete counter sales via the POS Terminal.</li>
                    <li><strong>Post Board:</strong> Post low-stock alerts or shift updates for the team.</li>
                    <li><strong>View Reports:</strong> Generate and download inventory and order reports.</li>
                </ul>
            </div>
        <?php endif; ?>

        <?php if ($role === 'supplier' || !$role): ?>
            <div class="manual-section">
                <h2>Supplier User Manual</h2>
                <p><strong>Overview:</strong> This section provides guidelines for suppliers on managing product supplies.</p>
                <ul>
                    <li><strong>Update Product Prices:</strong> Update unit prices for supplied products with automatic Telegram notifications.</li>
                    <li><strong>Stock Entry &amp; Inventory:</strong> Maintain available stock quantities and add new items.</li>
                    <li><strong>Incoming Orders &amp; Reports:</strong> Track orders placed by the café and generate order reports.</li>
                </ul>
            </div>
        <?php endif; ?>
    </div>

    <footer>
        <p>© 2024 Invex. All rights reserved.</p>
    </footer>
</body>
</html>
