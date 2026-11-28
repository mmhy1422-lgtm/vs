<?php
session_start();
require_once '../includes/functions.php';
require_once '../config/database.php';
requireRole('student');

include '../includes/header.php';

$conn = db_connect();
$branchStmt = $conn->prepare("SELECT branch_id, branch_name, address FROM branches WHERE status = 'active' ORDER BY branch_name");
$branchStmt->execute();
$branches = $branchStmt->get_result();
$selectedBranch = filter_var($_GET['branch_id'] ?? 0, FILTER_VALIDATE_INT);
$selectedBranch = $selectedBranch === false || $selectedBranch < 0 ? 0 : $selectedBranch;
$stmt = $conn->prepare(
    "SELECT r.room_id, r.room_name, r.capacity, r.location, r.description, r.facilities, r.price_per_hour, r.image,
            b.branch_name
     FROM rooms r
     JOIN branches b ON b.branch_id = r.branch_id
     WHERE r.status = 'available'
       AND b.status = 'active'
       AND (? = 0 OR r.branch_id = ?)
     ORDER BY r.room_id
     LIMIT 100"
);
$stmt->bind_param('ii', $selectedBranch, $selectedBranch);
$stmt->execute();
$result = $stmt->get_result();
$recommendationsStmt = $conn->prepare(
    "SELECT r.room_id, r.room_name, r.capacity, r.location, r.price_per_hour,
            branch.branch_name, COUNT(history.booking_id) AS preference_score
     FROM rooms r
     JOIN branches branch ON branch.branch_id = r.branch_id AND branch.status = 'active'
     JOIN bookings history ON history.room_id = r.room_id
       AND history.user_id = ?
       AND history.status IN ('confirmed', 'completed')
     WHERE r.status = 'available'
       AND (? = 0 OR r.branch_id = ?)
     GROUP BY r.room_id, r.room_name, r.capacity, r.location, r.price_per_hour, branch.branch_name
     ORDER BY preference_score DESC, r.room_id
     LIMIT 3"
);
$recommendationsStmt->bind_param('iii', $_SESSION['user_id'], $selectedBranch, $selectedBranch);
$recommendationsStmt->execute();
$recommendations = $recommendationsStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$isPersonalizedRecommendation = count($recommendations) > 0;
if (!$isPersonalizedRecommendation) {
    $recommendationsStmt->close();
    $recommendationsStmt = $conn->prepare(
        "SELECT r.room_id, r.room_name, r.capacity, r.location, r.price_per_hour,
                branch.branch_name, COUNT(history.booking_id) AS preference_score
         FROM rooms r
         JOIN branches branch ON branch.branch_id = r.branch_id AND branch.status = 'active'
         LEFT JOIN bookings history ON history.room_id = r.room_id
           AND history.status IN ('confirmed', 'completed')
         WHERE r.status = 'available'
           AND (? = 0 OR r.branch_id = ?)
         GROUP BY r.room_id, r.room_name, r.capacity, r.location, r.price_per_hour, branch.branch_name
         ORDER BY preference_score DESC, r.room_id
         LIMIT 3"
    );
    $recommendationsStmt->bind_param('ii', $selectedBranch, $selectedBranch);
    $recommendationsStmt->execute();
    $recommendations = $recommendationsStmt->get_result()->fetch_all(MYSQLI_ASSOC);
}
$sessionsStmt = $conn->prepare(
    "SELECT b.booking_id, b.user_id AS owner_id, b.booking_date, b.start_time, b.end_time,
            b.max_buddies, r.room_name, r.capacity, r.location, branch.branch_name,
            owner.full_name AS owner_name,
            COUNT(DISTINCT participant.participant_id) AS participant_count,
            MAX(participant.user_id = ?) AS joined_by_me
     FROM bookings b
     JOIN rooms r ON r.room_id = b.room_id
     JOIN branches branch ON branch.branch_id = r.branch_id
     JOIN users owner ON owner.user_id = b.user_id
     LEFT JOIN booking_participants participant ON participant.booking_id = b.booking_id
     WHERE b.is_public = 1
       AND b.max_buddies > 0
       AND b.status IN ('confirmed', 'checked_in')
       AND b.booking_date >= CURDATE()
       AND (b.booking_date > CURDATE() OR b.end_time > CURTIME())
     GROUP BY b.booking_id, b.user_id, b.booking_date, b.start_time, b.end_time,
              b.max_buddies, r.room_name, r.capacity, r.location, branch.branch_name,
              owner.full_name
     HAVING participant_count < LEAST(b.max_buddies, r.capacity - 1)
     ORDER BY b.booking_date, b.start_time
     LIMIT 50"
);
$currentUserId = (int) $_SESSION['user_id'];
$sessionsStmt->bind_param('i', $currentUserId);
$sessionsStmt->execute();
$publicSessions = $sessionsStmt->get_result();
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h2><i class="fas fa-search"></i> <?= h(t('available_rooms')) ?></h2>
</div>

