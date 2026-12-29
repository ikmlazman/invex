<?php
session_start();
require_once 'connect.php';

$errorMessage = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['submit']) || isset($_POST['username']))) {
    $username = trim($_POST['username'] ?? '');
    $password = trim($_POST['password'] ?? '');
    $role = trim($_POST['role'] ?? '');

    $table = "";
    if ($role === 'admin') {
        $table = 'admin';
    } elseif ($role === 'employee') {
        $table = 'employee';
    } elseif ($role === 'supplier') {
        $table = 'supplier';
    } else {
        $errorMessage = "Please select a valid role (Admin, Employee, or Supplier).";
    }

    if ($table && $username !== '' && $password !== '') {
        $stmt = $con->prepare("SELECT * FROM `$table` WHERE username = ?");
        $matchedRow = null;

        if ($stmt) {
            $stmt->bind_param("s", $username);
            $stmt->execute();
            $result = $stmt->get_result();
            while ($candidate = $result->fetch_assoc()) {
                $dbPass = (string)($candidate['password'] ?? '');
                if ($dbPass === $password || password_verify($password, $dbPass)) {
                    $matchedRow = $candidate;
                    break;
                }
            }
        }

        if (!$matchedRow) {
            $safeUser = invex_escape($con, $username);
            $res = invex_query($con, "SELECT * FROM `$table` WHERE LOWER(username) = LOWER('$safeUser')");
            if ($res) {
                while ($candidate = invex_fetch_assoc($res)) {
                    $dbPass = (string)($candidate['password'] ?? '');
                    if ($dbPass === $password || password_verify($password, $dbPass)) {
                        $matchedRow = $candidate;
                        break;
                    }
                }
            }
        }

        if ($matchedRow) {
            // Transparently upgrade legacy plaintext passwords to bcrypt/argon2 hashes
            $storedPass = (string)($matchedRow['password'] ?? '');
            if ($storedPass === $password && !password_get_info($storedPass)['algo']) {
                $newHash = password_hash($password, PASSWORD_DEFAULT);
                $updStmt = $con->prepare("UPDATE `$table` SET password = ? WHERE username = ?");
                if ($updStmt) {
                    $updStmt->bind_param("ss", $newHash, $matchedRow['username']);
                    $updStmt->execute();
                }
            }

            session_regenerate_id(true);
            $_SESSION['username'] = $matchedRow['username'];
            $_SESSION['role'] = $role;
            $_SESSION['logged_in'] = true;

            if ($role === 'supplier') {
                $_SESSION['supplier_id'] = $matchedRow['supplier_id'] ?? 1;
            }

            if ($role === 'admin') {
                header('Location: admin_dashboard.php');
            } elseif ($role === 'employee') {
                header('Location: employee_dashboard.php');
            } elseif ($role === 'supplier') {
                header('Location: supplier_dashboard.php');
            }
            exit();
        } else {
            $errorMessage = "Invalid Username or Password for the selected role (" . ucfirst(htmlspecialchars($role)) . ").";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Invex</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="invex.css?v=6">
    <style>
        .auth-wrapper {
            flex: 1;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 40px 20px;
        }
        .login-card {
            max-width: 450px;
            width: 100%;
            background-color: #ffffff;
            padding: 36px 32px;
            border-radius: 14px;
            border: 1px solid var(--invex-border);
            box-shadow: var(--invex-shadow);
        }
        .login-header {
            text-align: center;
            margin-bottom: 24px;
        }
        .login-header .brand-icon {
            width: 48px;
            height: 48px;
            border-radius: 11px;
            background: #4f46e5;
            color: #fff;
            font-weight: 800;
            font-size: 1.15rem;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 12px;
            box-shadow: 0 4px 12px rgba(79, 70, 229, 0.25);
        }
        .login-header h1 {
            font-size: 1.65rem;
            font-weight: 800;
            color: #0f172a;
            margin-bottom: 4px;
        }
        .login-header p {
            color: #64748b;
            font-size: 0.9rem;
            margin: 0;
        }
        .input-box {
            margin-bottom: 15px;
        }
        .role-selection {
            margin: 18px 0;
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 8px;
        }
        .role-option {
            position: relative;
        }
        .role-option input[type="radio"] {
            position: absolute;
            opacity: 0;
            pointer-events: none;
        }
        .role-option label {
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 10px 8px;
            margin: 0;
            background: #f8fafc;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            font-size: 0.85rem;
            font-weight: 700;
            color: #475569;
            cursor: pointer;
            transition: all 0.15s ease;
            text-align: center;
        }
        .role-option input[type="radio"]:checked + label {
            background: #eef2ff;
            border-color: #4f46e5;
            color: #4f46e5;
            box-shadow: 0 0 0 1px #4f46e5;
        }
        .quick-demo-box {
            margin-top: 22px;
            padding: 14px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
        }
        .quick-demo-title {
            font-size: 0.74rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: #64748b;
            margin-bottom: 8px;
            text-align: center;
        }
        .quick-demo-btns {
            display: flex;
            gap: 6px;
            justify-content: center;
            flex-wrap: wrap;
        }
        .demo-pill {
            font-size: 0.76rem;
            font-weight: 600;
            padding: 5px 10px;
            border-radius: 6px;
            background: #ffffff;
            border: 1px solid #cbd5e1;
            color: #334155;
            cursor: pointer;
            transition: all 0.15s ease;
        }
        .demo-pill:hover {
            border-color: #4f46e5;
            color: #4f46e5;
            background: #eef2ff;
        }
        .forgot-link {
            text-align: center;
            margin-top: 16px;
            margin-bottom: 0;
            font-size: 0.88rem;
        }
        .forgot-link a {
            color: #4f46e5;
            font-weight: 600;
            text-decoration: none;
        }
        .forgot-link a:hover {
            text-decoration: underline;
        }
    </style>
</head>
<body>
    <?php include 'navbar.php'; ?>

    <div class="auth-wrapper">
        <div class="login-card">
            <div class="login-header">
                <div class="brand-icon">IX</div>
                <h1>Sign In to Invex</h1>
                <p>Select your role and enter your credentials</p>
            </div>

            <?php if ($errorMessage): ?>
                <div class="alert alert-danger" role="alert">
                    <?php echo $errorMessage; ?>
                </div>
            <?php endif; ?>

            <form action="login1.php" method="POST" id="loginForm">
                <div class="input-box">
                    <label for="usernameInput">Username</label>
                    <input type="text" id="usernameInput" placeholder="Enter your username" name="username" required>
                </div>
                <div class="input-box">
                    <label for="passwordInput">Password</label>
                    <input type="password" id="passwordInput" placeholder="Enter your password" name="password" required>
                </div>

                <label style="margin-bottom: 6px;">Select Role</label>
                <div class="role-selection">
                    <div class="role-option">
                        <input type="radio" id="roleAdmin" name="role" value="admin" required>
                        <label for="roleAdmin">Admin</label>
                    </div>
                    <div class="role-option">
                        <input type="radio" id="roleEmployee" name="role" value="employee" required>
                        <label for="roleEmployee">Employee</label>
                    </div>
                    <div class="role-option">
                        <input type="radio" id="roleSupplier" name="role" value="supplier" required>
                        <label for="roleSupplier">Supplier</label>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary" name="submit" style="width: 100%; padding: 11px;">Sign In</button>

                <p class="forgot-link">
                    <a href="forgot_password.php">Forgot Password?</a>
                </p>
            </form>
        </div>
    </div>

    <footer>
        <p>© 2024 Invex. All rights reserved.</p>
    </footer>
</body>
</html>
