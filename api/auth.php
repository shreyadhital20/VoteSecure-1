<?php
require_once __DIR__ . '/config.php';

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';

// ══════════════════════════════════════════
// POST ?action=login
// ══════════════════════════════════════════
if ($method === 'POST' && $action === 'login') {
    $body  = bodyJson();
    $email = isset($body['email'])    ? trim($body['email'])    : '';
    $pass  = isset($body['password']) ? $body['password']       : '';

    // Basic validation
    if ($email === '' || $pass === '') {
        jsonRes(false, 'Email and password are required.');
    }

    $pdo  = getDB();

    // Fetch user by email only first
    $stmt = $pdo->prepare(
        "SELECT id, full_name, email, password, role, district, province, ward_no
         FROM users
         WHERE email = ?
         LIMIT 1"
    );
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    // User not found
    if (!$user) {
        jsonRes(false, 'No account found with that email address.');
    }

    // Check is_active separately so we can give a clear message
    $activeStmt = $pdo->prepare("SELECT is_active FROM users WHERE id = ?");
    $activeStmt->execute([$user['id']]);
    $row = $activeStmt->fetch();
    if (!$row || (int)$row['is_active'] === 0) {
        jsonRes(false, 'This account has been deactivated. Contact admin.');
    }

    // Verify password
    if (!password_verify($pass, $user['password'])) {
        jsonRes(false, 'Incorrect password. Please try again.');
    }

    // Store in session (never store raw password)
    $sessionUser = [
        'id'        => (int)$user['id'],
        'full_name' => $user['full_name'],
        'email'     => $user['email'],
        'role'      => $user['role'],
        'district'  => $user['district'],
        'province'  => $user['province'],
        'ward_no'   => (int)$user['ward_no'],
    ];
    $_SESSION['user'] = $sessionUser;

    jsonRes(true, 'Login successful.', $sessionUser);
}

// ══════════════════════════════════════════
// POST ?action=register
// ══════════════════════════════════════════
if ($method === 'POST' && $action === 'register') {
    $body = bodyJson();

    $name     = isset($body['full_name'])      ? trim($body['full_name'])      : '';
    $email    = isset($body['email'])          ? trim($body['email'])          : '';
    $pass     = isset($body['password'])       ? $body['password']             : '';
    $cit      = isset($body['citizenship_no']) ? trim($body['citizenship_no']) : '';
    $district = isset($body['district'])       ? trim($body['district'])       : '';
    $province = isset($body['province'])       ? trim($body['province'])       : '';
    $ward     = isset($body['ward_no'])        ? (int)$body['ward_no']         : 1;

    // Validate all fields
    if ($name === '') {
        jsonRes(false, 'Full name is required.');
    }
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        jsonRes(false, 'A valid email address is required.');
    }
    if (strlen($pass) < 6) {
        jsonRes(false, 'Password must be at least 6 characters.');
    }
    if ($cit === '') {
        jsonRes(false, 'Citizenship number is required.');
    }
    if ($district === '') {
        jsonRes(false, 'District is required.');
    }
    if ($province === '') {
        jsonRes(false, 'Province is required.');
    }

    $pdo = getDB();

    // Check duplicate email
    $chkEmail = $pdo->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
    $chkEmail->execute([$email]);
    if ($chkEmail->fetch()) {
        jsonRes(false, 'An account with this email already exists.');
    }

    // Check duplicate citizenship number
    $chkCit = $pdo->prepare("SELECT id FROM users WHERE citizenship_no = ? LIMIT 1");
    $chkCit->execute([$cit]);
    if ($chkCit->fetch()) {
        jsonRes(false, 'This citizenship number is already registered.');
    }

    // Hash password and insert
    $hash = password_hash($pass, PASSWORD_BCRYPT);

    $ins = $pdo->prepare(
        "INSERT INTO users (full_name, email, password, citizenship_no, district, province, ward_no)
         VALUES (?, ?, ?, ?, ?, ?, ?)"
    );
    $ins->execute([$name, $email, $hash, $cit, $district, $province, $ward]);

    $newId = (int)$pdo->lastInsertId();

    $sessionUser = [
        'id'        => $newId,
        'full_name' => $name,
        'email'     => $email,
        'role'      => 'voter',
        'district'  => $district,
        'province'  => $province,
        'ward_no'   => $ward,
    ];
    $_SESSION['user'] = $sessionUser;

    jsonRes(true, 'Account created successfully!', $sessionUser);
}

// ══════════════════════════════════════════
// POST ?action=logout
// ══════════════════════════════════════════
if ($method === 'POST' && $action === 'logout') {
    $_SESSION = [];
    session_destroy();
    jsonRes(true, 'Logged out successfully.');
}

// ══════════════════════════════════════════
// GET ?action=me  (check current session)
// ══════════════════════════════════════════
if ($method === 'GET' && $action === 'me') {
    if (empty($_SESSION['user'])) {
        jsonRes(false, 'Not logged in.');
    }
    jsonRes(true, '', $_SESSION['user']);
}

jsonRes(false, 'Unknown action: ' . htmlspecialchars($action));