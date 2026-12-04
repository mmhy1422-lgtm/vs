<?php
session_start();
require_once '../includes/functions.php';
require_once '../config/database.php';
requireRole('manager');

$conn = db_connect();

$statsStmt = $conn->prepare(
    "SELECT COUNT(*) AS total_bookings,
            SUM(status IN ('confirmed', 'checked_in')) AS confirmed_bookings,
            SUM(status = 'completed') AS completed_bookings,
            COALESCE(SUM(CASE WHEN payment_status = 'paid' THEN total_amount ELSE 0 END), 0) AS total_revenue,
            COUNT(CASE WHEN purpose LIKE 'DEMO DASHBOARD - %' THEN 1 END) AS demo_bookings
     FROM bookings"
);
$statsStmt->execute();
$stats = $statsStmt->get_result()->fetch_assoc();
$total_bookings = $stats['total_bookings'];
$confirmed_bookings = $stats['confirmed_bookings'] ?? 0;
$completed_bookings = $stats['completed_bookings'] ?? 0;
$total_revenue = $stats['total_revenue'];
$demo_bookings = (int) ($stats['demo_bookings'] ?? 0);

$usersStmt = $conn->prepare("SELECT COUNT(*) AS total FROM users WHERE role = 'student'");
$usersStmt->execute();
$total_users = $usersStmt->get_result()->fetch_assoc()['total'];

$roomsStmt = $conn->prepare("SELECT COUNT(*) AS total FROM rooms");
$roomsStmt->execute();
$total_rooms = $roomsStmt->get_result()->fetch_assoc()['total'];

$usageStmt = $conn->prepare(
    "SELECT r.room_name,
            COUNT(b.booking_id) AS bookings_count,
            COALESCE(SUM(b.total_amount), 0) AS revenue
     FROM rooms r
     LEFT JOIN bookings b ON r.room_id = b.room_id AND b.payment_status = 'paid'
     GROUP BY r.room_id
     ORDER BY bookings_count DESC"
);
$usageStmt->execute();
$room_usage = $usageStmt->get_result();

$dateRange = $conn->query(
    "SELECT DATE_SUB(CURDATE(), INTERVAL 29 DAY) AS range_start,
            CURDATE() AS range_end"
)->fetch_assoc();
$rangeStart = $dateRange['range_start'];
$rangeEnd = $dateRange['range_end'];
$roomCount = max(1, (int) $total_rooms);

$hourRows = [];
for ($hour = 8; $hour < 22; $hour++) {
    $hourRows[] = 'SELECT ' . $hour . ' AS hour_value';
}
$hourSlotsSql = implode(' UNION ALL ', $hourRows);
$hourlyStmt = $conn->prepare(
    "SELECT hours.hour_value,
            COALESCE(SUM(
                GREATEST(
                    0,
                    TIMESTAMPDIFF(
                        MINUTE,
                        GREATEST(b.start_time, MAKETIME(hours.hour_value, 0, 0)),
                        LEAST(b.end_time, MAKETIME(hours.hour_value + 1, 0, 0))
                    )
                )
            ), 0) AS occupied_minutes
     FROM ($hourSlotsSql) AS hours
     LEFT JOIN bookings b
       ON b.booking_date BETWEEN ? AND ?
      AND b.status IN ('pending', 'confirmed', 'checked_in', 'completed')
      AND b.start_time < MAKETIME(hours.hour_value + 1, 0, 0)
      AND b.end_time > MAKETIME(hours.hour_value, 0, 0)
     GROUP BY hours.hour_value
     ORDER BY hours.hour_value"
);
$hourlyStmt->bind_param('ss', $rangeStart, $rangeEnd);
$hourlyStmt->execute();
$hourlyResults = $hourlyStmt->get_result();
$hourLabels = [];
$hourOccupancy = [];
while ($row = $hourlyResults->fetch_assoc()) {
    $hourLabels[] = sprintf('%02d:00', (int) $row['hour_value']);
    $hourOccupancy[] = round(((float) $row['occupied_minutes'] / ($roomCount * 30 * 60)) * 100, 2);
}

