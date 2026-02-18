<?php
// job.php — детайли на обява + кандидатстване + договор/потвърждения (realtime)

require_once __DIR__.'/db.php';
if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }

if (!isset($_GET['id'])) { header('Location: index.php'); exit; }
$job_id = (int)$_GET['id'];

if (!isset($_SESSION['user_id'])) { header('Location: login.php'); exit; }
$user_id = (int)$_SESSION['user_id'];

/* Текущ потребител (за навбара) */
$meStmt = $pdo->prepare("SELECT id, name, email, balance, is_admin FROM users WHERE id = ?");
$meStmt->execute([$user_id]);
$me = $meStmt->fetch();
if (!$me) { session_destroy(); header('Location: login.php'); exit; }
$balance  = (float)$me['balance'];
$is_admin = ((int)$me['is_admin'] === 1);

/* Обявата */
$stmt = $pdo->prepare("SELECT j.*, u.name AS owner FROM jobs j JOIN users u ON j.user_id = u.id WHERE j.id = ?");
$stmt->execute([$job_id]);
$job = $stmt->fetch();
if (!$job) { echo "Обявата не е намерена."; exit; }
$isOwner = ((int)$job['user_id'] === $user_id);

/* Има ли изобщо договор по тази обява (за да скрием „Кандидатствай“ за всички) */
$hasContractStmt = $pdo->prepare("SELECT COUNT(*) FROM contracts WHERE job_id = ?");
$hasContractStmt->execute([$job_id]);
$hasContract = ((int)$hasContractStmt->fetchColumn() > 0);

/* Брой кандидатури (за бутона при собственика) */
$appCountStmt = $pdo->prepare("SELECT COUNT(*) FROM applications WHERE job_id = ?");
$appCountStmt->execute([$job_id]);
$appCount = (int)$appCountStmt->fetchColumn();

