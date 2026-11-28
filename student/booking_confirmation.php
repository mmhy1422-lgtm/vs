<?php
session_start();
require_once '../includes/functions.php';
require_once '../config/database.php';
requireRole('student');

$booking_id = isset($_GET['booking_id']) ? intval($_GET['booking_id']) : 0;
$conn = db_connect();
$stmt = $conn->prepare("SELECT b.*, r.room_name FROM bookings b JOIN rooms r ON b.room_id = r.room_id WHERE b.booking_id = ? AND b.user_id = ?");
$stmt->bind_param("ii", $booking_id, $_SESSION['user_id']);
$stmt->execute();
$result = $stmt->get_result();
$booking = $result->fetch_assoc();

if (!$booking) {
    header('Location: bookings.php');
    exit();
}

$qrToken = ensure_booking_qr_token($conn, $booking);
$includeQrCodeLibrary = $qrToken !== null;
include '../includes/header.php';
?>

<div class="row justify-content-center">
    <div class="col-md-8">
        <div class="card border-success">
            <div class="card-header bg-success text-white text-center">
                <h3 class="mb-0"><i class="fas fa-check-circle"></i> <?= h(t('confirmed_success')) ?></h3>
            </div>
            <div class="card-body">
                <div class="text-center mb-4">
                    <i class="fas fa-check-circle fa-5x text-success"></i>
                </div>
                <div class="row">
                    <div class="col-md-6">
                        <p><strong><?= h(t('booking_id')) ?>:</strong> #<?php echo h($booking['booking_id']); ?></p>
                        <p><strong><?= h(t('student')) ?>:</strong> <?php echo h($_SESSION['full_name']); ?></p>
                        <p><strong><?= h(t('room')) ?>:</strong> <?php echo h($booking['room_name']); ?></p>
                        <p><strong><?= h(t('purpose')) ?>:</strong> <?php echo h($booking['purpose'] ?: 'N/A'); ?></p>
                    </div>
                    <div class="col-md-6">
                        <p><strong><?= h(t('date')) ?>:</strong> <?php echo h($booking['booking_date']); ?></p>
                        <p><strong><?= h(t('time')) ?>:</strong> <?php echo h($booking['start_time']); ?> - <?php echo h($booking['end_time']); ?></p>
                        <p><strong><?= h(t('duration')) ?>:</strong> <?php echo h($booking['duration_hours']); ?> <?= h(t('hours')) ?></p>
                        <p><strong><?= h(t('amount')) ?>:</strong> <?php echo h($booking['total_amount']); ?> <?= h(t('currency')) ?></p>
                        <p><strong><?= h(t('transaction_id')) ?>:</strong> <?php echo h($booking['transaction_id']); ?></p>
                    </div>
                </div>
                <hr>
                <div class="alert alert-success text-center" data-swal-success>
                    <strong><?= h(t('booking_confirmed')) ?></strong>
                </div>
                <?php if ($qrToken !== null): ?>
                    <section class="text-center my-4" aria-labelledby="bookingQrHeading">
                        <h4 class="h6" id="bookingQrHeading"><?= h(t('qr_attendance')) ?></h4>
                        <p class="text-muted small"><?= h(t('attendance_help')) ?></p>
                        <div class="d-inline-block p-3 bg-white border rounded" data-qr-code data-qr-token="<?= h($qrToken) ?>" aria-label="<?= h(t('qr_attendance')) ?>"></div>
                    </section>
                <?php elseif (in_array($booking['status'], ['confirmed', 'checked_in'], true)): ?>
                    <div class="alert alert-warning" role="status">
                        <?= h(database_column_exists($conn, 'bookings', 'qr_code_hash') ? t('qr_secret_missing') : t('phase4_migration_required')) ?>
                    </div>
                <?php endif; ?>
                <div class="text-center">
                    <?php if ($qrToken !== null): ?>
                        <button type="button" class="btn btn-outline-success" data-bs-toggle="modal" data-bs-target="#bookingQrModal">
                            <i class="fas fa-qrcode"></i> عرض الـ QR مرة أخرى / Reopen QR
                        </button>
                    <?php endif; ?>
                    <a href="bookings.php" class="btn btn-primary">
                        <i class="fas fa-list"></i> <?= h(t('my_bookings')) ?>
                    </a>
                    <a href="rooms.php" class="btn btn-success">
                        <i class="fas fa-search"></i> <?= h(t('reserve_room')) ?>
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>

<?php if ($qrToken !== null): ?>
<div class="modal fade" id="bookingQrModal" tabindex="-1" aria-labelledby="bookingQrModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="bookingQrModalTitle"><?= h(t('qr_attendance')) ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body text-center">
                <p class="text-muted"><?= h(t('attendance_help')) ?></p>
                <div class="d-inline-block p-3 bg-white border rounded" data-qr-code data-qr-token="<?= h($qrToken) ?>"></div>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<?php 
$stmt->close();
$conn->close();
include '../includes/footer.php'; 
?>
