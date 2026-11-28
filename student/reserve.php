<?php
session_start();
require_once '../includes/functions.php';
require_once '../config/database.php';
requireRole('student');

$roomId = filter_var($_GET['id'] ?? 0, FILTER_VALIDATE_INT);
$roomId = $roomId === false ? 0 : $roomId;
$conn = db_connect();
$roomStmt = $conn->prepare("SELECT room_id, room_name, capacity, location, price_per_hour FROM rooms WHERE room_id = ? AND status = 'available'");
$roomStmt->bind_param('i', $roomId);
$roomStmt->execute();
$room = $roomStmt->get_result()->fetch_assoc();
$databaseClock = $conn->query('SELECT CURDATE() AS db_today, CURTIME() AS db_time')->fetch_assoc();
$today = $databaseClock['db_today'];
$currentTime = $databaseClock['db_time'];

if (!$room) {
    header('Location: rooms.php?error=' . rawurlencode('Room not available'));
    exit();
}

$error = '';
$waitlistSuggested = false;
$bookingDate = $today;
$startTime = '';
$endTime = '';
$purpose = '';
$isPublic = false;
$maxBuddies = 0;
$formAction = 'booking';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf_token();
    $formAction = $_POST['form_action'] ?? 'booking';
    $bookingDate = sanitize($_POST['booking_date'] ?? '');
    $startTime = sanitize($_POST['start_time'] ?? '');
    $endTime = sanitize($_POST['end_time'] ?? '');
    $purpose = sanitize($_POST['purpose'] ?? '');
    $isPublic = isset($_POST['is_public']) && $_POST['is_public'] === '1';
    $maxBuddiesValue = filter_var($_POST['max_buddies'] ?? 0, FILTER_VALIDATE_INT);
    $maxBuddies = $maxBuddiesValue === false ? -1 : $maxBuddiesValue;
    $date = DateTime::createFromFormat('!Y-m-d', $bookingDate);
    $start = DateTime::createFromFormat('!H:i', $startTime);
    $end = DateTime::createFromFormat('!H:i', $endTime);
    $validDate = $date && $date->format('Y-m-d') === $bookingDate && $bookingDate >= $today;
    $validTimes = $start && $start->format('H:i') === $startTime &&
        $end && $end->format('H:i') === $endTime &&
        $startTime >= '08:00' && $endTime <= '22:00' &&
        (int) $start->format('i') % 30 === 0 &&
        ($bookingDate > $today || ($bookingDate === $today && $startTime . ':00' > $currentTime));
    $durationHours = $validTimes ? ($end->getTimestamp() - $start->getTimestamp()) / 3600 : 0;

    if (!$validDate) {
        $error = 'يرجى اختيار تاريخ صحيح ليس في الماضي / Choose a valid date that is not in the past';
    } elseif (!$validTimes || $durationHours < 1 || $durationHours > 4 || abs($durationHours - round($durationHours)) > 0.000001) {
        $error = 'يرجى اختيار فترة زمنية متاحة / Choose a valid available time slot';
    } elseif (mb_strlen($purpose, 'UTF-8') > 255) {
        $error = 'الغرض من الحجز يجب ألا يتجاوز 255 حرفاً / Purpose must be 255 characters or fewer';
    } elseif (!in_array($formAction, ['booking', 'waitlist'], true)) {
        $error = 'الطلب غير صالح / Invalid request';
    } elseif ($formAction === 'booking' && $isPublic && ($maxBuddies < 1 || $maxBuddies > (int) $room['capacity'] - 1)) {
        $error = 'حدد عدداً صحيحاً للمشاركين لا يتجاوز سعة الغرفة / Choose a valid participant limit within room capacity';
    } else {
        $durationHours = (float) $durationHours;
        $totalAmount = $durationHours * (float) $room['price_per_hour'];
        $conn->begin_transaction();

        try {
            $lockRoom = $conn->prepare("SELECT room_id FROM rooms WHERE room_id = ? AND status = 'available' FOR UPDATE");
            $lockRoom->bind_param('i', $roomId);
            $lockRoom->execute();
            $roomStillAvailable = $lockRoom->get_result()->fetch_assoc();
            $lockRoom->close();

            if (!$roomStillAvailable) {
                $conn->rollback();
                $error = 'الغرفة لم تعد متاحة / Room is no longer available';
            } else {
                $conflictStmt = $conn->prepare(
                    "SELECT booking_id
                     FROM bookings
                     WHERE room_id = ?
                       AND booking_date = ?
                       AND status IN ('pending', 'confirmed', 'checked_in')
                       AND start_time < ?
                       AND end_time > ?
                     LIMIT 1"
                );
                $conflictStmt->bind_param('isss', $roomId, $bookingDate, $endTime, $startTime);
                $conflictStmt->execute();
                $hasConflict = (bool) $conflictStmt->get_result()->fetch_assoc();
                $conflictStmt->close();

                if ($formAction === 'waitlist') {
                    if (!$hasConflict) {
                        $conn->rollback();
                        $error = 'هذا التوقيت أصبح متاحاً، يمكنك حجزه الآن / This slot is now available; you can book it now';
                    } else {
                        $existingWaitlistStmt = $conn->prepare(
                            "SELECT waitlist_id
                             FROM waitlist
                             WHERE room_id = ? AND user_id = ? AND booking_date = ?
                               AND start_time = ? AND end_time = ?
                               AND status IN ('waiting', 'notified')
                             LIMIT 1"
                        );
                        $existingWaitlistStmt->bind_param('iisss', $roomId, $_SESSION['user_id'], $bookingDate, $startTime, $endTime);
                        $existingWaitlistStmt->execute();
                        $alreadyWaiting = (bool) $existingWaitlistStmt->get_result()->fetch_assoc();
                        $existingWaitlistStmt->close();

                        if ($alreadyWaiting) {
                            $conn->rollback();
                            header('Location: rooms.php?waitlist=exists');
                            exit();
                        }

                        $waitlistStmt = $conn->prepare(
                            "INSERT INTO waitlist (room_id, user_id, booking_date, start_time, end_time, status)
                             VALUES (?, ?, ?, ?, ?, 'waiting')"
                        );
                        $waitlistStmt->bind_param('iisss', $roomId, $_SESSION['user_id'], $bookingDate, $startTime, $endTime);
                        $waitlistStmt->execute();
                        $waitlistStmt->close();
                        $conn->commit();
                        header('Location: rooms.php?waitlist=joined');
                        exit();
                    }
                } elseif ($hasConflict) {
                    $conn->rollback();
                    $waitlistSuggested = true;
                    $formAction = 'booking';
                    $error = 'هذا التوقيت حُجز للتو. يمكنك الانضمام لقائمة الانتظار للفترة نفسها / This slot was just booked. You can join its waitlist';
                } else {
                    $storedMaxBuddies = $isPublic ? $maxBuddies : 0;
                    $insertStmt = $conn->prepare(
                        "INSERT INTO bookings
                            (user_id, room_id, booking_date, start_time, end_time, duration_hours, total_amount, purpose, status, payment_status, is_public, max_buddies)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending', 'pending', ?, ?)"
                    );
                    $insertStmt->bind_param(
                        'iisssddsii',
                        $_SESSION['user_id'],
                        $roomId,
                        $bookingDate,
                        $startTime,
                        $endTime,
                        $durationHours,
                        $totalAmount,
                        $purpose,
                        $isPublic,
                        $storedMaxBuddies
                    );
                    $insertStmt->execute();
                    $bookingId = $conn->insert_id;
                    $insertStmt->close();
                    $conn->commit();
                    header('Location: payment.php?booking_id=' . $bookingId);
                    exit();
                }
            }
        } catch (mysqli_sql_exception $exception) {
            $conn->rollback();
            error_log('Booking creation failed: ' . $exception->getMessage());
            $error = 'حدث خطأ أثناء الحجز / Error during booking. Please try again.';
        }
    }
}

