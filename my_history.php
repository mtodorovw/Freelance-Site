<?php
// my_history.php — история на договорите (и като изпълнител, и като работодател)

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

$uid = (int)$_SESSION['user_id'];

// баланс за навбара
$meStmt = $pdo->prepare("SELECT balance FROM users WHERE id = ?");
$meStmt->execute([$uid]);
$balance = (float)$meStmt->fetchColumn();

// вземи история: договори, които НЕ са активни
$q = $pdo->prepare("
  SELECT
    c.id                AS contract_id,
    c.status,
    c.payment_status,
    c.amount,
    c.employer_id,
    c.worker_id,
    c.employer_confirmed,
    c.worker_confirmed,
    j.id                AS job_id,
    j.title             AS job_title,
    ue.name             AS employer_name,
    uw.name             AS worker_name
  FROM contracts c
  JOIN jobs   j  ON j.id = c.job_id
  JOIN users  ue ON ue.id = c.employer_id
  JOIN users  uw ON uw.id = c.worker_id
  WHERE (c.worker_id = ? OR c.employer_id = ?)
    AND c.status IN ('completed','cancelled')
  ORDER BY c.id DESC
");
$q->execute([$uid, $uid]);
$rows = $q->fetchAll();
?>
<!DOCTYPE html>
<html lang="bg">
<head>
  <meta charset="UTF-8">
  <title>История на обявите</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
  <style>.navbar .nav-link.balance{pointer-events:none;cursor:default;text-decoration:none;}</style>
</head>
<body class="bg-light">

<nav class="navbar navbar-expand-lg navbar-dark bg-dark">
  <div class="container">
    <a class="navbar-brand" href="index.php">Работа+</a>

    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#nav"
            aria-controls="nav" aria-expanded="false" aria-label="Toggle navigation">
      <span class="navbar-toggler-icon"></span>
    </button>

    <div class="collapse navbar-collapse" id="nav">
      <ul class="navbar-nav ms-auto align-items-center">
  <!-- Баланс (не-кликваем) -->
  <li class="nav-item">
    <span class="nav-link balance pe-3">Баланс: <?php echo number_format($balance, 2, '.', ''); ?> лв</span>
  </li>

  <!-- Съобщения -->
  <li class="nav-item">
    <a class="nav-link" href="messages.php">Съобщения</a>
  </li>

  <!-- Dropdown: Обяви -->
  <li class="nav-item dropdown">
    <a class="nav-link dropdown-toggle" href="#" id="jobsDropdown" role="button"
       data-bs-toggle="dropdown" aria-expanded="false">
      Обяви
    </a>
    <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="jobsDropdown">
      <li><a class="dropdown-item" href="my_active.php">Активни обяви</a></li>
      <li><a class="dropdown-item" href="my_jobs.php">Моите обяви</a></li>
      <li><a class="dropdown-item" href="my_history.php">История</a></li>
      <li><hr class="dropdown-divider"></li>
      <li><a class="dropdown-item" href="create_job.php">Нова обява</a></li>
    </ul>
  </li>

  <li class="nav-item"><a class="nav-link" href="profile.php">Профил</a></li>

  <!-- Админ (само за администратори) -->
  <?php if (!empty($is_admin)): ?>
    <li class="nav-item">
      <a class="nav-link" href="admin_cases.php">Админ</a>
    </li>
  <?php endif; ?>

  <!-- Изход -->
  <li class="nav-item">
    <a class="nav-link" href="logout.php">Изход</a>
  </li>
</ul>

    </div>
  </div>
</nav>

<div class="container mt-4">
  <h2 class="mb-3">История на обявите</h2>

  <?php if (!$rows): ?>
    <div class="alert alert-secondary">Все още няма приключени или отменени договори.</div>
  <?php else: ?>
    <div class="list-group">
      <?php foreach ($rows as $r): ?>
        <?php
          $isWorker = ((int)$r['worker_id'] === $uid);
          $counterpartyName = $isWorker ? $r['employer_name'] : $r['worker_name'];
          $outcome = ($r['status'] === 'completed') ? 'Изплатено'
                   : (($r['status'] === 'cancelled') ? 'Рефънд' : $r['status']);
        ?>
        <div class="list-group-item">
          <div class="d-flex w-100 justify-content-between">
            <h5 class="mb-1"><?php echo htmlspecialchars($r['job_title']); ?></h5>
            <small class="text-muted">Договор #<?php echo (int)$r['contract_id']; ?></small>
          </div>
          <p class="mb-1">
            Роля: <?php echo $isWorker ? 'Изпълнител' : 'Работодател'; ?> ·
            Отсреща: <strong><?php echo htmlspecialchars($counterpartyName); ?></strong><br>
            Сума: <strong><?php echo number_format((float)$r['amount'], 2, '.', ''); ?> лв</strong><br>
            Резултат: <strong><?php echo htmlspecialchars($outcome); ?></strong>
            (плащане: <?php echo htmlspecialchars($r['payment_status']); ?>)
          </p>
          <div class="d-flex gap-2">
            <a class="btn btn-sm btn-outline-primary" href="job.php?id=<?php echo (int)$r['job_id']; ?>">Към обявата</a>
            <a class="btn btn-sm btn-outline-secondary"
               href="chat.php?user_id=<?php echo $isWorker ? (int)$r['employer_id'] : (int)$r['worker_id']; ?>&job_id=<?php echo (int)$r['job_id']; ?>">
              Виж чата
            </a>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
