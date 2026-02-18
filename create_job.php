<?php
// create_job.php — създаване на обява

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

/* текущ потребител — за баланс в навбара */
$meStmt = $pdo->prepare("SELECT id, name, email, balance, is_admin FROM users WHERE id = ?");
$meStmt->execute([$user_id]);
$me = $meStmt->fetch();
if (!$me) { session_destroy(); header('Location: login.php'); exit; }
$balance = (float)$me['balance'];

/* обработка на формата */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title       = trim((string)($_POST['title'] ?? ''));
    $description = trim((string)($_POST['description'] ?? ''));
    $budget      = (float)($_POST['budget'] ?? 0);

    if ($title === '' || $description === '' || $budget <= 0) {
        http_response_code(400);
        $error = 'Невалидни данни.';
    } else {
        $ins = $pdo->prepare("
            INSERT INTO jobs (user_id, title, description, budget, created_at)
            VALUES (?, ?, ?, ?, NOW())
        ");
        $ins->execute([$user_id, $title, $description, $budget]);

        header('Location: index.php');
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="bg">
<head>
  <meta charset="UTF-8">
  <title>Създай обява</title>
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
  <h2>Създай нова обява</h2>

  <?php if (!empty($error)): ?>
    <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
  <?php endif; ?>

  <form method="post" novalidate>
    <div class="mb-3">
      <label class="form-label">Заглавие</label>
      <input type="text" name="title" class="form-control" maxlength="200" required>
    </div>
    <div class="mb-3">
      <label class="form-label">Описание</label>
      <textarea name="description" class="form-control" rows="5" required></textarea>
    </div>
    <div class="mb-3">
      <label class="form-label">Бюджет (лв)</label>
      <input type="number" name="budget" class="form-control" step="0.01" min="0.01" required>
    </div>
    <button type="submit" class="btn btn-success">Публикувай</button>
    <a href="index.php" class="btn btn-secondary">Отказ</a>
  </form>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