$weekdayNames = [
    1 => 'الأحد / Sun',
    2 => 'الإثنين / Mon',
    3 => 'الثلاثاء / Tue',
    4 => 'الأربعاء / Wed',
    5 => 'الخميس / Thu',
    6 => 'الجمعة / Fri',
    7 => 'السبت / Sat',
];
$weekdayCounts = array_fill(1, 7, 0);
$rangeDate = new DateTimeImmutable($rangeStart);
$rangeLastDate = new DateTimeImmutable($rangeEnd);
while ($rangeDate <= $rangeLastDate) {
    $weekdayCounts[(int) $rangeDate->format('w') + 1]++;
    $rangeDate = $rangeDate->modify('+1 day');
}

$weekdayStmt = $conn->prepare(
    "SELECT DAYOFWEEK(booking_date) AS weekday_value,
            COALESCE(SUM(
                GREATEST(
                    0,
                    TIMESTAMPDIFF(
                        MINUTE,
                        GREATEST(start_time, '08:00:00'),
                        LEAST(end_time, '22:00:00')
                    )
                )
            ), 0) AS occupied_minutes
     FROM bookings
     WHERE booking_date BETWEEN ? AND ?
       AND status IN ('pending', 'confirmed', 'checked_in', 'completed')
       AND start_time < '22:00:00'
       AND end_time > '08:00:00'
     GROUP BY DAYOFWEEK(booking_date)"
);
$weekdayStmt->bind_param('ss', $rangeStart, $rangeEnd);
$weekdayStmt->execute();
$weekdayResults = $weekdayStmt->get_result();
$weekdayOccupancyByDay = array_fill(1, 7, 0.0);
while ($row = $weekdayResults->fetch_assoc()) {
    $weekday = (int) $row['weekday_value'];
    $denominator = $roomCount * max(1, $weekdayCounts[$weekday]) * 14 * 60;
    $weekdayOccupancyByDay[$weekday] = round(((float) $row['occupied_minutes'] / $denominator) * 100, 2);
}
$weekdayLabels = array_values($weekdayNames);
$weekdayOccupancy = array_values($weekdayOccupancyByDay);

include '../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h2><i class="fas fa-chart-bar"></i> تقارير الاستخدام / Usage Reports</h2>
</div>

<?php if ($demo_bookings > 0): ?>
    <p class="small text-muted mb-3">
        <i class="fas fa-circle-info"></i>
        تتضمن الإحصائيات <?= h($demo_bookings) ?> حجزًا تجريبيًا (DEMO)؛ مبالغها لا تمثل إيرادات فعلية.
        / Stats include <?= h($demo_bookings) ?> demo bookings; their amounts are not real revenue.
    </p>
<?php endif; ?>

<div class="row mb-4">
    <div class="col-md-2">
        <div class="card bg-primary text-white text-center">
            <div class="card-body">
                <h3><?php echo h($total_bookings); ?></h3>
                <small>إجمالي الحجوزات<br>Total Bookings</small>
            </div>
        </div>
    </div>
    <div class="col-md-2">
        <div class="card bg-success text-white text-center">
            <div class="card-body">
                <h3><?php echo h($confirmed_bookings); ?></h3>
                <small>مؤكد<br>Confirmed</small>
            </div>
        </div>
    </div>
    <div class="col-md-2">
        <div class="card bg-info text-white text-center">
            <div class="card-body">
                <h3><?php echo h($completed_bookings); ?></h3>
                <small>مكتمل<br>Completed</small>
            </div>
        </div>
    </div>
    <div class="col-md-2">
        <div class="card bg-warning text-dark text-center">
            <div class="card-body">
                <h3><?php echo h($total_users); ?></h3>
                <small>الطلاب<br>Students</small>
            </div>
        </div>
    </div>
    <div class="col-md-2">
        <div class="card bg-secondary text-white text-center">
            <div class="card-body">
                <h3><?php echo h($total_rooms); ?></h3>
                <small>الغرف<br>Rooms</small>
            </div>
        </div>
    </div>
    <div class="col-md-2">
        <div class="card bg-danger text-white text-center">
            <div class="card-body">
                <h3><?php echo number_format($total_revenue, 0); ?></h3>
                <small>الإيرادات<br>Revenue (EGP)</small>
            </div>
        </div>
    </div>
