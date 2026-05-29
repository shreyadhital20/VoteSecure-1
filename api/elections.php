<?php
require_once __DIR__ . '/config.php';

$method = $_SERVER['REQUEST_METHOD'];
$id     = isset($_GET['id']) ? (int)$_GET['id'] : null;

// GET all elections
if ($method === 'GET' && !$id) {
    requireAuth();
    $pdo = getDB();

    $pdo->exec("UPDATE elections SET status='active'
                WHERE start_date <= CURDATE() AND end_date >= CURDATE() AND status='upcoming'");
    $pdo->exec("UPDATE elections SET status='closed'
                WHERE end_date < CURDATE() AND status != 'closed'");

    $stmt = $pdo->query("
        SELECT e.*,
               COUNT(DISTINCT c.id) AS candidate_count,
               COUNT(DISTINCT v.id) AS total_votes
        FROM elections e
        LEFT JOIN candidates c ON c.election_id = e.id
        LEFT JOIN votes      v ON v.election_id = e.id
        GROUP BY e.id
        ORDER BY e.created_at DESC
    ");
    jsonRes(true, '', $stmt->fetchAll());
}

// GET single election with candidates + my_vote
if ($method === 'GET' && $id) {
    $user = requireAuth();
    $pdo  = getDB();

    $eStmt = $pdo->prepare("SELECT * FROM elections WHERE id = ?");
    $eStmt->execute([$id]);
    $election = $eStmt->fetch();
    if (!$election) jsonRes(false, 'Election not found.');

    $cStmt = $pdo->prepare("
        SELECT c.*, COUNT(v.id) AS votes
        FROM candidates c
        LEFT JOIN votes v ON v.candidate_id = c.id
        WHERE c.election_id = ?
        GROUP BY c.id
        ORDER BY c.id ASC
    ");
    $cStmt->execute([$id]);
    $election['candidates'] = $cStmt->fetchAll();

    $vStmt = $pdo->prepare("SELECT candidate_id FROM votes WHERE user_id = ? AND election_id = ?");
    $vStmt->execute([$user['id'], $id]);
    $myVote = $vStmt->fetchColumn();
    $election['my_vote'] = $myVote ? (int)$myVote : null;

    jsonRes(true, '', $election);
}

// POST create election (admin)
if ($method === 'POST') {
    $admin = requireAdmin();
    $body  = bodyJson();

    $title  = trim($body['title']       ?? '');
    $desc   = trim($body['description'] ?? '');
    $start  = $body['start_date']       ?? '';
    $end    = $body['end_date']         ?? '';
    $cands  = $body['candidates']       ?? [];

    if (!$title || !$start || !$end) jsonRes(false, 'Title, start date and end date are required.');
    if (strtotime($end) <= strtotime($start)) jsonRes(false, 'End date must be after start date.');

    $now    = date('Y-m-d');
    $status = $start > $now ? 'upcoming' : ($end < $now ? 'closed' : 'active');

    $pdo = getDB();
    $ins = $pdo->prepare("INSERT INTO elections (title, description, start_date, end_date, status, created_by) VALUES (?,?,?,?,?,?)");
    $ins->execute([$title, $desc, $start, $end, $status, $admin['id']]);
    $eid = (int)$pdo->lastInsertId();

    if (!empty($cands)) {
        $cIns = $pdo->prepare("INSERT INTO candidates (election_id, full_name, party, symbol, district) VALUES (?,?,?,?,?)");
        foreach ($cands as $c) {
            if (empty(trim($c['full_name'] ?? ''))) continue;
            $cIns->execute([$eid, trim($c['full_name']), trim($c['party'] ?? ''), trim($c['symbol'] ?? 'Sun'), trim($c['district'] ?? '')]);
        }
    }

    jsonRes(true, 'Election created successfully!', ['id' => $eid]);
}

// PUT update election (admin)
if ($method === 'PUT' && $id) {
    requireAdmin();
    $body  = bodyJson();
    $title = trim($body['title']       ?? '');
    $desc  = trim($body['description'] ?? '');
    $start = $body['start_date']       ?? '';
    $end   = $body['end_date']         ?? '';

    if (!$title || !$start || !$end) jsonRes(false, 'Title, start date and end date are required.');

    $now    = date('Y-m-d');
    $status = $start > $now ? 'upcoming' : ($end < $now ? 'closed' : 'active');

    $pdo = getDB();
    $upd = $pdo->prepare("UPDATE elections SET title=?, description=?, start_date=?, end_date=?, status=? WHERE id=?");
    $upd->execute([$title, $desc, $start, $end, $status, $id]);

    $cands = $body['candidates'] ?? null;
    if ($cands !== null) {
        $pdo->prepare("DELETE FROM votes WHERE election_id = ?")->execute([$id]);
        $pdo->prepare("DELETE FROM candidates WHERE election_id = ?")->execute([$id]);
        $cIns = $pdo->prepare("INSERT INTO candidates (election_id, full_name, party, symbol, district) VALUES (?,?,?,?,?)");
        foreach ($cands as $c) {
            if (empty(trim($c['full_name'] ?? ''))) continue;
            $cIns->execute([$id, trim($c['full_name']), trim($c['party'] ?? ''), trim($c['symbol'] ?? 'Sun'), trim($c['district'] ?? '')]);
        }
    }

    jsonRes(true, 'Election updated successfully!');
}

// DELETE election (admin)
if ($method === 'DELETE' && $id) {
    requireAdmin();
    $pdo = getDB();
    $pdo->prepare("DELETE FROM elections WHERE id = ?")->execute([$id]);
    jsonRes(true, 'Election deleted successfully!');
}

jsonRes(false, 'Unknown request.');