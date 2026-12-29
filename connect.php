<?php
require_once __DIR__ . '/config.php';

// Disable fatal mysqli exceptions in PHP 8+ so connection/query errors can be handled gracefully
mysqli_report(MYSQLI_REPORT_OFF);

$host = invex_config('INVEX_DB_HOST', '');
$user = invex_config('INVEX_DB_USER', '');
$password = invex_config('INVEX_DB_PASS', '');
$database = invex_config('INVEX_DB_NAME', '');

$con = false;
if ($host !== '' && $user !== '' && $database !== '') {
    $con = @mysqli_connect($host, $user, $password, $database);
}

// Fallback 1: Try local MySQL (XAMPP / MAMP / local dev) if remote ByetHost host is unreachable from localhost
if (!$con) {
    $localConfigs = [
        ['127.0.0.1', 'root', '', 'b10_43520684_invex'],
        ['127.0.0.1', 'root', '', 'webapplication'],
        ['localhost', 'root', '', 'b10_43520684_invex'],
        ['localhost', 'root', '', 'webapplication'],
        ['127.0.0.1', 'root', 'root', 'webapplication'],
    ];
    foreach ($localConfigs as $cfg) {
        $con = @mysqli_connect($cfg[0], $cfg[1], $cfg[2]);
        if ($con) {
            @mysqli_query($con, "CREATE DATABASE IF NOT EXISTS `{$cfg[3]}`");
            @mysqli_select_db($con, $cfg[3]);
            break;
        }
    }
}

/**
 * Fallback 2: If no MySQL server is reachable (e.g. local preview without MySQL daemon or before ByetHost vPanel password is set),
 * provide a transparent SQLite-backed mysqli-compatible connection so login, dashboards, and CRUD work seamlessly.
 */
