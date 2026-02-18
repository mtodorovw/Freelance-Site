<?php
// apply.php — кандидатстване за обява (POST само)

require_once __DIR__.'/db.php';

if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }
if (!isset($_SESSION['user_id'])) { header('Location: login.php'); exit; }
$user_id = (int)$_SESSION['user_id'];

$meStmt = $pdo->prepare("SELECT id, name, email, balance, is_admin FROM users WHERE id = ?");
$meStmt->execute([$user_id]);
$me = $meStmt->fetch();
if (!$me) { session_destroy(); header('Location: login.php'); exit; }

$balance  = (float)$me['balance'];
$is_admin = ((int)$me['is_admin'] === 1);


if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_SESSION['user_id'])) {
    header('Location: index.php'); exit;
}

$user_id = (int)$_SESSION['user_id'];
$job_id  = isset($_POST['job_id']) ? (int)$_POST['job_id'] : 0;
if ($job_id <= 0) { header('Location: index.php'); exit; }

// провери, че обявата съществува и не е твоя
$job = $pdo->prepare("SELECT id, user_id FROM jobs WHERE id = ?");
$job->execute([$job_id]);
$j = $job->fetch();
if (!$j) { header('Location: index.php'); exit; }
if ((int)$j['user_id'] === $user_id) { header("Location: job.php?id={$job_id}&applied=1"); exit; }

// провери за дублиране
$stm = $pdo->prepare("SELECT id FROM applications WHERE job_id = ? AND user_id = ?");
$stm->execute([$job_id, $user_id]);
if ($stm->fetch()) { header("Location: job.php?id={$job_id}&applied=1"); exit; }

// създай кандидатура
$ins = $pdo->prepare("INSERT INTO applications (job_id, user_id, status, applied_at) VALUES (?, ?, 'pending', NOW())");
$ins->execute([$job_id, $user_id]);

header("Location: job.php?id={$job_id}&applied=1");
exit;

