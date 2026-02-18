<?php
// chat.php — реалтайм чат (AJAX), наемане от собственика

require_once __DIR__.'/db.php';
if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }
if (!isset($_SESSION['user_id']) || !isset($_GET['user_id']) || !isset($_GET['job_id'])) { header('Location: index.php'); exit; }

$user_id  = (int)$_SESSION['user_id'];
$other_id = (int)$_GET['user_id'];
$job_id   = (int)$_GET['job_id'];

/* текущ потребител */
$meStmt = $pdo->prepare("SELECT id, name, email, balance, is_admin FROM users WHERE id = ?");
$meStmt->execute([$user_id]);
$me = $meStmt->fetch();
if (!$me) { session_destroy(); header('Location: login.php'); exit; }
$balance  = (float)$me['balance'];
$is_admin = ((int)$me['is_admin'] === 1);

/* другият участник */
$otherStmt = $pdo->prepare("SELECT id, name FROM users WHERE id = ?");
$otherStmt->execute([$other_id]);
$other = $otherStmt->fetch();
if (!$other) { header('Location: index.php'); exit; }
$other_name = $other['name'] ?: ('Потребител '.$other_id);

/* обявата (owner, бюджет, заглавие) */
$jobStmt = $pdo->prepare("SELECT id, user_id, budget, title FROM jobs WHERE id = ?");
$jobStmt->execute([$job_id]);
$jobRow = $jobStmt->fetch();
if (!$jobRow) { header('Location: index.php'); exit; }

$job_owner_id = (int)$jobRow['user_id'];
$job_budget   = (float)$jobRow['budget'];
$job_title    = (string)$jobRow['title'];
$isOwner      = ($job_owner_id === $user_id);

/* наемането е отделна форма (към hire.php); чатът се обслужва през messages_* endpoints */
$canHire = $isOwner && ($balance >= $job_budget);
?>
<!DOCTYPE html>
<html lang="bg">
<head>
  <meta charset="UTF-8">
  <title>Чат: <?php echo htmlspecialchars($job_title); ?></title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
  <style>
    .chat-box { max-height: 480px; overflow-y: auto; background:#fff; }
    .navbar .nav-link.balance{ pointer-events:none; cursor:default; text-decoration:none; }
  </style>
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
  <h2 class="mb-3">Чат: <?php echo htmlspecialchars($job_title); ?></h2>

  <?php if ($isOwner): ?>
  <div class="mb-3">
    <form method="post" action="hire.php" class="d-inline">
      <input type="hidden" name="job_id" value="<?php echo (int)$job_id; ?>">
      <input type="hidden" name="worker_id" value="<?php echo (int)$other_id; ?>">
      <button type="submit" class="btn btn-sm btn-success" <?php echo ($balance >= $job_budget) ? '' : 'disabled'; ?>>
        Наеми този кандидат (<?php echo number_format($job_budget, 2, '.', ''); ?> лв)
      </button>
    </form>
    <?php if ($balance < $job_budget): ?>
      <div class="text-danger small mt-1">Недостатъчен баланс. Заредете от „Баланс“.</div>
    <?php endif; ?>
  </div>
<?php endif; ?>


  <div class="chat-box border p-3 mb-3"></div>

  <form method="post" class="mt-2">
    <div class="input-group">
      <input type="text" name="message" class="form-control" placeholder="Вашето съобщение" maxlength="2000" autocomplete="off">
      <button type="submit" class="btn btn-primary">Изпрати</button>
    </div>
  </form>

  <a href="applications.php?job_id=<?php echo (int)$job_id; ?>" class="btn btn-secondary mt-3">Назад</a>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
(function(){
  const jobId   = <?php echo (int)$job_id; ?>;
  const otherId = <?php echo (int)$other_id; ?>;
  const otherName = <?php echo json_encode($other_name); ?>;

  const chatBox = document.querySelector('.chat-box');
  const form    = document.querySelector('form.mt-2');
  const input   = form.querySelector('input[name="message"]');
  const submitBtn = form.querySelector('button[type="submit"]');

  let lastId = 0;
  let fetching = false;

  function esc(t){
    return t.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
  }

  function render(msgs){
    if (!msgs || !msgs.length) return;
    const frag = document.createDocumentFragment();
    for (const m of msgs) {
      const div = document.createElement('div');
      div.className = 'mb-2';
      const who = m.from_me ? 'Вие' : otherName;
      div.innerHTML = `<strong>${esc(who)}:</strong> ${esc(m.message).replace(/\n/g,'<br>')} <span class="text-muted small"> · ${esc(m.sent_at)}</span>`;
      frag.appendChild(div);
    }
    chatBox.appendChild(frag);
    chatBox.scrollTop = chatBox.scrollHeight;
  }

  async function poll(){
    if (fetching) return;
    fetching = true;
    try {
      const r = await fetch(`messages_fetch.php?job_id=${jobId}&other_id=${otherId}&last_id=${lastId}`, {cache:'no-store'});
      if (r.ok) {
        const data = await r.json();
        if (data && data.ok) {
          render(data.messages);
          lastId = data.last_id || lastId;
        }
      }
    } catch(e) { /* тихо */ }
    finally { fetching = false; }
  }

  async function sendMessage(text){
    const fd = new FormData();
    fd.append('job_id', jobId);
    fd.append('other_id', otherId);
    fd.append('message', text);
    const r = await fetch('messages_send.php', { method:'POST', body: fd });
    if (!r.ok) throw new Error('send_failed');
    return r.json();
  }

  // първоначално зареждане + интервал
  poll();
  setInterval(poll, 1500);

  form.addEventListener('submit', async (e)=>{
    e.preventDefault();
    const text = (input.value || '').trim();
    if (!text) return;
    submitBtn.disabled = true;
    try {
      await sendMessage(text);
      input.value = '';
      await poll(); // покажи веднага
    } catch(e) { /* по избор: alert('Грешка при изпращане') */ }
    finally {
      submitBtn.disabled = false;
      input.focus();
    }
  });
})();
</script>
</body>
</html>
