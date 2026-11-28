<?php
session_start();
require_once '../includes/functions.php';
require_once '../config/database.php';
requireRole('student');

$bookingId = filter_var($_GET['booking_id'] ?? 0, FILTER_VALIDATE_INT);
$bookingId = $bookingId === false || $bookingId < 1 ? 0 : $bookingId;
$userId = (int) $_SESSION['user_id'];
$conn = db_connect();
$stmt = $conn->prepare(
    "SELECT b.*, r.room_name, r.price_per_hour
     FROM bookings b
     JOIN rooms r ON b.room_id = r.room_id
     WHERE b.booking_id = ? AND b.user_id = ?"
);
$stmt->bind_param('ii', $bookingId, $userId);
$stmt->execute();
$booking = $stmt->get_result()->fetch_assoc();

if (!$booking) {
    $stmt->close();
    $conn->close();
    header('Location: bookings.php?error=Booking%20not%20found');
    exit();
}

if ($booking['payment_status'] === 'paid') {
    $stmt->close();
    $conn->close();
    header('Location: booking_confirmation.php?booking_id=' . $bookingId);
    exit();
}

$error = '';
$selectedPaymentMethod = 'wallet';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf_token();
    $selectedPaymentMethod = $_POST['payment_method'] ?? '';
    $cardNumber = sanitize($_POST['card_number'] ?? '');
    $cardName = sanitize($_POST['card_name'] ?? '');
    $expiry = sanitize($_POST['expiry'] ?? '');
    $cvv = sanitize($_POST['cvv'] ?? '');

    if (!in_array($selectedPaymentMethod, ['online', 'wallet'], true)) {
        $error = 'طريقة الدفع غير صحيحة / Invalid payment method';
    } elseif ($selectedPaymentMethod === 'online' && ($cardNumber === '' || $cardName === '' || $expiry === '' || $cvv === '')) {
        $error = 'يرجى ملء جميع بيانات البطاقة / Please fill all card details';
    } else {
        $conn->begin_transaction();

        try {
            $lockedBookingStmt = $conn->prepare(
                "SELECT total_amount, status, payment_status
                 FROM bookings
                 WHERE booking_id = ? AND user_id = ?
                 FOR UPDATE"
            );
            $lockedBookingStmt->bind_param('ii', $bookingId, $userId);
            $lockedBookingStmt->execute();
            $lockedBooking = $lockedBookingStmt->get_result()->fetch_assoc();

            if (!$lockedBooking || $lockedBooking['status'] !== 'pending' || $lockedBooking['payment_status'] !== 'pending') {
                $conn->rollback();
                $error = 'الحجز لم يعد متاحاً للدفع / This booking is no longer payable';
            } else {
                $amount = (float) $lockedBooking['total_amount'];
                $transactionId = strtoupper($selectedPaymentMethod) . '-' . bin2hex(random_bytes(12));

                if ($selectedPaymentMethod === 'wallet') {
                    $walletStmt = $conn->prepare(
                        "SELECT wallet_balance FROM users
                         WHERE user_id = ? AND role = 'student'
                         FOR UPDATE"
                    );
                    $walletStmt->bind_param('i', $userId);
                    $walletStmt->execute();
                    $wallet = $walletStmt->get_result()->fetch_assoc();

                    if (!$wallet || (float) $wallet['wallet_balance'] < $amount) {
                        $conn->rollback();
                        $error = 'رصيد المحفظة غير كافٍ / Insufficient wallet balance';
                    } else {
                        $balanceAfter = round((float) $wallet['wallet_balance'] - $amount, 2);
                        $updateWalletStmt = $conn->prepare(
                            "UPDATE users SET wallet_balance = ?
                             WHERE user_id = ? AND wallet_balance >= ?"
                        );
                        $updateWalletStmt->bind_param('did', $balanceAfter, $userId, $amount);
                        $updateWalletStmt->execute();

                        if ($updateWalletStmt->affected_rows !== 1) {
                            $conn->rollback();
                            $error = 'تعذر خصم رصيد المحفظة / Wallet debit could not be completed';
                        } else {
                            $ledgerStmt = $conn->prepare(
                                "INSERT INTO wallet_transactions
                                    (user_id, booking_id, transaction_type, reason, amount, balance_after, reference)
                                 VALUES (?, ?, 'debit', 'booking', ?, ?, ?)"
                            );
                            $ledgerStmt->bind_param('iidds', $userId, $bookingId, $amount, $balanceAfter, $transactionId);
                            $ledgerStmt->execute();
                        }

                        $updateWalletStmt->close();
                        $walletStmt->close();
                    }
                }

                if ($error === '') {
                    $updateBookingStmt = $conn->prepare(
                        "UPDATE bookings
                         SET status = 'confirmed', payment_status = 'paid',
                             payment_method = ?, transaction_id = ?
                         WHERE booking_id = ? AND user_id = ?
                           AND status = 'pending' AND payment_status = 'pending'"
                    );
                    $updateBookingStmt->bind_param('ssii', $selectedPaymentMethod, $transactionId, $bookingId, $userId);
                    $updateBookingStmt->execute();

                    if ($updateBookingStmt->affected_rows !== 1) {
                        $conn->rollback();
                        $error = 'تعذر تأكيد الحجز / Booking confirmation failed';
                    } else {
                        $paymentStmt = $conn->prepare(
                            "INSERT INTO payments (booking_id, amount, payment_method, transaction_id, payment_status)
                             VALUES (?, ?, ?, ?, 'success')"
                        );
                        $paymentStmt->bind_param('idss', $bookingId, $amount, $selectedPaymentMethod, $transactionId);
                        $paymentStmt->execute();
                        create_notification(
                            $conn,
                            $userId,
                            'booking_confirmed',
                            'Booking confirmed',
                            'Your booking for ' . $booking['room_name'] . ' on ' . $booking['booking_date'] . ' is confirmed.',
                            'booking',
                            $bookingId
                        );
                        audit_log($conn, 'booking.payment_completed', 'booking', $bookingId, [
                            'payment_method' => $selectedPaymentMethod,
                            'amount' => $amount,
                        ]);
                        $conn->commit();
                        $updateBookingStmt->close();
                        $paymentStmt->close();
                        $lockedBookingStmt->close();
                        $stmt->close();
                        $conn->close();
                        header('Location: booking_confirmation.php?booking_id=' . $bookingId);
                        exit();
                    }

                    $updateBookingStmt->close();
                }
            }

            $lockedBookingStmt->close();
        } catch (mysqli_sql_exception $exception) {
            $conn->rollback();
            error_log('Booking payment failed: ' . $exception->getMessage());
            $error = 'فشل الدفع / Payment failed. Please try again.';
        }
    }
}

