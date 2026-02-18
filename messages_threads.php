<?php
// messages_threads.php — JSON feed с нишките за текущия потребител
require_once __DIR__.'/db.php';
if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['user_id'])) { http_response_code(401); echo json_encode(['error'=>'unauthorized']); exit; }
$user_id = (int)$_SESSION['user_id'];

try {
  $q = $pdo->prepare("
    SELECT
      m.job_id,
      CASE WHEN m.sender_id = ? THEN m.receiver_id ELSE m.sender_id END AS other_id,
      u.name  AS other_name,
      j.title AS job_title,
      MAX(m.sent_at) AS last_time,
      SUBSTRING_INDEX(MAX(CONCAT(m.sent_at, '|', m.message)), '|', -1) AS last_msg
    FROM messages m
    JOIN jobs  j ON j.id = m.job_id
    JOIN users u ON u.id = CASE WHEN m.sender_id = ? THEN m.receiver_id ELSE m.sender_id END
    WHERE m.sender_id = ? OR m.receiver_id = ?
    GROUP BY m.job_id, other_id, other_name, job_title
    ORDER BY last_time DESC
  ");
  $q->execute([$user_id, $user_id, $user_id, $user_id]);
  $rows = $q->fetchAll();

  echo json_encode([
    'ok' => true,
    'threads' => array_map(function($r){
      return [
        'job_id'     => (int)$r['job_id'],
        'other_id'   => (int)$r['other_id'],
        'other_name' => (string)$r['other_name'],
        'job_title'  => (string)$r['job_title'],
        'last_time'  => (string)$r['last_time'],
        'last_msg'   => (string)$r['last_msg'],
      ];
    }, $rows),
  ]);
} catch (Throwable $e) {
  http_response_code(500);
  echo json_encode(['ok'=>false, 'error'=>'server']);
}
