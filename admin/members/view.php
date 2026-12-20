<?php
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

$currentUser = requireRole($pdo, 'admin');
$memberId = isset($_GET['id']) ? (int)$_GET['id'] : 0;

$stmt = $pdo->prepare(
    "SELECT m.*, u.full_name, u.email, u.avatar, u.last_login_at
     FROM members m
     INNER JOIN users u ON u.id = m.user_id
     WHERE m.id = ?
     LIMIT 1"
);
$stmt->execute([$memberId]);
$member = $stmt->fetch();

if (!$member) {
    setFlash('warning', 'Member not found.');
    redirect('admin/members/index.php');
}

// Borrowing History
$issuesStmt = $pdo->prepare(
    "SELECT bi.*, b.title AS book_title, b.isbn
     FROM book_issues bi
     INNER JOIN books b ON b.id = bi.book_id
     WHERE bi.member_id = ?
     ORDER BY bi.id DESC"
);
$issuesStmt->execute([$memberId]);
$issues = $issuesStmt->fetchAll();

// Fines History
$finesStmt = $pdo->prepare(
    "SELECT f.*, bi.transaction_code, b.title AS book_title
     FROM fines f
     INNER JOIN book_issues bi ON bi.id = f.issue_id
     INNER JOIN books b ON b.id = bi.book_id
     WHERE f.member_id = ?
     ORDER BY f.id DESC"
);
$finesStmt->execute([$memberId]);
$fines = $finesStmt->fetchAll();

$activeLoansCount = 0;
foreach ($issues as $iss) {
    if (in_array($iss['status'], ['issued', 'overdue'], true)) {
        $activeLoansCount++;
    }
}

$outstandingFineTotal = 0.0;
foreach ($fines as $f) {
    if (in_array($f['status'], ['unpaid', 'partial'], true)) {
        $outstandingFineTotal += max(0, (float)$f['fine_amount'] - (float)$f['paid_amount']);
    }
}

$maxBorrowLimit = (int)getSetting($pdo, 'max_borrow_limit', '3');
$pageTitle = $member['full_name'] . ' — Member Profile';
$breadcrumbs = [
    ['label' => 'Admin', 'url' => BASE_URL . '/admin/dashboard.php'],
    ['label' => 'Members', 'url' => BASE_URL . '/admin/members/index.php'],
    ['label' => $member['member_code'], 'url' => ''],
];

require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h1 class="h4 fw-bold mb-1"><?= e($member['full_name']) ?></h1>
        <p class="small text-muted mb-0">
            <?= e($member['member_code']) ?> &middot; <?= e($member['institutional_id']) ?>
        </p>
    </div>
    <div class="d-flex gap-2">
        <?php if ($member['membership_status'] === 'active'): ?>
            <a href="<?= BASE_URL ?>/admin/issues/index.php?member_id=<?= $memberId ?>" class="btn btn-teal btn-sm px-3">
                <i class="bi bi-box-arrow-up-right me-1"></i>Issue Book
            </a>
        <?php endif; ?>
        <a href="<?= BASE_URL ?>/admin/members/edit.php?id=<?= $memberId ?>" class="btn btn-indigo btn-sm px-3">
            <i class="bi bi-pencil me-1"></i>Edit Member
        </a>
        <a href="<?= BASE_URL ?>/admin/members/index.php" class="btn btn-outline-secondary btn-sm">Back</a>
    </div>
</div>

