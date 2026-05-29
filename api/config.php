<?php
// ── Prevent any accidental output before headers ──
ob_start();

// ── Session (must be before any output) ──
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ── CORS Headers ──
header('Access-Control-Allow-Origin: http://localhost');
header('Access-Control-Allow-Credentials: true');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
header('Content-Type: application/json; charset=utf-8');

// ── Handle preflight OPTIONS request ──
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// ── Database Configuration ──
define('DB_HOST',    'localhost');
define('DB_USER',    'root');      // Change if your MySQL user is different
define('DB_PASS',    '');          // Change if your MySQL has a password
define('DB_NAME',    'votesecure');
define('DB_CHARSET', 'utf8mb4');

// ── Database Connection (singleton) ──
function getDB(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $dsn = sprintf(
            'mysql:host=%s;dbname=%s;charset=%s',
            DB_HOST, DB_NAME, DB_CHARSET
        );
        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        } catch (PDOException $e) {
            http_response_code(500);
            ob_end_clean();
            echo json_encode([
                'success' => false,
                'message' => 'Database connection failed. Check DB_USER and DB_PASS in config.php',
                'error'   => $e->getMessage()
            ]);
            exit;
        }
    }
    return $pdo;
}

// ── Send JSON response and exit ──
function jsonRes(bool $ok, string $msg = '', $data = null): void {
    ob_end_clean();
    $res = ['success' => $ok, 'message' => $msg];
    if ($data !== null) {
        $res['data'] = $data;
    }
    echo json_encode($res, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// ── Read JSON request body ──
function bodyJson(): array {
    $raw = file_get_contents('php://input');
    if (empty($raw)) return [];
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

// ── Require logged-in user ──
function requireAuth(): array {
    if (empty($_SESSION['user'])) {
        http_response_code(401);
        jsonRes(false, 'Not logged in. Please sign in first.');
    }
    return $_SESSION['user'];
}

// ── Require admin role ──
function requireAdmin(): array {
    $user = requireAuth();
    if ($user['role'] !== 'admin') {
        http_response_code(403);
        jsonRes(false, 'Admin access required.');
    }
    return $user;
}