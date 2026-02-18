<?php
// admin_cases.php — управление на спорове и плащания (admin only)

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

$user_id = (int)$_SESSION['user_id'];

/* провери админ */
$adm = $pdo->prepare("SELECT id, name, email, balance, is_admin FROM users WHERE id = ?");
$adm->execute([$user_id]);
$me = $adm->fetch();
if (!$me) { session_destroy(); header('Location: login.php'); exit; }
if ((int)$me['is_admin'] !== 1) { http_response_code(403); echo "Нямате права за достъп до тази страница."; exit; }
$balance = (float)$me['balance'];

/* действия — само админ */
$goBack = function() { header("Location: admin_cases.php"); exit; };

if (isset($_GET['refund']) && ctype_digit($_GET['refund'])) {
    $case_id = (int)$_GET['refund'];

    // намери договора и ескроу
    $q = $pdo->prepare("
        SELECT c.id AS contract_id, c.employer_id, e.id AS escrow_id, e.status
        FROM cases cs
        JOIN contracts c ON c.id = cs.contract_id
        LEFT JOIN escrows e ON e.id = c.escrow_id
        WHERE cs.id = ?
    ");
    $q->execute([$case_id]);
    $row = $q->fetch();
    if ($row && (int)$row['escrow_id'] > 0 && $row['status'] === 'held') {
        escrow_refund($pdo, (int)$row['escrow_id'], (int)$row['employer_id']);
        // маркирай казуса като resolved
        $pdo->prepare("UPDATE cases SET status = 'resolved' WHERE id = ?")->execute([$case_id]);
    }
    $goBack();
}

if (isset($_GET['release']) && ctype_digit($_GET['release'])) {
    $case_id = (int)$_GET['release'];

    $q = $pdo->prepare("
        SELECT c.id AS contract_id, c.worker_id, e.id AS escrow_id, e.status
        FROM cases cs
        JOIN contracts c ON c.id = cs.contract_id
        LEFT JOIN escrows e ON e.id = c.escrow_id
        WHERE cs.id = ?
    ");
    $q->execute([$case_id]);
    $row = $q->fetch();
    if ($row && (int)$row['escrow_id'] > 0 && $row['status'] === 'held') {
        escrow_release($pdo, (int)$row['escrow_id'], (int)$row['worker_id']);
        $pdo->prepare("UPDATE cases SET status = 'resolved' WHERE id = ?")->execute([$case_id]);
    }
    $goBack();
}

/* списък отворени казуси */
$casesStmt = $pdo->query("
  SELECT cs.id,
         cs.description,
         cs.created_at,
         cs.status,
         u.name            AS submitter_name,
         c.id              AS contract_id,
         c.job_id          AS job_id,
         c.employer_id,
         c.worker_id,
         e.status          AS escrow_status
  FROM cases cs
  JOIN users u ON u.id = cs.user_id
  JOIN contracts c ON c.id = cs.contract_id
  LEFT JOIN escrows e ON e.id = c.escrow_id
  WHERE cs.status = 'open'
  ORDER BY cs.created_at DESC, cs.id DESC
");
$cases = $casesStmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="bg">
<head>
  <meta charset="UTF-8">
  <title>Админ: Спорове</title>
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

<div class="container mt-5">
  <h2 class="mb-4">Администраторски панел: Отворени спорове</h2>

  <?php if (!$cases): ?>
    <div class="alert alert-secondary">Няма отворени казуси.</div>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table table-bordered align-middle">
        <thead class="table-light">
          <tr>
            <th>ID</th>
            <th>Потребител</th>
            <th>Договор</th>
            <th>Обява</th>
            <th>Escrow</th>
            <th>Описание</th>
            <th>Дата</th>
            <th>Действия</th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($cases as $c): ?>
          <tr>
            <td>#<?php echo (int)$c['id']; ?></td>
            <td><?php echo htmlspecialchars($c['submitter_name']); ?></td>
            <td>#<?php echo (int)$c['contract_id']; ?></td>
            <td><a href="job.php?id=<?php echo (int)$c['job_id']; ?>">#<?php echo (int)$c['job_id']; ?></a></td>
            <td><?php echo htmlspecialchars($c['escrow_status'] ?? '—'); ?></td>
            <td style="max-width:400px"><?php echo nl2br(htmlspecialchars($c['description'])); ?></td>
            <td class="text-nowrap"><?php echo htmlspecialchars($c['created_at']); ?></td>
            <td class="text-nowrap">
              <?php if (($c['escrow_status'] ?? null) === 'held'): ?>
                <a class="btn btn-sm btn-danger" href="admin_cases.php?refund=<?php echo (int)$c['id']; ?>">Refund</a>
                <a class="btn btn-sm btn-success" href="admin_cases.php?release=<?php echo (int)$c['id']; ?>">Release</a>
              <?php else: ?>
                <span class="text-muted small">няма held escrow</span>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>

  <a href="index.php" class="btn btn-secondary mt-3">Назад</a>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
