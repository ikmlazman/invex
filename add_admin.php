<?php
session_start();

if (!isset($_SESSION['role']) || $_SESSION['role'] != 'admin') {
    header('Location: login1.php');
    exit();
}

require_once 'connect.php';

$success = '';
$error = '';
$username = '';
$email = '';
$admin_id = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['add'])) {
        $username = trim($_POST['username'] ?? '');
        $rawPassword = $_POST['password'] ?? '';
        $email = trim($_POST['email'] ?? '');

        if ($username === '' || $rawPassword === '' || $email === '') {
            $error = "All fields are required.";
        } else {
            $passwordHash = password_hash($rawPassword, PASSWORD_DEFAULT);
            $stmt = $con->prepare("INSERT INTO admin (username, password, email) VALUES (?, ?, ?)");
            if ($stmt && $stmt->bind_param("sss", $username, $passwordHash, $email) && $stmt->execute()) {
                $success = "New admin added successfully!";
                $username = $email = '';
            } else {
                $error = "Error adding admin: " . invex_error($con);
            }
        }
    } elseif (isset($_POST['edit'])) {
        $admin_id = (int)($_POST['admin_id'] ?? 0);
        $username = trim($_POST['username'] ?? '');
        $rawPassword = $_POST['password'] ?? '';
        $email = trim($_POST['email'] ?? '');

        if ($admin_id <= 0 || $username === '' || $email === '') {
            $error = "Username and email are required.";
        } else {
            if ($rawPassword !== '') {
                $passwordHash = password_hash($rawPassword, PASSWORD_DEFAULT);
                $stmt = $con->prepare("UPDATE admin SET username = ?, password = ?, email = ? WHERE admin_id = ?");
                $ok = $stmt && $stmt->bind_param("sssi", $username, $passwordHash, $email, $admin_id) && $stmt->execute();
            } else {
                $stmt = $con->prepare("UPDATE admin SET username = ?, email = ? WHERE admin_id = ?");
                $ok = $stmt && $stmt->bind_param("ssi", $username, $email, $admin_id) && $stmt->execute();
            }
            if ($ok) {
                $success = "Admin updated successfully!";
                $username = $email = '';
                $admin_id = '';
            } else {
                $error = "Error updating admin: " . invex_error($con);
            }
        }
    }
} elseif (isset($_GET['delete'])) {
    $admin_id = (int)$_GET['delete'];
    $stmt = $con->prepare("DELETE FROM admin WHERE admin_id = ?");
    if ($stmt && $stmt->bind_param("i", $admin_id) && $stmt->execute()) {
        header('Location: add_admin.php');
        exit();
    } else {
        $error = "Error deleting record: " . invex_error($con);
    }
} elseif (isset($_GET['edit'])) {
    $admin_id = (int)$_GET['edit'];
    $stmt = $con->prepare("SELECT * FROM admin WHERE admin_id = ?");
    if ($stmt && $stmt->bind_param("i", $admin_id) && $stmt->execute()) {
        $res = $stmt->get_result();
        if ($res && ($row = $res->fetch_assoc())) {
            $username = $row['username'];
            $email = $row['email'];
        }
    }
}

$sql = "SELECT * FROM admin";
$result = invex_query($con, $sql);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Admins - Invex</title>
    <link rel="stylesheet" href="invex.css">
    <style>
        .page-toolbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }
        .page-toolbar h1 {
            margin: 0;
            font-size: 1.75rem;
        }
        .form-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 14px;
            margin-bottom: 16px;
        }
    </style>
</head>
<body>

<?php include 'navbar.php'; ?>

<div class="container">
    <div class="page-toolbar">
        <h1>Manage Admins</h1>
        <a href="admin_dashboard.php" class="btn btn-secondary">Back to Dashboard</a>
    </div>

    <?php if ($success) echo "<div class='alert alert-success'>" . htmlspecialchars($success) . "</div>"; ?>
    <?php if ($error) echo "<div class='alert alert-danger'>" . htmlspecialchars($error) . "</div>"; ?>

    <div class="form-container">
        <h2><?php echo $admin_id ? 'Edit Admin' : 'Add New Admin'; ?></h2>
        <form action="add_admin.php" method="POST">
            <input type="hidden" name="admin_id" value="<?php echo htmlspecialchars((string)$admin_id); ?>">
            <div class="form-grid">
                <div>
                    <label>Username</label>
                    <input type="text" name="username" placeholder="Username" value="<?php echo htmlspecialchars($username); ?>" required>
                </div>
                <div>
                    <label>Password <?php echo $admin_id ? '(leave blank to keep current)' : ''; ?></label>
                    <input type="password" name="password" placeholder="Password" <?php echo $admin_id ? '' : 'required'; ?>>
                </div>
                <div>
                    <label>Email</label>
                    <input type="email" name="email" placeholder="Email" value="<?php echo htmlspecialchars($email); ?>" required>
                </div>
            </div>
            <button type="submit" name="<?php echo $admin_id ? 'edit' : 'add'; ?>" class="btn btn-primary">
                <?php echo $admin_id ? 'Update Admin' : 'Add Admin'; ?>
            </button>
        </form>
    </div>

    <div class="invex-card">
        <h2>Admin List</h2>
        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Username</th>
                    <th>Email</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($result): ?>
                    <?php while ($row = invex_fetch_assoc($result)): ?>
                        <tr>
                            <td><strong>#<?php echo $row['admin_id']; ?></strong></td>
                            <td><?php echo htmlspecialchars($row['username']); ?></td>
                            <td><?php echo htmlspecialchars($row['email']); ?></td>
                            <td>
                                <a href="add_admin.php?edit=<?php echo $row['admin_id']; ?>" class="btn btn-primary">Edit</a>
                                <a href="add_admin.php?delete=<?php echo $row['admin_id']; ?>" class="btn btn-danger" onclick="return confirm('Are you sure you want to delete this admin?');">Delete</a>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<footer>
    <p>© 2024 Invex. All rights reserved.</p>
</footer>

</body>
</html>
