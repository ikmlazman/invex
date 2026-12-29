<?php
session_start();
require_once 'connect.php';
invex_require_auth(['admin', 'employee', 'supplier']);

header('Content-Type: application/json; charset=utf-8');

$receiver = $_SESSION['role'] === 'admin' ? 'admin' : ($_SESSION['username'] ?? '');

$sql = "SELECT sender, message, created_at FROM messages WHERE receiver = ? ORDER BY created_at ASC";
$stmt = $con->prepare($sql);
$messages = [];
if ($stmt && $stmt->bind_param('s', $receiver) && $stmt->execute()) {
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $messages[] = [
            'sender' => $row['sender'],
            'message' => $row['message'],
            'created_at' => $row['created_at'],
        ];
    }
}

echo json_encode(['messages' => $messages]);
?>
