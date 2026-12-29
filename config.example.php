<?php
/**
 * Copy this file to `config.local.php` and fill in your rotated production credentials.
 * `config.local.php` is denied from HTTP access via `.htaccess`.
 */
return [
    // MySQL Database
    'INVEX_DB_HOST' => '',
    'INVEX_DB_USER' => '',
    'INVEX_DB_PASS' => '',
    'INVEX_DB_NAME' => '',

    // Optional SQLite fallback file path (defaults outside webroot in system temp dir)
    'INVEX_SQLITE_PATH' => '',

    // Telegram Bot Notifications (3 dedicated bots; leave empty to disable)
    'INVEX_TG_CAFE_TOKEN'     => '', // Bot 1: Cafe POS, inventory, products, posts, security alerts
    'INVEX_TG_SUPPLIER_TOKEN' => '', // Bot 2: Supplier price updates, supplier stock, incoming supplier orders
    'INVEX_TG_ORDER_TOKEN'    => '', // Bot 3: Order creation, edits, status updates, comments, deletions

    // Shared default Telegram Chat ID (or override per bot below for separate groups)
    'INVEX_TG_CHAT_ID'          => '',
    'INVEX_TG_CAFE_CHAT_ID'     => '',
    'INVEX_TG_SUPPLIER_CHAT_ID' => '',
    'INVEX_TG_ORDER_CHAT_ID'    => '',

    // SMTP Email for Password Reset Links
    'INVEX_SMTP_HOST' => 'smtp.gmail.com',
    'INVEX_SMTP_PORT' => '587',
    'INVEX_SMTP_USER' => '',
    'INVEX_SMTP_PASS' => '',
    'INVEX_SMTP_FROM' => '',

    // Public Base URL used when building password reset links (e.g. https://yourdomain.com)
    'INVEX_BASE_URL' => '',
];
