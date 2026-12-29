<?php
session_start();

if (!isset($_SESSION['role']) || $_SESSION['role'] != 'admin') {
    header('Location: login1.php');
    exit();
}

require_once 'connect.php';

$success = '';
$error = '';
$supplier_name = '';
$username = '';
$password = '';
$contact_info = '';
$supplier_id = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['add'])) {
        $supplier_name = trim($_POST['supplier_name'] ?? '');
        $username = trim($_POST['username'] ?? '');
        $rawPassword = $_POST['password'] ?? '';
        $contact_info = trim($_POST['contact_info'] ?? '');

        if ($supplier_name === '' || $username === '' || $rawPassword === '') {
            $error = "All fields are required.";
        } else {
            $passwordHash = password_hash($rawPassword, PASSWORD_DEFAULT);
            $stmt = $con->prepare("INSERT INTO supplier (username, password, supplier_name, contact_info) VALUES (?, ?, ?, ?)");
            if ($stmt && $stmt->bind_param("ssss", $username, $passwordHash, $supplier_name, $contact_info) && $stmt->execute()) {
                $success = "New supplier added successfully!";
                $supplier_name = $username = $password = $contact_info = '';
            } else {
                $error = "Error adding supplier: " . invex_error($con);
            }
        }
    } elseif (isset($_POST['edit'])) {
        $supplier_id = (int)($_POST['supplier_id'] ?? 0);
        $supplier_name = trim($_POST['supplier_name'] ?? '');
        $username = trim($_POST['username'] ?? '');
        $rawPassword = $_POST['password'] ?? '';
        $contact_info = trim($_POST['contact_info'] ?? '');

        if ($supplier_id <= 0 || $supplier_name === '' || $username === '') {
            $error = "Supplier name and username are required.";
        } else {
            if ($rawPassword !== '') {
                $passwordHash = password_hash($rawPassword, PASSWORD_DEFAULT);
                $stmt = $con->prepare("UPDATE supplier SET username = ?, password = ?, supplier_name = ?, contact_info = ? WHERE supplier_id = ?");
                $ok = $stmt && $stmt->bind_param("ssssi", $username, $passwordHash, $supplier_name, $contact_info, $supplier_id) && $stmt->execute();
            } else {
                $stmt = $con->prepare("UPDATE supplier SET username = ?, supplier_name = ?, contact_info = ? WHERE supplier_id = ?");
                $ok = $stmt && $stmt->bind_param("sssi", $username, $supplier_name, $contact_info, $supplier_id) && $stmt->execute();
            }
            if ($ok) {
                $success = "Supplier updated successfully!";
                $supplier_name = $username = $password = $contact_info = '';
                $supplier_id = '';
            } else {
                $error = "Error updating supplier: " . invex_error($con);
            }
        }
    }
} elseif (isset($_GET['delete'])) {
    $supplier_id = (int)$_GET['delete'];
    $stmt = $con->prepare("DELETE FROM supplier WHERE supplier_id = ?");
    if ($stmt && $stmt->bind_param("i", $supplier_id) && $stmt->execute()) {
        header('Location: add_supplier.php');
        exit();
    } else {
        $error = "Error deleting record: " . invex_error($con);
    }
} elseif (isset($_GET['edit'])) {
    $supplier_id = (int)$_GET['edit'];
    $stmt = $con->prepare("SELECT * FROM supplier WHERE supplier_id = ?");
    if ($stmt && $stmt->bind_param("i", $supplier_id) && $stmt->execute()) {
        $res = $stmt->get_result();
        if ($res && ($row = $res->fetch_assoc())) {
            $supplier_name = $row['supplier_name'];
            $username = $row['username'];
            $contact_info = $row['contact_info'];
        }
    }
}

$sql = "SELECT * FROM supplier";
$result = invex_query($con, $sql);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Suppliers - Invex</title>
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
        <h1>Manage Suppliers</h1>
        <a href="admin_dashboard.php" class="btn btn-secondary">Back to Dashboard</a>
    </div>

    <?php if ($success) echo "<div class='alert alert-success'>" . htmlspecialchars($success) . "</div>"; ?>
    <?php if ($error) echo "<div class='alert alert-danger'>" . htmlspecialchars($error) . "</div>"; ?>

    <div class="form-container">
        <h2><?php echo $supplier_id ? 'Edit Supplier' : 'Add New Supplier'; ?></h2>
        <form action="add_supplier.php" method="POST">
            <input type="hidden" name="supplier_id" value="<?php echo htmlspecialchars((string)$supplier_id); ?>">
            <div class="form-grid">
                <div>
                    <label>Supplier Name</label>
                    <input type="text" name="supplier_name" placeholder="Supplier Name" value="<?php echo htmlspecialchars($supplier_name); ?>" required>
                </div>
                <div>
                    <label>Username</label>
                    <input type="text" name="username" placeholder="Username" value="<?php echo htmlspecialchars($username); ?>" required>
                </div>
                <div>
                    <label>Password <?php echo $supplier_id ? '(leave blank to keep current)' : ''; ?></label>
                    <input type="password" name="password" placeholder="Password" <?php echo $supplier_id ? '' : 'required'; ?>>
                </div>
                <div>
                    <label>Contact Info</label>
                    <input type="text" name="contact_info" placeholder="Contact Info" value="<?php echo htmlspecialchars($contact_info); ?>">
                </div>
            </div>
            <button type="submit" name="<?php echo $supplier_id ? 'edit' : 'add'; ?>" class="btn btn-primary">
                <?php echo $supplier_id ? 'Update Supplier' : 'Add Supplier'; ?>
            </button>
        </form>
    </div>

    <div class="invex-card">
        <h2>Supplier List</h2>
        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Supplier Name</th>
                    <th>Username</th>
                    <th>Contact Info</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($result): ?>
                    <?php while ($row = invex_fetch_assoc($result)): ?>
                        <tr>
                            <td><strong>#<?php echo $row['supplier_id']; ?></strong></td>
                            <td><?php echo htmlspecialchars($row['supplier_name']); ?></td>
                            <td><?php echo htmlspecialchars($row['username']); ?></td>
                            <td><?php echo htmlspecialchars($row['contact_info']); ?></td>
                            <td>
                                <a href="add_supplier.php?edit=<?php echo $row['supplier_id']; ?>" class="btn btn-primary">Edit</a>
                                <a href="add_supplier.php?delete=<?php echo $row['supplier_id']; ?>" class="btn btn-danger" onclick="return confirm('Are you sure you want to delete this supplier?');">Delete</a>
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
