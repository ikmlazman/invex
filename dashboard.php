<?php
session_start();
require_once 'connect.php';

$productsSql = "
    SELECT p.product_id, p.product_name, p.category, p.quantity_in_stock, p.price_per_unit, p.last_restocked_date,
           COALESCE(s.supplier_name, p.supplier_name, 'General Supplier') AS supplier_name
    FROM product p
    LEFT JOIN supplier s ON p.supplier_id = s.supplier_id
    ORDER BY p.product_id ASC
";
$productsResult = invex_query($con, $productsSql);

$products = [];
$chartLabels = [];
$chartQuantities = [];
$totalProducts = 0;
$totalUnits = 0;
$lowStockCount = 0;
$outOfStockCount = 0;

if ($productsResult) {
    while ($row = invex_fetch_assoc($productsResult)) {
        $products[] = $row;
        $chartLabels[] = $row['product_name'];
        $qty = (int)$row['quantity_in_stock'];
        $chartQuantities[] = $qty;
        $totalProducts++;
        $totalUnits += $qty;
        if ($qty === 0) {
            $outOfStockCount++;
        } elseif ($qty <= 5) {
            $lowStockCount++;
        }
    }
}

$supplierCount = 0;
$supRes = invex_query($con, "SELECT COUNT(*) AS cnt FROM supplier");
if ($supRes && ($supRow = invex_fetch_assoc($supRes))) {
    $supplierCount = (int)$supRow['cnt'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - Invex Inventory Manager</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="invex.css?v=6">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        .graph-container {
            position: relative;
            height: 340px;
            width: 100%;
        }
        .header-actions {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            align-items: center;
        }
        .nav-tabs .nav-link {
            color: #475569;
            border: 1px solid transparent;
            border-radius: 8px;
            padding: 10px 20px;
            font-weight: 600;
        }
        .nav-tabs .nav-link.active {
            background-color: var(--invex-primary);
            color: white;
            border: none;
        }
    </style>
</head>
<body>
    <?php include 'navbar.php'; ?>

    <div class="container">
        <div class="page-header">
            <div>
                <h1>Invex Live Dashboard</h1>
                <p>Effortless Inventory &amp; Real-Time Stock Analytics – Powered by Telegram Alerts</p>
            </div>
            <div class="header-actions">
                <button class="btn btn-secondary" data-bs-toggle="modal" data-bs-target="#userManualModal">
                    User Manual
                </button>
                <a href="posts.php" class="btn btn-secondary">Post Board</a>
                <?php if (isset($_SESSION['role'])): ?>
                    <?php
                    $portal = ($_SESSION['role'] === 'admin') ? 'admin_dashboard.php' : (($_SESSION['role'] === 'employee') ? 'employee_dashboard.php' : 'supplier_dashboard.php');
                    ?>
                    <a href="<?php echo $portal; ?>" class="btn btn-primary">Open Role Portal</a>
                <?php else: ?>
                    <a href="login1.php" class="btn btn-primary">Sign In to Manage</a>
                <?php endif; ?>
            </div>
        </div>

        <!-- KPI Summary Cards -->
        <div class="kpi-grid">
            <div class="kpi-card">
                <div class="kpi-info">
                    <div class="kpi-label">Total Products</div>
                    <div class="kpi-value"><?php echo $totalProducts; ?></div>
                </div>
            </div>
            <div class="kpi-card">
                <div class="kpi-info">
                    <div class="kpi-label">Total Stock Units</div>
                    <div class="kpi-value"><?php echo $totalUnits; ?></div>
                </div>
            </div>
            <div class="kpi-card">
                <div class="kpi-info">
                    <div class="kpi-label">Low / Out of Stock</div>
                    <div class="kpi-value"><?php echo ($lowStockCount + $outOfStockCount); ?></div>
                </div>
            </div>
            <div class="kpi-card">
                <div class="kpi-info">
                    <div class="kpi-label">Active Suppliers</div>
                    <div class="kpi-value"><?php echo $supplierCount; ?></div>
                </div>
            </div>
        </div>

        <!-- Real-Time Stock Chart Card -->
        <div class="invex-card">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 18px; flex-wrap: wrap; gap: 10px;">
                <div>
                    <h2 style="font-size: 1.2rem; margin: 0;">Real-Time Stock Overview</h2>
                    <span style="font-size: 0.85rem; color: #64748b;">Live product stock quantities across your catalog</span>
                </div>
                <span class="status-pill in-stock">Live Auto-Sync</span>
            </div>
            <div class="graph-container">
                <canvas id="myChart"></canvas>
            </div>
        </div>

        <!-- Current Inventory Status Table Card -->
        <div class="invex-card">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; flex-wrap: wrap; gap: 10px;">
                <h2 style="font-size: 1.2rem; margin: 0;">Current Inventory Status</h2>
                <?php if (isset($_SESSION['role']) && in_array($_SESSION['role'], ['admin', 'employee'], true)): ?>
                    <a href="displayproduct.php" class="btn btn-secondary">Manage Full Catalog</a>
                <?php endif; ?>
            </div>
            <table style="margin: 0;">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Product Name</th>
                        <th>Category</th>
                        <th>Supplier</th>
                        <th>Unit Price</th>
                        <th>Qty in Stock</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($products) > 0): ?>
                        <?php foreach ($products as $prod):
                            $q = (int)$prod['quantity_in_stock'];
                            if ($q === 0) {
                                $badgeClass = 'out-stock';
                                $badgeText = 'Out of Stock';
                            } elseif ($q <= 5) {
                                $badgeClass = 'low-stock';
                                $badgeText = 'Low Stock';
                            } else {
                                $badgeClass = 'in-stock';
                                $badgeText = 'In Stock';
                            }
                        ?>
                        <tr>
                            <td><strong>#<?php echo (int)$prod['product_id']; ?></strong></td>
                            <td><strong><?php echo htmlspecialchars($prod['product_name']); ?></strong></td>
                            <td><?php echo htmlspecialchars($prod['category'] ?? 'General'); ?></td>
                            <td><?php echo htmlspecialchars($prod['supplier_name']); ?></td>
                            <td>RM <?php echo number_format((float)$prod['price_per_unit'], 2); ?></td>
                            <td><strong><?php echo $q; ?></strong></td>
                            <td><span class="status-pill <?php echo $badgeClass; ?>"><?php echo $badgeText; ?></span></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan="7" class="text-center">No inventory records available.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- User Manual Modal -->
    <div class="modal fade" id="userManualModal" tabindex="-1" aria-labelledby="userManualLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="userManualLabel">Invex User Manual</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <ul class="nav nav-tabs mb-3" id="manualTabs" role="tablist">
                        <li class="nav-item" role="presentation">
                            <button class="nav-link active" id="admin-tab" data-bs-toggle="tab" data-bs-target="#admin" type="button" role="tab" aria-controls="admin" aria-selected="true">Admin</button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" id="employee-tab" data-bs-toggle="tab" data-bs-target="#employee" type="button" role="tab" aria-controls="employee" aria-selected="false">Employee</button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" id="supplier-tab" data-bs-toggle="tab" data-bs-target="#supplier" type="button" role="tab" aria-controls="supplier" aria-selected="false">Supplier</button>
                        </li>
                    </ul>

                    <div class="tab-content" id="manualTabsContent">
                        <div class="tab-pane fade show active p-3" id="admin" role="tabpanel" aria-labelledby="admin-tab">
                            <h5>Admin Manual</h5>
                            <p><strong>Admin Dashboard Overview</strong><br>
                            The Admin Dashboard is the central hub for managing the Invex inventory system. It allows admins to view, edit, and manage product details and supplier information.</p>
                            <ul>
                                <li><strong>View &amp; Adjust Products:</strong> Add or deduct product quantities directly or via Bulk Update.</li>
                                <li><strong>Manage Users:</strong> Add, edit, or remove Suppliers, Employees, and Admins.</li>
                                <li><strong>Make Orders to Suppliers:</strong> Create restock orders with instant Telegram notifications.</li>
                                <li><strong>Post Board &amp; POS:</strong> Publish announcements and process counter sales.</li>
                                <li><strong>Generate Reports:</strong> View and download PDF reports by timeframe.</li>
                            </ul>
                        </div>
                        <div class="tab-pane fade p-3" id="employee" role="tabpanel" aria-labelledby="employee-tab">
                            <h5>Employee Manual</h5>
                            <p><strong>Employee Dashboard Overview</strong><br>
                            The Employee Dashboard is designed for staff to monitor and update daily inventory levels efficiently.</p>
                            <ul>
                                <li><strong>View &amp; Update Stock:</strong> Add or deduct stock quantities individually or in bulk.</li>
                                <li><strong>Add New Products &amp; POS:</strong> Register new inventory items and record sales.</li>
                                <li><strong>Generate Reports:</strong> View and download inventory and order reports.</li>
                            </ul>
                        </div>
                        <div class="tab-pane fade p-3" id="supplier" role="tabpanel" aria-labelledby="supplier-tab">
                            <h5>Supplier Manual</h5>
                            <p><strong>Supplier Dashboard Overview</strong><br>
                            The Supplier Dashboard allows suppliers to manage the products they supply, update pricing, and track orders.</p>
                            <ul>
                                <li><strong>Manage Pricing:</strong> Update product unit prices with automatic Telegram notifications.</li>
                                <li><strong>Update Stock Availability:</strong> Maintain current supplier stock levels.</li>
                                <li><strong>View Orders &amp; Reports:</strong> Check incoming café orders and download order reports.</li>
                            </ul>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <footer>
        <p>© 2024 Invex. All rights reserved.</p>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        const ctx = document.getElementById('myChart').getContext('2d');
        const initialLabels = <?php echo json_encode($chartLabels); ?>;
        const initialQuantities = <?php echo json_encode($chartQuantities); ?>;

        let myChart = new Chart(ctx, {
            type: 'bar',
            data: {
                labels: initialLabels,
                datasets: [{
                    label: 'Quantity in Stock',
                    data: initialQuantities,
                    backgroundColor: 'rgba(79, 70, 229, 0.82)',
                    borderColor: 'rgba(79, 70, 229, 1)',
                    borderWidth: 1,
                    borderRadius: 6,
                    maxBarThickness: 60
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: {
                    y: {
                        beginAtZero: true,
                        grid: { color: '#e2e8f0' }
                    },
                    x: {
                        grid: { display: false }
                    }
                }
            }
        });

        function fetchData() {
            fetch('fetch_data.php')
                .then(response => response.json())
                .then(data => {
                    if (Array.isArray(data) && data.length > 0) {
                        myChart.data.labels = data.map(item => item.product_name);
                        myChart.data.datasets[0].data = data.map(item => Number(item.quantity_in_stock));
                        myChart.update();
                    }
                })
                .catch(error => console.error('Error fetching data:', error));
        }

        setInterval(fetchData, 5000);
    </script>
</body>
</html>
