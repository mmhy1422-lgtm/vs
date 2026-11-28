<?php
session_start();
require_once '../includes/functions.php';
require_once '../config/database.php';
requireRole('student');

$connection = db_connect();
$userId = (int) $_SESSION['user_id'];

$upcomingStmt = $connection->prepare(
    "SELECT b.booking_id, b.booking_date, b.start_time, b.end_time, b.status,
            b.payment_status, b.total_amount, r.room_name, branch.branch_name
     FROM bookings b
     JOIN rooms r ON r.room_id = b.room_id
     LEFT JOIN branches branch ON branch.branch_id = r.branch_id
     WHERE b.user_id = ?
       AND b.booking_date >= CURDATE()
       AND b.status IN ('pending', 'confirmed', 'checked_in')
     ORDER BY b.booking_date, b.start_time
     LIMIT 3"
);
$upcomingStmt->bind_param('i', $userId);
$upcomingStmt->execute();
$upcomingBookings = $upcomingStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$upcomingStmt->close();

$featuredRoomsStmt = $connection->prepare(
    "SELECT r.room_id, r.room_name, r.capacity, r.location, r.price_per_hour, r.image,
            branch.branch_name
     FROM rooms r
     JOIN branches branch ON branch.branch_id = r.branch_id
     WHERE r.status = 'available'
       AND branch.status = 'active'
     ORDER BY r.room_id
     LIMIT 3"
);
$featuredRoomsStmt->execute();
$featuredRooms = $featuredRoomsStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$featuredRoomsStmt->close();

$upcomingCountStmt = $connection->prepare(
    "SELECT COUNT(*) AS upcoming_count
     FROM bookings
     WHERE user_id = ?
       AND booking_date >= CURDATE()
       AND status IN ('pending', 'confirmed', 'checked_in')"
);
$upcomingCountStmt->bind_param('i', $userId);
$upcomingCountStmt->execute();
$upcomingCount = (int) $upcomingCountStmt->get_result()->fetch_assoc()['upcoming_count'];
$upcomingCountStmt->close();

$walletStmt = $connection->prepare('SELECT wallet_balance FROM users WHERE user_id = ? AND role = \'student\'');
$walletStmt->bind_param('i', $userId);
$walletStmt->execute();
$walletBalance = $walletStmt->get_result()->fetch_assoc();
$walletStmt->close();

$notificationStmt = $connection->prepare(
    'SELECT COUNT(*) AS unread_count FROM notifications WHERE user_id = ? AND is_read = 0'
);
$notificationStmt->bind_param('i', $userId);
$notificationStmt->execute();
$unreadCount = (int) $notificationStmt->get_result()->fetch_assoc()['unread_count'];
$notificationStmt->close();

$openSessionsStmt = $connection->prepare(
    "SELECT COUNT(*) AS open_count
     FROM bookings b
     JOIN rooms r ON r.room_id = b.room_id
     WHERE b.is_public = 1
       AND b.max_buddies > 0
       AND b.status IN ('confirmed', 'checked_in')
       AND b.booking_date >= CURDATE()
       AND (b.booking_date > CURDATE() OR b.end_time > CURTIME())
       AND (
           SELECT COUNT(*)
           FROM booking_participants participant
           WHERE participant.booking_id = b.booking_id
       ) < LEAST(b.max_buddies, r.capacity - 1)"
);
$openSessionsStmt->execute();
$openSessionsCount = (int) $openSessionsStmt->get_result()->fetch_assoc()['open_count'];
$openSessionsStmt->close();

$sessionsStmt = $connection->prepare(
    "SELECT b.booking_id, b.booking_date, b.start_time, b.end_time, b.max_buddies,
            r.room_name, r.capacity, branch.branch_name, owner.full_name AS owner_name,
            COUNT(DISTINCT participant.participant_id) AS participant_count
     FROM bookings b
     JOIN rooms r ON r.room_id = b.room_id
     LEFT JOIN branches branch ON branch.branch_id = r.branch_id
     JOIN users owner ON owner.user_id = b.user_id
     LEFT JOIN booking_participants participant ON participant.booking_id = b.booking_id
     WHERE b.is_public = 1
       AND b.max_buddies > 0
       AND b.user_id <> ?
       AND b.status IN ('confirmed', 'checked_in')
       AND b.booking_date >= CURDATE()
       AND (b.booking_date > CURDATE() OR b.end_time > CURTIME())
     GROUP BY b.booking_id, b.booking_date, b.start_time, b.end_time,
              b.max_buddies, r.room_name, r.capacity, branch.branch_name, owner.full_name
     HAVING participant_count < LEAST(b.max_buddies, r.capacity - 1)
     ORDER BY b.booking_date, b.start_time
     LIMIT 3"
);
$sessionsStmt->bind_param('i', $userId);
$sessionsStmt->execute();
$openSessions = $sessionsStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$sessionsStmt->close();

