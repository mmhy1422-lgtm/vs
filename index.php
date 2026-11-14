<?php
session_start();
require_once 'includes/functions.php';
require_once 'config/database.php';

$roleHomePages = [
    'student' => 'student/dashboard.php',
    'staff' => 'staff/bookings.php',
    'manager' => 'manager/reports.php',
    'administrator' => 'admin/users.php',
];
$loggedInRole = $_SESSION['role'] ?? null;
if (is_string($loggedInRole) && isset($roleHomePages[$loggedInRole])) {
    header('Location: ' . $roleHomePages[$loggedInRole]);
    exit();
}

$connection = db_connect();
$roomStmt = $connection->prepare(
    "SELECT r.room_id, r.room_name, r.capacity, r.location, r.price_per_hour,
            branch.branch_name
     FROM rooms r
     JOIN branches branch ON branch.branch_id = r.branch_id
     WHERE r.status = 'available'
       AND branch.status = 'active'
     ORDER BY r.room_id
     LIMIT 3"
);
$roomStmt->execute();
$featuredRooms = $roomStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$roomStmt->close();

$sessionStmt = $connection->prepare(
    "SELECT b.booking_id, b.booking_date, b.start_time, b.end_time, b.max_buddies,
            r.room_name, r.capacity, branch.branch_name, owner.full_name AS owner_name,
            COUNT(DISTINCT participant.participant_id) AS participant_count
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
     GROUP BY b.booking_id, b.booking_date, b.start_time, b.end_time,
              b.max_buddies, r.room_name, r.capacity, branch.branch_name, owner.full_name
     HAVING participant_count < LEAST(b.max_buddies, r.capacity - 1)
     ORDER BY b.booking_date, b.start_time
     LIMIT 3"
);
$sessionStmt->execute();
$featuredSessions = $sessionStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$sessionStmt->close();
$connection->close();

include 'includes/header.php';
?>

<section class="guest-hero mb-4" aria-labelledby="guestHeroHeading">
    <div class="guest-hero-copy">
        <span class="guest-hero-eyebrow"><i class="fas fa-book-open"></i> <?= h(t('study_space_booking')) ?></span>
        <h1 id="guestHeroHeading"><?= h(t('guest_hero_title')) ?></h1>
        <p><?= h(t('hero_subtitle')) ?></p>
        <div class="d-flex flex-wrap gap-2">
            <a class="btn btn-light btn-lg" href="auth/register.php">
                <i class="fas fa-user-plus"></i> <?= h(t('register_now')) ?>
            </a>
        </div>
    </div>
    <div class="guest-hero-art" aria-hidden="true">
        <div class="guest-hero-orbit"><i class="fas fa-book-open"></i></div>
        <span class="guest-hero-float guest-hero-float-one"><i class="fas fa-wifi"></i></span>
        <span class="guest-hero-float guest-hero-float-two"><i class="fas fa-calendar-check"></i></span>
    </div>
</section>

<section class="guest-feature-grid" aria-label="<?= h(t('guest_features')) ?>">
    <article class="guest-feature">
        <span class="guest-feature-icon"><i class="fas fa-magnifying-glass"></i></span>
        <div>
            <h2><?= h(t('available_rooms')) ?></h2>
            <p><?= h(t('feature_search_body')) ?></p>
        </div>
    </article>
    <article class="guest-feature">
        <span class="guest-feature-icon"><i class="fas fa-user-group"></i></span>
        <div>
            <h2><?= h(t('guest_feature_group_title')) ?></h2>
            <p><?= h(t('guest_feature_group_body')) ?></p>
        </div>
    </article>
    <article class="guest-feature">
        <span class="guest-feature-icon"><i class="fas fa-qrcode"></i></span>
        <div>
            <h2><?= h(t('guest_feature_easy_title')) ?></h2>
            <p><?= h(t('guest_feature_easy_body')) ?></p>
        </div>
    </article>
</section>

<section class="home-showcase-section" aria-labelledby="homeRoomsHeading">
    <div class="home-section-heading">
        <div>
            <p class="dashboard-eyebrow"><?= h(t('guest_features')) ?></p>
            <h2 id="homeRoomsHeading"><?= h(t('available_rooms')) ?></h2>
        </div>
        <a class="btn btn-outline-primary" href="auth/register.php"><?= h(t('browse_rooms')) ?> <i class="fas fa-arrow-left"></i></a>
    </div>
    <div class="row g-3">
        <?php if ($featuredRooms): ?>
            <?php foreach ($featuredRooms as $room): ?>
                <div class="col-md-6 col-xl-4">
                    <article class="card home-room-card h-100">
                        <div class="home-room-visual"><i class="fas fa-door-open"></i><span><?= h(t('available')) ?></span></div>
                        <div class="card-body">
                            <h3><?= h($room['room_name']) ?></h3>
                            <p><i class="fas fa-code-branch"></i> <?= h($room['branch_name']) ?> · <?= h($room['location']) ?></p>
                            <div class="home-room-meta">
                                <span><i class="fas fa-users"></i> <?= h($room['capacity']) ?> <?= h(t('people')) ?></span>
                                <strong><?= h(number_format((float) $room['price_per_hour'], 2)) ?> <?= h(t('per_hour')) ?></strong>
                            </div>
                        </div>
                    </article>
                </div>
            <?php endforeach; ?>
        <?php else: ?>
            <div class="col-12"><p class="text-muted"><?= h(t('no_rooms')) ?></p></div>
        <?php endif; ?>
    </div>
</section>

<section class="home-showcase-section" aria-labelledby="homeSessionsHeading">
    <div class="home-section-heading">
        <div>
            <p class="dashboard-eyebrow"><?= h(t('guest_feature_group_title')) ?></p>
            <h2 id="homeSessionsHeading"><?= h(t('open_sessions')) ?></h2>
        </div>
        <a class="btn btn-outline-primary" href="auth/register.php"><?= h(t('register_now')) ?> <i class="fas fa-arrow-left"></i></a>
    </div>
    <div class="row g-3">
        <?php if ($featuredSessions): ?>
            <?php foreach ($featuredSessions as $session): ?>
                <?php
                $participantLimit = min((int) $session['max_buddies'], (int) $session['capacity'] - 1);
                $spotsLeft = max(0, $participantLimit - (int) $session['participant_count']);
                ?>
                <div class="col-md-6 col-xl-4">
                    <article class="card home-session-card h-100">
                        <div class="card-body">
                            <div class="home-room-meta mb-3">
                                <h3><?= h($session['room_name']) ?></h3>
                                <span class="badge text-bg-success"><?= h($spotsLeft) ?> <?= h(t('available_spots')) ?></span>
                            </div>
                            <p><i class="fas fa-code-branch"></i> <?= h($session['branch_name']) ?></p>
                            <p><i class="fas fa-calendar-day"></i> <?= h($session['booking_date']) ?></p>
                            <p><i class="fas fa-clock"></i> <?= h(substr($session['start_time'], 0, 5)) ?> – <?= h(substr($session['end_time'], 0, 5)) ?></p>
                            <p class="mb-0"><i class="fas fa-user"></i> <?= h(t('host')) ?>: <?= h($session['owner_name']) ?></p>
                        </div>
                    </article>
                </div>
            <?php endforeach; ?>
        <?php else: ?>
            <div class="col-12"><p class="text-muted"><?= h(t('no_open_sessions')) ?></p></div>
        <?php endif; ?>
    </div>
</section>

<?php include 'includes/footer.php'; ?>
