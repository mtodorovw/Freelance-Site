<?php
// db.php
$host = 'localhost';
$db   = 'freelance_platform';
$user = 'root';
$pass = '';
$charset = 'utf8mb4';

$dsn = "mysql:host={$host};dbname={$db};charset={$charset}";
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
    $pdo = new PDO($dsn, $user, $pass, $options);
} catch (PDOException $e) {
    throw new PDOException($e->getMessage(), (int)$e->getCode());
}

/* ---------- ТРАНЗАКЦИИ И ПЛАЩАНИЯ ---------- */

if (!function_exists('tx')) {
    function tx(PDO $pdo, callable $fn) {
        try {
            $pdo->beginTransaction();
            $result = $fn($pdo);
            $pdo->commit();
            return $result;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }
}

if (!function_exists('ledger_adjust')) {
    function ledger_adjust(PDO $pdo, int $user_id, string $type, string $direction, float $amount, array $meta = []) {
        if ($amount <= 0) throw new InvalidArgumentException('Amount must be > 0');
        $currency    = $meta['currency']    ?? 'EUR';
        $job_id      = $meta['job_id']      ?? null;
        $contract_id = $meta['contract_id'] ?? null;
        $escrow_id   = $meta['escrow_id']   ?? null;
        $deposit_id  = $meta['deposit_id']  ?? null;

        // заключи реда на потребителя
        $stmt = $pdo->prepare("SELECT balance FROM users WHERE id = ? FOR UPDATE");
        $stmt->execute([$user_id]);
        $row = $stmt->fetch();
        if (!$row) throw new RuntimeException('User not found');

        $balance = (float)$row['balance'];
        if ($direction === 'debit') {
            if ($balance < $amount) throw new RuntimeException('Insufficient funds');
            $newBalance = $balance - $amount;
        } elseif ($direction === 'credit') {
            $newBalance = $balance + $amount;
        } else {
            throw new InvalidArgumentException('Invalid direction');
        }

        $pdo->prepare("UPDATE users SET balance = ? WHERE id = ?")->execute([$newBalance, $user_id]);

        $pdo->prepare("
            INSERT INTO ledger (user_id, type, direction, amount, currency, job_id, contract_id, escrow_id, deposit_id)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ")->execute([$user_id, $type, $direction, $amount, $currency, $job_id, $contract_id, $escrow_id, $deposit_id]);

        return $newBalance;
    }
}

if (!function_exists('escrow_hold')) {
    function escrow_hold(PDO $pdo, int $contract_id, int $employer_id, float $amount): int {
        $ownTx = !$pdo->inTransaction();
        try {
            if ($ownTx) { $pdo->beginTransaction(); }

            // създай escrow
            $pdo->prepare("INSERT INTO escrows (contract_id, amount, status) VALUES (?, ?, 'held')")
                ->execute([$contract_id, $amount]);
            $escrow_id = (int)$pdo->lastInsertId();

            // маркирай договора като funded
            $pdo->prepare("UPDATE contracts SET escrow_id = ?, payment_status = 'funded' WHERE id = ?")
                ->execute([$escrow_id, $contract_id]);

            // дръпни средствата от работодателя (ще хвърли при недостатъчни средства)
            ledger_adjust($pdo, $employer_id, 'escrow_hold', 'debit', $amount, [
                'contract_id' => $contract_id,
                'escrow_id'   => $escrow_id
            ]);

            if ($ownTx) { $pdo->commit(); }
            return $escrow_id;
        } catch (Throwable $e) {
            if ($ownTx && $pdo->inTransaction()) { $pdo->rollBack(); }
            throw $e;
        }
    }
}


if (!function_exists('escrow_release')) {
    function escrow_release(PDO $pdo, int $escrow_id, int $worker_id): void {
        tx($pdo, function(PDO $pdo) use ($escrow_id, $worker_id) {
            $q = $pdo->prepare("
                SELECT e.id AS escrow_id, e.amount, e.status, c.id AS contract_id
                FROM escrows e
                JOIN contracts c ON c.id = e.contract_id
                WHERE e.id = ? FOR UPDATE
            ");
            $q->execute([$escrow_id]);
            $e = $q->fetch();
            if (!$e) throw new RuntimeException('Escrow not found');
            if ($e['status'] !== 'held') throw new RuntimeException('Escrow not in held state');

            $amount = (float)$e['amount'];
            $contract_id = (int)$e['contract_id'];

            // кредит към изпълнителя
            ledger_adjust($pdo, $worker_id, 'escrow_release', 'credit', $amount, [
                'contract_id' => $contract_id,
                'escrow_id'   => $escrow_id
            ]);

            $pdo->prepare("UPDATE escrows SET status = 'released', released_at = NOW() WHERE id = ?")->execute([$escrow_id]);
            $pdo->prepare("UPDATE contracts SET payment_status = 'released', status = 'completed' WHERE id = ?")->execute([$contract_id]);

        });
    }
}

if (!function_exists('escrow_refund')) {
    function escrow_refund(PDO $pdo, int $escrow_id, int $employer_id): void {
        tx($pdo, function(PDO $pdo) use ($escrow_id, $employer_id) {
            $q = $pdo->prepare("
                SELECT e.id AS escrow_id, e.amount, e.status, c.id AS contract_id
                FROM escrows e
                JOIN contracts c ON c.id = e.contract_id
                WHERE e.id = ? FOR UPDATE
            ");
            $q->execute([$escrow_id]);
            $e = $q->fetch();
            if (!$e) throw new RuntimeException('Escrow not found');
            if ($e['status'] !== 'held') throw new RuntimeException('Escrow not in held state');

            $amount = (float)$e['amount'];
            $contract_id = (int)$e['contract_id'];

            // кредит обратно към работодателя
            ledger_adjust($pdo, $employer_id, 'escrow_refund', 'credit', $amount, [
                'contract_id' => $contract_id,
                'escrow_id'   => $escrow_id
            ]);

            $pdo->prepare("UPDATE escrows SET status = 'refunded' WHERE id = ?")->execute([$escrow_id]);
            $pdo->prepare("UPDATE contracts SET payment_status = 'refunded', status = 'cancelled' WHERE id = ?")->execute([$contract_id]);

        });
    }
}
