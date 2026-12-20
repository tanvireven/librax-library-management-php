<?php
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth.php';

$currentUser = requireRole($pdo, 'admin');
$pageTitle = 'Admin Dashboard';
$includeCharts = true;
$breadcrumbs = [
    ['label' => 'Admin', 'url' => BASE_URL . '/admin/dashboard.php'],
    ['label' => 'Dashboard', 'url' => ''],
];

// ============================================================================
// 1. Live Dashboard KPI Statistics (8 Core Metrics)
// ============================================================================
$bookStats = $pdo->query(
    "SELECT COUNT(*) AS total_titles,
            COALESCE(SUM(total_copies), 0) AS total_copies,
            COALESCE(SUM(available_copies), 0) AS available_copies
     FROM books"
)->fetch();

$totalBooks      = (int)$bookStats['total_titles'];
$totalCopies     = (int)$bookStats['total_copies'];
$availableCopies = (int)$bookStats['available_copies'];

$currentlyIssued   = (int)$pdo->query("SELECT COUNT(*) FROM book_issues WHERE status IN ('issued', 'overdue')")->fetchColumn();
$totalMembers      = (int)$pdo->query("SELECT COUNT(*) FROM members")->fetchColumn();
$overdueBooksCount = (int)$pdo->query("SELECT COUNT(*) FROM book_issues WHERE status = 'overdue'")->fetchColumn();
$outstandingFines  = (float)$pdo->query(
    "SELECT COALESCE(SUM(fine_amount - paid_amount), 0)
     FROM fines
     WHERE status IN ('unpaid', 'partial')"
)->fetchColumn();
$totalTransactions = (int)$pdo->query("SELECT COUNT(*) FROM book_issues")->fetchColumn();

// ============================================================================
// 2. Chart.js Datasets (Last 6 Months Issues, Returns, Most Borrowed, Categories)
// ============================================================================
$monthKeys = [];
$monthLabels = [];
for ($i = 5; $i >= 0; $i--) {
    $ts = strtotime("first day of -{$i} months");
    $key = date('Y-m', $ts);
    $monthKeys[$key] = 0;
    $monthLabels[] = date('M Y', $ts);
}

$monthlyIssuesMap = $monthKeys;
$issueChartStmt = $pdo->query(
    "SELECT DATE_FORMAT(issue_date, '%Y-%m') AS ym, COUNT(*) AS total
     FROM book_issues
     WHERE issue_date >= DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 5 MONTH), '%Y-%m-01')
     GROUP BY ym
     ORDER BY ym ASC"
);
foreach ($issueChartStmt->fetchAll() as $row) {
    if (isset($monthlyIssuesMap[$row['ym']])) {
        $monthlyIssuesMap[$row['ym']] = (int)$row['total'];
    }
}

$monthlyReturnsMap = $monthKeys;
$returnChartStmt = $pdo->query(
    "SELECT DATE_FORMAT(return_date, '%Y-%m') AS ym, COUNT(*) AS total
     FROM book_issues
     WHERE return_date IS NOT NULL
       AND return_date >= DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 5 MONTH), '%Y-%m-01')
     GROUP BY ym
     ORDER BY ym ASC"
);
foreach ($returnChartStmt->fetchAll() as $row) {
    if (isset($monthlyReturnsMap[$row['ym']])) {
        $monthlyReturnsMap[$row['ym']] = (int)$row['total'];
    }
}

$mostBorrowed = $pdo->query(
    "SELECT b.title, COUNT(bi.id) AS borrow_count
     FROM book_issues bi
     INNER JOIN books b ON b.id = bi.book_id
     GROUP BY b.id, b.title
     ORDER BY borrow_count DESC, b.title ASC
     LIMIT 6"
)->fetchAll();

$categoryDist = $pdo->query(
    "SELECT c.name, COUNT(b.id) AS book_count
     FROM categories c
     LEFT JOIN books b ON b.category_id = c.id
     GROUP BY c.id, c.name
     ORDER BY book_count DESC, c.name ASC"
)->fetchAll();

// ============================================================================
// 3. Live Operational Tables
// ============================================================================
$dailyFineRate = (float)getSetting($pdo, 'daily_fine_rate', '5.00');

$overdueList = $pdo->query(
    "SELECT bi.id, bi.transaction_code, bi.due_date, DATEDIFF(CURDATE(), bi.due_date) AS overdue_days,
            b.title, u.full_name AS member_name, m.institutional_id
     FROM book_issues bi
     INNER JOIN books b ON b.id = bi.book_id
     INNER JOIN members m ON m.id = bi.member_id
     INNER JOIN users u ON u.id = m.user_id
     WHERE bi.status = 'overdue'
     ORDER BY bi.due_date ASC
     LIMIT 6"
)->fetchAll();

