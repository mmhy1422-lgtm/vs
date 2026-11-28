<?php
session_start();
require_once 'includes/functions.php';
require_once 'config/database.php';

$roleHomePages = [
    'student' => 'student/dashboard.php',
    'staff' => 'staff/bookings.php',
    'manager' => 'manager/reports.php',
];
$loggedInRole = $_SESSION['role'] ?? null;
if (is_string($loggedInRole) && isset($roleHomePages[$loggedInRole])) {
    header('Location: ' . $roleHomePages[$loggedInRole]);
    exit();
}

$connection = db_connect();
$roomStmt = $connection->prepare(
    "SELECT r.room_id, r.room_name, r.capacity, r.location, r.price_per_hour, r.description, r.image,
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

<section class="guest-hero mb-4 reveal-on-scroll" aria-labelledby="guestHeroHeading">
    <div class="guest-hero-copy">
        <span class="guest-hero-eyebrow"><i class="fas fa-book-open"></i> <?= h(t('study_space_booking')) ?></span>
        <h1 id="guestHeroHeading"><?= h(t('guest_hero_title')) ?></h1>
        <p><?= h(t('hero_subtitle')) ?></p>
        <div class="d-flex flex-wrap gap-2 guest-hero-actions">
            <?php if (isset($_SESSION['user_id'])): ?>
                <a class="btn btn-light btn-lg" href="student/rooms.php">
                    <i class="fas fa-door-open"></i> <?= h(t('browse_rooms')) ?>
                </a>
            <?php else: ?>
                <a class="btn btn-light btn-lg" href="auth/login.php">
                    <i class="fas fa-right-to-bracket"></i> <?= h(t('sign_in')) ?>
                </a>
                <a class="btn btn-outline-light btn-lg" href="auth/register.php">
                    <i class="fas fa-user-plus"></i> <?= h(t('register_now')) ?>
                </a>
            <?php endif; ?>
        </div>
        <div class="hero-trust-row">
            <span><i class="fas fa-circle-check"></i> <?= h(t('available_rooms')) ?></span>
            <span><i class="fas fa-shield-halved"></i> <?= h(t('safe_secure')) ?? '' ?></span>
            <span><i class="fas fa-clock"></i> <?= h(t('instant_booking')) ?? '' ?></span>
        </div>
    </div>
    <div class="guest-hero-art" aria-hidden="true">
        <div class="guest-hero-orbit"><i class="fas fa-book-open"></i></div>
        <span class="guest-hero-float guest-hero-float-one"><i class="fas fa-wifi"></i></span>
        <span class="guest-hero-float guest-hero-float-two"><i class="fas fa-calendar-check"></i></span>
    </div>
</section>

<div class="home-proof-strip reveal-on-scroll" aria-label="Study room highlights">
    <div class="proof-item"><i class="fas fa-building-columns fa-lg"></i><div><strong>Multiple branches</strong><small>Study spaces near you</small></div></div>
    <div class="proof-item"><i class="fas fa-calendar-check fa-lg"></i><div><strong>Easy booking</strong><small>Choose a time in minutes</small></div></div>
    <div class="proof-item"><i class="fas fa-users fa-lg"></i><div><strong>Study together</strong><small>Join public study sessions</small></div></div>
</div>

<section class="guest-feature-grid reveal-on-scroll" aria-label="<?= h(t('guest_features')) ?>">
    <article class="guest-feature reveal-on-scroll">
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

<section class="how-it-works reveal-on-scroll" aria-label="How it works">
    <article class="how-card">
        <span class="how-card-number">01</span>
        <h3>Choose a room</h3>
        <p>Explore spaces by branch, capacity, facilities and hourly price.</p>
    </article>
    <article class="how-card">
        <span class="how-card-number">02</span>
        <h3>Select your time</h3>
        <p>See available time slots and choose the session that fits your schedule.</p>
    </article>
    <article class="how-card">
        <span class="how-card-number">03</span>
        <h3>Confirm and study</h3>
        <p>Complete your booking, check in with QR, and enjoy a focused study session.</p>
    </article>
</section>

<section class="home-showcase-section reveal-on-scroll" aria-labelledby="homeRoomsHeading">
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
                        <?php
                        $fallbackImages = [
                            'https://images.unsplash.com/photo-1497366754035-f200968a6e72?auto=format&fit=crop&w=900&q=86',
                            'https://images.unsplash.com/photo-1497366811353-6870744d04b2?auto=format&fit=crop&w=900&q=86',
                            'https://images.unsplash.com/photo-1497366216548-37526070297c?auto=format&fit=crop&w=900&q=86',
                        ];
                        $roomImage = h(room_image_url($room['image'] ?? '', $fallbackImages[((int) $room['room_id'] - 1) % count($fallbackImages)]));
                        ?>
                        <div class="home-room-visual">
                            <img src="<?= $roomImage ?>" alt="<?= h($room['room_name']) ?>" loading="lazy">
                            <span><?= h(t('available')) ?></span>
                        </div>
                        <div class="card-body">
                            <h3><?= h($room['room_name']) ?></h3>
                            <p><i class="fas fa-code-branch"></i> <?= h($room['branch_name']) ?> · <?= h($room['location']) ?></p>
                            <div class="home-room-meta">
                                <span><i class="fas fa-users"></i> <?= h($room['capacity']) ?> <?= h(t('people')) ?></span>
                                <strong><?= h(number_format((float) $room['price_per_hour'], 2)) ?> <?= h(t('per_hour')) ?></strong>
                            </div>
                            <div class="room-card-actions mt-3">
                                <?php if (isset($_SESSION['user_id'])): ?>
                                    <a class="btn btn-outline-primary" href="student/room_details.php?id=<?= h($room['room_id']) ?>"><i class="fas fa-eye"></i> <?= h(t('view_details')) ?></a>
                                    <a class="btn btn-primary" href="student/reserve.php?id=<?= h($room['room_id']) ?>"><i class="fas fa-calendar-plus"></i> <?= h(t('reserve_room')) ?></a>
                                <?php else: ?>
                                    <a class="btn btn-outline-primary" href="auth/login.php"><i class="fas fa-eye"></i> <?= h(t('view_details')) ?></a>
                                    <a class="btn btn-primary" href="auth/login.php"><i class="fas fa-calendar-plus"></i> <?= h(t('reserve_room')) ?></a>
                                <?php endif; ?>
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

<section class="home-cta reveal-on-scroll">
    <div>
        <h2>Ready to find your perfect study space?</h2>
        <p>Create an account and make your next study session effortless.</p>
    </div>
    <a class="btn btn-light btn-lg" href="<?= isset($_SESSION['user_id']) ? 'student/rooms.php' : 'auth/register.php' ?>">
        <?= isset($_SESSION['user_id']) ? h(t('browse_rooms')) : h(t('register_now')) ?>
        <i class="fas fa-arrow-left ms-2"></i>
    </a>
</section>

<?php include 'includes/footer.php'; ?>
