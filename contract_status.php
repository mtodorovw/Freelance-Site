<?php
// contract_status.php — JSON снимка на статуса на договора за дадена обява
require_once __DIR__.'/db.php';
if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['user_id'])) { http_response_code(401); echo json_encode(['ok'=>false]); exit; }

$job_id      = (int)($_GET['job_id'] ?? 0);
$contract_id = (int)($_GET['contract_id'] ?? 0);

if ($job_id <= 0) { echo json_encode(['ok'=>false]); exit; }

try {
    if ($contract_id > 0) {
        $q = $pdo->prepare("SELECT * FROM contracts WHERE id = ? LIMIT 1");
        $q->execute([$contract_id]);
    } else {
        $q = $pdo->prepare("SELECT * FROM contracts WHERE job_id = ? ORDER BY id DESC LIMIT 1");
        $q->execute([$job_id]);
    }
    $c = $q->fetch();
    if (!$c) { echo json_encode(['ok'=>true, 'exists'=>false, 'sig'=>'none']); exit; }

    $esc = null;
    if (!empty($c['escrow_id'])) {
        $qe = $pdo->prepare("SELECT status FROM escrows WHERE id = ?");
        $qe->execute([(int)$c['escrow_id']]);
        $esc = $qe->fetchColumn();
    }

    $payload = [
        'cid' => (int)$c['id'],
        'status' => (string)$c['status'],
        'payment' => (string)$c['payment_status'],
        'emp' => (int)$c['employer_confirmed'],
        'wor' => (int)$c['worker_confirmed'],
        'esc' => (string)($esc ?? ''),
        'amt' => (float)$c['amount'],
    ];
    $sig = hash('sha1', json_encode($payload));

    echo json_encode([
        'ok' => true,
        'exists' => true,
        'sig' => $sig,
        'data' => $payload,
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok'=>false]);
}
