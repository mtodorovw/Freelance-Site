<?php
// messages_fetch.php — връща нови съобщения след last_id (JSON)
require_once __DIR__.'/db.php';
if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['user_id'])) { http_response_code(401); echo json_encode(['error'=>'unauthorized']); exit; }

$self_id  = (int)$_SESSION['user_id'];
$job_id   = (int)($_GET['job_id']  ?? 0);
$other_id = (int)($_GET['other_id']?? 0);
$last_id  = (int)($_GET['last_id'] ?? 0);

if ($job_id<=0 || $other_id<=0) { http_response_code(400); echo json_encode(['error'=>'bad_request']); exit; }

// валидирай, че чатът е допустим: има такава обява, и self участва
$job = $pdo->prepare("SELECT id FROM jobs WHERE id = ?");
$job->execute([$job_id]);
if (!$job->fetch()) { http_response_code(404); echo json_encode(['error'=>'job_not_found']); exit; }

// извлечи новите съобщения
$q = $pdo->prepare("
  SELECT id, sender_id, message, sent_at
  FROM messages
  WHERE job_id = ?
    AND ((sender_id = ? AND receiver_id = ?) OR (sender_id = ? AND receiver_id = ?))
    AND id > ?
  ORDER BY id ASC
  LIMIT 200
");
$q->execute([$job_id, $self_id, $other_id, $other_id, $self_id, $last_id]);
$rows = $q->fetchAll();

$maxId = $last_id;
foreach ($rows as $r) { if ((int)$r['id'] > $maxId) $maxId = (int)$r['id']; }

echo json_encode([
  'ok' => true,
  'last_id' => $maxId,
  'messages' => array_map(function($r) use ($self_id) {
    return [
      'id' => (int)$r['id'],
      'from_me' => ((int)$r['sender_id'] === $self_id),
      'message' => $r['message'],
      'sent_at' => $r['sent_at'],
    ];
  }, $rows),
]);