/* Договор, в който УЧАСТВА текущият потребител по тази обява */
$contractQ = $pdo->prepare("
  SELECT *
  FROM contracts
  WHERE job_id = ?
    AND (employer_id = ? OR worker_id = ?)
  ORDER BY id DESC
  LIMIT 1
");
$contractQ->execute([$job_id, $user_id, $user_id]);
$contract = $contractQ->fetch();

/* Escrow статус (ако има) */
$escrowStatus = null;
if ($contract && !empty($contract['escrow_id'])) {
    $qe = $pdo->prepare("SELECT status FROM escrows WHERE id = ?");
    $qe->execute([(int)$contract['escrow_id']]);
    $escrowStatus = $qe->fetchColumn() ?: null;
}

/* Кандидатствал ли е текущият user за тази обява */
$hasAppliedStmt = $pdo->prepare("SELECT id FROM applications WHERE job_id = ? AND user_id = ? LIMIT 1");
$hasAppliedStmt->execute([$job_id, $user_id]);
$hasApplied = (bool)$hasAppliedStmt->fetch();

/* Сигнатура за JS-poll (ако има договор) */
$sig = null;
if ($contract) {
    $signature_data = [
        'cid'    => (int)$contract['id'],
        'status' => (string)$contract['status'],
        'payment'=> (string)$contract['payment_status'],
        'emp'    => (int)$contract['employer_confirmed'],
        'wor'    => (int)$contract['worker_confirmed'],
        'esc'    => (string)($escrowStatus ?? ''),
        'amt'    => (float)$contract['amount'],
    ];
    $sig = hash('sha1', json_encode($signature_data));
}
?>
<!DOCTYPE html>
<html lang="bg">
<head>
  <meta charset="UTF-8">
  <title><?php echo htmlspecialchars($job['title']); ?></title>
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

  <?php if (isset($_GET['hired'])): ?>
    <div class="alert alert-success">Кандидатът е нает и сумата е задържана.</div>
  <?php endif; ?>
  <?php if (isset($_GET['dispute'])): ?>
    <div class="alert alert-warning">Спорът е отворен. Администратор ще го прегледа. Case: <?php echo (int)($_GET['case_id'] ?? 0); ?></div>
  <?php endif; ?>
  <?php if (isset($_GET['error'])): ?>
    <div class="alert alert-danger"><?php echo htmlspecialchars($_GET['error']); ?></div>
  <?php endif; ?>

  <h2 class="mb-1"><?php echo htmlspecialchars($job['title']); ?></h2>
  <p class="text-muted mb-3">Публикувана от: <?php echo htmlspecialchars($job['owner']); ?></p>
  <p><?php echo nl2br(htmlspecialchars($job['description'])); ?></p>
  <p><strong>Бюджет:</strong> <?php echo number_format((float)$job['budget'], 2, '.', ''); ?> лв</p>

  <?php if (!$isOwner): ?>
    <?php $imSelectedWorker = $contract && ((int)$contract['worker_id'] === $user_id); ?>

    <?php if (!$hasContract): ?>
      <?php if ($hasApplied || isset($_GET['applied'])): ?>
        <div class="alert alert-success d-flex justify-content-between align-items-center">
          <span class="me-3">Кандидатурата е изпратена.</span>
          <div class="d-flex gap-2">
            <a href="index.php" class="btn btn-sm btn-outline-secondary">Назад</a>
            <a href="chat.php?user_id=<?php echo (int)$job['user_id']; ?>&job_id=<?php echo (int)$job_id; ?>"
               class="btn btn-sm btn-primary">Чат с работодателя</a>
          </div>
        </div>
      <?php else: ?>
        <form id="applyForm" method="post" action="apply.php" class="mb-2">
          <input type="hidden" name="job_id" value="<?php echo (int)$job['id']; ?>">
          <button id="applyBtn" type="submit" class="btn btn-primary">Кандидатствай</button>
        </form>
        <script>
          (function(){
            const f = document.getElementById('applyForm');
            const b = document.getElementById('applyBtn');
            if (!f || !b) return;
            f.addEventListener('submit', function(){
              b.disabled = true;
              b.textContent = 'Изпраща се...';
            });
          })();
        </script>
      <?php endif; ?>
    <?php elseif (!$imSelectedWorker): ?>
      <div class="alert alert-secondary">По тази обява вече е избран кандидат.</div>
    <?php endif; ?>

    <?php if (!($hasApplied || isset($_GET['applied']))): ?>
      <a href="chat.php?user_id=<?php echo (int)$job['user_id']; ?>&job_id=<?php echo (int)$job_id; ?>"
         class="btn btn-outline-secondary mt-2">Чат с работодателя</a>
    <?php endif; ?>

  <?php else: ?>
    <div class="alert alert-info">Това е ваша обява.</div>
    <a href="applications.php?job_id=<?php echo (int)$job_id; ?>" class="btn btn-outline-primary mt-2">
      Кандидатури (<?php echo (int)$appCount; ?>)
    </a>
  <?php endif; ?>

  <?php if ($contract): ?>
    <?php
      $isEmployer      = ((int)$contract['employer_id'] === $user_id);
      $isWorker        = ((int)$contract['worker_id']   === $user_id);
      $myConfirmed     = $isEmployer ? (int)$contract['employer_confirmed'] : (int)$contract['worker_confirmed'];
      $otherConfirmed  = $isEmployer ? (int)$contract['worker_confirmed']   : (int)$contract['employer_confirmed'];
      $bothConfirmed   = ($myConfirmed === 1 && $otherConfirmed === 1);
      $canToggle       = empty($contract['escrow_id']) || ($escrowStatus === 'held'); // сменя се само докато е held
    ?>

    <div id="contract-watch"
         data-job="<?php echo (int)$job_id; ?>"
         data-contract="<?php echo (int)$contract['id']; ?>"
         data-sig="<?php echo htmlspecialchars($sig ?? 'none'); ?>">

      <div class="card mt-4">
        <div class="card-body">
          <h5 class="card-title">
            Договор #<?php echo (int)$contract['id']; ?> — сума:
            <?php echo number_format((float)$contract['amount'], 2, '.', ''); ?> лв
          </h5>

          <p class="mb-2">
            Статус: <strong><?php echo htmlspecialchars($contract['status']); ?></strong>
            · Плащане: <strong><?php echo htmlspecialchars($contract['payment_status']); ?></strong>
          </p>

          <div class="mb-3 d-flex gap-3">
            <span>
              Работодател:
              <?php if ((int)$contract['employer_confirmed'] === 1): ?>
                <span class="badge bg-success">Потвърдил</span>
              <?php else: ?>
                <span class="badge bg-secondary">Непотвърдил</span>
              <?php endif; ?>
            </span>
            <span>
              Изпълнител:
              <?php if ((int)$contract['worker_confirmed'] === 1): ?>
                <span class="badge bg-success">Потвърдил</span>
              <?php else: ?>
                <span class="badge bg-secondary">Непотвърдил</span>
              <?php endif; ?>
            </span>
            <?php if ($escrowStatus): ?>
              <span class="text-muted">· Escrow: <?php echo htmlspecialchars($escrowStatus); ?></span>
            <?php endif; ?>
          </div>

          <?php if (!$bothConfirmed): ?>
            <?php if ($myConfirmed): ?>
              <form method="post" action="complete.php" class="d-inline">
                <input type="hidden" name="contract_id" value="<?php echo (int)$contract['id']; ?>">
                <input type="hidden" name="action" value="unconfirm">
                <button type="submit" class="btn btn-sm btn-outline-secondary" <?php echo $canToggle ? '' : 'disabled'; ?>>
                  Откажи потвърждението
                </button>
              </form>
            <?php else: ?>
              <form method="post" action="complete.php" class="d-inline">
                <input type="hidden" name="contract_id" value="<?php echo (int)$contract['id']; ?>">
                <input type="hidden" name="action" value="confirm">
                <button type="submit" class="btn btn-sm btn-success" <?php echo $canToggle ? '' : 'disabled'; ?>>
                  Потвърждавам завършване
                </button>
              </form>
            <?php endif; ?>
          <?php endif; ?>

          <form method="post" action="complete.php" class="d-inline">
            <input type="hidden" name="contract_id" value="<?php echo (int)$contract['id']; ?>">
            <input type="hidden" name="action" value="dispute">
            <button type="submit" class="btn btn-sm btn-warning">Спор</button>
          </form>
        </div>
      </div>

    </div>
  <?php endif; ?>

  <?php if (!($hasApplied || isset($_GET['applied']))): ?>
    <a href="index.php" class="btn btn-secondary mt-3">Назад</a>
  <?php endif; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<?php if ($contract): ?>
<script>
(function(){
  const el = document.getElementById('contract-watch');
  if (!el) return;

  const jobId = Number(el.dataset.job || 0);
  const contractId = Number(el.dataset.contract || 0);
  let sig = el.dataset.sig || 'none';
  let locked = false;

  async function poll(){
    if (locked) return;
    locked = true;
    try {
      const r = await fetch(`contract_status.php?job_id=${jobId}&contract_id=${contractId}`, {cache:'no-store'});
      if (!r.ok) return;
      const data = await r.json();
      if (data && data.ok && data.sig && data.sig !== sig) {
        location.reload();
      }
    } catch(e) { }
    finally { locked = false; }
  }

  poll();
  setInterval(poll, 1500);
})();
</script>
<?php endif; ?>
</body>
</html>
