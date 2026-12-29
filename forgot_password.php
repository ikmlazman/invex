<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once 'connect.php';

$statusMsg = '';
$statusType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $identifier = trim($_POST['username'] ?? '');
    $role = trim($_POST['role'] ?? '');

    $allowedTables = [
        'admin'    => 'admin',
        'employee' => 'employee',
        'supplier' => 'supplier',
    ];

    if (!isset($allowedTables[$role])) {
        $statusMsg = "Please select a valid account role (Admin, Employee, or Supplier).";
        $statusType = 'danger';
    } elseif ($identifier === '') {
        $statusMsg = "Please enter your Username or Email Address.";
        $statusType = 'danger';
    } else {
        $table = $allowedTables[$role];
        $stmt = $con->prepare("SELECT username, email FROM `$table` WHERE LOWER(username) = LOWER(?) OR LOWER(COALESCE(email, '')) = LOWER(?) LIMIT 1");
        $user = null;
        if ($stmt) {
            $stmt->bind_param("ss", $identifier, $identifier);
            $stmt->execute();
            $res = $stmt->get_result();
            $user = $res ? $res->fetch_assoc() : null;
        }

        if ($user) {
            $matchedUsername = $user['username'];
            $rawToken = bin2hex(random_bytes(32));
            $tokenHash = hash('sha256', $rawToken);
            $expiry = date('Y-m-d H:i:s', time() + 3600); // 1 hour validity

            $updStmt = $con->prepare("UPDATE `$table` SET reset_token = ?, token_expiry = ? WHERE username = ?");
            if ($updStmt) {
                $updStmt->bind_param("sss", $tokenHash, $expiry, $matchedUsername);
                if ($updStmt->execute()) {
                    $baseUrl = rtrim(invex_config('INVEX_BASE_URL', ''), '/');
                    if ($baseUrl === '' && !empty($_SERVER['HTTP_HOST'])) {
                        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
                        $dir = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? ''), '/\\');
                        $baseUrl = $scheme . '://' . $_SERVER['HTTP_HOST'] . $dir;
                    }
                    $resetUrl = ($baseUrl !== '' ? $baseUrl . '/' : '') . 'reset_password.php?token=' . urlencode($rawToken) . '&role=' . urlencode($role);

                    $emailSent = false;
                    $smtpUser = invex_config('INVEX_SMTP_USER', '');
                    $smtpPass = invex_config('INVEX_SMTP_PASS', '');
                    $smtpHost = invex_config('INVEX_SMTP_HOST', 'smtp.gmail.com');
                    $smtpPort = (int)invex_config('INVEX_SMTP_PORT', '587');
                    $smtpFrom = invex_config('INVEX_SMTP_FROM', $smtpUser);

                    if (!empty($user['email']) && $smtpUser !== '' && $smtpPass !== '' && file_exists(__DIR__ . '/PHPMailer/src/PHPMailer.php')) {
                        @include_once __DIR__ . '/PHPMailer/src/Exception.php';
                        @include_once __DIR__ . '/PHPMailer/src/PHPMailer.php';
                        @include_once __DIR__ . '/PHPMailer/src/SMTP.php';
                        if (class_exists('PHPMailer\\PHPMailer\\PHPMailer')) {
                            try {
                                $mailClass = 'PHPMailer\\PHPMailer\\PHPMailer';
                                $mail = new $mailClass(true);
                                $mail->Timeout = 5;
                                $mail->isSMTP();
                                $mail->Host = $smtpHost;
                                $mail->SMTPAuth = true;
                                $mail->Username = $smtpUser;
                                $mail->Password = $smtpPass;
                                $mail->SMTPSecure = 'tls';
                                $mail->Port = $smtpPort;
                                $mail->setFrom($smtpFrom ?: $smtpUser, 'Invex Inventory Manager');
                                $mail->addAddress($user['email']);
                                $mail->isHTML(true);
                                $mail->Subject = 'Invex Password Reset Request';
                                $mail->Body = "Hello <strong>" . htmlspecialchars($matchedUsername) . "</strong>,<br><br>"
                                    . "Use the link below to reset your password (expires in 1 hour):<br>"
                                    . "<a href=\"" . htmlspecialchars($resetUrl) . "\">Reset Password</a>";
                                $emailSent = (bool)@$mail->send();
                            } catch (\Throwable $e) {
                                $emailSent = false;
                            }
                        }
                    }

                    if (!$emailSent && !empty($user['email']) && function_exists('mail')) {
                        $headers = "From: " . ($smtpFrom !== '' ? $smtpFrom : 'noreply@invex.local') . "\r\nContent-Type: text/plain; charset=UTF-8";
                        $body = "Hello $matchedUsername,\n\nUse this link to reset your Invex password (expires in 1 hour):\n$resetUrl\n";
                        @$emailSent = mail($user['email'], 'Invex Password Reset Request', $body, $headers);
                    }

                    // Notify admin Telegram channel if configured (never exposes link in HTTP response)
                    invex_send_telegram_channel('admin', "Invex Password Reset requested for $matchedUsername ($role). Reset link (valid 1h): $resetUrl");
                }
            }
        }

        // Always return a generic message to prevent account enumeration
        $statusMsg = "If an account matching those details exists, a password reset link has been dispatched to the registered recovery channel.";
        $statusType = 'success';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password - Invex</title>
    <link rel="stylesheet" href="invex.css?v=8">
    <style>
        .auth-wrapper {
            flex: 1;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 36px 20px;
        }
        .reset-card {
            background: #ffffff;
            max-width: 490px;
            width: 100%;
            padding: 34px 32px;
            border-radius: 14px;
            border: 1px solid var(--invex-border);
            box-shadow: var(--invex-shadow);
        }
        .reset-card h1 {
            font-size: 1.55rem;
            text-align: center;
            margin: 0 0 6px 0;
        }
        .reset-card p.lead-sub {
            text-align: center;
            color: #64748b;
            font-size: 0.9rem;
            margin-bottom: 22px;
        }
        .form-group {
            margin-bottom: 15px;
        }
    </style>
