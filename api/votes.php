<?php
require_once __DIR__ . '/config.php';

$method = $_SERVER['REQUEST_METHOD'];

// POST - cast a vote
if ($method === 'POST') {
    $user = requireAuth();
    $body = bodyJson();

    $electionId  = (int)($body['election_id']  ?? 0);
    $candidateId = (int)($body['candidate_id'] ?? 0);

    if (!$electionId || !$candidateId) jsonRes(false, 'Election and candidate ID are required.');

    $pdo = getDB();

    // Check election is active
    $eStmt = $pdo->prepare("SELECT id FROM elections WHERE id = ? AND status = 'active'");
    $eStmt->execute([$electionId]);
    if (!$eStmt->fetch()) jsonRes(false, 'This election is not currently active.');

    // Check candidate belongs to election
    $cStmt = $pdo->prepare("SELECT id FROM candidates WHERE id = ? AND election_id = ?");
    $cStmt->execute([$candidateId, $electionId]);
    if (!$cStmt->fetch()) jsonRes(false, 'Invalid candidate.');

    // Check already voted
    $vChk = $pdo->prepare("SELECT id FROM votes WHERE user_id = ? AND election_id = ?");
    $vChk->execute([$user['id'], $electionId]);
    if ($vChk->fetch()) jsonRes(false, 'You have already voted in this election.');

    // Cast vote
    $ins = $pdo->prepare("INSERT INTO votes (user_id, election_id, candidate_id) VALUES (?,?,?)");
    $ins->execute([$user['id'], $electionId, $candidateId]);

    jsonRes(true, 'Vote cast successfully! Thank you.', ['vote_id' => (int)$pdo->lastInsertId()]);
}

// GET - results for an election
if ($method === 'GET') {
    requireAuth();
    $electionId = (int)($_GET['election_id'] ?? 0);
    if (!$electionId) jsonRes(false, 'Election ID is required.');

    $pdo  = getDB();
    $stmt = $pdo->prepare("
        SELECT c.id, c.full_name, c.party, c.symbol, c.district,
               COUNT(v.id) AS votes
        FROM candidates c
        LEFT JOIN votes v ON v.candidate_id = c.id AND v.election_id = ?
        WHERE c.election_id = ?
        GROUP BY c.id
        ORDER BY votes DESC
    ");
    $stmt->execute([$electionId, $electionId]);
    $results = $stmt->fetchAll();

    $total = array_sum(array_column($results, 'votes'));
    foreach ($results as &$r) {
        $r['votes']      = (int)$r['votes'];
        $r['percentage'] = $total > 0 ? round($r['votes'] / $total * 100, 1) : 0;
    }

    jsonRes(true, '', ['candidates' => $results, 'total_votes' => (int)$total]);
}

jsonRes(false, 'Unknown request.');