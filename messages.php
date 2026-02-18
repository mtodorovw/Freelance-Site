<?php
// messages.php — списък разговори + авто-обновяване

require_once __DIR__.'/db.php';
if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }
if (!isset($_SESSION['user_id'])) { header('Location: login.php'); exit; }

$user_id = (int)$_SESSION['user_id'];

// user + баланс + админ
$meStmt = $pdo->prepare("SELECT id, name, email, balance, is_admin FROM users WHERE id = ?");
$meStmt->execute([$user_id]);
$me = $meStmt->fetch();
if (!$me) { session_destroy(); header('Location: login.php'); exit; }
$balance  = (float)$me['balance'];
$is_admin = ((int)$me['is_admin'] === 1);

// начално зареждане (същата заявка като в JSON endpoint-а)
$q = $pdo->prepare("
  SELECT
    m.job_id,
    CASE WHEN m.sender_id = ? THEN m.receiver_id ELSE m.sender_id END AS other_id,
    u.name  AS other_name,
    j.title AS job_title,
    MAX(m.sent_at) AS last_time,
    SUBSTRING_INDEX(MAX(CONCAT(m.sent_at, '|', m.message)), '|', -1) AS last_msg
  FROM messages m
  JOIN jobs  j ON j.id = m.job_id
  JOIN users u ON u.id = CASE WHEN m.sender_id = ? THEN m.receiver_id ELSE m.sender_id END
  WHERE m.sender_id = ? OR m.receiver_id = ?
  GROUP BY m.job_id, other_id, other_name, job_title
  ORDER BY last_time DESC
");
$q->execute([$user_id, $user_id, $user_id, $user_id]);
$threads = $q->fetchAll();
?>
<!DOCTYPE html>
<html lang="bg">
<head>
  <meta charset="UTF-8">
  <title>Съобщения</title>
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
  <h2 class="mb-3">Съобщения</h2>

  <div id="threads" class="list-group thread-list">
    <?php if (!$threads): ?>
      <div class="alert alert-secondary">Нямате разговори.</div>
    <?php else: ?>
      <?php foreach ($threads as $t): ?>
        <a class="list-group-item list-group-item-action"
           href="chat.php?user_id=<?php echo (int)$t['other_id']; ?>&job_id=<?php echo (int)$t['job_id']; ?>">
          <div class="d-flex w-100 justify-content-between">
            <h6 class="mb-1"><?php echo htmlspecialchars($t['other_name']); ?> · <?php echo htmlspecialchars($t['job_title']); ?></h6>
            <small class="text-muted"><?php echo htmlspecialchars($t['last_time']); ?></small>
          </div>
          <p class="mb-1 text-truncate"><?php echo htmlspecialchars($t['last_msg']); ?></p>
        </a>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
(function(){
  const list = document.getElementById('threads');

  function esc(t){return (t||'').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');}

  function render(threads){
    if (!Array.isArray(threads)) return;
    if (threads.length === 0) {
      list.innerHTML = '<div class="alert alert-secondary">Нямате разговори.</div>';
      return;
    }
    let html = '';
    for (const t of threads) {
      html += `
        <a class="list-group-item list-group-item-action"
           href="chat.php?user_id=${Number(t.other_id)}&job_id=${Number(t.job_id)}">
          <div class="d-flex w-100 justify-content-between">
            <h6 class="mb-1">${esc(t.other_name)} · ${esc(t.job_title)}</h6>
            <small class="text-muted">${esc(t.last_time)}</small>
          </div>
          <p class="mb-1 text-truncate">${esc(t.last_msg)}</p>
        </a>`;
    }
    list.innerHTML = html;
  }

  async function poll(){
    try {
      const r = await fetch('messages_threads.php', {cache:'no-store'});
      if (!r.ok) return;
      const data = await r.json();
      if (data && data.ok) render(data.threads || []);
    } catch(e) { /* тихо */ }
  }

  poll();
  setInterval(poll, 2000);
})();
</script>
</body>
</html>