</div>

<div class="row g-4 mb-4">
    <div class="col-lg-6">
        <section class="card h-100">
            <div class="card-header">
                <h5 class="mb-0"><i class="fas fa-chart-column"></i> الازدحام حسب الساعة / Occupancy by hour</h5>
            </div>
            <div class="card-body">
                <p class="small text-muted">نسبة الإشغال خلال آخر 30 يوماً. مقياس المحور يتكيف مع أعلى قيمة لتوضيح الفروق، والنسب المعروضة فعلية.</p>
                <canvas id="hourlyOccupancyChart" height="120" role="img" aria-label="Hourly room occupancy over the last 30 days"></canvas>
                <div id="hourlyOccupancyFallback" class="occupancy-fallback" hidden></div>
            </div>
        </section>
    </div>
    <div class="col-lg-6">
        <section class="card h-100">
            <div class="card-header">
                <h5 class="mb-0"><i class="fas fa-chart-pie"></i> الازدحام حسب اليوم / Occupancy by weekday</h5>
            </div>
            <div class="card-body">
                <p class="small text-muted">نسبة الإشغال لكل يوم أسبوع. مقياس المحور يتكيف مع أعلى قيمة لتوضيح الفروق، والنسب المعروضة فعلية.</p>
                <canvas id="weekdayOccupancyChart" height="180" role="img" aria-label="Weekday room occupancy over the last 30 days"></canvas>
                <div id="weekdayOccupancyFallback" class="occupancy-fallback occupancy-fallback-horizontal" hidden></div>
            </div>
        </section>
    </div>
</div>

<div class="card">
    <div class="card-header bg-primary text-white">
        <h5 class="mb-0"><i class="fas fa-chart-pie"></i> استخدام الغرف / Room Usage Statistics</h5>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-striped">
                <thead>
                    <tr>
                        <th>اسم الغرفة / Room</th>
                        <th>عدد الحجوزات المدفوعة / Paid Bookings</th>
                        <th>إجمالي الإيرادات / Total Revenue</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while($usage = $room_usage->fetch_assoc()): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($usage['room_name']); ?></td>
                            <td><?php echo h($usage['bookings_count']); ?></td>
                            <td><?php echo h($usage['revenue']); ?> جنيه</td>
                        </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"></script>
