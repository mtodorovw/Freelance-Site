<?php
// my_jobs.php — всички обяви, публикувани от текущия потребител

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

// мои обяви + брояч кандидатури + активен договор (ако има)
$q = $pdo->prepare("
  SELECT
    j.id,
    j.title,
    j.budget,
    j.created_at,
    (SELECT COUNT(*) FROM applications a WHERE a.job_id = j.id) AS apps_count,
    (SELECT id FROM contracts c WHERE c.job_id = j.id AND c.status = 'active' ORDER BY c.id DESC LIMIT 1) AS active_contract_id,
    (SELECT payment_status FROM contracts c WHERE c.job_id = j.id ORDER BY c.id DESC LIMIT 1) AS last_payment_status
  FROM jobs j
  WHERE j.user_id = ?
  ORDER BY j.created_at DESC, j.id DESC
");
$q->execute([$uid]);
$rows = $q->fetchAll();
?>
<!DOCTYPE html>
<html lang="bg">
<head>
  <meta charset="UTF-8">
  <title>Моите обяви</title>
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

  <!-- Админ (само за администратори) -->
  <?php if (!empty($is_admin)): ?>
    <li class="nav-item">
      <a class="nav-link" href="admin_cases.php">Админ</a>
    </li>
  <?php endif; ?>

  <li class="nav-item"><a class="nav-link" href="profile.php">Профил</a></li>

  <!-- Изход -->
  <li class="nav-item">
    <a class="nav-link" href="logout.php">Изход</a>
  </li>
</ul>

    </div>
  </div>
</nav>

<div class="container mt-4">
  <h2 class="mb-3">Моите обяви</h2>

  <?php if (!$rows): ?>
    <div class="alert alert-secondary">Нямате публикувани обяви.</div>
  <?php else: ?>
    <div class="list-group">
      <?php foreach ($rows as $r): ?>
        <?php
          $active = !empty($r['active_contract_id']);
          $statusBadge = $active
            ? '<span class="badge bg-warning text-dark">Има активен договор</span>'
            : '<span class="badge bg-success">Свободна</span>';
          if (!$active && $r['last_payment_status']) {
            // показва последен платежен статус за контекст (released/refunded/…)
            $statusBadge = '<span class="badge bg-secondary">'.htmlspecialchars($r['last_payment_status']).'</span>';
          }
        ?>
        <div class="list-group-item">
          <div class="d-flex w-100 justify-content-between">
            <h5 class="mb-1"><?php echo htmlspecialchars($r['title']); ?></h5>
            <small class="text-muted"><?php echo htmlspecialchars($r['created_at']); ?></small>
          </div>
          <p class="mb-1">
            Бюджет: <strong><?php echo number_format((float)$r['budget'], 2, '.', ''); ?> лв</strong> ·
            Кандидатури: <strong><?php echo (int)$r['apps_count']; ?></strong> ·
            Статус: <?php echo $statusBadge; ?>
          </p>
          <div class="d-flex gap-2">
            <a class="btn btn-sm btn-primary" href="job.php?id=<?php echo (int)$r['id']; ?>">Към обявата</a>
            <a class="btn btn-sm btn-outline-primary" href="applications.php?job_id=<?php echo (int)$r['id']; ?>">Виж кандидатурите</a>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
