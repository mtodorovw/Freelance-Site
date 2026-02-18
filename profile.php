<?php
// profile.php — профил + аватар в MySQL (BLOB) + live preview + crop-to-square + resize + sharpen

require_once __DIR__.'/db.php';
if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }

if (!isset($_SESSION['user_id'])) { header('Location: login.php'); exit; }
$user_id = (int)$_SESSION['user_id'];

function fetch_me(PDO $pdo, int $user_id) {
  $st = $pdo->prepare("SELECT id, name, email, balance, is_admin, avatar_blob, avatar_mime, city, country FROM users WHERE id = ?");
  $st->execute([$user_id]);
  return $st->fetch();
}

$me = fetch_me($pdo, $user_id);
if (!$me) { session_destroy(); header('Location: login.php'); exit; }

$errors = [];

/* POST */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $city    = trim($_POST['city'] ?? '');
  $country = trim($_POST['country'] ?? '');

  if (mb_strlen($city) > 100)    $errors[] = "Градът е твърде дълъг.";
  if (mb_strlen($country) > 100) $errors[] = "Държавата е твърде дълга.";

  $newAvatarBlob = null;
  $newAvatarMime = null;

  if (!empty($_FILES['avatar']) && $_FILES['avatar']['error'] !== UPLOAD_ERR_NO_FILE) {
    if ($_FILES['avatar']['error'] !== UPLOAD_ERR_OK) {
      $errors[] = "Грешка при качване на снимката.";
    } else {
      $tmp  = $_FILES['avatar']['tmp_name'];
      $size = (int)$_FILES['avatar']['size'];

      if ($size > 2 * 1024 * 1024) {
        $errors[] = "Максимален размер на снимката: 2MB.";
      } else {
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime  = $finfo->file($tmp);

        $allowed = ['image/jpeg','image/png','image/webp'];
        if (!in_array($mime, $allowed, true)) {
          $errors[] = "Позволени формати: JPG, PNG, WEBP.";
        } else {
          if (!function_exists('imagecreatefromjpeg')) {
            $errors[] = "GD не е включено. Включи extension=gd в php.ini и рестартирай Apache.";
          } else {
            $imgInfo = @getimagesize($tmp);
            if ($imgInfo === false) {
              $errors[] = "Невалидна снимка.";
            } else {
              [$w, $h] = $imgInfo;

              if ($mime === 'image/jpeg')      $src = @imagecreatefromjpeg($tmp);
              elseif ($mime === 'image/png')   $src = @imagecreatefrompng($tmp);
              elseif ($mime === 'image/webp')  $src = @imagecreatefromwebp($tmp);
              else $src = false;

              if (!$src) {
                $errors[] = "Не мога да обработя снимката.";
              } else {
                // === Crop-to-square (center) + resize ===
                // Можеш да смениш на 768 или 1024 за още детайл.
                $max = 512;

                $side = min($w, $h);
                $sx = (int)(($w - $side) / 2);
                $sy = (int)(($h - $side) / 2);

                $nw = $max;
                $nh = $max;

                $dst = imagecreatetruecolor($nw, $nh);

                // бял фон (за PNG/WEBP с прозрачност)
                $white = imagecolorallocate($dst, 255, 255, 255);
                imagefilledrectangle($dst, 0, 0, $nw, $nh, $white);

                imagecopyresampled($dst, $src, 0, 0, $sx, $sy, $nw, $nh, $side, $side);

                // леко sharpening
                if (function_exists('imageconvolution')) {
                  $sharpen = [
                    [-1, -1, -1],
                    [-1, 16, -1],
                    [-1, -1, -1],
                  ];
                  imageconvolution($dst, $sharpen, 8, 0);
                }

                ob_start();
                imagejpeg($dst, null, 90);
                $blob = ob_get_clean();

                imagedestroy($src);
                imagedestroy($dst);

                if ($blob === false || $blob === '') {
                  $errors[] = "Не успях да компресирам снимката.";
                } else {
                  $newAvatarBlob = $blob;
                  $newAvatarMime = 'image/jpeg';
                }
              }
            }
          }
        }
      }
    }
  }

  if (!$errors) {
    if ($newAvatarBlob !== null) {
      $upd = $pdo->prepare("UPDATE users SET city = ?, country = ?, avatar_blob = ?, avatar_mime = ? WHERE id = ?");
      $upd->execute([
        $city !== '' ? $city : null,
        $country !== '' ? $country : null,
        $newAvatarBlob,
        $newAvatarMime,
        $user_id
      ]);
    } else {
      $upd = $pdo->prepare("UPDATE users SET city = ?, country = ? WHERE id = ?");
      $upd->execute([
        $city !== '' ? $city : null,
        $country !== '' ? $country : null,
        $user_id
      ]);
    }

    header("Location: profile.php?saved=1");
    exit;
  }

  $me = fetch_me($pdo, $user_id);
}

$balance  = (float)$me['balance'];
$is_admin = ((int)$me['is_admin'] === 1);