$recentIssues = $pdo->query(
    "SELECT bi.transaction_code, bi.issue_date, bi.due_date, bi.status,
            b.title, u.full_name AS member_name, m.member_code
     FROM book_issues bi
     INNER JOIN books b ON b.id = bi.book_id
     INNER JOIN members m ON m.id = bi.member_id
     INNER JOIN users u ON u.id = m.user_id
     ORDER BY bi.issue_date DESC, bi.id DESC
     LIMIT 5"
)->fetchAll();

$recentReturns = $pdo->query(
    "SELECT bi.transaction_code, bi.return_date, bi.due_date,
            b.title, u.full_name AS member_name, m.member_code
     FROM book_issues bi
     INNER JOIN books b ON b.id = bi.book_id
     INNER JOIN members m ON m.id = bi.member_id
     INNER JOIN users u ON u.id = m.user_id
     WHERE bi.status = 'returned' AND bi.return_date IS NOT NULL
     ORDER BY bi.return_date DESC, bi.id DESC
     LIMIT 5"
)->fetchAll();

$recentActivities = $pdo->query(
    "SELECT al.action, al.description, al.created_at, u.full_name AS actor_name
     FROM activity_logs al
     LEFT JOIN users u ON u.id = al.user_id
     ORDER BY al.id DESC
     LIMIT 8"
)->fetchAll();

$chartPayload = [
    'monthLabels'   => $monthLabels,
    'issueCounts'   => array_values($monthlyIssuesMap),
    'returnCounts'  => array_values($monthlyReturnsMap),
    'topBookLabels' => array_map(static function ($r) {
        return strlen($r['title']) > 28 ? substr($r['title'], 0, 26) . '...' : $r['title'];
    }, $mostBorrowed),
    'topBookCounts' => array_map(static fn($r) => (int)$r['borrow_count'], $mostBorrowed),
    'catLabels'     => array_map(static fn($r) => $r['name'], $categoryDist),
    'catCounts'     => array_map(static fn($r) => (int)$r['book_count'], $categoryDist),
];

require_once dirname(__DIR__) . '/includes/header.php';
?>

<!-- Page Header & Quick Actions -->
<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <h1 class="h4 fw-bold mb-1">Executive Library Overview</h1>
        <p class="small text-muted mb-0">
            Real-time catalog inventory, circulation metrics, overdue alerts, and fine status.
        </p>
    </div>

    <div class="d-flex flex-wrap gap-2">
        <a href="<?= BASE_URL ?>/admin/books/create.php" class="btn btn-indigo btn-sm px-3">
            <i class="bi bi-plus-circle me-1"></i>Add Book
        </a>
        <a href="<?= BASE_URL ?>/admin/issues/index.php" class="btn btn-teal btn-sm px-3">
            <i class="bi bi-box-arrow-up-right me-1"></i>Issue Book
        </a>
        <a href="<?= BASE_URL ?>/admin/returns/index.php" class="btn btn-outline-indigo btn-sm px-3">
            <i class="bi bi-arrow-return-left me-1"></i>Process Return
        </a>
        <a href="<?= BASE_URL ?>/admin/members/index.php" class="btn btn-outline-secondary btn-sm px-3">
            <i class="bi bi-person-plus me-1"></i>Members
        </a>
        <a href="<?= BASE_URL ?>/admin/reports/index.php" class="btn btn-outline-secondary btn-sm px-3">
            <i class="bi bi-file-earmark-bar-graph me-1"></i>Reports
        </a>
    </div>
</div>