</head>
<body>
    <?php include 'navbar.php'; ?>

    <div class="auth-wrapper">
        <div class="reset-card">
            <h1>Account Password Recovery</h1>
            <p class="lead-sub">Enter your username or email and role to request a one-time password reset link.</p>

            <?php if ($statusMsg !== ''): ?>
                <div class="alert alert-<?php echo htmlspecialchars($statusType); ?>">
                    <?php echo htmlspecialchars($statusMsg); ?>
                </div>
            <?php endif; ?>

            <form action="forgot_password.php" method="POST" style="max-width:100%; margin:0; padding:0; border:none; box-shadow:none; background:transparent;">
                <div class="form-group">
                    <label for="fp_username">Username or Email Address</label>
                    <input type="text" id="fp_username" name="username" placeholder="Enter username or email" value="<?php echo htmlspecialchars($_POST['username'] ?? ''); ?>" required>
                </div>

                <div class="form-group">
                    <label for="fp_role">Account Role</label>
                    <select id="fp_role" name="role" required>
                        <?php $selRole = $_POST['role'] ?? 'admin'; ?>
                        <option value="admin" <?php echo $selRole === 'admin' ? 'selected' : ''; ?>>Admin</option>
                        <option value="employee" <?php echo $selRole === 'employee' ? 'selected' : ''; ?>>Employee</option>
                        <option value="supplier" <?php echo $selRole === 'supplier' ? 'selected' : ''; ?>>Supplier</option>
                    </select>
                </div>

                <button type="submit" class="btn btn-primary" style="width: 100%; margin-top: 6px;">
                    Send Reset Link
                </button>
            </form>

            <div style="text-align: center; margin-top: 16px;">
                <a href="login1.php" class="btn btn-secondary" style="width: 100%;">Back to Login</a>
            </div>
        </div>
    </div>

    <footer>
        <p>© 2024 Invex. All rights reserved.</p>
    </footer>
</body>
</html>
