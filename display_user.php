<?php 
session_start();
require_once 'connect.php';
invex_require_auth(['admin']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Users - Invex</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@4.0.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="invex.css">
    <style>
        .toolbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            flex-wrap: wrap;
            gap: 12px;
        }
        .toolbar h1 {
            margin: 0;
            font-size: 1.65rem;
        }
    </style>
</head>
<body>
<?php include 'navbar.php'; ?>

<div class="container">
    <div class="invex-card">
        <div class="toolbar">
            <h1>Manage Users</h1>
            <div style="display: flex; gap: 10px;">
                <a href="update_users.php" class="btn btn-primary">+ Add User</a>
                <a href="admin_dashboard.php" class="btn btn-secondary">Back to Admin Dashboard</a>
            </div>
        </div>

        <table>
            <thead>
                <tr>
                    <th scope="col">#</th>
                    <th scope="col">Name</th>
                    <th scope="col">Email</th>
                    <th scope="col">Mobile</th>
                    <th scope="col">Role</th>
                    <th scope="col">Operations</th>
                </tr>
            </thead>
            <tbody>
            <?php
            $sql = "SELECT id, name, email, mobile, role FROM `user` ORDER BY id ASC";
            $result = invex_query($con, $sql);

            if ($result) {
                while ($row = invex_fetch_assoc($result)) {
                    $id = (int)$row['id'];
                    $name = $row['name'];
                    $email = $row['email'];
                    $mobile = $row['mobile'];
                    $role = $row['role'];
                    echo '<tr>
                        <th scope="row">#' . $id . '</th>
                        <td>' . htmlspecialchars($name) . '</td>
                        <td>' . htmlspecialchars($email) . '</td>
                        <td>' . htmlspecialchars($mobile) . '</td>
                        <td>' . htmlspecialchars($role) . '</td>
                        <td>
                            <a href="update.php?updateid=' . $id . '" class="btn btn-primary btn-sm">Update</a>
                            <a href="delete.php?deleteid=' . $id . '" class="btn btn-danger btn-sm" onclick="return confirm(\'Delete this user?\');">Delete</a>
                        </td>
                    </tr>';
                }
            }
            ?>
            </tbody>
        </table>
    </div>
</div>

<footer>
    <p>© 2024 Invex. All rights reserved.</p>
</footer>
</body>
</html>
