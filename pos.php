<?php
session_start();
require_once 'connect.php';
invex_require_auth(['admin', 'employee']);

$successMsg = '';
$errorMsg = '';

function sendPosTelegramAlert($message) {
    invex_send_telegram_channel('cafe', $message);
}

// Handle POS Checkout Sale submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['process_sale'])) {
    $productId = (int)($_POST['product_id'] ?? 0);
    $qtySold = (int)($_POST['quantity_sold'] ?? 0);

    if ($productId <= 0 || $qtySold <= 0) {
        $errorMsg = "Please select a valid product and enter a quantity greater than 0.";
    } else {
        $res = invex_query($con, "SELECT * FROM product WHERE product_id = $productId");
        $prod = $res ? invex_fetch_assoc($res) : null;

        if (!$prod) {
            $errorMsg = "Selected product was not found.";
        } elseif ((int)$prod['quantity_in_stock'] < $qtySold) {
            $errorMsg = "Insufficient stock for " . $prod['product_name'] . ". Available: " . $prod['quantity_in_stock'] . " units.";
        } else {
            $newStock = (int)$prod['quantity_in_stock'] - $qtySold;
            $totalSale = (float)$prod['price_per_unit'] * $qtySold;

            invex_query($con, "UPDATE product SET quantity_in_stock = $newStock WHERE product_id = $productId");

            // Record transaction notice in posts table
            $actor = $_SESSION['username'] ?? 'Cashier';
            $actorRole = $_SESSION['role'] ?? 'employee';
            $postTitle = "POS Sale: " . invex_escape($con, $prod['product_name']) . " (x$qtySold)";
            $postContent = "Completed POS transaction for " . invex_escape($con, $prod['product_name']) . ". Quantity sold: $qtySold units. Total: RM " . number_format($totalSale, 2) . ". Remaining stock: $newStock units.";
            invex_query($con, "INSERT INTO `posts` (`title`, `category`, `content`, `author_name`, `author_role`, `created_at`)
                               VALUES ('$postTitle', 'Announcement', '$postContent', '" . invex_escape($con, $actor) . "', '" . invex_escape($con, $actorRole) . "', NOW())");

            sendPosTelegramAlert("[Cafe POS Sale] $qtySold x {$prod['product_name']} | Total: RM " . number_format($totalSale, 2) . " | Cashier: $actor | Remaining Stock: $newStock");
            if ($newStock <= 5) {
                sendPosTelegramAlert("[Cafe Low Stock Alert] {$prod['product_name']} now has only $newStock unit(s) remaining!");
            }

            $successMsg = "Sale completed: $qtySold x {$prod['product_name']} (Total: RM " . number_format($totalSale, 2) . "). Remaining stock: $newStock.";
        }
    }
}

