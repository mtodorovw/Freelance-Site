<?php
// messages_send.php — изпраща съобщение (JSON отговор)
require_once __DIR__.'/db.php';
if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['user_id'])) { http_response_code(401); echo json_encode(['error'=>'unauthorized']); exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); echo json_encode(['error'=>'method_not_allowed']); exit; }

$self_id  = (int)$_SESSION['user_id'];
$job_id   = (int)($_POST['job_id']  ?? 0);
$other_id = (int)($_POST['other_id']?? 0);
$msg      = trim((string)($_POST['message'] ?? ''));

if ($job_id<=0 || $other_id<=0 || $msg==='') { http_response_code(400); echo json_encode(['error'=>'bad_request']); exit; }
if (mb_strlen($msg) > 2000) { http_response_code(400); echo json_encode(['error'=>'too_long']); exit; }

// валидирай, че обявата съществува
$job = $pdo->prepare("SELECT id FROM jobs WHERE id = ?");
$job->execute([$job_id]);
if (!$job->fetch()) { http_response_code(404); echo json_encode(['error'=>'job_not_found']); exit; }

// запиши съобщението
$ins = $pdo->prepare("INSERT INTO messages (sender_id, receiver_id, job_id, message, sent_at) VALUES (?, ?, ?, ?, NOW())");
$ins->execute([$self_id, $other_id, $job_id, $msg]);
$id = (int)$pdo->lastInsertId();

echo json_encode(['ok'=>true, 'id'=>$id]);