<!-- Profile Overview & KPI Row -->
<div class="row g-4 mb-4">
    <div class="col-lg-4">
        <div class="lx-card p-4 h-100 text-center">
            <img src="<?= e(getAvatarUrl($member['avatar'], $member['full_name'])) ?>"
                 alt="<?= e($member['full_name']) ?>"
                 class="rounded-circle border object-fit-cover mb-3" width="96" height="96">
            <h2 class="h5 fw-bold mb-1"><?= e($member['full_name']) ?></h2>
            <div class="small text-indigo fw-semibold mb-2"><?= e($member['member_code']) ?></div>
            <span class="badge <?= e(getStatusBadgeClass($member['membership_status'])) ?> px-3 py-2 mb-3">
                <?= e(ucfirst($member['membership_status'])) ?> Membership
            </span>

            <div class="text-start border-top pt-3 small d-flex flex-column gap-2" style="border-color: var(--lx-border) !important;">
                <div><i class="bi bi-envelope text-muted me-2"></i><?= e($member['email']) ?></div>
                <div><i class="bi bi-telephone text-muted me-2"></i><?= e($member['phone']) ?></div>
                <div><i class="bi bi-card-text text-muted me-2"></i>ID: <strong><?= e($member['institutional_id']) ?></strong></div>
                <div><i class="bi bi-building text-muted me-2"></i><?= e($member['department']) ?></div>
                <div><i class="bi bi-mortarboard text-muted me-2"></i><?= e($member['designation']) ?></div>
                <div><i class="bi bi-geo-alt text-muted me-2"></i><?= e($member['address'] ?: 'Not specified') ?></div>
                <div><i class="bi bi-calendar-check text-muted me-2"></i>Joined: <?= e(formatDate($member['registration_date'])) ?></div>
            </div>
        </div>
    </div>

    <div class="col-lg-8 d-flex flex-column gap-4">
        <!-- Member Quick KPIs -->
        <div class="row g-3">
            <div class="col-sm-4">
                <div class="lx-kpi-card">
                    <div class="lx-kpi-label">Active Loans</div>
                    <div class="lx-kpi-value text-indigo"><?= $activeLoansCount ?> <span class="fs-6 text-muted">/ <?= $maxBorrowLimit ?></span></div>
                </div>
            </div>
            <div class="col-sm-4">
                <div class="lx-kpi-card">
                    <div class="lx-kpi-label">Total Borrows</div>
                    <div class="lx-kpi-value text-teal"><?= count($issues) ?></div>
                </div>
            </div>
            <div class="col-sm-4">
                <div class="lx-kpi-card">
                    <div class="lx-kpi-label">Outstanding Fines</div>
                    <div class="lx-kpi-value <?= $outstandingFineTotal > 0 ? 'text-danger' : 'text-success' ?>">
                        <?= e(formatCurrency($outstandingFineTotal)) ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Fines Breakdown -->
        <div class="lx-card overflow-hidden">
            <div class="lx-card-header">
                <h2 class="h6 fw-bold mb-0">Fine Records (<?= count($fines) ?>)</h2>
                <a href="<?= BASE_URL ?>/admin/fines/index.php" class="small fw-semibold text-decoration-none">Manage Fines &rarr;</a>
            </div>
            <?php if (empty($fines)): ?>
                <div class="lx-empty-state py-4">
                    <i class="bi bi-check-circle text-teal"></i>
                    <div class="small">No overdue fine records for this member.</div>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover mb-0 small">
                        <thead>
                            <tr>
                                <th>TXN / Book</th>
                                <th>Late Days</th>
                                <th>Total Fine</th>
                                <th>Paid</th>
                                <th>Balance</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($fines as $f): ?>
                                <?php $balance = max(0, (float)$f['fine_amount'] - (float)$f['paid_amount']); ?>
                                <tr>
                                    <td>
                                        <div class="fw-semibold"><?= e($f['book_title']) ?></div>
                                        <small class="text-muted"><?= e($f['transaction_code']) ?></small>
                                    </td>
                                    <td><?= (int)$f['overdue_days'] ?>d</td>
                                    <td><?= e(formatCurrency($f['fine_amount'])) ?></td>
                                    <td><?= e(formatCurrency($f['paid_amount'])) ?></td>
                                    <td class="fw-bold <?= $balance > 0 ? 'text-danger' : 'text-success' ?>">
                                        <?= e(formatCurrency($balance)) ?>
                                    </td>
                                    <td>
                                        <span class="badge <?= e(getStatusBadgeClass($f['status'])) ?>">
                                            <?= e(ucfirst($f['status'])) ?>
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

<!-- Complete Borrowing History -->
<div class="lx-card overflow-hidden">
    <div class="lx-card-header">
        <h2 class="h6 fw-bold mb-0">Complete Borrowing History (<?= count($issues) ?>)</h2>
    </div>
    <?php if (empty($issues)): ?>
        <div class="lx-empty-state">
            <i class="bi bi-book"></i>
            <div>This member has not borrowed any books yet.</div>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover mb-0 small">
                <thead>
                    <tr>
                        <th>TXN Code</th>
                        <th>Book Title &amp; ISBN</th>
                        <th>Issue Date</th>
                        <th>Due Date</th>
                        <th>Return Date</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($issues as $iss): ?>
                        <tr>
                            <td class="fw-semibold text-indigo"><?= e($iss['transaction_code']) ?></td>
                            <td>
                                <a href="<?= BASE_URL ?>/admin/books/view.php?id=<?= (int)$iss['book_id'] ?>" class="fw-semibold text-decoration-none">
                                    <?= e($iss['book_title']) ?>
                                </a>
                                <div class="text-muted"><code><?= e($iss['isbn']) ?></code></div>
                            </td>
                            <td><?= e(formatDate($iss['issue_date'])) ?></td>
                            <td><?= e(formatDate($iss['due_date'])) ?></td>
                            <td><?= e(formatDate($iss['return_date'])) ?></td>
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

<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>