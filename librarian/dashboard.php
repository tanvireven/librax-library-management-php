<?php
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth.php';

$currentUser = requireRole($pdo, 'librarian');
$pageTitle = 'Librarian Dashboard';
$breadcrumbs = [
    ['label' => 'Librarian', 'url' => BASE_URL . '/librarian/dashboard.php'],
    ['label' => 'Circulation Desk', 'url' => ''],
];

$availableCopies  = (int)$pdo->query("SELECT COALESCE(SUM(available_copies), 0) FROM books")->fetchColumn();
$activeLoans      = (int)$pdo->query("SELECT COUNT(*) FROM book_issues WHERE status IN ('issued', 'overdue')")->fetchColumn();
$overdueCount     = (int)$pdo->query("SELECT COUNT(*) FROM book_issues WHERE status = 'overdue'")->fetchColumn();
$unpaidFines      = (float)$pdo->query("SELECT COALESCE(SUM(fine_amount - paid_amount), 0) FROM fines WHERE status IN ('unpaid', 'partial')")->fetchColumn();
$activeMembers    = (int)$pdo->query("SELECT COUNT(*) FROM members WHERE membership_status = 'active'")->fetchColumn();
$issuedToday      = (int)$pdo->query("SELECT COUNT(*) FROM book_issues WHERE issue_date = CURDATE()")->fetchColumn();
$dailyFineRate    = (float)getSetting($pdo, 'daily_fine_rate', '5.00');

$overdueItems = $pdo->query(
    "SELECT bi.id, bi.transaction_code, bi.due_date, DATEDIFF(CURDATE(), bi.due_date) AS overdue_days,
            b.title, u.full_name AS member_name, m.institutional_id, m.phone
     FROM book_issues bi
     INNER JOIN books b ON b.id = bi.book_id
     INNER JOIN members m ON m.id = bi.member_id
     INNER JOIN users u ON u.id = m.user_id
     WHERE bi.status = 'overdue'
     ORDER BY bi.due_date ASC
     LIMIT 8"
)->fetchAll();

$recentLoans = $pdo->query(
    "SELECT bi.transaction_code, bi.issue_date, bi.due_date, bi.status,
            b.title, u.full_name AS member_name, m.member_code
     FROM book_issues bi
     INNER JOIN books b ON b.id = bi.book_id
     INNER JOIN members m ON m.id = bi.member_id
     INNER JOIN users u ON u.id = m.user_id
     ORDER BY bi.id DESC
     LIMIT 6"
)->fetchAll();

require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <h1 class="h4 fw-bold mb-1">Circulation Desk</h1>
        <p class="small text-muted mb-0">Welcome, <?= e($currentUser['full_name']) ?> &mdash; manage daily issues, returns, members, and fines.</p>
    </div>

    <div class="d-flex flex-wrap gap-2">
        <a href="<?= BASE_URL ?>/librarian/issue-book.php" class="btn btn-indigo btn-sm px-3">
            <i class="bi bi-box-arrow-up-right me-1"></i>Issue Book
        </a>
        <a href="<?= BASE_URL ?>/librarian/return-book.php" class="btn btn-teal btn-sm px-3">
            <i class="bi bi-arrow-return-left me-1"></i>Return Book
        </a>
        <a href="<?= BASE_URL ?>/librarian/members.php" class="btn btn-outline-indigo btn-sm px-3">
            <i class="bi bi-person-plus me-1"></i>Register Member
        </a>
        <a href="<?= BASE_URL ?>/librarian/fines.php" class="btn btn-outline-secondary btn-sm px-3">
            <i class="bi bi-cash-coin me-1"></i>Collect Fines
        </a>
    </div>
</div>