if (!class_exists('InvexSqliteResult')) {
    class InvexSqliteResult {
        public $rows = [];
        public $pos = 0;
        public $num_rows = 0;

        public function __construct(array $rows = []) {
            $this->rows = array_values($rows);
            $this->num_rows = count($this->rows);
            $this->pos = 0;
        }

        public function fetch_assoc() {
            if ($this->pos < $this->num_rows) {
                return $this->rows[$this->pos++];
            }
            return null;
        }
    }

    class InvexSqliteStmt {
        private $pdo;
        private $sql;
        private $params = [];
        private $result = null;
        private $boundVars = [];
        public $insert_id = 0;
        public $affected_rows = 0;
        public $num_rows = 0;
        public $error = '';

        public function __construct($pdo, $sql) {
            $this->pdo = $pdo;
            $this->sql = InvexSqliteConnection::translateSql($sql);
        }

        public function bind_param($types, &...$vars) {
            $this->params = [];
            foreach ($vars as &$v) {
                $this->params[] = &$v;
            }
            return true;
        }

        public function execute() {
            try {
                $stmt = $this->pdo->prepare($this->sql);
                $vals = [];
                foreach ($this->params as $p) {
                    $vals[] = $p;
                }
                $stmt->execute($vals);
                $this->affected_rows = $stmt->rowCount();
                $this->insert_id = (int)$this->pdo->lastInsertId();
                if (preg_match('/^\s*(SELECT|PRAGMA)/i', $this->sql)) {
                    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
                    $this->result = new InvexSqliteResult($rows);
                    $this->num_rows = $this->result->num_rows;
                } else {
                    $this->result = new InvexSqliteResult([]);
                    $this->num_rows = 0;
                }
                return true;
            } catch ( Throwable $e ) {
                $this->error = $e->getMessage();
                return false;
            }
        }

        public function get_result() {
            return $this->result ?: new InvexSqliteResult([]);
        }

        public function store_result() {
            if ($this->result) {
                $this->num_rows = $this->result->num_rows;
            }
            return true;
        }

        public function bind_result(&...$vars) {
            $this->boundVars = [];
            foreach ($vars as &$v) {
                $this->boundVars[] = &$v;
            }
            return true;
        }

        public function fetch() {
            if (!$this->result) {
                return false;
            }
            $row = $this->result->fetch_assoc();
            if (!$row) {
                return false;
            }
            $values = array_values($row);
            foreach ($this->boundVars as $i => &$var) {
                $var = $values[$i] ?? null;
            }
            return true;
        }

        public function close() {
            return true;
        }
    }

    class InvexSqliteConnection {
        public $pdo;
        public $error = '';
        public $insert_id = 0;
        public $affected_rows = 0;

        public function __construct($dbFile) {
            $this->pdo = new PDO('sqlite:' . $dbFile);
            $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        }

        public static function translateSql($sql) {
            // Translate composite CURDATE() expressions first so nested parentheses don't break outer regexes
            $sql = preg_replace('/MONTH\(\s*CURDATE\(\)\s*-\s*INTERVAL\s+1\s+MONTH\s*\)/i', "CAST(strftime('%m', date('now','localtime','-1 month')) AS INTEGER)", $sql);
            $sql = preg_replace('/YEAR\(\s*CURDATE\(\)\s*-\s*INTERVAL\s+1\s+MONTH\s*\)/i', "CAST(strftime('%Y', date('now','localtime','-1 month')) AS INTEGER)", $sql);
            $sql = preg_replace('/MONTH\(\s*CURDATE\(\)\s*\)/i', "CAST(strftime('%m', date('now','localtime')) AS INTEGER)", $sql);
            $sql = preg_replace('/YEAR\(\s*CURDATE\(\)\s*\)/i', "CAST(strftime('%Y', date('now','localtime')) AS INTEGER)", $sql);
            $sql = preg_replace('/YEARWEEK\(\s*CURDATE\(\)\s*(?:,\s*\d+)?\)/i', "strftime('%Y-%W', date('now','localtime'))", $sql);

            $sql = preg_replace('/NOW\(\)/i', "datetime('now','localtime')", $sql);
            $sql = preg_replace('/CURDATE\(\)\s*-\s*INTERVAL\s+1\s+MONTH/i', "date('now','localtime','-1 month')", $sql);
            $sql = preg_replace('/CURDATE\(\)/i', "date('now','localtime')", $sql);
            $sql = preg_replace('/DATE\(([^()]+)\)/i', "date($1)", $sql);
            $sql = preg_replace('/MONTH\(([^()]+)\)/i', "CAST(strftime('%m', $1) AS INTEGER)", $sql);
            $sql = preg_replace('/YEAR\(([^()]+)\)/i', "CAST(strftime('%Y', $1) AS INTEGER)", $sql);
            $sql = preg_replace('/YEARWEEK\(([^(),]+)(?:,\s*\d+)?\)/i', "strftime('%Y-%W', $1)", $sql);
            return $sql;
        }

        public function query($sql) {
            try {
                $translated = self::translateSql($sql);
                if (preg_match('/^\s*(SELECT|PRAGMA)/i', $translated)) {
                    $stmt = $this->pdo->query($translated);
                    $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
                    return new InvexSqliteResult($rows);
                } else {
                    $this->affected_rows = $this->pdo->exec($translated);
                    $this->insert_id = (int)$this->pdo->lastInsertId();
                    return true;
                }
            } catch (Throwable $e) {
                $this->error = $e->getMessage();
                return false;
            }
        }

        public function prepare($sql) {
            return new InvexSqliteStmt($this->pdo, $sql);
        }

        public function begin_transaction() {
            return $this->pdo->beginTransaction();
        }

        public function commit() {
            return $this->pdo->commit();
        }

        public function rollback() {
            return $this->pdo->rollBack();
        }

        public function close() {
            return true;
        }
    }
}

if (!$con) {
    $sqlitePath = invex_config('INVEX_SQLITE_PATH', rtrim(sys_get_temp_dir(), '/\\') . '/invex_local.sqlite');
    try {
        $con = new InvexSqliteConnection($sqlitePath);
    } catch (Throwable $e) {
        die("Database connection failed.");
    }
}

