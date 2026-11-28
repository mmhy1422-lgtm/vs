<?php
$appBasePath = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME']));
if (in_array(basename($appBasePath), ['admin', 'auth', 'manager', 'staff', 'student'], true)) {
    $appBasePath = dirname($appBasePath);
}
$appBasePath = rtrim($appBasePath, '/');
$appBaseUrl = htmlspecialchars($appBasePath, ENT_QUOTES, 'UTF-8');
$styleVersion = is_file(__DIR__ . '/../assets/css/style.css')
    ? (string) filemtime(__DIR__ . '/../assets/css/style.css')
    : '1';
$scriptVersion = is_file(__DIR__ . '/../assets/js/script.js')
    ? (string) filemtime(__DIR__ . '/../assets/js/script.js')
    : '1';
$currentPath = parse_url($_SERVER['SCRIPT_NAME'], PHP_URL_PATH);
$currentPath = is_string($currentPath) ? $currentPath : '';
$currentPath = preg_replace('#^' . preg_quote($appBasePath, '#') . '/?#', '', $currentPath);
$currentPath = ltrim($currentPath, '/');
$userRole = $_SESSION['role'] ?? null;
$navigation = [
    'student' => [
        ['student/dashboard.php', 'fa-gauge-high', 'dashboard'],
        ['student/rooms.php', 'fa-search', 'available_rooms'],
        ['student/bookings.php', 'fa-calendar-check', 'my_bookings'],
        ['student/wallet.php', 'fa-wallet', 'my_wallet'],
    ],
    'staff' => [
        ['staff/rooms.php', 'fa-door-open', 'manage_rooms'],
        ['staff/bookings.php', 'fa-list', 'manage_bookings'],
        ['staff/checkin.php', 'fa-qrcode', 'scan_qr'],
    ],
    'manager' => [
        ['manager/rooms.php', 'fa-door-open', 'rooms'],
        ['manager/bookings.php', 'fa-list', 'bookings'],
        ['manager/reports.php', 'fa-chart-bar', 'reports'],
        ['admin/users.php', 'fa-users', 'manage_users'],
        ['staff/rooms.php', 'fa-door-open', 'manage_rooms'],
        ['staff/checkin.php', 'fa-qrcode', 'scan_qr'],
    ],
];
$activeSession = null;
$topbarNotificationItems = [];
$topbarUnreadCount = 0;
if ($userRole === 'student' && isset($_SESSION['user_id'])) {
    $timerConnection = null;
    try {
        $timerConnection = db_connect();
        $timerUserId = (int) $_SESSION['user_id'];
        $timerStmt = $timerConnection->prepare(
            "SELECT b.booking_id, r.room_name,
                    TIMESTAMPDIFF(SECOND, NOW(), TIMESTAMP(b.booking_date, b.end_time)) AS remaining_seconds
             FROM bookings b
             JOIN rooms r ON r.room_id = b.room_id
             WHERE b.user_id = ?
               AND b.booking_date = CURDATE()
               AND b.start_time <= CURTIME()
               AND b.end_time > CURTIME()
               AND b.status IN ('confirmed', 'checked_in')
             ORDER BY b.end_time
             LIMIT 1"
        );
        $timerStmt->bind_param('i', $timerUserId);
        $timerStmt->execute();
        $activeSession = $timerStmt->get_result()->fetch_assoc();
        $timerStmt->close();

        $notificationUserId = (int) $_SESSION['user_id'];
        $unreadStmt = $timerConnection->prepare(
            'SELECT COUNT(*) AS unread_count FROM notifications WHERE user_id = ? AND is_read = 0'
        );
        $unreadStmt->bind_param('i', $notificationUserId);
        $unreadStmt->execute();
        $topbarUnreadCount = (int) $unreadStmt->get_result()->fetch_assoc()['unread_count'];
        $unreadStmt->close();

        $notificationStmt = $timerConnection->prepare(
            'SELECT notification_id, title, message, is_read, created_at
             FROM notifications
             WHERE user_id = ?
             ORDER BY created_at DESC
             LIMIT 5'
        );
        $notificationStmt->bind_param('i', $notificationUserId);
        $notificationStmt->execute();
        $notificationResult = $notificationStmt->get_result();
        while ($notification = $notificationResult->fetch_assoc()) {
            $topbarNotificationItems[] = $notification;
        }
        $notificationStmt->close();
    } catch (mysqli_sql_exception $exception) {
        error_log('Active booking timer lookup failed: ' . $exception->getMessage());
    } finally {
        if ($timerConnection instanceof mysqli) {
            $timerConnection->close();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="<?= h($_SESSION['lang']) ?>" dir="<?= $_SESSION['lang'] === 'ar' ? 'rtl' : 'ltr' ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= h(t('system_name')) ?></title>
    <script>
        window.APP_LANGUAGE = <?= json_encode($_SESSION['lang']) ?>;
        window.APP_BASE_URL = <?= json_encode($appBaseUrl) ?>;
        window.APP_I18N = <?= json_encode([
            'noMatchingRooms' => t('no_matching_rooms'),
            'searching' => t('searching'),
            'searchFailed' => t('search_failed'),
            'matchingRooms' => t('matching_rooms'),
            'available' => t('available'),
            'capacity' => t('capacity_label'),
            'people' => t('people'),
            'location' => t('location_label'),
            'branch' => t('branch_label'),
            'price' => t('price_label'),
            'perHour' => t('per_hour'),
            'description' => t('description_label'),
            'facilities' => t('facilities_label'),
            'viewDetails' => t('view_details'),
            'reserveRoom' => t('reserve_room'),
            'darkMode' => t('dark_mode'),
            'lightMode' => t('light_mode'),
        ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    </script>
    <script>
        (() => {
            const savedTheme = localStorage.getItem('study-room-theme');
            const theme = savedTheme || (window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
            document.documentElement.dataset.theme = theme;
        })();
    </script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Almarai:wght@400;700&family=Cairo:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="<?= $appBaseUrl ?>/assets/css/style.css?v=<?= htmlspecialchars($styleVersion, ENT_QUOTES, 'UTF-8') ?>" rel="stylesheet">
</head>
<body>
    <div class="ambient-bubbles" aria-hidden="true">
        <span class="ambient-bubble bubble-one"></span>
        <span class="ambient-bubble bubble-two"></span>
        <span class="ambient-bubble bubble-three"></span>
        <span class="ambient-bubble bubble-four"></span>
        <span class="ambient-bubble bubble-five"></span>
        <span class="ambient-bubble bubble-six"></span>
        <span class="ambient-bubble bubble-seven"></span>
        <span class="ambient-bubble bubble-eight"></span>
        <span class="ambient-bubble bubble-nine"></span>
        <span class="ambient-bubble bubble-ten"></span>
    </div>
    <div class="app-shell">
        <aside class="app-sidebar" id="appSidebar" aria-label="<?= h(t('main_navigation')) ?>">
            <a class="sidebar-brand" href="<?= $appBaseUrl ?>/index.php">
                <span class="brand-mark"><i class="fas fa-book-open"></i></span>
                <span class="brand-copy"><strong><?= h(t('system_name')) ?></strong></span>
            </a>
            <div class="sidebar-section-label"><?= h(t('main_menu')) ?></div>
            <nav class="sidebar-nav">
                <?php if (isset($navigation[$userRole])): ?>
                    <?php foreach ($navigation[$userRole] as [$path, $icon, $label]): ?>
                        <a class="sidebar-link <?= $currentPath === $path ? 'active' : '' ?>" href="<?= $appBaseUrl ?>/<?= htmlspecialchars($path, ENT_QUOTES, 'UTF-8') ?>">
                            <i class="fas <?= htmlspecialchars($icon, ENT_QUOTES, 'UTF-8') ?>"></i>
                            <span><?= h(t($label)) ?></span>
                        </a>
                    <?php endforeach; ?>
                <?php endif; ?>
            </nav>
            <?php if (isset($_SESSION['user_id'])): ?>
                <div class="sidebar-footer">
                    <span class="sidebar-status-dot"></span>
                    <span>
                        <strong><?= h($_SESSION['full_name']) ?></strong>
                        <small><?= h(t($userRole === 'manager' ? 'manager' : $userRole)) ?></small>
                    </span>
                </div>
            <?php endif; ?>
        </aside>

        <button class="sidebar-overlay" id="sidebarOverlay" type="button" aria-label="<?= h(t('close_navigation')) ?>"></button>

        <div class="app-main">
            <header class="app-topbar">
                <div class="topbar-start">
                    <button class="icon-button sidebar-toggle" id="sidebarToggle" type="button" aria-label="<?= h(t('toggle_sidebar')) ?>" aria-controls="appSidebar" aria-expanded="true">
                        <i class="fas fa-bars"></i>
                    </button>
                    <div class="topbar-heading">
                        <strong><?= h(t('system_name')) ?></strong>
                    </div>
                </div>
                <div class="topbar-actions">
                    <?php
                    $languageQuery = array_merge($_GET, ['lang' => $_SESSION['lang'] === 'ar' ? 'en' : 'ar']);
                    $languageUrl = strtok($_SERVER['REQUEST_URI'], '?') . '?' . http_build_query($languageQuery);
                    ?>
                    <a class="topbar-login language-switch" href="<?= h($languageUrl) ?>" lang="<?= $_SESSION['lang'] === 'ar' ? 'en' : 'ar' ?>" aria-label="<?= h(t('language')) ?>">
                        <?= h(t('switch_language')) ?>
                    </a>
                    <?php if ($userRole === 'student'): ?>
                        <div class="dropdown notification-menu">
                            <button class="icon-button notification-toggle" id="notificationToggle" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="<?= h(t('notifications')) ?>">
                                <i class="fas fa-bell"></i>
                                <?php if ($topbarUnreadCount > 0): ?>
                                    <span class="notification-count" aria-label="<?= h($topbarUnreadCount) ?> <?= h(t('unread_notifications')) ?>"><?= h($topbarUnreadCount > 99 ? '99+' : $topbarUnreadCount) ?></span>
                                <?php endif; ?>
                            </button>
                            <div class="dropdown-menu dropdown-menu-end notification-dropdown" aria-labelledby="notificationToggle">
                                <div class="notification-dropdown-heading">
                                    <strong><?= h(t('notifications')) ?></strong>
                                    <?php if ($topbarUnreadCount > 0): ?>
                                        <span class="badge text-bg-danger"><?= h($topbarUnreadCount) ?></span>
                                    <?php endif; ?>
                                </div>
                                <?php if ($topbarNotificationItems): ?>
                                    <?php foreach ($topbarNotificationItems as $notification): ?>
                                        <div class="notification-dropdown-item <?= $notification['is_read'] ? '' : 'notification-unread' ?>">
                                            <div>
                                                <strong><?= h($notification['title']) ?></strong>
                                                <p><?= h($notification['message']) ?></p>
                                                <small><?= h($notification['created_at']) ?></small>
                                            </div>
                                            <?php if (!$notification['is_read']): ?>
                                                <form method="POST" action="<?= $appBaseUrl ?>/student/read_notification.php">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="notification_id" value="<?= h($notification['notification_id']) ?>">
                                                    <button class="btn btn-sm btn-outline-secondary" type="submit"><?= h(t('mark_read')) ?></button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <p class="notification-empty"><?= h(t('no_notifications')) ?></p>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                    <button class="icon-button theme-toggle" id="themeToggle" type="button" aria-label="<?= h(t('dark_mode')) ?>">
                        <i class="fas fa-moon"></i>
                    </button>
                    <?php if (isset($_SESSION['user_id'])): ?>
                        <div class="user-chip">
                            <span class="user-avatar"><i class="fas fa-user"></i></span>
                            <span class="user-copy">
                                <strong><?= htmlspecialchars($_SESSION['full_name'], ENT_QUOTES, 'UTF-8') ?></strong>
                                <small><?= htmlspecialchars(ucfirst($userRole), ENT_QUOTES, 'UTF-8') ?></small>
                            </span>
                            <form method="POST" action="<?= $appBaseUrl ?>/auth/logout.php" class="logout-form">
                                <?= csrf_field() ?>
                                <button class="logout-link" type="submit" aria-label="<?= h(t('sign_out')) ?>" title="<?= h(t('sign_out')) ?>">
                                    <i class="fas fa-arrow-right-from-bracket"></i>
                                </button>
                            </form>
                        </div>
                    <?php else: ?>
                        <a class="topbar-login" href="<?= $appBaseUrl ?>/auth/login.php"><i class="fas fa-right-to-bracket"></i> <?= h(t('sign_in')) ?></a>
                    <?php endif; ?>
                </div>
            </header>
            <?php if ($activeSession): ?>
                <aside class="session-timer-banner" id="activeSessionTimer" data-remaining-seconds="<?= h($activeSession['remaining_seconds']) ?>" role="status" aria-live="polite">
                    <span><i class="fas fa-stopwatch"></i> <?= h(t('your_session')) ?></span>
                    <strong><?= h($activeSession['room_name']) ?></strong>
                    <span><?= h(t('time')) ?>: <b data-session-countdown>--:--:--</b></span>
                </aside>
            <?php endif; ?>
            <main class="app-content container-fluid">