$avatarSrc = !empty($me['avatar_blob']) ? ('avatar.php?id='.$user_id.'&v='.time()) : null;
?>
<!DOCTYPE html>
<html lang="bg">
<head>
  <meta charset="UTF-8">
  <title>Профил</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
  <style>
    .navbar .nav-link.balance{pointer-events:none;cursor:default;text-decoration:none;}
    .avatar-preview{width:96px;height:96px;border-radius:50%;object-fit:cover;border:1px solid #ddd;}
  </style>
</head>
<body class="bg-light">

<nav class="navbar navbar-expand-lg navbar-dark bg-dark">
  <div class="container">
    <a class="navbar-brand" href="index.php">Работа+</a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#nav">
      <span class="navbar-toggler-icon"></span>
    </button>

    <div class="collapse navbar-collapse" id="nav">
      <ul class="navbar-nav ms-auto align-items-center">
        <li class="nav-item">
          <span class="nav-link balance pe-3">Баланс: <?php echo number_format($balance, 2, '.', ''); ?> лв</span>
        </li>

        <li class="nav-item"><a class="nav-link" href="messages.php">Съобщения</a></li>

        <li class="nav-item dropdown">
          <a class="nav-link dropdown-toggle" href="#" id="jobsDropdown" role="button" data-bs-toggle="dropdown" aria-expanded="false">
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

        <li class="nav-item"><a class="nav-link active" href="profile.php">Профил</a></li>

        <?php if ($is_admin): ?>
          <li class="nav-item"><a class="nav-link" href="admin_cases.php">Админ</a></li>
        <?php endif; ?>

        <li class="nav-item"><a class="nav-link" href="logout.php">Изход</a></li>
      </ul>
    </div>
  </div>
</nav>

<div class="container mt-4" style="max-width: 720px;">
  <h2 class="mb-3">Профил</h2>

  <?php if (isset($_GET['saved'])): ?>
    <div class="alert alert-success">Промените са записани.</div>
  <?php endif; ?>

  <?php if ($errors): ?>
    <div class="alert alert-danger">
      <?php foreach ($errors as $e): ?>
        <div><?php echo htmlspecialchars($e); ?></div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <div class="card">
    <div class="card-body">
      <div class="d-flex align-items-center gap-3 mb-4">
        <?php if ($avatarSrc): ?>
          <img
            id="avatarPreview"
            class="avatar-preview"
            src="<?php echo htmlspecialchars($avatarSrc); ?>"
            data-original-src="<?php echo htmlspecialchars($avatarSrc); ?>"
            alt="avatar"
          >
        <?php else: ?>
          <img
            id="avatarPreview"
            class="avatar-preview"
            src=""
            data-original-src=""
            alt="avatar"
            style="display:none;"
          >
          <div id="avatarPlaceholder" class="avatar-preview d-flex align-items-center justify-content-center bg-white text-muted">
            Няма
          </div>
        <?php endif; ?>

        <div>
          <div class="fw-semibold"><?php echo htmlspecialchars($me['name']); ?></div>
          <div class="text-muted"><?php echo htmlspecialchars($me['email']); ?></div>
          <div class="text-muted small">
            <?php
              $loc = trim((string)($me['city'] ?? ''));
              $cty = trim((string)($me['country'] ?? ''));
              echo htmlspecialchars($loc . (($loc && $cty) ? ', ' : '') . $cty);
            ?>
          </div>
        </div>
      </div>

      <form method="post" enctype="multipart/form-data">
        <div class="mb-3">
          <label class="form-label">Профилна снимка (JPG/PNG/WEBP, до 2MB)</label>
          <input class="form-control" type="file" id="avatarInput" name="avatar" accept="image/jpeg,image/png,image/webp">
        </div>

        <div class="row">
          <div class="col-md-6 mb-3">
            <label class="form-label">Град</label>
            <input class="form-control" name="city" value="<?php echo htmlspecialchars($me['city'] ?? ''); ?>">
          </div>
          <div class="col-md-6 mb-3">
            <label class="form-label">Държава</label>
            <input class="form-control" name="country" value="<?php echo htmlspecialchars($me['country'] ?? ''); ?>">
          </div>
        </div>

        <button class="btn btn-primary" type="submit">Запази</button>
        <a class="btn btn-outline-secondary" href="index.php">Назад</a>
      </form>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

<script>
(function () {
  const input = document.getElementById('avatarInput');
  const img = document.getElementById('avatarPreview');
  const placeholder = document.getElementById('avatarPlaceholder');
  if (!input || !img) return;

  let objectUrl = null;

  function cleanup() {
    if (objectUrl) {
      URL.revokeObjectURL(objectUrl);
      objectUrl = null;
    }
  }

  function setPreview(file) {
    cleanup();

    if (!file) {
      const original = img.getAttribute('data-original-src') || '';
      if (original) {
        img.src = original;
        img.style.display = '';
        if (placeholder) placeholder.style.display = 'none';
      } else {
        img.style.display = 'none';
        if (placeholder) placeholder.style.display = '';
      }
      return;
    }

    objectUrl = URL.createObjectURL(file);
    img.src = objectUrl;
    img.style.display = '';
    if (placeholder) placeholder.style.display = 'none';
  }

  input.addEventListener('change', function () {
    const file = this.files && this.files[0] ? this.files[0] : null;
    setPreview(file);
  });

  const form = input.closest('form');
  if (form) {
    form.addEventListener('reset', function () {
      setPreview(null);
    });
  }

  window.addEventListener('beforeunload', cleanup);
})();
</script>

</body>
</html>
