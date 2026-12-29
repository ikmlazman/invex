<?php
session_start();
require_once 'connect.php';
invex_require_auth(['admin']);

if (isset($_GET['deleteid'])) {
    $id = (int)$_GET['deleteid'];
    if ($id > 0) {
        $stmt = $con->prepare("DELETE FROM `user` WHERE id = ?");
        if ($stmt && $stmt->bind_param("i", $id) && $stmt->execute()) {
            header('Location: display_user.php');
            exit();
        }
        die("Error deleting user.");
    }
}

header('Location: display_user.php');
exit();
?>