<?php if (isset($_GET['success'])): ?>
    <div class="alert alert-success"><?php echo h($_GET['success']); ?></div>
<?php endif; ?>
<?php if (isset($_GET['error'])): ?>
    <div class="alert alert-danger"><?php echo h($_GET['error']); ?></div>
<?php endif; ?>
<?php
$studyBuddyMessages = [
    'joined' => ['success', 'تم انضمامك لجلسة المذاكرة / You joined the study session.'],
    'exists' => ['info', 'أنت منضم بالفعل لهذه الجلسة / You already joined this session.'],
    'full' => ['warning', 'اكتمل عدد المشاركين / This study session is full.'],
    'owner' => ['info', 'لا يمكنك الانضمام إلى جلستك الخاصة / You cannot join your own session.'],
    'closed' => ['warning', 'الجلسة غير متاحة للانضمام / This session is not open for joining.'],
    'error' => ['danger', 'تعذر الانضمام الآن، حاول مرة أخرى / Could not join right now. Please try again.'],
];
$studyBuddyCode = $_GET['study_buddy'] ?? '';
if (is_string($studyBuddyCode) && isset($studyBuddyMessages[$studyBuddyCode])):
    [$messageType, $messageText] = $studyBuddyMessages[$studyBuddyCode];
?>
    <div class="alert alert-<?= h($messageType) ?>" role="status"><?= h($messageText) ?></div>
<?php endif; ?>
<?php if (($_GET['waitlist'] ?? '') === 'joined'): ?>
    <div class="alert alert-success" role="status">تمت إضافتك إلى قائمة الانتظار / You joined the waitlist.</div>
<?php elseif (($_GET['waitlist'] ?? '') === 'exists'): ?>
    <div class="alert alert-info" role="status">أنت بالفعل في قائمة الانتظار لهذه الفترة / You are already on this slot's waitlist.</div>
<?php endif; ?>

<?php if ($recommendations): ?>
    <section class="mb-4" aria-labelledby="roomRecommendationsHeading">
        <div class="mb-3">
            <h3 class="h5 mb-1" id="roomRecommendationsHeading"><i class="fas fa-wand-magic-sparkles"></i> <?= h(t($isPersonalizedRecommendation ? 'recommended_for_you' : 'popular_rooms')) ?></h3>
            <p class="text-muted small mb-0"><?= h(t($isPersonalizedRecommendation ? 'previous_preferences' : 'popular_preferences')) ?></p>
        </div>
        <div class="row g-3">
            <?php foreach ($recommendations as $recommendation): ?>
                <div class="col-md-4">
                    <article class="card h-100 recommendation-card">
                        <div class="card-body">
                            <span class="badge text-bg-primary mb-2"><i class="fas fa-sparkles"></i> <?= h(t($isPersonalizedRecommendation ? 'preference_match' : 'popular')) ?></span>
                            <h4 class="h6"><?= h($recommendation['room_name']) ?></h4>
                            <p class="small text-muted mb-1"><?= h($recommendation['branch_name']) ?> · <?= h($recommendation['location']) ?></p>
                            <p class="small mb-3"><i class="fas fa-users"></i> <?= h($recommendation['capacity']) ?> · <?= h($recommendation['price_per_hour']) ?> EGP/hour</p>
                            <a class="btn btn-sm btn-outline-primary" href="reserve.php?id=<?= h($recommendation['room_id']) ?>"><?= h(t('reserve_room')) ?></a>
                        </div>
                    </article>
                </div>
            <?php endforeach; ?>
        </div>
    </section>
<?php endif; ?>

