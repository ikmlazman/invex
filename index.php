<?php
session_start();
require_once 'connect.php';

$chartLabels = [];
$chartQuantities = [];
$res = invex_query($con, "SELECT product_name, quantity_in_stock FROM product ORDER BY product_id ASC");
if ($res) {
    while ($r = invex_fetch_assoc($res)) {
        $chartLabels[] = $r['product_name'];
        $chartQuantities[] = (int)$r['quantity_in_stock'];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Invex - Smart Inventory Manager</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="invex.css?v=6">
    <style>
        .hero-wrapper {
            flex: 1;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            padding: 40px 20px;
        }
        .main-content {
            padding: 48px 42px;
            max-width: 820px;
            width: 100%;
            background: #ffffff;
            border-radius: 16px;
            border: 1px solid var(--invex-border);
            box-shadow: var(--invex-shadow);
            text-align: center;
        }
        .hero-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 5px 14px;
            background: #eef2ff;
            color: #4f46e5;
            border: 1px solid #c7d2fe;
            border-radius: 6px;
            font-size: 0.78rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            margin-bottom: 18px;
        }
        .main-content h1 {
            font-size: 2.65rem;
            font-weight: 800;
            color: #0f172a;
            margin-bottom: 14px;
            letter-spacing: -0.03em;
        }
        .main-content h1 span {
            color: #4f46e5;
        }
        .main-content p {
            font-size: 1.06rem;
            color: #475569;
            margin: 0 auto 28px;
            max-width: 580px;
            line-height: 1.65;
        }
        .hero-actions {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
        }
        .feature-strip {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 16px;
            margin-top: 34px;
            padding-top: 26px;
            border-top: 1px solid var(--invex-border);
            text-align: left;
        }
        .feature-item {
            padding: 16px;
            border-radius: 10px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
        }
        .feature-item h3 {
            font-size: 0.92rem;
            font-weight: 700;
            margin: 0 0 6px 0;
            color: #0f172a;
        }
        .feature-item p {
            font-size: 0.83rem;
            color: #64748b;
            margin: 0;
            line-height: 1.45;
        }
        .overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(15, 23, 42, 0.5);
            display: none;
            z-index: 2050;
        }
        .custom-modal {
            display: none;
            position: fixed;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            z-index: 2060;
            width: 92%;
            max-width: 700px;
            background-color: #fff;
            border-radius: 14px;
            border: 1px solid #e2e8f0;
            box-shadow: 0 24px 48px rgba(15, 23, 42, 0.18);
            padding: 24px;
        }
        .custom-modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-bottom: 1px solid #e2e8f0;
            padding-bottom: 14px;
            margin-bottom: 16px;
        }
        .custom-modal-header h2 {
            font-size: 1.25rem;
            font-weight: 700;
            color: #0f172a;
            margin: 0;
        }
        .custom-modal-body {
            height: 350px;
            position: relative;
        }
        .modal-close {
            cursor: pointer;
            font-size: 22px;
            font-weight: bold;
            color: #64748b;
            border: none;
            background: #f1f5f9;
            width: 32px;
            height: 32px;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        @media (max-width: 768px) {
            .feature-strip {
                grid-template-columns: 1fr;
            }
            .main-content {
                padding: 32px 22px;
            }
            .main-content h1 {
                font-size: 2rem;
            }
        }
    </style>
</head>
<body>
    <?php include 'navbar.php'; ?>

    <div class="hero-wrapper">
        <div class="main-content">
            <div class="hero-badge">Real-Time Inventory &amp; Telegram Alerts</div>
            <h1>Welcome to <span>Invex</span></h1>
            <p>Your user-friendly inventory management workspace with real-time stock tracking, supplier coordination, post announcements, POS checkout, and instant Telegram notifications.</p>
            <div class="hero-actions">
                <a href="dashboard.php" class="btn btn-primary" style="padding: 11px 24px;">Open Live Dashboard</a>
                <a href="posts.php" class="btn btn-secondary" style="padding: 11px 22px;">Post &amp; Notice Board</a>
                <button id="startButton" class="btn btn-secondary" style="padding: 11px 22px;">Quick Stock Graph</button>
                <a href="login1.php" class="btn btn-secondary" style="padding: 11px 22px;">Sign In to Portal</a>
            </div>

            <div class="feature-strip">
                <div class="feature-item">
                    <h3>Live Stock &amp; POS</h3>
                    <p>Monitor product quantities, categories, and process counter transactions in real time.</p>
                </div>
                <div class="feature-item">
                    <h3>Post &amp; Telegram Alerts</h3>
                    <p>Publish workspace announcements and send instant low-stock notifications to Telegram.</p>
                </div>
                <div class="feature-item">
                    <h3>Multi-Role Portals</h3>
                    <p>Dedicated dashboards for Admins, Employees, and Suppliers with uniform navigation.</p>
                </div>
            </div>
        </div>
    </div>

    <div id="overlay" class="overlay"></div>

    <div id="modal" class="custom-modal">
        <div class="custom-modal-header">
            <h2>Real-Time Stock Overview</h2>
            <button id="closeModal" class="modal-close">&times;</button>
        </div>
        <div class="custom-modal-body">
            <canvas id="myChart"></canvas>
        </div>
    </div>

    <footer>
        <p>© 2024 Invex. All rights reserved.</p>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script>
        const overlay = document.getElementById('overlay');
        const modal = document.getElementById('modal');
        const startButton = document.getElementById('startButton');
        const closeModal = document.getElementById('closeModal');

        startButton.addEventListener('click', () => {
            overlay.style.display = 'block';
            modal.style.display = 'block';
        });

        closeModal.addEventListener('click', () => {
            overlay.style.display = 'none';
            modal.style.display = 'none';
        });

        overlay.addEventListener('click', () => {
            overlay.style.display = 'none';
            modal.style.display = 'none';
        });

        const ctx = document.getElementById('myChart').getContext('2d');
        let myChart = new Chart(ctx, {
            type: 'line',
            data: {
                labels: <?php echo json_encode($chartLabels); ?>,
                datasets: [{
                    label: 'Quantity in Stock',
                    data: <?php echo json_encode($chartQuantities); ?>,
                    backgroundColor: 'rgba(79, 70, 229, 0.14)',
                    borderColor: 'rgba(79, 70, 229, 1)',
                    borderWidth: 2,
                    fill: true,
                    tension: 0.3
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false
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
