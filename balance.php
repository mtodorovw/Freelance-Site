<?php
// balance.php — зареждане на баланс (временно "ръчно", без реален PayPal flow)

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

/* POST: създай завършен депозит (тестов) и отрази в леджъра + баланса */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['amount'])) {
    $amount = (float)$_POST['amount'];
    if ($amount > 0) {
        tx($pdo, function(PDO $pdo) use ($user_id, $amount) {
            // тестов provider_payment_id (в продукция идва от PayPal capture)
            $ppid = 'TEST-' . bin2hex(random_bytes(8));

            // 1) запис в deposits (completed)
            $dep = $pdo->prepare("
                INSERT INTO deposits (user_id, provider, provider_payment_id, amount, fee, currency, status, created_at, completed_at)
                VALUES (?, 'paypal', ?, ?, 0.00, 'EUR', 'completed', NOW(), NOW())
            ");
            $dep->execute([$user_id, $ppid, $amount]);
            $deposit_id = (int)$pdo->lastInsertId();

            // 2) леджър кредит + реално увеличение на баланса
            ledger_adjust($pdo, $user_id, 'deposit', 'credit', $amount, [
                'deposit_id' => $deposit_id
            ]);
        });
    }
}

/* текущ баланс за показване */
$meStmt = $pdo->prepare("SELECT id, name, email, balance FROM users WHERE id = ?");
$meStmt->execute([$user_id]);
$me = $meStmt->fetch();
if (!$me) { session_destroy(); header('Location: login.php'); exit; }
$balance = (float)$me['balance'];
?>
<!DOCTYPE html>
<html lang="bg">
<head>
  <meta charset="UTF-8">
  <title>Баланс</title>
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
  <h2>Вашият баланс: <?php echo number_format($balance, 2, '.', ''); ?> лв</h2>

  <div class="alert alert-info mt-3">
    Това е тестово зареждане. В продукция тук ще се изпълнява PayPal плащане (order → capture),
    след което webhook ще маркира депозита като <em>completed</em>.
  </div>

  <form method="post" class="mt-3">
    <div class="row g-2 align-items-end">
      <div class="col-sm-4">
        <label for="amount" class="form-label">Сума за зареждане</label>
        <input type="number" id="amount" name="amount" class="form-control" step="0.01" min="0.01" required>
      </div>
      <div class="col-sm-auto">
        <button type="submit" class="btn btn-success">Зареди (тест)</button>
      </div>
    </div>
  </form>

  <a href="index.php" class="btn btn-secondary mt-4">Назад</a>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