// Helper wrappers that work seamlessly with both native mysqli and InvexSqliteConnection
if (!function_exists('invex_db_init')) {
    function invex_is_sqlite($conn) {
        return $conn instanceof InvexSqliteConnection;
    }

    function invex_query($conn, $sql) {
        if (invex_is_sqlite($conn)) {
            return $conn->query($sql);
        }
        return @mysqli_query($conn, $sql);
    }

    function invex_fetch_assoc($result) {
        if ($result instanceof InvexSqliteResult) {
            return $result->fetch_assoc();
        }
        return $result ? @mysqli_fetch_assoc($result) : null;
    }

    function invex_num_rows($result) {
        if ($result instanceof InvexSqliteResult) {
            return $result->num_rows;
        }
        return $result ? @mysqli_num_rows($result) : 0;
    }

    function invex_data_seek($result, $offset) {
        if ($result instanceof InvexSqliteResult) {
            $result->pos = $offset;
            return true;
        }
        return $result ? @mysqli_data_seek($result, $offset) : false;
    }

    function invex_escape($conn, $str) {
        if (invex_is_sqlite($conn)) {
            return str_replace("'", "''", (string)$str);
        }
        return @mysqli_real_escape_string($conn, (string)$str);
    }

    function invex_error($conn) {
        if (invex_is_sqlite($conn)) {
            return $conn->error;
        }
        return @mysqli_error($conn);
    }

    function invex_send_telegram($message, $token = null, $chatId = null) {
        if ($token === null || $token === '') {
            $token = invex_config('INVEX_TG_CAFE_TOKEN', invex_config('INVEX_TG_ADMIN_TOKEN', ''));
        }
        if ($chatId === null || $chatId === '') {
            $chatId = invex_config('INVEX_TG_CHAT_ID', '');
        }
        $token = trim((string)$token);
        $chatId = trim((string)$chatId);
        if (empty($message) || $token === '' || $chatId === '') {
            return false;
        }

        $safeToken = preg_replace('/[^A-Za-z0-9:_-]/', '', $token);
        $endpoint = "https://api.telegram.org/bot{$safeToken}/sendMessage";
        $payload = [
            'chat_id' => $chatId,
            'text'    => (string)$message,
        ];

        if (function_exists('curl_init')) {
            $ch = curl_init($endpoint);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($payload));
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
            curl_setopt($ch, CURLOPT_TIMEOUT, 8);
            if (defined('CURL_HTTP_VERSION_1_1')) {
                curl_setopt($ch, CURLOPT_HTTP_VERSION, CURL_HTTP_VERSION_1_1);
            }
            if (defined('CURL_IPRESOLVE_V4')) {
                curl_setopt($ch, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4);
            }
            $res = curl_exec($ch);
            $curlErr = curl_error($ch);
            $ch = null;

            if ($res !== false) {
                $decoded = json_decode($res, true);
                if ($decoded['ok'] ?? false) {
                    return true;
                }
                error_log("Invex Telegram API error (cURL): " . ($decoded['description'] ?? $res));
                return false;
            }
            error_log("Invex Telegram cURL error (falling back to stream): " . $curlErr);
        }

        $url = $endpoint . '?' . http_build_query($payload);
        $ctx = stream_context_create([
            'http' => [
                'timeout' => 8,
                'ignore_errors' => true
            ]
        ]);
        $res = @file_get_contents($url, false, $ctx);
        if ($res === false) {
            error_log("Invex Telegram HTTP error: failed to reach api.telegram.org");
            return false;
        }
        $decoded = json_decode($res, true);
        if (!($decoded['ok'] ?? false)) {
            error_log("Invex Telegram API error: " . ($decoded['description'] ?? $res));
            return false;
        }
        return true;
    }

    function invex_send_telegram_channel($channel, $message) {
        $cafeFallback = invex_config('INVEX_TG_CAFE_TOKEN', invex_config('INVEX_TG_ADMIN_TOKEN', ''));
        $defaultChat = invex_config('INVEX_TG_CHAT_ID', '');

        switch ($channel) {
            case 'cafe':
            case 'admin':
                $token = $cafeFallback;
                $chatId = invex_config('INVEX_TG_CAFE_CHAT_ID', $defaultChat);
                break;
            case 'supplier':
            case 'price':
                $token = invex_config('INVEX_TG_SUPPLIER_TOKEN', invex_config('INVEX_TG_PRICE_TOKEN', $cafeFallback));
                $chatId = invex_config('INVEX_TG_SUPPLIER_CHAT_ID', $defaultChat);
                break;
            case 'order':
                $token = invex_config('INVEX_TG_ORDER_TOKEN', invex_config('INVEX_TG_SUPPLIER_TOKEN', $cafeFallback));
                $chatId = invex_config('INVEX_TG_ORDER_CHAT_ID', $defaultChat);
                break;
            default:
                $token = $cafeFallback;
                $chatId = $defaultChat;
                break;
        }

        return invex_send_telegram($message, $token, $chatId);
    }

    function invex_ensure_column($conn, $table, $column, $definition) {
        if (invex_is_sqlite($conn)) {
            $res = invex_query($conn, "PRAGMA table_info(`$table`)");
            if ($res) {
                while ($r = invex_fetch_assoc($res)) {
                    if (isset($r['name']) && strcasecmp($r['name'], $column) === 0) {
                        return;
                    }
                }
            }
            @invex_query($conn, "ALTER TABLE `$table` ADD COLUMN `$column` $definition");
        } else {
            $res = @invex_query($conn, "SHOW COLUMNS FROM `$table` LIKE '$column'");
            if (!$res || invex_num_rows($res) === 0) {
                @invex_query($conn, "ALTER TABLE `$table` ADD COLUMN `$column` $definition");
            }
        }
    }

    // Ensure all core tables and default seed records exist so login and dashboards always work
    function invex_db_init($conn) {
        $isSqlite = invex_is_sqlite($conn);
        $autoInc = $isSqlite ? "INTEGER PRIMARY KEY AUTOINCREMENT" : "INT PRIMARY KEY AUTO_INCREMENT";

        invex_query($conn, "CREATE TABLE IF NOT EXISTS `admin` (
            `admin_id` $autoInc,
            `username` VARCHAR(50) NOT NULL,
            `password` VARCHAR(255) NOT NULL,
            `email` VARCHAR(100) NOT NULL,
            `role` VARCHAR(20) DEFAULT 'admin',
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )");

        invex_query($conn, "CREATE TABLE IF NOT EXISTS `employee` (
            `employee_id` $autoInc,
            `name` VARCHAR(100) NOT NULL,
            `username` VARCHAR(50) NOT NULL,
            `password` VARCHAR(255) NOT NULL,
            `email` VARCHAR(100) NOT NULL,
            `phone` VARCHAR(20),
            `position` VARCHAR(50),
            `date_of_hire` DATE,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )");

        invex_query($conn, "CREATE TABLE IF NOT EXISTS `supplier` (
            `supplier_id` $autoInc,
            `username` VARCHAR(255) NOT NULL,
            `password` VARCHAR(255) NOT NULL,
            `supplier_name` VARCHAR(255) NOT NULL,
            `contact_info` VARCHAR(255) DEFAULT NULL,
            `email` VARCHAR(100) DEFAULT NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )");

        // Ensure password reset & email columns exist on admin, employee, and supplier tables
        foreach (['admin', 'employee', 'supplier'] as $uTbl) {
            invex_ensure_column($conn, $uTbl, 'email', "VARCHAR(100) DEFAULT NULL");
            invex_ensure_column($conn, $uTbl, 'reset_token', "VARCHAR(128) DEFAULT NULL");
            invex_ensure_column($conn, $uTbl, 'token_expiry', "DATETIME DEFAULT NULL");
            if (!$isSqlite) {
                @invex_query($conn, "ALTER TABLE `$uTbl` MODIFY COLUMN `password` VARCHAR(255) NOT NULL");
            }
        }

        invex_query($conn, "CREATE TABLE IF NOT EXISTS `product` (
            `product_id` $autoInc,
            `product_name` VARCHAR(255) NOT NULL,
            `category` VARCHAR(50) NOT NULL DEFAULT 'Beverage',
            `quantity_in_stock` INT NOT NULL DEFAULT 0,
            `stock_status` VARCHAR(30) NOT NULL DEFAULT 'in stock',
            `supplier_name` VARCHAR(100) DEFAULT '',
            `price_per_unit` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `last_restocked_date` DATETIME DEFAULT CURRENT_TIMESTAMP,
            `date_added` DATE DEFAULT NULL,
            `supplier_id` INT DEFAULT 1
        )");

        invex_query($conn, "CREATE TABLE IF NOT EXISTS `orders` (
            `order_id` $autoInc,
            `product_id` INT,
            `order_quantity` INT,
            `total_price` DECIMAL(10,2),
            `supplier_id` INT,
            `date_ordered` DATETIME DEFAULT CURRENT_TIMESTAMP,
            `status` VARCHAR(30) DEFAULT 'Pending',
            `is_done` INT DEFAULT 0,
            `tracking_code` VARCHAR(50) DEFAULT NULL,
            `order_comment` TEXT DEFAULT NULL,
            `supplier_comment` TEXT DEFAULT NULL,
            `completed_at` DATETIME DEFAULT NULL,
            `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP
        )");

        // Safely migrate existing orders table if any tracking/comment columns are missing
        invex_ensure_column($conn, 'orders', 'status', "VARCHAR(30) DEFAULT 'Pending'");
        invex_ensure_column($conn, 'orders', 'is_done', "INT DEFAULT 0");
        invex_ensure_column($conn, 'orders', 'tracking_code', "VARCHAR(50) DEFAULT NULL");
        invex_ensure_column($conn, 'orders', 'order_comment', "TEXT DEFAULT NULL");
        invex_ensure_column($conn, 'orders', 'supplier_comment', "TEXT DEFAULT NULL");
        invex_ensure_column($conn, 'orders', 'completed_at', "DATETIME DEFAULT NULL");
        invex_ensure_column($conn, 'orders', 'updated_at', "DATETIME DEFAULT NULL");

        invex_query($conn, "CREATE TABLE IF NOT EXISTS `order_comments` (
            `comment_id` $autoInc,
            `order_id` INT NOT NULL,
            `author_name` VARCHAR(100) NOT NULL,
            `author_role` VARCHAR(30) NOT NULL,
            `comment_text` TEXT NOT NULL,
            `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
        )");

        invex_query($conn, "CREATE TABLE IF NOT EXISTS `supplier_stock` (
            `supplier_stock_id` $autoInc,
            `supplier_id` INT NOT NULL,
            `product_id` INT NOT NULL,
            `quantity_in_stock` INT DEFAULT 0,
            `date_added` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )");

        invex_query($conn, "CREATE TABLE IF NOT EXISTS `user` (
            `id` $autoInc,
            `name` VARCHAR(100) NOT NULL,
            `email` VARCHAR(100) NOT NULL,
            `mobile` VARCHAR(30) DEFAULT '',
            `password` VARCHAR(255) NOT NULL,
            `role` VARCHAR(30) DEFAULT 'user',
            `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
        )");

        invex_query($conn, "CREATE TABLE IF NOT EXISTS `messages` (
            `id` $autoInc,
            `sender` VARCHAR(100) NOT NULL,
            `receiver` VARCHAR(100) NOT NULL,
            `message` TEXT NOT NULL,
            `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
        )");

        invex_query($conn, "CREATE TABLE IF NOT EXISTS `posts` (
            `post_id` $autoInc,
            `title` VARCHAR(255) NOT NULL,
            `category` VARCHAR(50) NOT NULL DEFAULT 'Announcement',
            `content` TEXT NOT NULL,
            `author_name` VARCHAR(100) NOT NULL,
            `author_role` VARCHAR(30) NOT NULL,
            `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
        )");

        invex_query($conn, "CREATE TABLE IF NOT EXISTS `post_comments` (
            `comment_id` $autoInc,
            `post_id` INT NOT NULL,
            `author_name` VARCHAR(100) NOT NULL,
            `author_role` VARCHAR(30) NOT NULL,
            `comment_text` TEXT NOT NULL,
            `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
        )");

        // Seed default posts if empty
        $res = invex_query($conn, "SELECT COUNT(*) AS cnt FROM `posts`");
        $row = invex_fetch_assoc($res);
        if (!$row || (int)$row['cnt'] === 0) {
            invex_query($conn, "INSERT INTO `posts` (`title`, `category`, `content`, `author_name`, `author_role`) VALUES
                ('Welcome to Invex Post & Notice Board', 'Announcement', 'Use this post board to share inventory updates, restock schedules, and operational notices between Admins, Employees, and Suppliers.', 'admin', 'admin'),
                ('Low Stock Alert: Glazed Doughnut Pack', 'Stock Alert', 'Current stock for Glazed Doughnut Pack is running low (4 units remaining). Please coordinate restock delivery for this week.', 'ikmal', 'employee'),
                ('Updated Arabica Coffee Bean Delivery Schedule', 'Supplier Update', 'Next batch of Arabica Coffee Bean (1kg) is ready for dispatch. Price and stock availability have been updated in the portal.', 'letscoopi', 'supplier')");
        }

        // Seed default admin if empty (hashed password)
        $res = invex_query($conn, "SELECT COUNT(*) AS cnt FROM `admin`");
        $row = invex_fetch_assoc($res);
        if (!$row || (int)$row['cnt'] === 0) {
            $defaultAdminHash = invex_escape($conn, password_hash(invex_config('INVEX_DEFAULT_ADMIN_PASS', 'ChangeMeAdmin!1'), PASSWORD_DEFAULT));
            invex_query($conn, "INSERT INTO `admin` (`username`, `password`, `email`, `role`) VALUES ('admin', '$defaultAdminHash', 'admin@example.com', 'admin')");
        }

        // Seed default employee if empty (hashed password)
        $res = invex_query($conn, "SELECT COUNT(*) AS cnt FROM `employee`");
        $row = invex_fetch_assoc($res);
        if (!$row || (int)$row['cnt'] === 0) {
            $defaultEmpHash = invex_escape($conn, password_hash(invex_config('INVEX_DEFAULT_EMPLOYEE_PASS', 'ChangeMeStaff!1'), PASSWORD_DEFAULT));
            invex_query($conn, "INSERT INTO `employee` (`name`, `username`, `password`, `email`, `phone`, `position`, `date_of_hire`) VALUES ('Nur Ahmad Ikmal', 'ikmal', '$defaultEmpHash', 'staff@example.com', '017-972 0538', 'Manager', '2023-10-01')");
        }

        // Seed default suppliers if empty (hashed passwords)
        $res = invex_query($conn, "SELECT COUNT(*) AS cnt FROM `supplier`");
        $row = invex_fetch_assoc($res);
        if (!$row || (int)$row['cnt'] === 0) {
            $defaultSupHash = invex_escape($conn, password_hash(invex_config('INVEX_DEFAULT_SUPPLIER_PASS', 'ChangeMeSupply!1'), PASSWORD_DEFAULT));
            invex_query($conn, "INSERT INTO `supplier` (`supplier_id`, `username`, `password`, `supplier_name`, `contact_info`, `email`) VALUES (1, 'letscoopi', '$defaultSupHash', 'LetsCoopi Roasters', '012-3456789 | Kuala Lumpur', 'supplier@letscoopi.com')");
            invex_query($conn, "INSERT INTO `supplier` (`supplier_id`, `username`, `password`, `supplier_name`, `contact_info`, `email`) VALUES (2, 'supplier', '$defaultSupHash', 'Wilayah Plastik & Packaging', '013-9876543 | Selangor', 'sales@wilayahplastik.com')");
            invex_query($conn, "INSERT INTO `supplier` (`supplier_id`, `username`, `password`, `supplier_name`, `contact_info`, `email`) VALUES (3, 'hellosugar', '$defaultSupHash', 'HelloSugar Bakery Supply', '019-2233445 | Putrajaya', 'orders@hellosugar.com')");
        }

        // Seed default products if empty
        $res = invex_query($conn, "SELECT COUNT(*) AS cnt FROM `product`");
        $row = invex_fetch_assoc($res);
        if (!$row || (int)$row['cnt'] === 0) {
            invex_query($conn, "INSERT INTO `product` (`product_id`, `product_name`, `category`, `quantity_in_stock`, `stock_status`, `supplier_name`, `price_per_unit`, `last_restocked_date`, `date_added`, `supplier_id`) VALUES
                (1, 'Arabica Coffee Bean (1kg)', 'Beverage', 15, 'in stock', 'LetsCoopi Roasters', 30.09, '2024-10-14 00:00:00', '2024-10-15', 1),
                (2, 'Paper Cup 12oz (50pcs)', 'Beverage', 10, 'in stock', 'Wilayah Plastik & Packaging', 2.02, '2024-10-08 00:00:00', '2024-10-09', 2),
                (3, 'Glazed Doughnut Pack', 'Food', 4, 'low stock', 'HelloSugar Bakery Supply', 7.02, '2024-10-18 00:00:00', '2024-10-19', 3),
                (4, 'Caramel Syrup (750ml)', 'Condiment', 9, 'in stock', 'LetsCoopi Roasters', 18.50, '2024-10-04 00:00:00', '2024-10-11', 1)");
        } else {
            // Ensure any products with NULL supplier_id link to supplier 1 so INNER/LEFT JOINs always show supplier info
            invex_query($conn, "UPDATE `product` SET `supplier_id` = 1 WHERE `supplier_id` IS NULL OR `supplier_id` = 0");
            invex_query($conn, "UPDATE `product` SET `last_restocked_date` = NOW() WHERE `last_restocked_date` IS NULL");
        }

        // Seed default supplier_stock if empty
        $res = invex_query($conn, "SELECT COUNT(*) AS cnt FROM `supplier_stock`");
        $row = invex_fetch_assoc($res);
        if (!$row || (int)$row['cnt'] === 0) {
            invex_query($conn, "INSERT INTO `supplier_stock` (`supplier_id`, `product_id`, `quantity_in_stock`) VALUES
                (1, 1, 50),
                (2, 2, 120),
                (3, 3, 40),
                (1, 4, 35)");
        }

        // Seed default orders if empty and backfill tracking codes
        $res = invex_query($conn, "SELECT COUNT(*) AS cnt FROM `orders`");
        $row = invex_fetch_assoc($res);
        if (!$row || (int)$row['cnt'] === 0) {
            invex_query($conn, "INSERT INTO `orders` (`product_id`, `order_quantity`, `total_price`, `supplier_id`, `date_ordered`, `status`, `is_done`, `tracking_code`, `order_comment`, `supplier_comment`) VALUES
                (1, 10, 300.90, 1, NOW(), 'Processing', 0, 'TRK-2024-0001', 'Please deliver before 10 AM morning shift.', 'Order packed and scheduled for morning dispatch.'),
                (3, 15, 105.30, 3, NOW(), 'Pending', 0, 'TRK-2024-0002', 'Urgent restock for weekend promo.', NULL)");
        } else {
            invex_query($conn, "UPDATE `orders` SET `status` = 'Pending' WHERE `status` IS NULL OR `status` = ''");
            invex_query($conn, "UPDATE `orders` SET `date_ordered` = NOW() WHERE `date_ordered` IS NULL");
            $allOrders = invex_query($conn, "SELECT `order_id`, `tracking_code`, `status`, `is_done` FROM `orders`");
            if ($allOrders) {
                while ($o = invex_fetch_assoc($allOrders)) {
                    $oid = (int)$o['order_id'];
                    if (empty($o['tracking_code'])) {
                        $trk = sprintf('TRK-%s-%04d', date('Y'), $oid);
                        invex_query($conn, "UPDATE `orders` SET `tracking_code` = '$trk' WHERE `order_id` = $oid");
                    }
                    if ($o['status'] === 'Completed' && (int)$o['is_done'] === 0) {
                        invex_query($conn, "UPDATE `orders` SET `is_done` = 1 WHERE `order_id` = $oid");
                    }
                }
            }
        }
    }
}

/**
 * Self-contained PDF generator & FPDF loader so PDF reports ALWAYS generate and open
 * even if the `fpdf/` directory or `fpdf/font/` files were not uploaded to the host,
 * or if PHP output buffering had stray whitespace/notices.
 */
if (!function_exists('invex_load_fpdf')) {
    function invex_load_fpdf() {
        if (class_exists('FPDF', false)) {
            return;
        }
        $fpdfFile = __DIR__ . '/fpdf/fpdf.php';
        $fontFile = __DIR__ . '/fpdf/font/helvetica.php';
        if (file_exists($fpdfFile) && file_exists($fontFile)) {
            require_once $fpdfFile;
            return;
        }
        // Fallback standalone FPDF-compatible class using built-in PDF Type1 Helvetica fonts
        eval('
        class FPDF {
            protected $pages = [];
            protected $currentPage = -1;
            protected $x = 10.0;
            protected $y = 10.0;
            protected $lMargin = 10.0;
            protected $tMargin = 10.0;
            protected $rMargin = 10.0;
            protected $w = 210.0;
            protected $h = 297.0;
            protected $k = 2.8346456692913;
            protected $fontStyle = "";
            protected $fontSizePt = 12;
            protected $fontSize = 4.23;

            public function __construct($orientation="P", $unit="mm", $size="A4") {}

            public function AddPage($orientation="", $size="", $rotation=0) {
                $this->currentPage++;
                $this->pages[$this->currentPage] = "";
                $this->x = $this->lMargin;
                $this->y = $this->tMargin;
            }

            public function SetFont($family, $style="", $size=0) {
                $this->fontStyle = strtoupper((string)$style);
                if ($size > 0) {
                    $this->fontSizePt = $size;
                    $this->fontSize = $size / $this->k;
                }
            }

            protected function _pdfEscape($s) {
                $s = (string)$s;
                return str_replace(["\\", "(", ")", "\r", "\n"], ["\\\\", "\\(", "\\)", "", " "], $s);
            }

            public function Cell($w, $h=0, $txt="", $border=0, $ln=0, $align="", $fill=false, $link="") {
                if ($this->currentPage < 0) {
                    $this->AddPage();
                }
                if ($h <= 0) $h = 8;
                if ($w == 0) {
                    $w = $this->w - $this->rMargin - $this->x;
                }
                if ($this->y + $h > ($this->h - 15)) {
                    $this->AddPage();
                }
                $k = $this->k;
                $cmd = "";
                if ($border == 1 || $border === true || (is_string($border) && $border !== "0" && $border !== "")) {
                    $rx = $this->x * $k;
                    $ry = ($this->h - $this->y - $h) * $k;
                    $rw = $w * $k;
                    $rh = $h * $k;
                    $cmd .= sprintf("0.5 w %.2F %.2F %.2F %.2F re S\n", $rx, $ry, $rw, $rh);
                }
                $txtStr = (string)$txt;
                if ($txtStr !== "") {
                    $fontRef = "/F1";
                    if (strpos($this->fontStyle, "B") !== false) {
                        $fontRef = "/F2";
                    } elseif (strpos($this->fontStyle, "I") !== false) {
                        $fontRef = "/F3";
                    }
                    $approxTextW = strlen($txtStr) * ($this->fontSizePt * 0.52) / $k;
                    $dx = 2.0;
                    if ($align === "C") {
                        $dx = max(1.0, ($w - $approxTextW) / 2.0);
                    } elseif ($align === "R") {
                        $dx = max(1.0, $w - $approxTextW - 2.0);
                    }
                    $tx = ($this->x + $dx) * $k;
                    $ty = ($this->h - ($this->y + 0.5 * $h + 0.3 * $this->fontSize)) * $k;
                    $cmd .= sprintf("BT %s %.2F Tf %.2F %.2F Td (%s) Tj ET\n", $fontRef, $this->fontSizePt, $tx, $ty, $this->_pdfEscape($txtStr));
                }
                $this->pages[$this->currentPage] .= $cmd;
                if ($ln == 1) {
                    $this->x = $this->lMargin;
                    $this->y += $h;
                } elseif ($ln == 2) {
                    $this->y += $h;
                } else {
                    $this->x += $w;
                }
            }

            public function Ln($h=null) {
                $this->x = $this->lMargin;
                $this->y += ($h === null ? 8 : (float)$h);
            }

            public function Output($dest="", $name="", $isUTF8=false) {
                if (strlen($name) == 1 && strlen($dest) != 1) {
                    $tmp = $dest;
                    $dest = $name;
                    $name = $tmp;
                }
                if ($dest === "") $dest = "I";
                if ($name === "") $name = "report.pdf";
                $pdf = $this->_buildPdfDocument();
                if (strtoupper($dest) === "S") {
                    return $pdf;
                }
                while (ob_get_level() > 0) {
                    @ob_end_clean();
                }
                if (!headers_sent()) {
                    header("Content-Type: application/pdf");
                    $disp = (strtoupper($dest) === "D") ? "attachment" : "inline";
                    header("Content-Disposition: " . $disp . "; filename=\"" . basename($name) . "\"");
                    header("Content-Length: " . strlen($pdf));
                    header("Cache-Control: private, max-age=0, must-revalidate");
                    header("Pragma: public");
                }
                echo $pdf;
                return "";
            }

            protected function _buildPdfDocument() {
                if (count($this->pages) === 0) {
                    $this->AddPage();
                }
                $objs = [];
                $objs[1] = "<< /Type /Catalog /Pages 2 0 R >>";
                $objs[3] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>";
                $objs[4] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >>";
                $objs[5] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Oblique >>";
                $kids = [];
                $nextId = 6;
                foreach ($this->pages as $content) {
                    $pageId = $nextId++;
                    $contentId = $nextId++;
                    $kids[] = "$pageId 0 R";
                    $objs[$contentId] = "<< /Length " . strlen($content) . " >>\nstream\n" . $content . "endstream";
                    $objs[$pageId] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595.28 841.89] /Resources << /Font << /F1 3 0 R /F2 4 0 R /F3 5 0 R >> >> /Contents $contentId 0 R >>";
                }
                $objs[2] = "<< /Type /Pages /Kids [" . implode(" ", $kids) . "] /Count " . count($kids) . " >>";
                ksort($objs);
                $out = "%PDF-1.4\n";
                $offsets = [];
                foreach ($objs as $id => $body) {
                    $offsets[$id] = strlen($out);
                    $out .= "$id 0 obj\n$body\nendobj\n";
                }
                $xrefPos = strlen($out);
                $maxId = max(array_keys($objs));
                $out .= "xref\n0 " . ($maxId + 1) . "\n";
                $out .= "0000000000 65535 f \n";
                for ($i = 1; $i <= $maxId; $i++) {
                    $off = $offsets[$i] ?? 0;
                    $out .= sprintf("%010d 00000 n \n", $off);
                }
                $out .= "trailer\n<< /Size " . ($maxId + 1) . " /Root 1 0 R >>\nstartxref\n$xrefPos\n%%EOF";
                return $out;
            }
        }
        ');
    }
}

if (!function_exists('invex_stream_pdf')) {
    function invex_stream_pdf($pdf, $filename = 'Invex_Report.pdf', $inline = false) {
        $rawPdf = $pdf->Output('S');
        while (ob_get_level() > 0) {
            @ob_end_clean();
        }
        $safeFilename = preg_replace('/[^A-Za-z0-9_\-\.]/', '_', $filename);
        if (!headers_sent()) {
            header('Content-Type: application/pdf');
            $disposition = $inline ? 'inline' : 'attachment';
            header('Content-Disposition: ' . $disposition . '; filename="' . $safeFilename . '"');
            header('Content-Length: ' . strlen($rawPdf));
            header('Cache-Control: private, max-age=0, must-revalidate');
            header('Pragma: public');
        }
        echo $rawPdf;
        exit();
    }
}

invex_db_init($con);
?>
