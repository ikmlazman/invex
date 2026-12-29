<?php 
session_start();
require_once 'connect.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <title>About Us - Invex</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="invex.css">
    <style>
        .about-card {
            background: #ffffff;
            border-radius: 16px;
            border: 1px solid var(--invex-border);
            box-shadow: var(--invex-shadow);
            padding: 36px;
            max-width: 840px;
            margin: 0 auto;
        }
        .developer-photo {
            display: flex;
            justify-content: center;
            align-items: center;
            margin-bottom: 24px;
        }
        .developer-photo img {
            border-radius: 50%;
            width: 130px;
            height: 130px;
            object-fit: cover;
            border: 4px solid var(--invex-primary-light);
            box-shadow: 0 4px 16px rgba(13, 148, 136, 0.18);
        }
        .info {
            font-size: 1.02rem;
            line-height: 1.75;
            color: #334155;
        }
        .info h2 {
            font-size: 1.5rem;
            margin-bottom: 14px;
            color: #0f172a;
            text-align: center;
        }
    </style>
</head>
<body>
    <?php include 'navbar.php'; ?>

    <div class="container">
        <div class="page-header">
            <div>
                <h1>About Invex</h1>
                <p>Smart Web-Based Inventory Management System Integrated with Telegram Notifications.</p>
            </div>
        </div>

        <div class="about-card">
            <div class="developer-photo">
                <img src="telegram.png" alt="Invex Telegram Integration">
            </div>

            <div class="info">
                <h2>About the Project</h2>
                <p><strong>Invex</strong> is a <strong>Web-Based Inventory Management System Integrating with Telegram Notifications</strong>, designed specifically for cafes and suppliers.
                It addresses inefficiencies in traditional inventory management by providing real-time notifications, simplifying inventory tracking, and ensuring better management practices for both café owners and suppliers.
                The system incorporates User Acceptance Testing (UAT) and User Experience Testing (UET) to ensure it meets the needs of café owners, staff, and suppliers effectively.</p>
            </div>
        </div>
    </div>

    <footer>
        <p>© 2024 Invex. All rights reserved.</p>
    </footer>
</body>
</html>