<!-- 8 Live KPI Statistic Cards -->
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <div class="lx-kpi-card d-flex justify-content-between align-items-center">
            <div>
                <div class="lx-kpi-label">Total Book Titles</div>
                <div class="lx-kpi-value"><?= number_format($totalBooks) ?></div>
            </div>
            <span class="lx-kpi-icon badge-soft-indigo"><i class="bi bi-journal-bookmark-fill"></i></span>
        </div>
    </div>

    <div class="col-sm-6 col-xl-3">
        <div class="lx-kpi-card d-flex justify-content-between align-items-center">
            <div>
                <div class="lx-kpi-label">Total Book Copies</div>
                <div class="lx-kpi-value"><?= number_format($totalCopies) ?></div>
            </div>
            <span class="lx-kpi-icon badge-soft-teal"><i class="bi bi-stack"></i></span>
        </div>
    </div>

    <div class="col-sm-6 col-xl-3">
        <div class="lx-kpi-card d-flex justify-content-between align-items-center">
            <div>
                <div class="lx-kpi-label">Available Copies</div>
                <div class="lx-kpi-value text-teal"><?= number_format($availableCopies) ?></div>
            </div>
            <span class="lx-kpi-icon badge-soft-success"><i class="bi bi-check2-circle"></i></span>
        </div>
    </div>

    <div class="col-sm-6 col-xl-3">
        <div class="lx-kpi-card d-flex justify-content-between align-items-center">
            <div>
                <div class="lx-kpi-label">Currently Issued</div>
                <div class="lx-kpi-value text-indigo"><?= number_format($currentlyIssued) ?></div>
            </div>
            <span class="lx-kpi-icon badge-soft-indigo"><i class="bi bi-book-half"></i></span>
        </div>
    </div>

    <div class="col-sm-6 col-xl-3">
        <div class="lx-kpi-card d-flex justify-content-between align-items-center">
            <div>
                <div class="lx-kpi-label">Registered Members</div>
                <div class="lx-kpi-value"><?= number_format($totalMembers) ?></div>
            </div>
            <span class="lx-kpi-icon badge-soft-teal"><i class="bi bi-people-fill"></i></span>
        </div>
    </div>

    <div class="col-sm-6 col-xl-3">
        <div class="lx-kpi-card d-flex justify-content-between align-items-center">
            <div>
                <div class="lx-kpi-label">Overdue Books</div>
                <div class="lx-kpi-value text-danger"><?= number_format($overdueBooksCount) ?></div>
            </div>
            <span class="lx-kpi-icon badge-soft-danger"><i class="bi bi-exclamation-octagon-fill"></i></span>
        </div>
    </div>

    <div class="col-sm-6 col-xl-3">
        <div class="lx-kpi-card d-flex justify-content-between align-items-center">
            <div>
                <div class="lx-kpi-label">Outstanding Fines</div>
                <div class="lx-kpi-value text-warning"><?= e(formatCurrency($outstandingFines)) ?></div>
            </div>
            <span class="lx-kpi-icon badge-soft-warning"><i class="bi bi-cash-coin"></i></span>
        </div>
    </div>

    <div class="col-sm-6 col-xl-3">
        <div class="lx-kpi-card d-flex justify-content-between align-items-center">
            <div>
                <div class="lx-kpi-label">Total Transactions</div>
                <div class="lx-kpi-value"><?= number_format($totalTransactions) ?></div>
            </div>
            <span class="lx-kpi-icon badge-soft-secondary"><i class="bi bi-arrow-left-right"></i></span>
        </div>
    </div>
</div>

<!-- 4 Interactive Chart.js Analytics Cards -->
<div class="row g-4 mb-4">
    <div class="col-lg-6">
        <div class="lx-card h-100">
            <div class="lx-card-header">
                <h2 class="h6 fw-bold mb-0">Monthly Book Issue Statistics</h2>
                <span class="badge badge-soft-indigo">Last 6 Months</span>
            </div>
            <div class="p-3" style="height: 270px;">
                <canvas id="monthlyIssuesChart"></canvas>
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="lx-card h-100">
            <div class="lx-card-header">
                <h2 class="h6 fw-bold mb-0">Monthly Book Return Statistics</h2>
                <span class="badge badge-soft-teal">Last 6 Months</span>
            </div>
            <div class="p-3" style="height: 270px;">
                <canvas id="monthlyReturnsChart"></canvas>
            </div>
        </div>
    </div>

    <div class="col-lg-7">
        <div class="lx-card h-100">
            <div class="lx-card-header">
                <h2 class="h6 fw-bold mb-0">Most Borrowed Books</h2>
                <span class="small text-muted">Top Circulation</span>
            </div>
            <div class="p-3" style="height: 280px;">
                <canvas id="mostBorrowedChart"></canvas>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="lx-card h-100">
            <div class="lx-card-header">
                <h2 class="h6 fw-bold mb-0">Book Category Distribution</h2>
                <span class="small text-muted">Catalog Share</span>
            </div>
            <div class="p-3 d-flex align-items-center justify-content-center" style="height: 280px;">
                <canvas id="categoryDistChart"></canvas>
            </div>
        </div>
    </div>
</div>

