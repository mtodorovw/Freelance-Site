<?php
// complete.php — потвърждение, отмяна, спор, рефънд (POST)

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

if (!isset($_SESSION['user_id'])) { header('Location: login.php'); exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location: index.php'); exit; }

$user_id     = (int)$_SESSION['user_id'];
$contract_id = (int)($_POST['contract_id'] ?? 0);
$action      = (string)($_POST['action'] ?? '');

if ($contract_id <= 0) { http_response_code(400); echo 'Invalid contract'; exit; }
if (!in_array($action, ['confirm','unconfirm','dispute'], true)) { http_response_code(400); echo 'Invalid action'; exit; }

$qc = $pdo->prepare("
  SELECT c.*, e.id AS escrow_id, e.status AS escrow_status
  FROM contracts c
  LEFT JOIN escrows e ON e.id = c.escrow_id
  WHERE c.id = ?
");
$qc->execute([$contract_id]);
$contract = $qc->fetch();
if (!$contract) { http_response_code(404); echo 'Contract not found'; exit; }

$isEmployer = ((int)$contract['employer_id'] === $user_id);
$isWorker   = ((int)$contract['worker_id']   === $user_id);
if (!$isEmployer && !$isWorker) { http_response_code(403); echo 'Forbidden'; exit; }

try {
    switch ($action) {
        case 'confirm':
            if ($isEmployer) {
                $pdo->prepare("UPDATE contracts SET employer_confirmed = 1 WHERE id = ?")->execute([$contract_id]);
            } else {
                $pdo->prepare("UPDATE contracts SET worker_confirmed = 1 WHERE id = ?")->execute([$contract_id]);
            }
            $q2 = $pdo->prepare("SELECT employer_confirmed, worker_confirmed, escrow_id FROM contracts WHERE id = ?");
            $q2->execute([$contract_id]);
            $flags = $q2->fetch();

            if ((int)$flags['employer_confirmed'] === 1 && (int)$flags['worker_confirmed'] === 1) {
                if (!empty($flags['escrow_id'])) {
                    $qe = $pdo->prepare("SELECT status FROM escrows WHERE id = ?");
                    $qe->execute([(int)$flags['escrow_id']]);
                    $es = $qe->fetchColumn();
                    if ($es === 'held') {
                        escrow_release($pdo, (int)$flags['escrow_id'], (int)$contract['worker_id']);
                    }
                }
            }
            header("Location: job.php?id=".(int)$contract['job_id']."&confirmed=1");
            exit;

        case 'unconfirm':
            // позволена само докато ескроу е held
            if (!empty($contract['escrow_id'])) {
                $qe = $pdo->prepare("SELECT status FROM escrows WHERE id = ?");
                $qe->execute([(int)$contract['escrow_id']]);
                $es = $qe->fetchColumn();
                if ($es !== 'held') { throw new RuntimeException('Cannot unconfirm after payout/refund'); }
            }
            if ($isEmployer) {
                $pdo->prepare("UPDATE contracts SET employer_confirmed = 0 WHERE id = ?")->execute([$contract_id]);
            } else {
                $pdo->prepare("UPDATE contracts SET worker_confirmed = 0 WHERE id = ?")->execute([$contract_id]);
            }
            header("Location: job.php?id=".(int)$contract['job_id']."&unconfirmed=1");
            exit;

        case 'dispute':
            $pdo->prepare("INSERT INTO cases (contract_id, user_id, description, status) VALUES (?, ?, ?, 'open')")
                ->execute([$contract_id, $user_id, 'Dispute raised']);
            $case_id = (int)$pdo->lastInsertId();
            header("Location: job.php?id=".(int)$contract['job_id']."&dispute=1&case_id=".$case_id);
            exit;


        case 'refund':
            if (!$isEmployer) { throw new RuntimeException('Only employer can refund'); }
            if (empty($contract['escrow_id'])) { throw new RuntimeException('No escrow'); }
            if ($contract['escrow_status'] !== 'held') { throw new RuntimeException('Escrow not in held state'); }
            escrow_refund($pdo, (int)$contract['escrow_id'], (int)$contract['employer_id']);
            header("Location: job.php?id=".(int)$contract['job_id']."&refunded=1");
            exit;
    }
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    http_response_code(400);
    echo 'Error: '.$e->getMessage();
    exit;
}
