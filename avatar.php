<?php
require_once __DIR__.'/db.php';

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) { http_response_code(404); exit; }

$stmt = $pdo->prepare("SELECT avatar_blob, avatar_mime FROM users WHERE id = ?");
$stmt->execute([$id]);
$row = $stmt->fetch();

if (!$row || empty($row['avatar_blob']) || empty($row['avatar_mime'])) {
  http_response_code(404);
  exit;
}

header('Content-Type: '.$row['avatar_mime']);
header('Content-Length: '.strlen($row['avatar_blob']));
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

echo $row['avatar_blob'];