<script>
    (() => {
        const hourlyLabels = <?= json_encode($hourLabels, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
        const hourlyValues = <?= json_encode($hourOccupancy, JSON_NUMERIC_CHECK) ?>;
        const weekdayLabels = <?= json_encode($weekdayLabels, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
        const weekdayValues = <?= json_encode($weekdayOccupancy, JSON_NUMERIC_CHECK) ?>;
        const getAxisMax = values => {
            const peak = values.reduce((max, value) => Math.max(max, Number(value) || 0), 0);
            return peak === 0 ? 1 : Math.ceil(peak * 1.25);
        };
        const hourlyAxisMax = getAxisMax(hourlyValues);
        const weekdayAxisMax = getAxisMax(weekdayValues);
        const scaledBarSize = (value, axisMax) => Math.max(0, Math.min(100, (Number(value) || 0) / axisMax * 100));

        const hourlyCanvas = document.getElementById('hourlyOccupancyChart');
        const weekdayCanvas = document.getElementById('weekdayOccupancyChart');

        if (!window.Chart) {
            hourlyCanvas.hidden = true;
            weekdayCanvas.hidden = true;
            const hourlyFallback = document.getElementById('hourlyOccupancyFallback');
            const weekdayFallback = document.getElementById('weekdayOccupancyFallback');
            hourlyFallback.hidden = false;
            weekdayFallback.hidden = false;
            hourlyFallback.innerHTML = hourlyLabels.map((label, index) => {
                const value = Math.max(0, Number(hourlyValues[index]) || 0);
                const barSize = scaledBarSize(value, hourlyAxisMax);
                return `<div class="occupancy-bar-row"><span>${label}</span><div><i style="height:${barSize}%;width:100%"></i></div><strong>${value}%</strong></div>`;
            }).join('');
            weekdayFallback.innerHTML = weekdayLabels.map((label, index) => {
                const value = Math.max(0, Number(weekdayValues[index]) || 0);
                const barSize = scaledBarSize(value, weekdayAxisMax);
                return `<div class="occupancy-bar-row"><span>${label}</span><div><i style="width:${barSize}%"></i></div><strong>${value}%</strong></div>`;
            }).join('');
            return;
        }

        const hourlyChart = new Chart(hourlyCanvas, {
            type: 'bar',
            data: {
                labels: hourlyLabels,
                datasets: [{
                    label: 'الإشغال / Occupancy (%)',
                    data: hourlyValues,
                    backgroundColor: 'rgba(77, 104, 220, 0.72)',
                    borderColor: '#4d68dc',
                    borderWidth: 1,
                    borderRadius: 6
                }]
            },
            options: {
                responsive: true,
                color: getComputedStyle(document.documentElement).getPropertyValue('--text-muted').trim(),
                scales: {
                    x: {},
                    y: {
                        beginAtZero: true,
                        max: hourlyAxisMax,
                        ticks: { callback: value => `${value}%` },
                        title: { display: true, text: 'الإشغال / Occupancy (%)' }
                    }
                },
                plugins: {
                    legend: { display: false },
                    tooltip: { callbacks: { label: context => `${Number(context.raw).toFixed(2)}%` } }
                }
            }
        });

        const weekdayChart = new Chart(weekdayCanvas, {
            type: 'bar',
            data: {
                labels: weekdayLabels,
                datasets: [{
                    label: 'الإشغال / Occupancy (%)',
                    data: weekdayValues,
                    backgroundColor: 'rgba(25, 160, 105, 0.68)',
                    borderColor: '#19a069',
                    borderWidth: 1,
                    borderRadius: 6
                }]
            },
            options: {
                indexAxis: 'y',
                responsive: true,
                color: getComputedStyle(document.documentElement).getPropertyValue('--text-muted').trim(),
                scales: {
                    x: {
                        beginAtZero: true,
                        max: weekdayAxisMax,
                        ticks: { callback: value => `${value}%` },
                        title: { display: true, text: 'الإشغال / Occupancy (%)' }
                    },
                    y: {}
                },
                plugins: {
                    legend: { display: false },
                    tooltip: { callbacks: { label: context => `${Number(context.raw).toFixed(2)}%` } }
                }
            }
        });

        const updateChartTheme = () => {
            const styles = getComputedStyle(document.documentElement);
            const textColor = styles.getPropertyValue('--text-muted').trim();
            const gridColor = styles.getPropertyValue('--border').trim();

            [hourlyChart, weekdayChart].forEach(chart => {
                chart.options.color = textColor;
                Object.values(chart.options.scales).forEach(scale => {
                    scale.ticks.color = textColor;
                    scale.grid.color = gridColor;
                    scale.border.color = gridColor;
                    scale.title.color = textColor;
                });
                chart.update('none');
            });
        };

        new MutationObserver(updateChartTheme).observe(document.documentElement, {
            attributes: true,
            attributeFilter: ['data-theme']
        });
        updateChartTheme();
    })();
</script>

<?php 
$statsStmt->close();
$usersStmt->close();
$roomsStmt->close();
$usageStmt->close();
$hourlyStmt->close();
$weekdayStmt->close();
$conn->close();
include '../includes/footer.php'; 
?>