include '../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h2><i class="fas fa-calendar-plus"></i> حجز غرفة / Reserve Room</h2>
    <a href="room_details.php?id=<?= h($roomId) ?>" class="btn btn-secondary"><i class="fas fa-arrow-right"></i> العودة / Back</a>
</div>

<div class="booking-stepper mb-4" aria-label="خطوات الحجز / Booking steps">
    <div class="booking-step is-active" data-step-indicator="1"><span>1</span> اختر الموعد / Select time</div>
    <div class="booking-step" data-step-indicator="2"><span>2</span> راجع وأكد / Review</div>
</div>

<?php if ($error !== ''): ?>
    <div class="alert alert-danger" role="alert"><?= h($error) ?></div>
<?php endif; ?>
<?php if (($_GET['waitlist'] ?? '') === 'joined'): ?>
    <div class="alert alert-success" role="status">تمت إضافتك إلى قائمة الانتظار / You joined the waitlist.</div>
<?php elseif (($_GET['waitlist'] ?? '') === 'exists'): ?>
    <div class="alert alert-info" role="status">أنت بالفعل في قائمة الانتظار لهذه الفترة / You are already on this slot's waitlist.</div>
<?php endif; ?>

<div class="row g-4">
    <div class="col-lg-4">
        <div class="card booking-room-summary">
            <div class="card-header bg-primary text-white">
                <h5 class="mb-0"><?= h($room['room_name']) ?></h5>
            </div>
            <div class="card-body">
                <p><i class="fas fa-users"></i> السعة: <?= h($room['capacity']) ?></p>
                <p><i class="fas fa-map-marker-alt"></i> <?= h($room['location']) ?></p>
                <div class="payment-total mt-3">
                    <span class="d-block small">السعر بالساعة / Hourly price</span>
                    <strong><?= h(number_format((float) $room['price_per_hour'], 2)) ?> <small>جنيه / EGP</small></strong>
                </div>
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <form method="POST" action="" id="bookingForm" data-slots-url="available_slots.php" data-room-id="<?= h($roomId) ?>" data-hourly-price="<?= h($room['price_per_hour']) ?>" data-waitlist-suggested="<?= $waitlistSuggested ? '1' : '0' ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="form_action" id="bookingFormAction" value="<?= h($formAction) ?>">
            <input type="hidden" name="start_time" id="selectedStartTime" value="<?= h($startTime) ?>">
            <input type="hidden" name="end_time" id="selectedEndTime" value="<?= h($endTime) ?>">

            <section class="card booking-step-panel" data-step-panel="1">
                <div class="card-header bg-success text-white">
                    <h5 class="mb-0"><i class="fas fa-clock"></i> اختر التاريخ والوقت / Select date and time</h5>
                </div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="bookingDate" class="form-label">تاريخ الحجز / Booking date</label>
                            <input type="date" class="form-control" id="bookingDate" name="booking_date" min="<?= h($today) ?>" value="<?= h($bookingDate) ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label for="bookingDuration" class="form-label">مدة الحجز / Duration</label>
                            <select class="form-select" id="bookingDuration">
                                <option value="1">ساعة واحدة / 1 hour</option>
                                <option value="2">ساعتان / 2 hours</option>
                                <option value="3">3 ساعات / 3 hours</option>
                                <option value="4">4 ساعات / 4 hours</option>
                            </select>
                        </div>
                    </div>
                    <div class="mt-4">
                        <div class="d-flex justify-content-between align-items-center gap-2 mb-2">
                            <h6 class="mb-0">الفترات المتاحة / Available time slots</h6>
                            <span class="small text-muted" id="slotSelectionSummary" aria-live="polite"></span>
                        </div>
                        <div id="timeSlotsGrid" class="time-slots-grid" role="group" aria-label="الفترات الزمنية المتاحة"></div>
                        <div id="timeSlotsStatus" class="small text-muted mt-2" role="status" aria-live="polite">
                            اختر تاريخاً لعرض الأوقات المتاحة / Select a date to view available times.
                        </div>
                        <div id="waitlistPanel" class="waitlist-panel mt-3" <?= $waitlistSuggested ? '' : 'hidden' ?>>
                            <p class="mb-2"><strong>هذه الفترة مشغولة / This time is busy.</strong> يمكنك طلب الانضمام لقائمة الانتظار.</p>
                            <p class="small text-muted mb-2" id="waitlistSelectionSummary">
                                <?= $waitlistSuggested ? h($bookingDate . ' · ' . $startTime . ' – ' . $endTime) : '' ?>
                            </p>
                            <button type="submit" class="btn btn-outline-primary" id="joinWaitlistButton">
                                <i class="fas fa-hourglass-half"></i> الانضمام لقائمة الانتظار / Join waitlist
                            </button>
                        </div>
                    </div>
                    <div class="d-flex justify-content-end mt-4">
                        <button type="button" class="btn btn-primary" id="continueBooking" disabled>
                            متابعة / Continue <i class="fas fa-arrow-left"></i>
                        </button>
                    </div>
                </div>
            </section>

            <section class="card booking-step-panel" data-step-panel="2" hidden>
                <div class="card-header bg-primary text-white">
                    <h5 class="mb-0"><i class="fas fa-clipboard-check"></i> مراجعة الحجز / Review booking</h5>
                </div>
                <div class="card-body">
                    <div class="booking-review mb-3">
                        <p><strong>الغرفة / Room:</strong> <?= h($room['room_name']) ?></p>
                        <p><strong>التاريخ / Date:</strong> <span id="reviewDate">-</span></p>
                        <p><strong>الوقت / Time:</strong> <span id="reviewTime">-</span></p>
                        <p><strong>المدة / Duration:</strong> <span id="reviewDuration">-</span></p>
                        <p><strong>الإجمالي / Total:</strong> <span id="reviewTotal">-</span> جنيه</p>
                    </div>
                    <div class="mb-3">
                        <label for="purpose" class="form-label">الغرض من الحجز / Purpose (optional)</label>
                        <textarea class="form-control" id="purpose" name="purpose" rows="3" maxlength="255" placeholder="مثال: مجموعة مذاكرة / Group study"><?= h($purpose) ?></textarea>
                    </div>
                    <div class="card bg-body-tertiary mb-3">
                        <div class="card-body">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" role="switch" id="publicBooking" name="is_public" value="1" <?= $isPublic ? 'checked' : '' ?> <?= (int) $room['capacity'] < 2 ? 'disabled' : '' ?>>
                                <label class="form-check-label" for="publicBooking">جلسة عامة للمذاكرة الجماعية / Public study session</label>
                            </div>
                            <?php if ((int) $room['capacity'] < 2): ?>
                                <div class="form-text">لا تسمح سعة هذه الغرفة بانضمام مشاركين إضافيين / This room has no capacity for additional participants.</div>
                            <?php endif; ?>
                            <div class="mt-3" id="maxBuddiesField" <?= $isPublic ? '' : 'hidden' ?>>
                                <label for="maxBuddies" class="form-label">عدد الطلاب الذين يمكنهم الانضمام / Number of students who can join</label>
                                <input type="number" class="form-control" id="maxBuddies" name="max_buddies" min="1" max="<?= max(1, (int) $room['capacity'] - 1) ?>" value="<?= $isPublic ? h($maxBuddies) : '1' ?>" <?= $isPublic ? 'required' : 'disabled' ?>>
                                <div class="form-text">الحد الأقصى <?= h(max(0, (int) $room['capacity'] - 1)) ?> مشاركاً، بما لا يتجاوز سعة الغرفة.</div>
                            </div>
                        </div>
                    </div>
                    <div class="d-flex justify-content-between gap-2">
                        <button type="button" class="btn btn-outline-secondary" id="backToSlots">
                            <i class="fas fa-arrow-right"></i> تعديل الموعد / Change time
                        </button>
                        <button type="submit" class="btn btn-success">
                            متابعة للدفع / Proceed to payment <i class="fas fa-arrow-left"></i>
                        </button>
                    </div>
                </div>
            </section>
        </form>
    </div>
</div>

<?php
$roomStmt->close();
$conn->close();
include '../includes/footer.php';
?>
