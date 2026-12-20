<?php
// ============================================================================
// LibraX - Database Configuration, Session Initialization & PDO Connection
// ============================================================================

// Configure secure session cookie parameters before starting the session
if (session_status() === PHP_SESSION_NONE) {
    session_name('LIBRAX_SESSID');
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443);

    
    
        session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

// Default timezone for Bangladesh
date_default_timezone_set('Asia/Dhaka');

// Default local XAMPP configuration
$config = [
    'app_name'     => 'LibraX',
    'base_url'     => '/librax',       // Set to '' (empty string) on InfinityFree root domain
    'app_currency' => "\u{09F3}",      // Safe UTF-8 escape for ৳ (avoids Linux CURRENCY_SYMBOL collision)
    'db_host'      => getenv('DB_HOST') ?: '127.0.0.1',
    'db_port'      => getenv('DB_PORT') ?: '3306',
    'db_name'      => getenv('DB_NAME') ?: 'librax_db',
    'db_user'      => getenv('DB_USER') ?: 'root',
    'db_pass'      => getenv('DB_PASS') ?: '',
    'db_charset'   => 'utf8mb4',
];

// Production override file (excluded from Git via .gitignore)
$envFile = __DIR__ . '/env.php';
if (file_exists($envFile)) {
    $customConfig = require $envFile;
    if (is_array($customConfig)) {
        $config = array_merge($config, $customConfig);
    }
}

// Application constants
define('APP_NAME', $config['app_name']);
define('BASE_URL', rtrim($config['base_url'], '/'));
define('ROOT_PATH', dirname(__DIR__));
define('APP_CURRENCY', $config['app_currency']);

$dsn = sprintf(
    'mysql:host=%s;port=%s;dbname=%s;charset=%s',
    $config['db_host'],
    $config['db_port'],
    $config['db_name'],
    $config['db_charset']
);

$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION, // Throw exceptions on SQL errors
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,       // Fetch associative arrays by default
    PDO::ATTR_EMULATE_PREPARES   => false,                  // Enforce native MySQL prepared statements
];

try {
    $pdo = new PDO($dsn, $config['db_user'], $config['db_pass'], $options);
} catch (PDOException $e) {
    http_response_code(500);
    die('Database connection failed. Please ensure MySQL is running and librax_db is imported.');
}