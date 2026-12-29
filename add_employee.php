<?php
session_start();

if (!isset($_SESSION['role']) || $_SESSION['role'] != 'admin') {
    header('Location: login1.php');
    exit();
}

require_once 'connect.php';

$success = '';
$error = '';
$name = '';
$username = '';
$email = '';
$phone = '';
$position = '';
$date_of_hire = '';
$employee_id = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['add'])) {
        $name = trim($_POST['name'] ?? '');
        $username = trim($_POST['username'] ?? '');
        $rawPassword = $_POST['password'] ?? '';
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $position = trim($_POST['position'] ?? '');
        $date_of_hire = trim($_POST['date_of_hire'] ?? '');

        if ($name === '' || $username === '' || $rawPassword === '' || $email === '' || $position === '') {
            $error = "All fields are required.";
        } else {
            $passwordHash = password_hash($rawPassword, PASSWORD_DEFAULT);
            $stmt = $con->prepare("INSERT INTO employee (name, username, password, email, phone, position, date_of_hire) VALUES (?, ?, ?, ?, ?, ?, ?)");
            if ($stmt && $stmt->bind_param("sssssss", $name, $username, $passwordHash, $email, $phone, $position, $date_of_hire) && $stmt->execute()) {
                $success = "New employee added successfully!";
                $name = $username = $email = $phone = $position = $date_of_hire = '';
            } else {
                $error = "Error adding employee: " . invex_error($con);
            }
        }
    } elseif (isset($_POST['edit'])) {
        $employee_id = (int)($_POST['employee_id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $username = trim($_POST['username'] ?? '');
        $rawPassword = $_POST['password'] ?? '';
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $position = trim($_POST['position'] ?? '');
        $date_of_hire = trim($_POST['date_of_hire'] ?? '');

        if ($employee_id <= 0 || $name === '' || $username === '' || $email === '' || $position === '') {
            $error = "Required fields cannot be empty.";
        } else {
            if ($rawPassword !== '') {
                $passwordHash = password_hash($rawPassword, PASSWORD_DEFAULT);
                $stmt = $con->prepare("UPDATE employee SET name = ?, username = ?, password = ?, email = ?, phone = ?, position = ?, date_of_hire = ? WHERE employee_id = ?");
                $ok = $stmt && $stmt->bind_param("sssssssi", $name, $username, $passwordHash, $email, $phone, $position, $date_of_hire, $employee_id) && $stmt->execute();
            } else {
                $stmt = $con->prepare("UPDATE employee SET name = ?, username = ?, email = ?, phone = ?, position = ?, date_of_hire = ? WHERE employee_id = ?");
                $ok = $stmt && $stmt->bind_param("ssssssi", $name, $username, $email, $phone, $position, $date_of_hire, $employee_id) && $stmt->execute();
            }
            if ($ok) {
                $success = "Employee updated successfully!";
                $name = $username = $email = $phone = $position = $date_of_hire = '';
                $employee_id = '';
            } else {
                $error = "Error updating employee: " . invex_error($con);
            }
        }
    }
} elseif (isset($_GET['delete'])) {
    $employee_id = (int)$_GET['delete'];
    $stmt = $con->prepare("DELETE FROM employee WHERE employee_id = ?");
    if ($stmt && $stmt->bind_param("i", $employee_id) && $stmt->execute()) {
        header('Location: add_employee.php');
        exit();
    } else {
        $error = "Error deleting record: " . invex_error($con);
    }
} elseif (isset($_GET['edit'])) {
    $employee_id = (int)$_GET['edit'];
    $stmt = $con->prepare("SELECT * FROM employee WHERE employee_id = ?");
    if ($stmt && $stmt->bind_param("i", $employee_id) && $stmt->execute()) {
        $res = $stmt->get_result();
        if ($res && ($row = $res->fetch_assoc())) {
            $name = $row['name'];
            $username = $row['username'];
            $email = $row['email'];
            $phone = $row['phone'];
            $position = $row['position'];
            $date_of_hire = $row['date_of_hire'];
        }
    }
}

$sql = "SELECT * FROM employee";
$result = invex_query($con, $sql);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Employees - Invex</title>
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
        <h1>Manage Employees</h1>
        <a href="admin_dashboard.php" class="btn btn-secondary">Back to Dashboard</a>
    </div>

    <?php if ($success) echo "<div class='alert alert-success'>" . htmlspecialchars($success) . "</div>"; ?>
    <?php if ($error) echo "<div class='alert alert-danger'>" . htmlspecialchars($error) . "</div>"; ?>

    <div class="form-container">
        <h2><?php echo $employee_id ? 'Edit Employee' : 'Add New Employee'; ?></h2>
        <form action="add_employee.php" method="POST">
            <input type="hidden" name="employee_id" value="<?php echo htmlspecialchars((string)$employee_id); ?>">
            <div class="form-grid">
                <div>
                    <label>Full Name</label>
                    <input type="text" name="name" placeholder="Full Name" value="<?php echo htmlspecialchars($name); ?>" required>
                </div>
                <div>
                    <label>Username</label>
                    <input type="text" name="username" placeholder="Username" value="<?php echo htmlspecialchars($username); ?>" required>
                </div>
                <div>
                    <label>Password <?php echo $employee_id ? '(leave blank to keep current)' : ''; ?></label>
                    <input type="password" name="password" placeholder="Password" <?php echo $employee_id ? '' : 'required'; ?>>
                </div>
                <div>
                    <label>Email</label>
                    <input type="email" name="email" placeholder="Email" value="<?php echo htmlspecialchars($email); ?>" required>
                </div>
                <div>
                    <label>Phone</label>
                    <input type="text" name="phone" placeholder="Phone" value="<?php echo htmlspecialchars($phone); ?>">
                </div>
                <div>
                    <label>Position</label>
                    <input type="text" name="position" placeholder="Position" value="<?php echo htmlspecialchars($position); ?>" required>
                </div>
                <div>
                    <label>Date of Hire</label>
                    <input type="date" name="date_of_hire" value="<?php echo htmlspecialchars($date_of_hire); ?>" required>
                </div>
            </div>
            <button type="submit" name="<?php echo $employee_id ? 'edit' : 'add'; ?>" class="btn btn-primary">
                <?php echo $employee_id ? 'Update Employee' : 'Add Employee'; ?>
            </button>
        </form>
    </div>

    <div class="invex-card">
        <h2>Employee List</h2>
        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Name</th>
                    <th>Username</th>
                    <th>Email</th>
                    <th>Phone</th>
                    <th>Position</th>
                    <th>Date of Hire</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($result): ?>
                    <?php while ($row = invex_fetch_assoc($result)): ?>
                        <tr>
                            <td><strong>#<?php echo $row['employee_id']; ?></strong></td>
                            <td><?php echo htmlspecialchars($row['name']); ?></td>
                            <td><?php echo htmlspecialchars($row['username']); ?></td>
                            <td><?php echo htmlspecialchars($row['email']); ?></td>
                            <td><?php echo htmlspecialchars($row['phone']); ?></td>
                            <td><?php echo htmlspecialchars($row['position']); ?></td>
                            <td><?php echo htmlspecialchars($row['date_of_hire']); ?></td>
                            <td>
                                <a href="add_employee.php?edit=<?php echo $row['employee_id']; ?>" class="btn btn-primary">Edit</a>
                                <a href="add_employee.php?delete=<?php echo $row['employee_id']; ?>" class="btn btn-danger" onclick="return confirm('Are you sure you want to delete this employee?');">Delete</a>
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
