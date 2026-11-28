<?php
session_start();
require_once '../includes/functions.php';
require_once '../config/database.php';
requireRole('student');

$conn = db_connect();
$error = '';
$success = '';
$userId = (int) $_SESSION['user_id'];
$isEnglish = ($_SESSION['lang'] ?? 'ar') === 'en';
$text = $isEnglish ? [
    'wallet' => 'My Wallet',
    'current_balance' => 'CURRENT BALANCE',
    'wallet_hint' => 'Use your balance to pay for a booking confirmation.',
    'demo_topup' => 'Demo Top-up',
    'demo_warning' => 'This top-up is for development only. No real money is collected.',
    'topup_label' => 'Top-up amount (EGP)',
    'topup_button' => 'Add demo funds',
    'history' => 'Transaction History',
    'date' => 'Date',
    'type' => 'Type',
    'reason' => 'Reason',
    'amount' => 'Amount',
    'balance_after' => 'Balance after',
    'credit' => 'Credit',
    'debit' => 'Debit',
    'top_up' => 'Top-up',
    'booking' => 'Booking',
    'refund' => 'Refund',
    'adjustment' => 'Adjustment',
    'no_transactions' => 'No transactions yet',
] : [
    'wallet' => 'محفظتي',
    'current_balance' => 'الرصيد الحالي',
    'wallet_hint' => 'استخدم رصيدك للدفع عند تأكيد الحجز.',
    'demo_topup' => 'شحن تجريبي',
    'demo_warning' => 'الشحن هنا تجريبي للتطوير فقط ولا يتم تحصيل أي أموال.',
    'topup_label' => 'مبلغ الشحن (جنيه)',
    'topup_button' => 'شحن تجريبي',
    'history' => 'سجل المعاملات',
    'date' => 'التاريخ',
    'type' => 'النوع',
    'reason' => 'السبب',
    'amount' => 'المبلغ',
    'balance_after' => 'الرصيد بعد العملية',
    'credit' => 'إضافة',
    'debit' => 'خصم',
    'top_up' => 'شحن',
    'booking' => 'حجز',
    'refund' => 'استرداد',
    'adjustment' => 'تعديل',
    'no_transactions' => 'لا توجد معاملات بعد',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf_token();
    $amount = filter_var($_POST['amount'] ?? null, FILTER_VALIDATE_FLOAT);

    if ($amount === false || $amount < 10 || $amount > 5000 || round($amount, 2) !== $amount) {
        $error = $isEnglish
            ? 'Choose an amount between EGP 10 and 5,000'
            : 'اختر مبلغاً بين 10 و5000 جنيه';
    } else {
        $amount = round($amount, 2);
        $conn->begin_transaction();

        try {
            $balanceStmt = $conn->prepare("SELECT wallet_balance FROM users WHERE user_id = ? AND role = 'student' FOR UPDATE");
            $balanceStmt->bind_param('i', $userId);
            $balanceStmt->execute();
            $wallet = $balanceStmt->get_result()->fetch_assoc();

            if (!$wallet) {
                $conn->rollback();
                $error = $isEnglish ? 'Wallet not found' : 'تعذر العثور على المحفظة';
            } else {
                $newBalance = round((float) $wallet['wallet_balance'] + $amount, 2);
                $updateStmt = $conn->prepare("UPDATE users SET wallet_balance = ? WHERE user_id = ?");
                $updateStmt->bind_param('di', $newBalance, $userId);
                $updateStmt->execute();

                $reference = 'TOPUP-' . bin2hex(random_bytes(12));
                $ledgerStmt = $conn->prepare(
                    "INSERT INTO wallet_transactions
                        (user_id, transaction_type, reason, amount, balance_after, reference)
                     VALUES (?, 'credit', 'top_up', ?, ?, ?)"
                );
                $ledgerStmt->bind_param('idds', $userId, $amount, $newBalance, $reference);
                $ledgerStmt->execute();
                $conn->commit();
                $success = $isEnglish
                    ? 'Demo wallet top-up completed'
                    : 'تم شحن رصيد تجريبي بنجاح';
                $balanceStmt->close();
                $updateStmt->close();
                $ledgerStmt->close();
            }
        } catch (mysqli_sql_exception $exception) {
            $conn->rollback();
            error_log('Wallet top-up failed: ' . $exception->getMessage());
            $error = $isEnglish
                ? 'Could not top up the wallet right now'
                : 'تعذر شحن المحفظة الآن';
        }
    }
}