<section class="card room-search-panel mb-4" aria-label="<?= h(t('search_rooms')) ?>">
    <div class="card-body">
        <div class="row g-3 align-items-end room-search-toolbar">
            <div class="col-lg-9 col-md-8">
                <label for="roomSearch" class="form-label"><?= h(t('search_rooms_hint')) ?></label>
                <input type="search" class="form-control" id="roomSearch" autocomplete="off" placeholder="Room A101">
            </div>
            <div class="col-lg-3 col-md-4">
                <button type="button" class="btn btn-primary w-100 room-filter-toggle" id="roomFilterToggle" aria-controls="roomFilterPanel" aria-expanded="false">
                    <i class="fas fa-sliders"></i>
                    <span><?= h($_SESSION['lang'] === 'ar' ? 'فلتر' : 'Filter') ?></span>
                    <span class="room-filter-count" id="roomFilterCount" hidden>0</span>
                </button>
            </div>
        </div>
        <div class="room-filter-panel" id="roomFilterPanel" hidden>
            <div class="row g-3 align-items-end">
                <div class="col-sm-6 col-lg-3">
                    <label for="capacityFilter" class="form-label"><?= h(t('minimum_capacity')) ?></label>
                    <input type="number" class="form-control" id="capacityFilter" min="0" max="1000" value="0">
                </div>
                <div class="col-sm-6 col-lg-3">
                    <label for="priceFilter" class="form-label"><?= h(t('maximum_price')) ?></label>
                    <input type="number" class="form-control" id="priceFilter" min="0" step="0.01" value="1000000">
                </div>
                <div class="col-sm-12 col-lg-4">
                    <label for="branchFilter" class="form-label"><?= h(t('branch')) ?></label>
                    <select class="form-select" id="branchFilter">
                        <option value="0"><?= h(t('all_branches')) ?></option>
                        <?php while ($branch = $branches->fetch_assoc()): ?>
                            <option value="<?= h($branch['branch_id']) ?>" <?= $selectedBranch === (int) $branch['branch_id'] ? 'selected' : '' ?>>
                                <?= h($branch['branch_name']) ?><?= $branch['address'] ? ' — ' . h($branch['address']) : '' ?>
                            </option>
                        <?php endwhile; ?>
                    </select>
                </div>
                <div class="col-sm-12 col-lg-2 room-filter-actions">
                    <button type="button" class="btn btn-primary w-100" id="applyRoomFilters">
                        <i class="fas fa-check"></i> <?= h($_SESSION['lang'] === 'ar' ? 'تطبيق' : 'Apply') ?>
                    </button>
                    <button type="button" class="btn btn-outline-secondary w-100" id="resetRoomFilters">
                        <i class="fas fa-rotate-left"></i> <?= h($_SESSION['lang'] === 'ar' ? 'إعادة' : 'Reset') ?>
                    </button>
                </div>
            </div>
        </div>
        <div id="roomSearchStatus" class="small text-muted mt-3" role="status" aria-live="polite"></div>
    </div>
</section>

<section class="mb-4" aria-labelledby="publicSessionsHeading">
    <div class="d-flex justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h3 class="h5 mb-1" id="publicSessionsHeading"><i class="fas fa-user-group"></i> <?= h(t('open_sessions')) ?></h3>
        </div>
    </div>
    <div class="row g-3">
        <?php if ($publicSessions->num_rows > 0): ?>
            <?php while ($session = $publicSessions->fetch_assoc()): ?>
                <?php
                $participantLimit = min((int) $session['max_buddies'], (int) $session['capacity'] - 1);
                $spotsLeft = max(0, $participantLimit - (int) $session['participant_count']);
                $isSessionOwner = (int) $session['owner_id'] === $currentUserId;
                $isAlreadyJoined = (int) $session['joined_by_me'] === 1;
                ?>
                <div class="col-md-6 col-xl-4">
                    <article class="card public-session-card h-100">
                        <div class="card-header d-flex justify-content-between align-items-center gap-2">
                            <strong><i class="fas fa-book-open"></i> <?= h($session['room_name']) ?></strong>
                            <span class="badge text-bg-success"><?= h($spotsLeft) ?> <?= h(t('available_spots')) ?></span>
                        </div>
                        <div class="card-body">
                            <p><i class="fas fa-code-branch"></i> <?= h($session['branch_name']) ?> · <?= h($session['location']) ?></p>
                            <p><i class="fas fa-calendar-day"></i> <?= h($session['booking_date']) ?></p>
                            <p><i class="fas fa-clock"></i> <?= h(substr($session['start_time'], 0, 5)) ?> – <?= h(substr($session['end_time'], 0, 5)) ?></p>
                            <p><i class="fas fa-user"></i> <?= h(t('host')) ?>: <?= h($session['owner_name']) ?></p>
                            <p class="mb-0"><i class="fas fa-users"></i> <?= h($session['participant_count']) ?> / <?= h($session['max_buddies']) ?></p>
                        </div>
                        <div class="card-footer">
                            <?php if ($isSessionOwner): ?>
                                <span class="badge text-bg-secondary"><?= h(t('your_session')) ?></span>
                            <?php elseif ($isAlreadyJoined): ?>
                                <span class="badge text-bg-primary"><?= h(t('joined')) ?></span>
                            <?php else: ?>
                                <form method="POST" action="<?= h($appBasePath) ?>/student/join_study_session.php" data-confirm="الانضمام إلى جلسة المذاكرة هذه؟ / Join this study session?">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="booking_id" value="<?= h($session['booking_id']) ?>">
                                    <button type="submit" class="btn btn-success w-100">
                                        <i class="fas fa-user-plus"></i> <?= h(t('join_session')) ?>
                                    </button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </article>
                </div>
            <?php endwhile; ?>
        <?php else: ?>
            <div class="col-12">
                <div class="alert alert-light border mb-0"><?= h(t('no_bookings')) ?></div>
            </div>
        <?php endif; ?>
    </div>
