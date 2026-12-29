<?php
require_once __DIR__ . '/connect.php';

if (!function_exists('sendTelegramNotification')) {
    function sendTelegramNotification($message) {
        return invex_send_telegram_channel('admin', $message);
    }
}
?>