<!-- Overdue Books & Recent Activity -->
<div class="row g-4 mb-4">
    <div class="col-lg-7">
        <div class="lx-card h-100 overflow-hidden">
            <div class="lx-card-header">
                <h2 class="h6 fw-bold mb-0">
                    <i class="bi bi-alarm-fill text-danger me-1"></i>Overdue Books Alert
                </h2>
                <a href="<?= BASE_URL ?>/admin/returns/index.php?status=overdue" class="small fw-semibold text-decoration-none">
                    Process Returns &rarr;
                </a>
            </div>
            <?php if (empty($overdueList)): ?>
                <div class="lx-empty-state">
                    <i class="bi bi-check-circle text-teal"></i>
                    <div class="fw-semibold">No overdue books</div>
                    <small>All active loans are currently within their due dates.</small>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover mb-0 small">
                        <thead>
                            <tr>
                                <th>TXN Code</th>
                                <th>Book &amp; Member</th>
                                <th>Due Date</th>
                                <th>Late</th>
                                <th class="text-end">Est. Fine</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($overdueList as $od): ?>
                                <?php $estFine = max(0, (int)$od['overdue_days']) * $dailyFineRate; ?>
                                <tr>
                                    <td class="fw-semibold text-indigo"><?= e($od['transaction_code']) ?></td>
                                    <td>
                                        <div class="fw-semibold"><?= e($od['title']) ?></div>
                                        <div class="text-muted"><?= e($od['member_name']) ?> (<?= e($od['institutional_id']) ?>)</div>
                                    </td>
                                    <td class="text-danger fw-medium"><?= e(formatDate($od['due_date'])) ?></td>
                                    <td><span class="badge badge-soft-danger"><?= (int)$od['overdue_days'] ?> days</span></td>
                                    <td class="text-end fw-bold"><?= e(formatCurrency($estFine)) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="lx-card h-100 overflow-hidden">
            <div class="lx-card-header">
                <h2 class="h6 fw-bold mb-0">Recent System Activities</h2>
                <a href="<?= BASE_URL ?>/admin/logs/index.php" class="small fw-semibold text-decoration-none">All Logs &rarr;</a>
            </div>
            <?php if (empty($recentActivities)): ?>
                <div class="lx-empty-state">
                    <i class="bi bi-clock-history"></i>
                    <div>No activity recorded yet.</div>
                </div>
            <?php else: ?>
                <div class="list-group list-group-flush">
                    <?php foreach ($recentActivities as $act): ?>
                        <div class="list-group-item bg-transparent px-3 py-2 border-bottom" style="border-color: var(--lx-border) !important;">
                            <div class="d-flex justify-content-between align-items-center gap-2">
                                <span class="badge badge-soft-indigo" style="font-size: 0.68rem;">
                                    <?= e(str_replace('_', ' ', $act['action'])) ?>
                                </span>
                                <small class="text-muted"><?= e(formatDate($act['created_at'], 'd M, h:i A')) ?></small>
                            </div>
                            <div class="small mt-1"><?= e($act['description']) ?></div>
                            <div class="text-muted" style="font-size: 0.72rem;">
                                By: <?= e($act['actor_name'] ?? 'System') ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Recently Issued & Recently Returned Tables -->
<div class="row g-4">
    <div class="col-lg-6">
        <div class="lx-card overflow-hidden h-100">
            <div class="lx-card-header">
                <h2 class="h6 fw-bold mb-0">Recently Issued Books</h2>
                <a href="<?= BASE_URL ?>/admin/issues/index.php" class="small fw-semibold text-decoration-none">Manage &rarr;</a>
            </div>
            <?php if (empty($recentIssues)): ?>
                <div class="lx-empty-state">No books issued yet.</div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover mb-0 small">
                        <thead>
                            <tr>
                                <th>Book</th>
                                <th>Member</th>
                                <th>Issued / Due</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recentIssues as $iss): ?>
                                <tr>
                                    <td>
                                        <div class="fw-semibold"><?= e($iss['title']) ?></div>
                                        <small class="text-muted"><?= e($iss['transaction_code']) ?></small>
                                    </td>
                                    <td>
                                        <div><?= e($iss['member_name']) ?></div>
                                        <small class="text-muted"><?= e($iss['member_code']) ?></small>
                                    </td>
                                    <td>
                                        <div><?= e(formatDate($iss['issue_date'])) ?></div>
                                        <small class="text-muted">Due: <?= e(formatDate($iss['due_date'])) ?></small>
                                    </td>
                                    <td>
                                        <span class="badge <?= e(getStatusBadgeClass($iss['status'])) ?>">
                                            <?= e(ucfirst($iss['status'])) ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="lx-card overflow-hidden h-100">
            <div class="lx-card-header">
                <h2 class="h6 fw-bold mb-0">Recently Returned Books</h2>
                <a href="<?= BASE_URL ?>/admin/returns/index.php" class="small fw-semibold text-decoration-none">History &rarr;</a>
            </div>
            <?php if (empty($recentReturns)): ?>
                <div class="lx-empty-state">No books returned yet.</div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover mb-0 small">
                        <thead>
                            <tr>
                                <th>Book</th>
                                <th>Member</th>
                                <th>Returned On</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recentReturns as $ret): ?>
                                <?php $wasLate = strtotime($ret['return_date']) > strtotime($ret['due_date']); ?>
                                <tr>
                                    <td>
                                        <div class="fw-semibold"><?= e($ret['title']) ?></div>
                                        <small class="text-muted"><?= e($ret['transaction_code']) ?></small>
                                    </td>
                                    <td>
                                        <div><?= e($ret['member_name']) ?></div>
                                        <small class="text-muted"><?= e($ret['member_code']) ?></small>
                                    </td>
                                    <td><?= e(formatDate($ret['return_date'])) ?></td>
                                    <td>
                                        <span class="badge <?= $wasLate ? 'badge-soft-warning' : 'badge-soft-success' ?>">
                                            <?= $wasLate ? 'Returned Late' : 'On Time' ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php
