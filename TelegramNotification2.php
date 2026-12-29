<?php
require_once __DIR__ . '/connect.php';

if (!function_exists('sendSupplierTelegramNotification')) {
    function sendSupplierTelegramNotification($supplier_name, $message) {
        return invex_send_telegram_channel('supplier', "[$supplier_name] $message");
    }
}
?>
