<?php
// Файл: case.php
require 'db.php';
session_start();

if (!isset($_SESSION['user_id']) || !isset($_GET['contract_id'])) {
    header('Location: index.php');
    exit;
}

$contract_id = intval($_GET['contract_id']);
$user_id = $_SESSION['user_id'];

// Проверка на валиден договор
$stmt = $pdo->prepare("SELECT * FROM contracts WHERE id = ? AND (employer_id = ? OR worker_id = ?)");
$stmt->execute([$contract_id, $user_id, $user_id]);
$contract = $stmt->fetch();

if (!$contract) {
    die("Нямате достъп до този договор.");
}

// Подаване на жалба
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['description'])) {
    $description = trim($_POST['description']);
    if (!empty($description)) {
        $stmt = $pdo->prepare("INSERT INTO cases (contract_id, user_id, description, status, created_at) VALUES (?, ?, ?, 'open', NOW())");
        $stmt->execute([$contract_id, $user_id, $description]);
        header("Location: index.php");
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="bg">
<head>
    <meta charset="UTF-8">
    <title>Жалба към администратор</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
</head>
<body class="bg-light">
<div class="container mt-5">
    <h2>Подаване на жалба към администратор</h2>
    <form method="post">
        <div class="mb-3">
            <label for="description" class="form-label">Описание на казуса:</label>
            <textarea name="description" class="form-control" rows="5" required></textarea>
        </div>
        <button type="submit" class="btn btn-danger">Подай жалбата</button>
        <a href="index.php" class="btn btn-secondary">Отказ</a>
    </form>
</div>
</body>
</html>