$connection->close();
include '../includes/header.php';
?>

<section class="student-dashboard" aria-labelledby="studentDashboardHeading">
    <header class="dashboard-welcome mb-4">
        <div>
            <p class="dashboard-eyebrow"><?= h(t('dashboard')) ?></p>
            <h1 id="studentDashboardHeading"><?= h(str_replace(':name', $_SESSION['full_name'], t('dashboard_welcome'))) ?></h1>
            <p class="mb-0"><?= h(t('dashboard_subtitle')) ?></p>
        </div>
        <a class="btn btn-primary btn-lg" href="rooms.php">
            <i class="fas fa-plus"></i> <?= h(t('start_booking')) ?>
        </a>
    </header>

    <section class="row g-3 mb-4" aria-label="<?= h(t('dashboard')) ?>">
        <div class="col-6 col-xl-3">
            <a class="dashboard-stat-card" href="bookings.php">
                <span class="dashboard-stat-icon stat-blue"><i class="fas fa-calendar-check"></i></span>
                <span><strong><?= h($upcomingCount) ?></strong><small><?= h(t('upcoming_bookings')) ?></small></span>
            </a>
        </div>
        <div class="col-6 col-xl-3">
            <a class="dashboard-stat-card" href="rooms.php#publicSessionsHeading">
                <span class="dashboard-stat-icon stat-green"><i class="fas fa-user-group"></i></span>
                <span><strong><?= h($openSessionsCount) ?></strong><small><?= h(t('open_sessions_count')) ?></small></span>
            </a>
        </div>
        <div class="col-6 col-xl-3">
            <a class="dashboard-stat-card" href="wallet.php">
                <span class="dashboard-stat-icon stat-purple"><i class="fas fa-wallet"></i></span>
                <span><strong><?= h(number_format((float) ($walletBalance['wallet_balance'] ?? 0), 2)) ?> <small><?= h(t('currency')) ?></small></strong><small><?= h(t('wallet_balance')) ?></small></span>
            </a>
        </div>
        <div class="col-6 col-xl-3">
            <a class="dashboard-stat-card" href="#notificationToggle" data-open-notifications>
                <span class="dashboard-stat-icon stat-orange"><i class="fas fa-bell"></i></span>
                <span><strong><?= h($unreadCount) ?></strong><small><?= h(t('unread_alerts')) ?></small></span>
            </a>
        </div>
    </section>

    <section class="home-showcase-section mb-4" aria-labelledby="dashboardRoomsHeading">
        <div class="home-section-heading">
            <div>
                <p class="dashboard-eyebrow"><?= h(t('start_booking')) ?></p>
                <h2 id="dashboardRoomsHeading"><?= h(t('available_rooms')) ?></h2>
            </div>
            <a class="btn btn-outline-primary" href="rooms.php"><?= h(t('view_all')) ?></a>
        </div>
        <div class="row g-3">
            <?php if ($featuredRooms): ?>
                <?php foreach ($featuredRooms as $room): ?>
                    <div class="col-md-6 col-xl-4">
                        <article class="card home-room-card h-100">
                            <?php
                            $dashboardFallback = [
                                'https://images.unsplash.com/photo-1497366754035-f200968a6e72?auto=format&fit=crop&w=900&q=86',
                                'https://images.unsplash.com/photo-1497366811353-6870744d04b2?auto=format&fit=crop&w=900&q=86',
                                'https://images.unsplash.com/photo-1497366216548-37526070297c?auto=format&fit=crop&w=900&q=86',
                            ];
                            $dashboardImage = h(room_image_url($room['image'] ?? '', $dashboardFallback[((int) $room['room_id'] - 1) % count($dashboardFallback)]));
                            ?>
                            <div class="home-room-visual">
                                <img src="<?= $dashboardImage ?>" alt="<?= h($room['room_name']) ?>" loading="lazy">
                                <span><?= h(t('available')) ?></span>
                            </div>
                            <div class="card-body">
                                <h3><?= h($room['room_name']) ?></h3>
                                <p><i class="fas fa-code-branch"></i> <?= h($room['branch_name']) ?> · <?= h($room['location']) ?></p>
                                <div class="home-room-meta">
                                    <span><i class="fas fa-users"></i> <?= h($room['capacity']) ?> <?= h(t('people')) ?></span>
                                    <strong><?= h(number_format((float) $room['price_per_hour'], 2)) ?> <?= h(t('per_hour')) ?></strong>
                                </div>
                                <a class="btn btn-primary btn-sm w-100 mt-3" href="reserve.php?id=<?= h($room['room_id']) ?>"><?= h(t('reserve_room')) ?></a>
                            </div>
                        </article>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="col-12"><p class="text-muted"><?= h(t('no_rooms')) ?></p></div>
            <?php endif; ?>
        </div>
    </section>

    <div class="row g-4">
        <div class="col-xl-7">
            <section class="card dashboard-panel h-100" aria-labelledby="upcomingBookingsHeading">
                <div class="card-header d-flex justify-content-between align-items-center gap-2">
                    <h2 class="h5 mb-0" id="upcomingBookingsHeading"><i class="fas fa-calendar-day"></i> <?= h(t('recent_bookings')) ?></h2>
                    <a class="btn btn-sm btn-outline-primary" href="bookings.php"><?= h(t('view_all')) ?></a>
                </div>
                <div class="card-body">
                    <?php if ($upcomingBookings): ?>
                        <div class="dashboard-booking-list">
                            <?php foreach ($upcomingBookings as $booking): ?>
                                <article class="dashboard-booking">
                                    <span class="dashboard-booking-date">
                                        <strong><?= h(date('d', strtotime($booking['booking_date']))) ?></strong>
                                        <small><?= h(date('m', strtotime($booking['booking_date']))) ?></small>
                                    </span>
                                    <div class="dashboard-booking-copy">
                                        <strong><?= h($booking['room_name']) ?></strong>
                                        <small><?= h($booking['branch_name'] ?? '') ?></small>
                                        <small><?= h(substr($booking['start_time'], 0, 5)) ?> – <?= h(substr($booking['end_time'], 0, 5)) ?></small>
                                    </div>
                                    <span class="badge text-bg-<?= $booking['status'] === 'confirmed' || $booking['status'] === 'checked_in' ? 'success' : 'warning' ?>">
                                        <?= h(t($booking['status'])) ?>
                                    </span>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div class="dashboard-empty-state">
                            <span><i class="fas fa-calendar-plus"></i></span>
                            <p><?= h(t('no_upcoming_bookings')) ?></p>
                            <a class="btn btn-sm btn-primary" href="rooms.php"><?= h(t('browse_rooms')) ?></a>
                        </div>
                    <?php endif; ?>
                </div>
            </section>
        </div>

        <div class="col-xl-5">
            <section class="card dashboard-panel h-100" aria-labelledby="openSessionsHeading">
                <div class="card-header d-flex justify-content-between align-items-center gap-2">
                    <h2 class="h5 mb-0" id="openSessionsHeading"><i class="fas fa-people-group"></i> <?= h(t('next_public_sessions')) ?></h2>
                    <a class="btn btn-sm btn-outline-primary" href="rooms.php#publicSessionsHeading"><?= h(t('view_all')) ?></a>
                </div>
                <div class="card-body">
                    <?php if ($openSessions): ?>
                        <div class="dashboard-session-list">
                            <?php foreach ($openSessions as $session): ?>
                                <?php
                                $participantLimit = min((int) $session['max_buddies'], (int) $session['capacity'] - 1);
                                $spotsLeft = max(0, $participantLimit - (int) $session['participant_count']);
                                ?>
                                <article class="dashboard-session">
                                    <div class="dashboard-session-heading">
                                        <strong><?= h($session['room_name']) ?></strong>
                                        <span class="badge text-bg-success"><?= h($spotsLeft) ?> <?= h(t('available_spots')) ?></span>
                                    </div>
                                    <p><i class="fas fa-calendar-day"></i> <?= h($session['booking_date']) ?> · <?= h(substr($session['start_time'], 0, 5)) ?></p>
                                    <p class="mb-3"><i class="fas fa-user"></i> <?= h(t('host')) ?>: <?= h($session['owner_name']) ?></p>
                                    <a class="btn btn-sm btn-outline-success" href="rooms.php#publicSessionsHeading"><?= h(t('view_all')) ?></a>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div class="dashboard-empty-state dashboard-empty-compact">
                            <span><i class="fas fa-user-group"></i></span>
                            <p><?= h(t('no_open_sessions')) ?></p>
                            <a class="btn btn-sm btn-outline-primary" href="rooms.php#publicSessionsHeading"><?= h(t('browse_rooms')) ?></a>
                        </div>
                    <?php endif; ?>
                </div>
            </section>
        </div>
    </div>
</section>

<?php include '../includes/footer.php'; ?>