$stmt->close();
$balanceStmt = $conn->prepare("SELECT wallet_balance FROM users WHERE user_id = ?");
$balanceStmt->bind_param('i', $userId);
$balanceStmt->execute();
$walletBalance = (float) ($balanceStmt->get_result()->fetch_assoc()['wallet_balance'] ?? 0);

include '../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h2><i class="fas fa-credit-card"></i> الدفع / Payment</h2>
</div>

<div class="row g-4">
    <div class="col-md-6">
        <div class="card">
            <div class="card-header bg-info text-white">
                <h5 class="mb-0"><i class="fas fa-receipt"></i> ملخص الحجز / Booking Summary</h5>
            </div>
            <div class="card-body">
                <p><strong>رقم الحجز / Booking ID:</strong> #<?= h($booking['booking_id']) ?></p>
                <p><strong>الغرفة / Room:</strong> <?= h($booking['room_name']) ?></p>
                <p><strong>التاريخ / Date:</strong> <?= h($booking['booking_date']) ?></p>
                <p><strong>الوقت / Time:</strong> <?= h($booking['start_time']) ?> - <?= h($booking['end_time']) ?></p>
                <p><strong>المدة / Duration:</strong> <?= h($booking['duration_hours']) ?> ساعة / hours</p>
                <hr>
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span><?= h(number_format((float) $booking['price_per_hour'], 2)) ?> جنيه × <?= h(rtrim(rtrim(number_format((float) $booking['duration_hours'], 2), '0'), '.')) ?> ساعة</span>
                    <strong><?= h(number_format((float) $booking['total_amount'], 2)) ?> جنيه</strong>
                </div>
                <hr>
                <div class="payment-total d-flex justify-content-between align-items-center">
                    <span>الإجمالي المطلوب / Total due</span>
                    <strong><?= h(number_format((float) $booking['total_amount'], 2)) ?> <small>جنيه / EGP</small></strong>
                </div>
                <p class="mb-0 mt-3 text-muted">رصيد المحفظة / Wallet balance: <strong><?= h(number_format($walletBalance, 2)) ?> EGP</strong></p>
            </div>
        </div>
    </div>
    <div class="col-md-6">
        <div class="card">
            <div class="card-header bg-warning text-dark">
                <h5 class="mb-0"><i class="fas fa-credit-card"></i> طريقة الدفع / Payment method</h5>
            </div>
            <div class="card-body">
                <?php if ($error !== ''): ?>
                    <div class="alert alert-danger" role="alert"><?= h($error) ?></div>
                <?php endif; ?>

                <form method="POST" action="" data-confirm="تأكيد الدفع؟ / Confirm this payment?" data-wallet-confirm="سيتم خصم قيمة الحجز من رصيد محفظتك. هل تريد المتابعة؟ / The booking amount will be deducted from your wallet. Continue?" data-wallet-balance="<?= h(number_format($walletBalance, 2, '.', '')) ?>" data-booking-total="<?= h(number_format((float) $booking['total_amount'], 2, '.', '')) ?>">
                    <?= csrf_field() ?>
                    <fieldset class="mb-3">
                        <legend class="form-label fs-6">اختر طريقة الدفع / Choose payment method</legend>
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="payment_method" id="payWallet" value="wallet" <?= $selectedPaymentMethod === 'wallet' ? 'checked' : '' ?>>
                                <label class="form-check-label" for="payWallet">
                                    المحفظة / Wallet
                                    <strong class="text-success ms-1">(<?= h(number_format($walletBalance, 2)) ?> EGP)</strong>
                                </label>
                            </div>
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="payment_method" id="payOnline" value="online" <?= $selectedPaymentMethod === 'online' ? 'checked' : '' ?>>
                            <label class="form-check-label" for="payOnline">بطاقة (محاكاة) / Card (simulated)</label>
                        </div>
                    </fieldset>
                    <div class="alert alert-warning" id="walletInsufficientAlert" hidden>
                        رصيد المحفظة غير كافٍ لسداد هذا الحجز. يمكنك الشحن من صفحة المحفظة أو اختيار البطاقة.
                        / Insufficient wallet balance. Top up or choose card.
                    </div>

                    <div id="cardPaymentFields">
                        <div class="mb-3">
                            <label for="card_number" class="form-label">رقم البطاقة / Card Number</label>
                            <input type="text" class="form-control" id="card_number" name="card_number" placeholder="1234 5678 9012 3456" maxlength="19" autocomplete="cc-number">
                        </div>
                        <div class="mb-3">
                            <label for="card_name" class="form-label">اسم حامل البطاقة / Cardholder Name</label>
                            <input type="text" class="form-control" id="card_name" name="card_name" placeholder="JOHN DOE" autocomplete="cc-name">
                        </div>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="expiry" class="form-label">تاريخ الانتهاء / Expiry (MM/YY)</label>
                                <input type="text" class="form-control" id="expiry" name="expiry" placeholder="MM/YY" maxlength="5" autocomplete="cc-exp">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="cvv" class="form-label">CVV</label>
                                <input type="password" class="form-control" id="cvv" name="cvv" placeholder="123" maxlength="4" autocomplete="cc-csc">
                            </div>
                        </div>
                        <div class="alert alert-info">
                            <small><i class="fas fa-info-circle"></i> هذا دفع محاكاة فقط؛ لا تحفظ بيانات البطاقة ولا يتم تحصيل أي أموال.</small>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-success w-100">
                        <i class="fas fa-lock"></i> تأكيد الدفع / Confirm payment
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
    (() => {
        const paymentForm = document.querySelector('form[data-wallet-confirm]');
        const methodInputs = document.querySelectorAll('input[name="payment_method"]');
        const cardFields = document.getElementById('cardPaymentFields');
        const cardInputs = cardFields.querySelectorAll('input');
        const submitButton = paymentForm.querySelector('button[type="submit"]');
        const insufficientAlert = document.getElementById('walletInsufficientAlert');
        const walletBalance = Number(paymentForm.dataset.walletBalance || 0);
        const bookingTotal = Number(paymentForm.dataset.bookingTotal || 0);

        function updatePaymentFields() {
            const walletSelected = document.getElementById('payWallet').checked;
            cardFields.hidden = walletSelected;
            cardInputs.forEach((input) => {
                input.required = !walletSelected;
                input.disabled = walletSelected;
            });
            const insufficientWallet = walletSelected && walletBalance < bookingTotal;
            submitButton.disabled = insufficientWallet;
            if (insufficientAlert) {
                insufficientAlert.hidden = !insufficientWallet;
            }
            paymentForm.dataset.confirm = insufficientWallet
                ? 'رصيد المحفظة غير كافٍ لإتمام الحجز. / Insufficient wallet balance.'
                : (walletSelected
                ? paymentForm.dataset.walletConfirm
                : 'تأكيد الدفع المحاكى؟ / Confirm this simulated payment?');
        }

        methodInputs.forEach((input) => input.addEventListener('change', updatePaymentFields));
        updatePaymentFields();
    })();
</script>

<?php
$balanceStmt->close();
$conn->close();
include '../includes/footer.php';
?>