// Fetch products for POS
$productsRes = invex_query($con, "SELECT p.*, COALESCE(s.supplier_name, p.supplier_name, 'General Supplier') AS resolved_supplier
                                  FROM product p
                                  LEFT JOIN supplier s ON p.supplier_id = s.supplier_id
                                  ORDER BY p.product_id ASC");
$products = [];
if ($productsRes) {
    while ($r = invex_fetch_assoc($productsRes)) {
        $products[] = $r;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>POS Terminal - Invex</title>
    <link rel="stylesheet" href="invex.css?v=6">
    <style>
        .pos-grid {
            display: grid;
            grid-template-columns: 380px 1fr;
            gap: 24px;
            align-items: start;
        }
        .total-preview {
            background: #f8fafc;
            border: 1px solid var(--invex-border);
            border-radius: 10px;
            padding: 16px;
            margin: 16px 0;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .total-preview span.label {
            font-size: 0.85rem;
            font-weight: 600;
            color: #64748b;
            text-transform: uppercase;
        }
        .total-preview span.amount {
            font-size: 1.5rem;
            font-weight: 800;
            color: #4f46e5;
        }
        @media (max-width: 960px) {
            .pos-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <?php include 'navbar.php'; ?>

    <div class="container">
        <div class="page-header">
            <div>
                <h1>POS Checkout Terminal</h1>
                <p>Process direct counter sales and automatically deduct sold quantities from live inventory.</p>
            </div>
        </div>

        <?php if ($successMsg): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($successMsg); ?></div>
        <?php endif; ?>
        <?php if ($errorMsg): ?>
            <div class="alert alert-danger"><?php echo htmlspecialchars($errorMsg); ?></div>
        <?php endif; ?>

        <div class="pos-grid">
            <div class="invex-card" style="margin-bottom: 0;">
                <h2 style="font-size: 1.2rem; margin-bottom: 16px;">New Sale Transaction</h2>
                <form method="POST" action="/pos">
                    <div style="margin-bottom: 15px;">
                        <label>Select Product</label>
                        <select name="product_id" id="posProductSelect" onchange="updatePosTotal()" required>
                            <option value="" data-price="0" disabled selected>Choose an item...</option>
                            <?php foreach ($products as $p): ?>
                                <option value="<?php echo (int)$p['product_id']; ?>" data-price="<?php echo (float)$p['price_per_unit']; ?>" <?php echo ((int)$p['quantity_in_stock'] <= 0) ? 'disabled' : ''; ?>>
                                    <?php echo htmlspecialchars($p['product_name']); ?> — RM <?php echo number_format((float)$p['price_per_unit'], 2); ?> (Stock: <?php echo (int)$p['quantity_in_stock']; ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div style="margin-bottom: 15px;">
                        <label>Quantity</label>
                        <input type="number" name="quantity_sold" id="posQtyInput" min="1" value="1" oninput="updatePosTotal()" required>
                    </div>

                    <div class="total-preview">
                        <span class="label">Estimated Total</span>
                        <span class="amount" id="posTotalDisplay">RM 0.00</span>
                    </div>

                    <button type="submit" name="process_sale" class="btn btn-primary" style="width: 100%;">Complete Sale &amp; Deduct Stock</button>
                </form>
            </div>

            <div class="invex-card" style="margin-bottom: 0;">
                <h2 style="font-size: 1.2rem; margin-bottom: 16px;">Live Product Availability</h2>
                <table style="margin: 0;">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Product Name</th>
                            <th>Category</th>
                            <th>Unit Price</th>
                            <th>Available Stock</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($products as $p):
                            $q = (int)$p['quantity_in_stock'];
                            $stClass = ($q === 0) ? 'out-stock' : (($q <= 5) ? 'low-stock' : 'in-stock');
                            $stLabel = ($q === 0) ? 'Out of Stock' : (($q <= 5) ? 'Low Stock' : 'In Stock');
                        ?>
                        <tr>
                            <td><strong>#<?php echo (int)$p['product_id']; ?></strong></td>
                            <td><strong><?php echo htmlspecialchars($p['product_name']); ?></strong></td>
                            <td><?php echo htmlspecialchars($p['category']); ?></td>
                            <td>RM <?php echo number_format((float)$p['price_per_unit'], 2); ?></td>
                            <td><?php echo $q; ?></td>
                            <td><span class="status-pill <?php echo $stClass; ?>"><?php echo $stLabel; ?></span></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <footer>
        <p>© 2024 Invex. All rights reserved.</p>
    </footer>

    <script>
        function updatePosTotal() {
            var select = document.getElementById('posProductSelect');
            var qtyInput = document.getElementById('posQtyInput');
            var display = document.getElementById('posTotalDisplay');
            if (!select || !qtyInput || !display) return;
            var opt = select.options[select.selectedIndex];
            var price = opt ? parseFloat(opt.getAttribute('data-price') || '0') : 0;
            var qty = parseInt(qtyInput.value || '0', 10);
            if (isNaN(qty) || qty < 0) qty = 0;
            display.textContent = 'RM ' + (price * qty).toFixed(2);
        }
    </script>
</body>
</html>

