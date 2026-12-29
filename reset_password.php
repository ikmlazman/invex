<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once 'connect.php';

$errorMessage = "";
$successMessage = "";

$token = trim($_GET['token'] ?? ($_POST['token'] ?? ''));
$role = trim($_GET['role'] ?? ($_POST['role'] ?? ''));

$allowedTables = [
    'admin'    => 'admin',
    'employee' => 'employee',
    'supplier' => 'supplier',
];

$table = $allowedTables[$role] ?? '';
$matchedUser = null;

if ($table !== '' && $token !== '') {
    $tokenHash = hash('sha256', $token);
    $stmt = $con->prepare("SELECT username, reset_token, token_expiry FROM `$table` WHERE reset_token = ? LIMIT 1");
    if ($stmt) {
        $stmt->bind_param("s", $tokenHash);
        $stmt->execute();
        $res = $stmt->get_result();
        $candidate = $res ? $res->fetch_assoc() : null;
        if ($candidate && hash_equals((string)$candidate['reset_token'], $tokenHash)) {
            $expiry = (string)($candidate['token_expiry'] ?? '');
            if ($expiry !== '' && strtotime($expiry) >= time()) {
                $matchedUser = $candidate;
            } else {
                $errorMessage = "This password reset token has expired. Please request a new link.";
            }
        } else {
            $errorMessage = "Invalid or already-used password reset token.";
        }
    }
} else {
    $errorMessage = "A valid password reset link is required. Please request one from Forgot Password.";
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reset_password'])) {
    $newPass = $_POST['new_password'] ?? '';
    $confirmPass = $_POST['confirm_password'] ?? '';

    if (!$matchedUser || $table === '') {
        $errorMessage = "Invalid or expired password reset token. Please request a new link.";
    } elseif (strlen($newPass) < 8) {
        $errorMessage = "New password must be at least 8 characters long.";
    } elseif ($newPass !== $confirmPass) {
        $errorMessage = "Passwords do not match. Please re-enter both fields.";
    } else {
        $hashedPassword = password_hash($newPass, PASSWORD_DEFAULT);
        $updStmt = $con->prepare("UPDATE `$table` SET password = ?, reset_token = NULL, token_expiry = NULL WHERE username = ?");
        if ($updStmt) {
            $updStmt->bind_param("ss", $hashedPassword, $matchedUser['username']);
            if ($updStmt->execute()) {
                invex_send_telegram_channel('admin', "Invex Password Reset completed for '{$matchedUser['username']}' ($role).");
                $successMessage = "Password for '" . htmlspecialchars($matchedUser['username']) . "' has been updated. You may now log in.";
                $matchedUser = null;
            } else {
                $errorMessage = "Database error updating password. Please try again.";
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password - Invex</title>
    <link rel="stylesheet" href="invex.css?v=8">
    <style>
        .auth-wrapper {
            flex: 1;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 40px 20px;
        }
        .reset-card {
            background: #ffffff;
            max-width: 450px;
            width: 100%;
            padding: 34px 32px;
            border-radius: 14px;
            border: 1px solid var(--invex-border);
            box-shadow: var(--invex-shadow);
        }
        .reset-card h1 {
            font-size: 1.5rem;
            text-align: center;
            margin: 0 0 8px 0;
        }
        .reset-card p.sub {
            text-align: center;
            color: #64748b;
            font-size: 0.88rem;
            margin-bottom: 20px;
        }
    </style>
</head>
<body>
    <?php include 'navbar.php'; ?>

    <div class="auth-wrapper">
        <div class="reset-card">
            <h1>Set New Password</h1>
            <p class="sub">
                <?php if ($matchedUser): ?>
                    Resetting password for <strong><?php echo htmlspecialchars($matchedUser['username']); ?></strong> (<?php echo htmlspecialchars(ucfirst($role)); ?>)
                <?php else: ?>
                    Verify your password reset link to choose a new password.
                <?php endif; ?>
            </p>

            <?php if ($errorMessage !== ''): ?>
                <div class="alert alert-danger"><?php echo htmlspecialchars($errorMessage); ?></div>
            <?php endif; ?>

            <?php if ($successMessage !== ''): ?>
                <div class="alert alert-success"><?php echo htmlspecialchars($successMessage); ?></div>
                <div style="margin-top: 16px;">
                    <a href="login1.php" class="btn btn-primary" style="width: 100%;">Proceed to Login</a>
                </div>
            <?php elseif ($matchedUser): ?>
                <form action="reset_password.php" method="POST" style="max-width:100%; margin:0; padding:0; border:none; box-shadow:none; background:transparent;">
                    <input type="hidden" name="token" value="<?php echo htmlspecialchars($token); ?>">
                    <input type="hidden" name="role" value="<?php echo htmlspecialchars($role); ?>">

                    <div style="margin-bottom: 14px;">
                        <label for="rp_new_password">New Password (min 8 chars)</label>
                        <input type="password" id="rp_new_password" name="new_password" placeholder="Enter new password" minlength="8" required>
                    </div>
                    <div style="margin-bottom: 16px;">
                        <label for="rp_confirm_password">Confirm New Password</label>
                        <input type="password" id="rp_confirm_password" name="confirm_password" placeholder="Confirm new password" minlength="8" required>
                    </div>
                    <button type="submit" name="reset_password" value="1" class="btn btn-primary" style="width: 100%;">Save New Password</button>
                </form>
            <?php endif; ?>

            <?php if ($successMessage === ''): ?>
                <div style="margin-top: 14px; display:flex; gap:10px;">
                    <a href="forgot_password.php" class="btn btn-secondary" style="flex:1;">Request New Link</a>
                    <a href="login1.php" class="btn btn-secondary" style="flex:1;">Back to Login</a>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <footer>
        <p>© 2024 Invex. All rights reserved.</p>
    </footer>
</body>
</html>
