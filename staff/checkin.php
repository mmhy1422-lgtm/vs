<?php
session_start();
require_once '../includes/functions.php';
require_once '../config/database.php';
requireRole(['staff', 'manager']);
$connection = db_connect();
$attendanceSchemaReady = phase4_attendance_schema_ready($connection);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf_token();
    if (!$attendanceSchemaReady) {
        $connection->close();
        header('Location: checkin.php?result=migration_required');
        exit();
    }

    $token = $_POST['qr_token'] ?? '';
    if (!is_string($token) || !preg_match('/^SRB1\.([1-9][0-9]{0,9})\.([a-f0-9]{64})$/D', $token, $tokenParts)) {
        header('Location: checkin.php?result=invalid');
        exit();
    }

    $bookingId = filter_var($tokenParts[1], FILTER_VALIDATE_INT);
    if ($bookingId === false || $bookingId < 1) {
        header('Location: checkin.php?result=invalid');
        exit();
    }
    $connection->begin_transaction();

    try {
        $stmt = $connection->prepare(
            'SELECT booking_id, user_id, room_id, booking_date, start_time, end_time, status, qr_code_hash,
                    UNIX_TIMESTAMP(TIMESTAMP(booking_date, start_time)) AS starts_at_epoch,
                    UNIX_TIMESTAMP(TIMESTAMP(booking_date, end_time)) AS ends_at_epoch
             FROM bookings WHERE booking_id = ? FOR UPDATE'
        );
        $stmt->bind_param('i', $bookingId);
        $stmt->execute();
        $booking = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        $expectedToken = $booking ? booking_qr_token($booking) : null;
        $submittedHash = hash('sha256', $token);
        if (
            !$booking ||
            $expectedToken === null ||
            !hash_equals($expectedToken, $token) ||
            !is_string($booking['qr_code_hash']) ||
            !hash_equals($booking['qr_code_hash'], $submittedHash)
        ) {
            $connection->rollback();
            header('Location: checkin.php?result=invalid');
            $connection->close();
            exit();
        }

        $clock = $connection->query('SELECT UNIX_TIMESTAMP(NOW()) AS current_epoch, CURDATE() AS db_date')->fetch_assoc();
        $now = (int) $clock['current_epoch'];
        $startsAt = (int) $booking['starts_at_epoch'];
        $endsAt = (int) $booking['ends_at_epoch'];

        if ($booking['status'] === 'confirmed') {
            if ($now < $startsAt - 1800 || $now >= $endsAt) {
                $connection->rollback();
                header('Location: checkin.php?result=outside_window');
                $connection->close();
                exit();
            }

            $update = $connection->prepare(
                "UPDATE bookings SET status = 'checked_in', checked_in_at = NOW()
                 WHERE booking_id = ? AND status = 'confirmed'"
            );
            $update->bind_param('i', $bookingId);
            $update->execute();
            $updated = $update->affected_rows === 1;
            $update->close();
            if (!$updated) {
                throw new RuntimeException('Booking changed while recording check-in.');
            }
            audit_log($connection, 'booking.checked_in', 'booking', $bookingId, [
                'room_id' => (int) $booking['room_id'],
            ]);
            $resultCode = 'checked_in';
        } elseif ($booking['status'] === 'checked_in' && $booking['booking_date'] === $clock['db_date']) {
            $update = $connection->prepare(
                "UPDATE bookings SET status = 'completed', checked_out_at = NOW()
                 WHERE booking_id = ? AND status = 'checked_in'"
            );
            $update->bind_param('i', $bookingId);
            $update->execute();
            $updated = $update->affected_rows === 1;
            $update->close();
            if (!$updated) {
                throw new RuntimeException('Booking changed while recording check-out.');
            }
            audit_log($connection, 'booking.checked_out', 'booking', $bookingId, [
                'room_id' => (int) $booking['room_id'],
            ]);
            $resultCode = 'checked_out';
        } else {
            $connection->rollback();
            header('Location: checkin.php?result=inactive');
            $connection->close();
            exit();
        }

        $connection->commit();
        $connection->close();
        header('Location: checkin.php?result=' . $resultCode);
        exit();
    } catch (Throwable $exception) {
        $connection->rollback();
        error_log('Staff QR attendance update failed: ' . $exception->getMessage());
        $connection->close();
        header('Location: checkin.php?result=error');
        exit();
    }
}

$resultMessages = [
    'checked_in' => ['success', t('checkin_success')],
    'checked_out' => ['success', t('checkout_success')],
    'invalid' => ['danger', t('invalid_qr')],
    'outside_window' => ['warning', t('checkin_window')],
    'inactive' => ['warning', t('booking_not_active')],
    'error' => ['danger', t('error')],
];
$connection->close();
include '../includes/header.php';
?>

<section class="card mx-auto" style="max-width: 720px" aria-labelledby="checkinHeading">
    <div class="card-header">
        <h1 class="h5 mb-0" id="checkinHeading"><i class="fas fa-qrcode"></i> <?= h(t('scan_qr')) ?></h1>
    </div>
    <div class="card-body">
        <p><?= h(t('attendance_help')) ?></p>
        <?php if (!$attendanceSchemaReady): ?>
            <div class="alert alert-warning" role="status"><?= h(t('phase4_migration_required')) ?></div>
        <?php endif; ?>
        <?php $resultCode = $_GET['result'] ?? ''; ?>
        <?php if (is_string($resultCode) && isset($resultMessages[$resultCode])): ?>
            <div class="alert alert-<?= h($resultMessages[$resultCode][0]) ?>" role="status"><?= h($resultMessages[$resultCode][1]) ?></div>
        <?php endif; ?>
        <div id="qrScanner" class="mb-3" aria-label="<?= h(t('scan_qr')) ?>"></div>
        <button type="button" class="btn btn-outline-primary mb-3" id="startQrScanner"><?= h(t('start_scanner')) ?></button>
        <p class="small text-muted"><?= h(t('camera_hint')) ?></p>
        <form method="POST" action="checkin.php">
            <?= csrf_field() ?>
            <label class="form-label" for="qrToken"><?= h(t('qr_token')) ?></label>
            <input class="form-control mb-3" id="qrToken" name="qr_token" type="text" maxlength="102" autocomplete="off" required>
            <button type="submit" class="btn btn-primary"><?= h(t('submit_qr')) ?></button>
        </form>
    </div>
</section>

<script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>
<script>
    (() => {
        const startButton = document.getElementById('startQrScanner');
        const tokenInput = document.getElementById('qrToken');
        if (!startButton || !tokenInput || !window.Html5Qrcode) return;
        const scanner = new Html5Qrcode('qrScanner');
        startButton.addEventListener('click', async () => {
            startButton.disabled = true;
            try {
                await scanner.start(
                    { facingMode: 'environment' },
                    { fps: 10, qrbox: { width: 240, height: 240 } },
                    async (decodedText) => {
                        tokenInput.value = decodedText;
                        await scanner.stop();
                        document.querySelector('form[action="checkin.php"]').requestSubmit();
                    }
                );
            } catch (error) {
                startButton.disabled = false;
                if (window.Swal) {
                    window.Swal.fire({ icon: 'error', text: error.message || 'Could not start camera scanner.' });
                }
            }
        });
    })();
</script>
<?php include '../includes/footer.php'; ?>
