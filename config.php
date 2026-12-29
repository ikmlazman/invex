<?php
/**
 * Centralized Invex configuration loader.
 * Reads secrets from environment variables or an optional local `config.local.php`
 * (which is blocked from web access by `.htaccess` and should never be committed).
 */
if (!function_exists('invex_config')) {
    function invex_config($key, $default = '') {
        static $localConfig = null;
        if ($localConfig === null) {
            $localFile = __DIR__ . '/config.local.php';
            if (is_file($localFile)) {
                $loaded = include $localFile;
                $localConfig = is_array($loaded) ? $loaded : [];
            } else {
                $localConfig = [];
            }
        }

        $envVal = getenv($key);
        if ($envVal !== false && $envVal !== '') {
            return trim((string)$envVal);
        }
        if (isset($_ENV[$key]) && $_ENV[$key] !== '') {
            return trim((string)$_ENV[$key]);
        }
        if (isset($_SERVER[$key]) && $_SERVER[$key] !== '') {
            return trim((string)$_SERVER[$key]);
        }
        if (array_key_exists($key, $localConfig) && $localConfig[$key] !== '') {
            return trim((string)$localConfig[$key]);
        }
        return $default;
    }
}

if (!function_exists('invex_require_auth')) {
    function invex_require_auth(array $allowedRoles = []) {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        if (empty($_SESSION['role']) || empty($_SESSION['logged_in'])) {
            header('Location: /login');
            exit();
        }
        if (!empty($allowedRoles) && !in_array($_SESSION['role'], $allowedRoles, true)) {
            http_response_code(403);
            echo 'Access denied: you do not have permission to view this page.';
            exit();
        }
    }
}