</section>

<div class="row" id="roomResults" data-search-url="<?= h($appBasePath) ?>/student/search_rooms.php" data-selected-branch="<?= h($selectedBranch) ?>">
    <?php if($result->num_rows > 0): ?>
        <?php while($room = $result->fetch_assoc()): ?>
            <div class="col-md-6 col-lg-4 mb-4 room-result">
                <div class="card room-card h-100">
                    <?php
                    $fallbackRoomImages = [
                        'https://images.unsplash.com/photo-1497366754035-f200968a6e72?auto=format&fit=crop&w=900&q=86',
                        'https://images.unsplash.com/photo-1497366811353-6870744d04b2?auto=format&fit=crop&w=900&q=86',
                        'https://images.unsplash.com/photo-1497366216548-37526070297c?auto=format&fit=crop&w=900&q=86',
                    ];
                    $roomCardImage = h(room_image_url($room['image'] ?? '', $fallbackRoomImages[((int) $room['room_id'] - 1) % count($fallbackRoomImages)]));
                    ?>
                    <div class="room-card-image">
                        <img src="<?= $roomCardImage ?>" alt="<?= h($room['room_name']) ?>" loading="lazy">
                        <span><?= h(t('available')) ?></span>
                    </div>
                    <div class="card-body">
                        <h5><i class="fas fa-door-open"></i> <?= h($room['room_name']) ?></h5>
                        <p><i class="fas fa-users"></i> <strong><?= h(t('capacity_label')) ?>:</strong> <?php echo h($room['capacity']); ?> <?= h(t('people')) ?></p>
                        <p><i class="fas fa-map-marker-alt"></i> <strong><?= h(t('location_label')) ?>:</strong> <?php echo h($room['location']); ?></p>
                        <p><i class="fas fa-code-branch"></i> <strong><?= h(t('branch_label')) ?>:</strong> <?php echo h($room['branch_name']); ?></p>
                        <p><i class="fas fa-money-bill-wave"></i> <strong><?= h(t('price_label')) ?>:</strong> <?php echo h($room['price_per_hour']); ?> <?= h(t('per_hour')) ?></p>
                    </div>
                    <div class="card-footer">
                        <div class="room-card-actions">
                            <a href="room_details.php?id=<?php echo h($room['room_id']); ?>" class="btn btn-outline-primary">
                                <i class="fas fa-eye"></i> <?= h(t('view_details')) ?>
                            </a>
                            <a href="reserve.php?id=<?php echo h($room['room_id']); ?>" class="btn btn-primary">
                                <i class="fas fa-calendar-plus"></i> <?= h(t('reserve_room')) ?>
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        <?php endwhile; ?>
    <?php else: ?>
        <div class="col-12">
            <div class="alert alert-info">
                <i class="fas fa-info-circle"></i> <?= h(t('no_rooms')) ?>
            </div>
        </div>
    <?php endif; ?>
</div>

<?php 
$stmt->close();
$recommendationsStmt->close();
$sessionsStmt->close();
$branchStmt->close();
$conn->close();
$includeQrCodeLibrary = false;
include '../includes/footer.php'; 
?>
