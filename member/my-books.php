<?php
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth.php';

$currentUser = requireRole($pdo, 'member');
$memberId    = (int)$currentUser['member_id'];

$pageTitle   = 'My Borrowed Books';
$breadcrumbs = [
    ['label' => 'Member Portal', 'url' => BASE_URL . '/member/dashboard.php'],
    ['label' => 'My Borrowed Books', 'url' => ''],
];

$maxBorrowLimit = (int)getSetting($pdo, 'max_borrow_limit', '3');
$dailyFineRate  = (float)getSetting($pdo, 'daily_fine_rate', '5.00');

$filter = trim($_GET['filter'] ?? 'all');
if (!in_array($filter, ['all', 'active', 'returned'], true)) {
    $filter = 'all';
}

$whereSql = 'WHERE bi.member_id = ?';
$params   = [$memberId];

if ($filter === 'active') {
    $whereSql .= " AND bi.status IN ('issued', 'overdue')";
} elseif ($filter === 'returned') {
    $whereSql .= " AND bi.status = 'returned'";
}

$stmt = $pdo->prepare(
    "SELECT bi.*, DATEDIFF(CURDATE(), bi.due_date) AS days_past_due,
            b.title AS book_title, b.author, b.isbn, b.shelf_location,
            f.fine_amount, f.status AS fine_status
     FROM book_issues bi
     INNER JOIN books b ON b.id = bi.book_id
     LEFT JOIN fines f ON f.issue_id = bi.id
     {$whereSql}
     ORDER BY CASE WHEN bi.status IN ('overdue', 'issued') THEN 0 ELSE 1 END, bi.id DESC"
);
$stmt->execute($params);
$records = $stmt->fetchAll();

// Summary counters strictly for this member
$summaryStmt = $pdo->prepare(
    "SELECT
        SUM(CASE WHEN status IN ('issued', 'overdue') THEN 1 ELSE 0 END) AS active_count,
        SUM(CASE WHEN status = 'overdue' THEN 1 ELSE 0 END) AS overdue_count,
        SUM(CASE WHEN status = 'returned' THEN 1 ELSE 0 END) AS returned_count
     FROM book_issues
     WHERE member_id = ?"
);
$summaryStmt->execute([$memberId]);
$summary = $summaryStmt->fetch();

require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h1 class="h4 fw-bold mb-1">My Borrowed Books &amp; History</h1>
        <p class="small text-muted mb-0">
            Track your active loans, due dates, and complete borrowing history.
        </p>
    </div>
    <a href="<?= BASE_URL ?>/member/catalog.php" class="btn btn-indigo btn-sm px-3">
        <i class="bi bi-search me-1"></i>Browse Catalog
    </a>
</div>

<!-- Summary Strip -->
<div class="row g-3 mb-4">
    <div class="col-sm-4">
        <div class="lx-kpi-card">
            <div class="lx-kpi-label">Currently Borrowed</div>
            <div class="lx-kpi-value text-indigo">
                <?= (int)($summary['active_count'] ?? 0) ?> <span class="fs-6 text-muted">/ <?= $maxBorrowLimit ?></span>
            </div>
        </div>
    </div>
    <div class="col-sm-4">
        <div class="lx-kpi-card">
            <div class="lx-kpi-label">Overdue Loans</div>
            <div class="lx-kpi-value text-danger"><?= (int)($summary['overdue_count'] ?? 0) ?></div>
        </div>
    </div>
    <div class="col-sm-4">
        <div class="lx-kpi-card">
            <div class="lx-kpi-label">Completed Returns</div>
            <div class="lx-kpi-value text-teal"><?= (int)($summary['returned_count'] ?? 0) ?></div>
        </div>
    </div>
</div>

<!-- Filter Tabs -->
<div class="d-flex flex-wrap gap-2 mb-3">
    <a href="<?= BASE_URL ?>/member/my-books.php?filter=all"
       class="btn btn-sm <?= $filter === 'all' ? 'btn-indigo' : 'btn-outline-secondary' ?>">All Loans</a>
    <a href="<?= BASE_URL ?>/member/my-books.php?filter=active"
       class="btn btn-sm <?= $filter === 'active' ? 'btn-indigo' : 'btn-outline-secondary' ?>">Currently Borrowed</a>
    <a href="<?= BASE_URL ?>/member/my-books.php?filter=returned"
       class="btn btn-sm <?= $filter === 'returned' ? 'btn-indigo' : 'btn-outline-secondary' ?>">Returned History</a>
</div>

<div class="lx-card overflow-hidden">
    <?php if (empty($records)): ?>
        <div class="lx-empty-state">
            <i class="bi bi-journal-bookmark"></i>
            <div class="fw-semibold">No borrowing records in this view</div>
            <small>Visit the library catalog to discover available academic books.</small>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover mb-0 small">
                <thead>
                    <tr>
                        <th>TXN Code</th>
                        <th>Book Title &amp; Author</th>
                        <th>Issued</th>
                        <th>Due Date</th>
                        <th>Returned</th>
                        <th>Status</th>
                        <th class="text-end">Fine</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($records as $r): ?>
                        <?php
                        $isActive = in_array($r['status'], ['issued', 'overdue'], true);
                        $lateDays = $isActive ? max(0, (int)$r['days_past_due']) : 0;
                        ?>
                        <tr>
                            <td class="fw-semibold text-indigo"><?= e($r['transaction_code']) ?></td>
                            <td>
                                <a href="<?= BASE_URL ?>/member/book-details.php?id=<?= (int)$r['book_id'] ?>"
                                   class="fw-semibold text-decoration-none">
                                    <?= e($r['book_title']) ?>
                                </a>
                                <div class="text-muted"><?= e($r['author']) ?> &middot; <code><?= e($r['isbn']) ?></code></div>
                            </td>
                            <td><?= e(formatDate($r['issue_date'])) ?></td>
                            <td class="<?= ($isActive && $lateDays > 0) ? 'text-danger fw-semibold' : '' ?>">
                                <?= e(formatDate($r['due_date'])) ?>
                            </td>
                            <td><?= e(formatDate($r['return_date'])) ?></td>
                            <td>
                                <span class="badge <?= e(getStatusBadgeClass($r['status'])) ?>">
                                    <?= ($isActive && $lateDays > 0) ? "Overdue ({$lateDays}d)" : e(ucfirst($r['status'])) ?>
                                </span>
                            </td>
                            <td class="text-end">
                                <?php if (!empty($r['fine_amount'])): ?>
                                    <div class="fw-bold text-danger"><?= e(formatCurrency($r['fine_amount'])) ?></div>
                                    <span class="badge <?= e(getStatusBadgeClass($r['fine_status'] ?? 'unpaid')) ?>">
                                        <?= e(ucfirst($r['fine_status'] ?? 'unpaid')) ?>
                                    </span>
                                <?php elseif ($isActive && $lateDays > 0): ?>
                                    <div class="fw-bold text-danger"><?= e(formatCurrency($lateDays * $dailyFineRate)) ?></div>
                                    <small class="text-muted">Est. accruing</small>
                                <?php else: ?>
                                    <span class="text-teal fw-medium"><?= e(formatCurrency(0)) ?></span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>