<!-- Circulation KPIs -->
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-4">
        <div class="lx-kpi-card d-flex justify-content-between align-items-center">
            <div>
                <div class="lx-kpi-label">Available Copies</div>
                <div class="lx-kpi-value text-teal"><?= number_format($availableCopies) ?></div>
            </div>
            <span class="lx-kpi-icon badge-soft-teal"><i class="bi bi-journal-check"></i></span>
        </div>
    </div>
    <div class="col-sm-6 col-xl-4">
        <div class="lx-kpi-card d-flex justify-content-between align-items-center">
            <div>
                <div class="lx-kpi-label">Active Borrowed Loans</div>
                <div class="lx-kpi-value text-indigo"><?= number_format($activeLoans) ?></div>
            </div>
            <span class="lx-kpi-icon badge-soft-indigo"><i class="bi bi-book-half"></i></span>
        </div>
    </div>
    <div class="col-sm-6 col-xl-4">
        <div class="lx-kpi-card d-flex justify-content-between align-items-center">
            <div>
                <div class="lx-kpi-label">Overdue Books</div>
                <div class="lx-kpi-value text-danger"><?= number_format($overdueCount) ?></div>
            </div>
            <span class="lx-kpi-icon badge-soft-danger"><i class="bi bi-alarm-fill"></i></span>
        </div>
    </div>
    <div class="col-sm-6 col-xl-4">
        <div class="lx-kpi-card d-flex justify-content-between align-items-center">
            <div>
                <div class="lx-kpi-label">Unpaid Fines</div>
                <div class="lx-kpi-value text-warning"><?= e(formatCurrency($unpaidFines)) ?></div>
            </div>
            <span class="lx-kpi-icon badge-soft-warning"><i class="bi bi-cash-stack"></i></span>
        </div>
    </div>
    <div class="col-sm-6 col-xl-4">
        <div class="lx-kpi-card d-flex justify-content-between align-items-center">
            <div>
                <div class="lx-kpi-label">Active Members</div>
                <div class="lx-kpi-value"><?= number_format($activeMembers) ?></div>
            </div>
            <span class="lx-kpi-icon badge-soft-success"><i class="bi bi-people-fill"></i></span>
        </div>
    </div>
    <div class="col-sm-6 col-xl-4">
        <div class="lx-kpi-card d-flex justify-content-between align-items-center">
            <div>
                <div class="lx-kpi-label">Issued Today</div>
                <div class="lx-kpi-value"><?= number_format($issuedToday) ?></div>
            </div>
            <span class="lx-kpi-icon badge-soft-secondary"><i class="bi bi-calendar-check"></i></span>
        </div>
    </div>
</div>

<div class="row g-4">
    <!-- Overdue Follow-up -->
    <div class="col-lg-7">
        <div class="lx-card overflow-hidden h-100">
            <div class="lx-card-header">
                <h2 class="h6 fw-bold mb-0">Overdue Books Requiring Return</h2>
                <a href="<?= BASE_URL ?>/librarian/return-book.php" class="small fw-semibold text-decoration-none">Open Return Desk &rarr;</a>
            </div>
            <?php if (empty($overdueItems)): ?>
                <div class="lx-empty-state">
                    <i class="bi bi-check2-all text-teal"></i>
                    <div>No overdue books at the circulation desk.</div>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover mb-0 small">
                        <thead>
                            <tr>
                                <th>TXN</th>
                                <th>Book</th>
                                <th>Member &amp; Phone</th>
                                <th>Late</th>
                                <th class="text-end">Est. Fine</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($overdueItems as $item): ?>
                                <tr>
                                    <td class="fw-semibold text-indigo"><?= e($item['transaction_code']) ?></td>
                                    <td class="fw-medium"><?= e($item['title']) ?></td>
                                    <td>
                                        <div><?= e($item['member_name']) ?></div>
                                        <small class="text-muted"><?= e($item['institutional_id']) ?> &middot; <?= e($item['phone']) ?></small>
                                    </td>
                                    <td><span class="badge badge-soft-danger"><?= (int)$item['overdue_days'] ?>d</span></td>
                                    <td class="text-end fw-bold"><?= e(formatCurrency(max(0, (int)$item['overdue_days']) * $dailyFineRate)) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Recent Circulation -->
    <div class="col-lg-5">
        <div class="lx-card overflow-hidden h-100">
            <div class="lx-card-header">
                <h2 class="h6 fw-bold mb-0">Recent Circulation</h2>
                <a href="<?= BASE_URL ?>/librarian/catalog.php" class="small fw-semibold text-decoration-none">Catalog &rarr;</a>
            </div>
            <?php if (empty($recentLoans)): ?>
                <div class="lx-empty-state">No circulation history yet.</div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover mb-0 small">
                        <thead>
                            <tr>
                                <th>Book / TXN</th>
                                <th>Due</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recentLoans as $loan): ?>
                                <tr>
                                    <td>
                                        <div class="fw-semibold"><?= e($loan['title']) ?></div>
                                        <small class="text-muted"><?= e($loan['member_name']) ?> &middot; <?= e($loan['transaction_code']) ?></small>
                                    </td>
                                    <td><?= e(formatDate($loan['due_date'])) ?></td>
                                    <td>
                                        <span class="badge <?= e(getStatusBadgeClass($loan['status'])) ?>">
                                            <?= e(ucfirst($loan['status'])) ?>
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

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>