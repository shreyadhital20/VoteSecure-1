<?php
require_once __DIR__ . '/config.php';

$method = $_SERVER['REQUEST_METHOD'];
$id     = isset($_GET['id']) ? (int)$_GET['id'] : null;

// GET candidates for an election
if ($method === 'GET') {
    requireAuth();
    $electionId = (int)($_GET['election_id'] ?? 0);
    if (!$electionId) jsonRes(false, 'Election ID is required.');

    $pdo  = getDB();
    $stmt = $pdo->prepare("
        SELECT c.*, COUNT(v.id) AS votes
        FROM candidates c
        LEFT JOIN votes v ON v.candidate_id = c.id
        WHERE c.election_id = ?
        GROUP BY c.id
        ORDER BY c.id ASC
    ");
    $stmt->execute([$electionId]);
    jsonRes(true, '', $stmt->fetchAll());
}

// POST add candidate (admin)
if ($method === 'POST') {
    requireAdmin();
    $body       = bodyJson();
    $electionId = (int)($body['election_id'] ?? 0);
    $name       = trim($body['full_name']    ?? '');
    $party      = trim($body['party']        ?? '');
    $symbol     = trim($body['symbol']       ?? 'Sun');
    $district   = trim($body['district']     ?? '');
    $bio        = trim($body['bio']          ?? '');

    if (!$electionId || !$name || !$party) jsonRes(false, 'Election, name and party are required.');

    $pdo = getDB();
    $ins = $pdo->prepare("INSERT INTO candidates (election_id, full_name, party, symbol, district, bio) VALUES (?,?,?,?,?,?)");
    $ins->execute([$electionId, $name, $party, $symbol, $district, $bio]);
    jsonRes(true, 'Candidate added successfully!', ['id' => (int)$pdo->lastInsertId()]);
}

// PUT update candidate (admin)
if ($method === 'PUT' && $id) {
    requireAdmin();
    $body     = bodyJson();
    $name     = trim($body['full_name'] ?? '');
    $party    = trim($body['party']     ?? '');
    $symbol   = trim($body['symbol']    ?? 'Sun');
    $district = trim($body['district']  ?? '');
    $bio      = trim($body['bio']       ?? '');

    if (!$name || !$party) jsonRes(false, 'Name and party are required.');

    $pdo = getDB();
    $upd = $pdo->prepare("UPDATE candidates SET full_name=?, party=?, symbol=?, district=?, bio=? WHERE id=?");
    $upd->execute([$name, $party, $symbol, $district, $bio, $id]);
    jsonRes(true, 'Candidate updated successfully!');
}

// DELETE candidate (admin)
if ($method === 'DELETE' && $id) {
    requireAdmin();
    $pdo = getDB();
    $pdo->prepare("DELETE FROM candidates WHERE id = ?")->execute([$id]);
    jsonRes(true, 'Candidate deleted successfully!');
}

jsonRes(false, 'Unknown request.');