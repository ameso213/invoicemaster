<?php
/**
 * CodeCash — Core Configuration
 * Plain PHP, no framework. All modules include this file first.
 */

// ---- Environment ---------------------------------------------------------
error_reporting(E_ALL);
ini_set('display_errors', '1'); // TODO: flip back to '0' before going live
date_default_timezone_set('Africa/Kampala');

// ---- Session --------------------------------------------------------------
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

// ---- Constants --------------------------------------------------------------
define('APP_NAME', 'CodeCash');
define('APP_CURRENCY', 'UGX');
define('APP_TIMEZONE', 'Africa/Kampala');
define('BASE_URL', '/codecash/');

// ---- Database ---------------------------------------------------------------
define('DB_HOST', getenv('DB_HOST') ?: '127.0.0.1');
define('DB_NAME', getenv('DB_NAME') ?: 'codecash');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASS', getenv('DB_PASS') ?: '');
define('DB_CHARSET', 'utf8mb4');

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = sprintf('mysql:host=%s;dbname=%s;charset=%s', DB_HOST, DB_NAME, DB_CHARSET);
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    }
    return $pdo;
}

// ---- Autoload shared helpers --------------------------------------------------
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/mail.php';