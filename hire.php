<?php
// hire.php — създава договор и задържа сумата; затваря останалите кандидатури

require_once __DIR__.'/db.php';
if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }

if (!isset($_SESSION['user_id'])) { header('Location: login.php'); exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location: index.php'); exit; }

$employer_id = (int)$_SESSION['user_id'];
$job_id      = (int)($_POST['job_id']    ?? 0);
$worker_id   = (int)($_POST['worker_id'] ?? 0);

$fail = function(string $msg) use ($job_id) {
    header("Location: job.php?id={$job_id}&error=".urlencode($msg));
    exit;
};

if ($job_id <= 0 || $worker_id <= 0) $fail('Invalid input');
if ($worker_id === $employer_id)     $fail('Cannot hire yourself');

try {
    $pdo->beginTransaction();

    // 1) Обявата и собствеността (lock)
    $j = $pdo->prepare("SELECT id, user_id, budget FROM jobs WHERE id = ? FOR UPDATE");
    $j->execute([$job_id]);
    $job = $j->fetch();
    if (!$job) { throw new RuntimeException('Job not found'); }
    if ((int)$job['user_id'] !== $employer_id) { throw new RuntimeException('Not your job'); }

    $amount = (float)$job['budget']; // сума = бюджет на обявата

    // 2) Забрана за втори договор по същата обява (какъвто и да е)
    $cx = $pdo->prepare("SELECT id FROM contracts WHERE job_id = ? LIMIT 1");
    $cx->execute([$job_id]);
    if ($cx->fetch()) { throw new RuntimeException('A contract already exists for this job'); }

    // 3) Съществува ли работникът
    $w = $pdo->prepare("SELECT id FROM users WHERE id = ? FOR UPDATE");
    $w->execute([$worker_id]);
    if (!$w->fetch()) { throw new RuntimeException('Worker not found'); }

    // 4) Проверка на баланса на работодателя (lock)
    $b = $pdo->prepare("SELECT balance FROM users WHERE id = ? FOR UPDATE");
    $b->execute([$employer_id]);
    $bal = (float)$b->fetchColumn();
    if ($bal < $amount) { throw new RuntimeException('Insufficient funds'); }

    // 5) Създай договор (ще стане funded след escrow_hold)
    $ins = $pdo->prepare("
        INSERT INTO contracts (job_id, employer_id, worker_id, amount, status, employer_confirmed, worker_confirmed, payment_status)
        VALUES (?, ?, ?, ?, 'active', 0, 0, 'unfunded')
    ");
    $ins->execute([$job_id, $employer_id, $worker_id, $amount]);
    $contract_id = (int)$pdo->lastInsertId();

    // 6) Задържане на сумата (atomic вътре в текущата транзакция)
    escrow_hold($pdo, $contract_id, $employer_id, $amount);

    // 7) Маркирай кандидатурите: наетият = accepted, всички други = closed
    $pdo->prepare("
      UPDATE applications
      SET status = CASE WHEN user_id = ? THEN 'accepted' ELSE 'closed' END
      WHERE job_id = ?
    ")->execute([$worker_id, $job_id]);

    $pdo->commit();

    header("Location: job.php?id={$job_id}&hired=1");
    exit;
} catch (Throwable $e) {
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
    $fail($e->getMessage());
}
