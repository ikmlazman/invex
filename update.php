<?php
session_start();
require_once 'connect.php';
invex_require_auth(['admin']);

$id = intval($_GET['updateid'] ?? 0);
$stmt = $con->prepare("SELECT id, name, email, mobile FROM `user` WHERE id = ?");
$row = [];
if ($stmt && $stmt->bind_param("i", $id) && $stmt->execute()) {
    $res = $stmt->get_result();
    $row = $res ? ($res->fetch_assoc() ?: []) : [];
}
$name = $row['name'] ?? '';
$email = $row['email'] ?? '';
$mobile = $row['mobile'] ?? '';

if (isset($_POST['submit'])) {
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $mobile = trim($_POST['mobile'] ?? '');
    $rawPassword = $_POST['password'] ?? '';

    if ($name !== '' && $email !== '' && $mobile !== '') {
        if ($rawPassword !== '') {
            $passwordHash = password_hash($rawPassword, PASSWORD_DEFAULT);
            $upd = $con->prepare("UPDATE `user` SET name = ?, email = ?, mobile = ?, password = ? WHERE id = ?");
            $ok = $upd && $upd->bind_param("ssssi", $name, $email, $mobile, $passwordHash, $id) && $upd->execute();
        } else {
            $upd = $con->prepare("UPDATE `user` SET name = ?, email = ?, mobile = ? WHERE id = ?");
            $ok = $upd && $upd->bind_param("sssi", $name, $email, $mobile, $id) && $upd->execute();
        }

        if ($ok) {
            header('Location: display_user.php');
            exit();
        } else {
            die("Error updating user.");
        }
    } else {
        echo "Name, email, and mobile are required!";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@4.0.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="invex.css">
    <title>Update User - Invex</title>
    <style>
        .form-wrapper {
            flex: 1;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 32px 16px;
        }
        .form-container {
            width: 100%;
            max-width: 480px;
            margin: 0 auto;
        }
    </style>
</head>
<body>
    <?php include 'navbar.php'; ?>

    <div class="form-wrapper">
        <div class="form-container">
            <h2 style="text-align: center; margin-bottom: 24px;">Update User</h2>
            <form method="post">
                <div class="form-group">
                    <label>Name</label>
                    <input type="text" class="form-control" placeholder="Enter your name" name="name" autocomplete="off" value="<?php echo htmlspecialchars($name); ?>" required>
                </div>
                <div class="form-group">
                    <label>Email</label>
                    <input type="email" class="form-control" placeholder="Enter your email" name="email" autocomplete="off" value="<?php echo htmlspecialchars($email); ?>" required>
                </div>
                <div class="form-group">
                    <label>Mobile</label>
                    <input type="text" class="form-control" placeholder="Enter your mobile number" name="mobile" autocomplete="off" value="<?php echo htmlspecialchars($mobile); ?>" required>
                </div>
                <div class="form-group">
                    <label>New Password (leave blank to keep current)</label>
                    <input type="password" class="form-control" placeholder="Enter new password" name="password" autocomplete="new-password">
                </div>
                <div style="display: flex; gap: 10px; margin-top: 20px;">
                    <button type="submit" class="btn btn-primary" name="submit" style="flex: 1;">Update</button>
                    <a href="display_user.php" class="btn btn-secondary">Cancel</a>
                </div>
            </form>
        </div>
    </div>

    <footer>
        <p>© 2024 Invex. All rights reserved.</p>
    </footer>
</body>
</html>
