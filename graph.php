<?php
session_start();
require_once 'connect.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Real-Time Line Graph - Invex</title>
    <link rel="stylesheet" href="invex.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        .graph-card {
            max-width: 780px;
            margin: 40px auto;
            background-color: #fff;
            padding: 28px;
            border-radius: 16px;
            border: 1px solid var(--invex-border);
            box-shadow: var(--invex-shadow);
        }
        canvas {
            width: 100%;
            height: 340px;
        }
    </style>
</head>
<body>
    <?php include 'navbar.php'; ?>

    <div class="container">
        <div class="graph-card">
            <h2 style="text-align: center; margin-bottom: 16px;">Invex Real-Time Stock Graph</h2>
            <canvas id="myChart"></canvas>
        </div>
    </div>

    <footer>
        <p>© 2024 Invex. All rights reserved.</p>
    </footer>

    <script>
        const ctx = document.getElementById('myChart').getContext('2d');
        let myChart;

        function fetchData() {
            fetch('fetch_data.php')
                .then(response => response.json())
                .then(data => {
                    const productNames = data.map(item => item.product_name);
                    const quantities = data.map(item => Number(item.quantity_in_stock));

                    if (!myChart) {
                        myChart = new Chart(ctx, {
                            type: 'line',
                            data: {
                                labels: productNames,
                                datasets: [{
                                    label: 'Quantity in Stock',
                                    data: quantities,
                                    backgroundColor: 'rgba(13, 148, 136, 0.16)',
                                    borderColor: 'rgba(13, 148, 136, 1)',
                                    borderWidth: 2,
                                    fill: true,
                                    tension: 0.25
                                }]
                            },
                            options: {
                                scales: {
                                    y: {
                                        beginAtZero: true,
                                        grid: { color: '#e2e8f0' }
                                    },
                                    x: {
                                        grid: { color: '#e2e8f0' }
                                    }
                                },
                                responsive: true,
                                maintainAspectRatio: false
                            }
                        });
                    } else {
                        myChart.data.labels = productNames;
                        myChart.data.datasets[0].data = quantities;
                        myChart.update();
                    }
                })
                .catch(error => console.error('Error fetching data:', error));
        }

        setInterval(fetchData, 5000);
        fetchData();
    </script>
</body>
</html>