$balanceStmt = $conn->prepare("SELECT wallet_balance FROM users WHERE user_id = ? AND role = 'student'");
$balanceStmt->bind_param('i', $userId);
$balanceStmt->execute();
$wallet = $balanceStmt->get_result()->fetch_assoc();

$historyStmt = $conn->prepare(
    "SELECT transaction_type, reason, amount, balance_after, reference, created_at
     FROM wallet_transactions
     WHERE user_id = ?
     ORDER BY created_at DESC, wallet_transaction_id DESC
     LIMIT 50"
);
$historyStmt->bind_param('i', $userId);
$historyStmt->execute();
$transactions = $historyStmt->get_result();

include '../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h2><i class="fas fa-wallet"></i> <?= h($text['wallet']) ?></h2>
</div>

<?php if ($error !== ''): ?>
    <div class="alert alert-danger" role="alert"><?= h($error) ?></div>
<?php endif; ?>
<?php if ($success !== ''): ?>
    <div class="alert alert-success" role="status"><?= h($success) ?></div>
<?php endif; ?>

<div class="row g-4 mb-4">
    <div class="col-lg-5">
        <section class="card wallet-balance-card h-100">
            <div class="card-body">
                <span class="wallet-eyebrow"><?= h($text['current_balance']) ?></span>
                <div class="wallet-amount"><?= h(number_format((float) ($wallet['wallet_balance'] ?? 0), 2)) ?><small> EGP</small></div>
                <p class="text-muted mb-0"><?= h($text['wallet_hint']) ?></p>
            </div>
        </section>
    </div>
    <div class="col-lg-7">
        <section class="card h-100">
            <div class="card-header">
                <h5 class="mb-0"><i class="fas fa-circle-plus"></i> <?= h($text['demo_topup']) ?></h5>
            </div>
            <div class="card-body">
                <div class="alert alert-warning">
                    <?= h($text['demo_warning']) ?>
                </div>
                <form method="POST" action="">
                    <?= csrf_field() ?>
                    <label for="walletAmount" class="form-label"><?= h($text['topup_label']) ?></label>
                    <div class="input-group">
                        <input type="number" class="form-control" id="walletAmount" name="amount" min="10" max="5000" step="0.01" required>
                        <button type="submit" class="btn btn-primary"><?= h($text['topup_button']) ?></button>
                    </div>
                </form>
            </div>
        </section>
    </div>
</div>

<section class="card">
    <div class="card-header">
        <h5 class="mb-0"><?= h($text['history']) ?></h5>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead class="table-primary">
                    <tr>
                        <th><?= h($text['date']) ?></th>
                        <th><?= h($text['type']) ?></th>
                        <th><?= h($text['reason']) ?></th>
                        <th><?= h($text['amount']) ?></th>
                        <th><?= h($text['balance_after']) ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($transactions->num_rows > 0): ?>
                        <?php while ($transaction = $transactions->fetch_assoc()): ?>
                            <?php $isCredit = $transaction['transaction_type'] === 'credit'; ?>
                            <tr>
                                <td><?= h($transaction['created_at']) ?></td>
                                <td><span class="badge bg-<?= $isCredit ? 'success' : 'secondary' ?>"><?= h($isCredit ? $text['credit'] : $text['debit']) ?></span></td>
                                <td><?= h($text[$transaction['reason']] ?? $transaction['reason']) ?></td>
                                <td class="<?= $isCredit ? 'text-success' : 'text-danger' ?>"><?= $isCredit ? '+' : '-' ?><?= h(number_format((float) $transaction['amount'], 2)) ?> EGP</td>
                                <td><?= h(number_format((float) $transaction['balance_after'], 2)) ?> EGP</td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr><td colspan="5" class="text-center text-muted"><?= h($text['no_transactions']) ?></td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</section>

<?php
$balanceStmt->close();
$historyStmt->close();
$conn->close();
include '../includes/footer.php';
?>
