<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Kolkata');
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_name('christmas_stall_session');
    session_start();
}

$scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
if (preg_match('~/(admin|api)$~', $scriptDir)) {
    $scriptDir = dirname($scriptDir);
}
// dirname() can return a Windows backslash when the app is served from the web root.
$scriptDir = str_replace('\\', '/', $scriptDir);
define('APP_URL', rtrim($scriptDir, '/'));
define('APP_ROOT', dirname(__DIR__));
define('UPLOAD_DIR', APP_ROOT . '/assets/uploads');

$dbHost = getenv('STALL_DB_HOST') ?: '127.0.0.1';
$dbPort = getenv('STALL_DB_PORT') ?: '3306';
$dbName = getenv('STALL_DB_NAME') ?: 'christmas_stall';
$dbUser = getenv('STALL_DB_USER') ?: 'root';
$dbPass = getenv('STALL_DB_PASS') ?: '';
$dbSslCa = getenv('STALL_DB_SSL_CA') ?: '';

try {
    $pdoOptions = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];
    if ($dbSslCa !== '') {
        $pdoOptions[PDO::MYSQL_ATTR_SSL_CA] = $dbSslCa;
    }

    $pdo = new PDO(
        "mysql:host={$dbHost};port={$dbPort};dbname={$dbName};charset=utf8mb4",
        $dbUser,
        $dbPass,
        $pdoOptions
    );
    $pdo->exec("SET time_zone = '+05:30'");
    $count = (int) $pdo->query('SELECT COUNT(*) FROM admin')->fetchColumn();
    if ($count === 0) {
        $seed = $pdo->prepare('INSERT INTO admin (username, password_hash) VALUES (?, ?)');
        $seed->execute(['admin', password_hash('admin123', PASSWORD_DEFAULT)]);
    }
} catch (PDOException $exception) {
    http_response_code(500);
    error_log('Girnari Bhajiya database error: ' . $exception->getMessage());
    exit('Database connection failed. Import database.sql into MySQL and verify the database credentials in config/db.php.');
}

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function csrfToken(): string
{
    if (empty($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf'];
}

function verifyCsrf(?string $token): bool
{
    return is_string($token) && isset($_SESSION['_csrf']) && hash_equals($_SESSION['_csrf'], $token);
}

function requireAdminLogin(): void
{
    if (empty($_SESSION['admin_id'])) {
        header('Location: ' . APP_URL . '/admin/login.php');
        exit;
    }
}

function setting(PDO $pdo, string $key, string $default = ''): string
{
    $statement = $pdo->prepare('SELECT setting_value FROM settings WHERE setting_key = ? LIMIT 1');
    $statement->execute([$key]);
    $value = $statement->fetchColumn();
    return $value === false ? $default : (string) $value;
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function takeFlash(): ?array
{
    $message = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $message;
}
