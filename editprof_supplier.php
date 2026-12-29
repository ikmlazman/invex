<?php
session_start();
require_once 'connect.php';

if (!isset($_SESSION['role']) || $_SESSION['role'] != 'supplier') {
    header('Location: /login');
    exit();
}

$success = '';
$error = '';
$supplier_id = (int)($_SESSION['supplier_id'] ?? 1);
$supplier_name = '';
$username = '';
$password = '';
$contact_info = '';

$sql = "SELECT * FROM supplier WHERE supplier_id = '$supplier_id'";
$result = invex_query($con, $sql);
if ($result && invex_num_rows($result) > 0) {
    $supplier = invex_fetch_assoc($result);
    $supplier_name = $supplier['supplier_name'];
    $username = $supplier['username'];
    $contact_info = $supplier['contact_info'];
} else {
    $error = "Failed to load supplier details.";
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update'])) {
    $supplier_name = trim($_POST['supplier_name'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $rawPassword = $_POST['password'] ?? '';
    $contact_info = trim($_POST['contact_info'] ?? '');

    if ($supplier_name === '' || $username === '') {
        $error = "Supplier name and username are required.";
    } else {
        if ($rawPassword !== '') {
            $passwordHash = password_hash($rawPassword, PASSWORD_DEFAULT);
            $stmt = $con->prepare("UPDATE supplier SET supplier_name = ?, username = ?, contact_info = ?, password = ? WHERE supplier_id = ?");
            $ok = $stmt && $stmt->bind_param("ssssi", $supplier_name, $username, $contact_info, $passwordHash, $supplier_id) && $stmt->execute();
        } else {
            $stmt = $con->prepare("UPDATE supplier SET supplier_name = ?, username = ?, contact_info = ? WHERE supplier_id = ?");
            $ok = $stmt && $stmt->bind_param("sssi", $supplier_name, $username, $contact_info, $supplier_id) && $stmt->execute();
        }

        if ($ok) {
            $_SESSION['username'] = $username;
            invex_send_telegram_channel('supplier', "[Supplier Profile Updated] $supplier_name (@$username) updated their profile.");
            header('Location: /supplier');
            exit();
        } else {
            $error = "Error updating profile: " . invex_error($con);
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Profile - Invex</title>
    <link rel="stylesheet" href="invex.css">
    <style>
        .profile-wrapper {
            flex: 1;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 32px 16px;
        }
        .profile-card {
            width: 100%;
            max-width: 560px;
            background: #fff;
            padding: 32px;
            border-radius: 16px;
            border: 1px solid var(--invex-border);
            box-shadow: var(--invex-shadow);
        }
        .form-group {
            margin-bottom: 16px;
        }
    </style>
</head>
<body>
<?php include 'navbar.php'; ?>

<div class="profile-wrapper">
    <div class="profile-card">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
            <h1 style="margin: 0; font-size: 1.65rem;">Edit Supplier Profile</h1>
            <a href="/supplier" class="btn btn-secondary">Back to Dashboard</a>
        </div>

        <?php if ($success): ?>
            <div class="alert alert-success"><?php echo $success; ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert alert-danger"><?php echo $error; ?></div>
        <?php endif; ?>

        <form action="/editprof_supplier" method="POST">
            <div class="form-group">
                <label for="supplier_name">Supplier Name:</label>
                <input type="text" id="supplier_name" name="supplier_name" value="<?php echo htmlspecialchars($supplier_name); ?>" required>
            </div>

            <div class="form-group">
                <label for="username">Username:</label>
                <input type="text" id="username" name="username" value="<?php echo htmlspecialchars($username); ?>" required>
            </div>

            <div class="form-group">
                <label for="password">New Password (leave blank to keep current):</label>
                <input type="password" id="password" name="password">
            </div>

            <div class="form-group">
                <label for="contact_info">Contact Info:</label>
                <textarea id="contact_info" name="contact_info" rows="3"><?php echo htmlspecialchars($contact_info); ?></textarea>
            </div>

            <button type="submit" name="update" class="btn btn-primary" style="width: 100%;">Update Profile</button>
        </form>
    </div>
</div>

<footer>
    <p>© 2024 Invex. All rights reserved.</p>
</footer>
</body>
</html>
