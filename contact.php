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
    <title>Contact - Invex</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="invex.css">
    <style>
        .contact-card {
            background: #ffffff;
            border-radius: 16px;
            border: 1px solid var(--invex-border);
            box-shadow: var(--invex-shadow);
            padding: 36px;
            max-width: 780px;
            margin: 0 auto;
        }
        .developer-photo {
            margin: 0 auto 24px;
            text-align: center;
        }
        .developer-photo img {
            width: 128px;
            height: 128px;
            border-radius: 50%;
            object-fit: cover;
            border: 4px solid var(--invex-primary-light);
            box-shadow: 0 4px 14px rgba(13, 148, 136, 0.2);
        }
        table a {
            color: var(--invex-primary);
            font-weight: 600;
            text-decoration: none;
        }
        table a:hover {
            text-decoration: underline;
        }
    </style>
</head>
<body>
    <?php include 'navbar.php'; ?>

    <div class="container">
        <div class="page-header">
            <div>
                <h1>Contact the Developer</h1>
                <p>Get in touch for support, feedback, or inquiries regarding Invex.</p>
            </div>
        </div>

        <div class="contact-card">
            <div class="developer-photo">
                <img src="gambaq.jpg" alt="Developer Photo">
            </div>

            <table>
                <thead>
                    <tr>
                        <th>Occupation</th>
                        <th>Name</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td>Full-Stack Developer</td>
                        <td>Nur Ahmad Ikmal Bin Azman</td>
                    </tr>
                </tbody>
            </table>

            <table>
                <thead>
                    <tr>
                        <th>Email</th>
                        <th>Phone Number</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td><a href="mailto:azmanikmal@gmail.com">azmanikmal@gmail.com</a></td>
                        <td><a href="tel:+60179720538">+601-79720538</a></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <footer>
        <p>© 2024 Invex. All rights reserved.</p>
    </footer>
</body>
</html>