$jsonChartData = json_encode($chartPayload, JSON_UNESCAPED_UNICODE);
$extraScripts = <<<HTML
<script>
document.addEventListener('DOMContentLoaded', function () {
    const data = {$jsonChartData};
    const chartInstances = [];

    function getThemeColors() {
        const isDark = document.documentElement.getAttribute('data-theme') === 'dark';
        return {
            text: isDark ? '#CBD5E1' : '#475569',
            grid: isDark ? 'rgba(148, 163, 184, 0.14)' : 'rgba(15, 23, 42, 0.08)'
        };
    }

    function renderCharts() {
        while (chartInstances.length) {
            chartInstances.pop().destroy();
        }
        const c = getThemeColors();

        // 1. Monthly Issues Chart
        chartInstances.push(new Chart(document.getElementById('monthlyIssuesChart'), {
            type: 'bar',
            data: {
                labels: data.monthLabels,
                datasets: [{
                    label: 'Books Issued',
                    data: data.issueCounts,
                    backgroundColor: 'rgba(79, 70, 229, 0.85)',
                    borderRadius: 8,
                    maxBarThickness: 38
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: {
                    x: { ticks: { color: c.text }, grid: { display: false } },
                    y: { beginAtZero: true, ticks: { stepSize: 1, color: c.text }, grid: { color: c.grid } }
                }
            }
        }));

        // 2. Monthly Returns Chart
        chartInstances.push(new Chart(document.getElementById('monthlyReturnsChart'), {
            type: 'line',
            data: {
                labels: data.monthLabels,
                datasets: [{
                    label: 'Books Returned',
                    data: data.returnCounts,
                    borderColor: '#0D9488',
                    backgroundColor: 'rgba(13, 148, 136, 0.16)',
                    fill: true,
                    tension: 0.35,
                    pointRadius: 4,
                    pointBackgroundColor: '#0D9488'
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: {
                    x: { ticks: { color: c.text }, grid: { display: false } },
                    y: { beginAtZero: true, ticks: { stepSize: 1, color: c.text }, grid: { color: c.grid } }
                }
            }
        }));

        // 3. Most Borrowed Books
        chartInstances.push(new Chart(document.getElementById('mostBorrowedChart'), {
            type: 'bar',
            data: {
                labels: data.topBookLabels,
                datasets: [{
                    label: 'Times Borrowed',
                    data: data.topBookCounts,
                    backgroundColor: ['#4F46E5', '#6366F1', '#0D9488', '#14B8A6', '#F59E0B', '#64748B'],
                    borderRadius: 6
                }]
            },
            options: {
                indexAxis: 'y',
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: {
                    x: { beginAtZero: true, ticks: { stepSize: 1, color: c.text }, grid: { color: c.grid } },
                    y: { ticks: { color: c.text }, grid: { display: false } }
                }
            }
        }));

        // 4. Book Category Distribution
        chartInstances.push(new Chart(document.getElementById('categoryDistChart'), {
            type: 'doughnut',
            data: {
                labels: data.catLabels,
                datasets: [{
                    data: data.catCounts,
                    backgroundColor: ['#4F46E5', '#0D9488', '#F59E0B', '#EC4899', '#3B82F6', '#8B5CF6', '#10B981'],
                    borderWidth: 0
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '62%',
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: { color: c.text, boxWidth: 12, padding: 12 }
                    }
                }
            }
        }));
    }

    renderCharts();
    window.addEventListener('librax:themechange', renderCharts);
});
</script>
HTML;

require_once dirname(__DIR__) . '/includes/footer.php';
?>