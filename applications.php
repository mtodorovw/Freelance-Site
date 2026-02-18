<?php
// applications.php — кандидатури по обява (само за собственика)

require_once __DIR__.'/db.php';
if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }

if (!isset($_SESSION['user_id'])) { header('Location: login.php'); exit; }
$user_id = (int)$_SESSION['user_id'];

$job_id = (int)($_GET['job_id'] ?? 0);
if ($job_id <= 0) { header('Location: index.php'); exit; }

/* Текущ потребител (за навбара) */
$meStmt = $pdo->prepare("SELECT id, name, email, balance, is_admin FROM users WHERE id = ?");
$meStmt->execute([$user_id]);
$me = $meStmt->fetch();
if (!$me) { session_destroy(); header('Location: login.php'); exit; }
$balance  = (float)$me['balance'];
$is_admin = ((int)$me['is_admin'] === 1);

/* Обявата + собственост */
$j = $pdo->prepare("SELECT id, user_id, title, budget FROM jobs WHERE id = ?");
$j->execute([$job_id]);
$job = $j->fetch();
if (!$job) { echo "Няма такава обява."; exit; }
if ((int)$job['user_id'] !== $user_id) { echo "Нямате достъп до тази страница."; exit; }

/* Има ли договор по обявата → заключваме наемането */
$cx = $pdo->prepare("
  SELECT id, status, payment_status
  FROM contracts
  WHERE job_id = ?
  ORDER BY id DESC
  LIMIT 1
");
$cx->execute([$job_id]);
$contract = $cx->fetch();

$hireLocked = false;
if ($contract) {
    if (
        in_array($contract['status'], ['active','completed','disputed'], true) ||
        in_array($contract['payment_status'], ['funded','released','refunded'], true)
    ) {
        $hireLocked = true;
    }
}

/* Кандидатури */
$a = $pdo->prepare("
  SELECT a.id, a.user_id, a.status, a.applied_at, u.name
  FROM applications a
  JOIN users u ON u.id = a.user_id
  WHERE a.job_id = ?
  ORDER BY a.applied_at DESC, a.id DESC
");
$a->execute([$job_id]);
$applications = $a->fetchAll();
?>
<!DOCTYPE html>
<html lang="bg">
<head>
  <meta charset="UTF-8">
  <title>Кандидатури — <?php echo htmlspecialchars($job['title']); ?></title>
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
  <h3 class="mb-1">Кандидатури за „<?php echo htmlspecialchars($job['title']); ?>“</h3>
  <p class="text-muted">Бюджет: <?php echo number_format((float)$job['budget'], 2, '.', ''); ?> лв</p>

  <?php if (count($applications) === 0): ?>
    <div class="alert alert-secondary">Няма кандидатури.</div>
  <?php else: ?>
    <ul class="list-group">
      <?php foreach ($applications as $app): ?>
        <li class="list-group-item d-flex justify-content-between align-items-center">
          <div class="d-flex align-items-center gap-2">
            <strong><?php echo htmlspecialchars($app['name']); ?></strong>
            <?php
// Показвай "unaccepted" за всички НЕ-наети, след като вече има договор по обявата
$rawStatus   = (string)$app['status'];   // values: pending | accepted | closed ...
$showStatus  = $rawStatus;

if ($rawStatus !== 'accepted' && $hireLocked) {
    $showStatus = 'unaccepted';
}
?>
<small class="text-muted">— статус: <?php echo htmlspecialchars($showStatus); ?></small>

            <a href="chat.php?user_id=<?php echo (int)$app['user_id']; ?>&job_id=<?php echo (int)$job_id; ?>"
               class="btn btn-sm btn-outline-primary ms-2">Чат</a>
          </div>

          <div class="d-flex align-items-center gap-2">
            <?php if (!$hireLocked && $app['status'] === 'pending'): ?>
              <form method="post" action="hire.php" class="d-inline">
                <input type="hidden" name="job_id" value="<?php echo (int)$job_id; ?>">
                <input type="hidden" name="worker_id" value="<?php echo (int)$app['user_id']; ?>">
                <button type="submit" class="btn btn-sm btn-success">
                  Наеми (<?php echo number_format((float)$job['budget'], 2, '.', ''); ?> лв)
                </button>
              </form>
            <?php else: ?>
              <?php
                $badge = 'secondary'; $txt = 'Затворено';
                if ($app['status'] === 'accepted') { $badge = 'success'; $txt = 'Нает'; }
                elseif ($app['status'] === 'closed') { $badge = 'secondary'; $txt = 'Затворено'; }
                elseif ($hireLocked) { $badge = 'secondary'; $txt = 'Договор наличен'; }
              ?>
              <span class="badge bg-<?php echo $badge; ?>"><?php echo $txt; ?></span>
            <?php endif; ?>
            <span class="text-muted small"><?php echo htmlspecialchars($app['applied_at']); ?></span>
          </div>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>

  <a href="job.php?id=<?php echo (int)$job_id; ?>" class="btn btn-secondary mt-3">Назад към обявата</a>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
