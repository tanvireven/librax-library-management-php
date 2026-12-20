<?php
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth.php';

$currentUser = requireRole($pdo, 'member');
$memberId    = (int)$currentUser['member_id'];

$pageTitle   = 'My Fines & Receipts';
$breadcrumbs = [
    ['label' => 'Member Portal', 'url' => BASE_URL . '/member/dashboard.php'],
    ['label' => 'My Fines', 'url' => ''],
];

// Member-scoped fines ledger
$finesStmt = $pdo->prepare(
    "SELECT f.*, bi.transaction_code, bi.due_date, bi.return_date, b.title AS book_title
     FROM fines f
     INNER JOIN book_issues bi ON bi.id = f.issue_id
     INNER JOIN books b ON b.id = bi.book_id
     WHERE f.member_id = ?
     ORDER BY CASE WHEN f.status IN ('unpaid', 'partial') THEN 0 ELSE 1 END, f.id DESC"
);
$finesStmt->execute([$memberId]);
$fines = $finesStmt->fetchAll();

// Member-scoped payment receipts
$paymentsStmt = $pdo->prepare(
    "SELECT fp.*, bi.transaction_code, b.title AS book_title, staff.full_name AS received_by_name
     FROM fine_payments fp
     INNER JOIN fines f ON f.id = fp.fine_id
     INNER JOIN book_issues bi ON bi.id = f.issue_id
     INNER JOIN books b ON b.id = bi.book_id
     INNER JOIN users staff ON staff.id = fp.received_by
     WHERE fp.member_id = ?
     ORDER BY fp.payment_date DESC, fp.id DESC"
);
$paymentsStmt->execute([$memberId]);
$payments = $paymentsStmt->fetchAll();

$totalAssessed = 0.0;
$totalPaid     = 0.0;
$outstanding   = 0.0;

foreach ($fines as $f) {
    if ($f['status'] !== 'waived') {
        $totalAssessed += (float)$f['fine_amount'];
    }
    $totalPaid += (float)$f['paid_amount'];
    if (in_array($f['status'], ['unpaid', 'partial'], true)) {
        $outstanding += max(0.0, (float)$f['fine_amount'] - (float)$f['paid_amount']);
    }
}

require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h1 class="h4 fw-bold mb-1">My Fines &amp; Payment Receipts</h1>
        <p class="small text-muted mb-0">View overdue fine assessments, balances, and download printable payment receipts.</p>
    </div>
    <a href="<?= BASE_URL ?>/member/my-books.php" class="btn btn-outline-indigo btn-sm px-3">
        <i class="bi bi-book me-1"></i>My Borrowed Books
    </a>
</div>

<div class="row g-3 mb-4">
    <div class="col-sm-4">
        <div class="lx-kpi-card">
            <div class="lx-kpi-label">Outstanding Balance</div>
            <div class="lx-kpi-value <?= $outstanding > 0 ? 'text-danger' : 'text-teal' ?>">
                <?= e(formatCurrency($outstanding)) ?>
            </div>
        </div>
    </div>
    <div class="col-sm-4">
        <div class="lx-kpi-card">
            <div class="lx-kpi-label">Total Paid</div>
            <div class="lx-kpi-value text-teal"><?= e(formatCurrency($totalPaid)) ?></div>
        </div>
    </div>
    <div class="col-sm-4">
        <div class="lx-kpi-card">
            <div class="lx-kpi-label">Total Assessed</div>
            <div class="lx-kpi-value"><?= e(formatCurrency($totalAssessed)) ?></div>
        </div>
    </div>
</div>

<?php if ($outstanding > 0): ?>
    <div class="alert alert-warning py-2 small mb-4">
        <i class="bi bi-info-circle-fill me-1"></i>
        Please settle your outstanding balance of <strong><?= e(formatCurrency($outstanding)) ?></strong> manually at the
        Central Library Circulation Desk (Cash, Bank Deposit, or University Slip). Once recorded by the librarian, your receipt will appear below.
    </div>
<?php endif; ?>

<!-- Fines Breakdown -->
<div class="lx-card overflow-hidden mb-4">
    <div class="lx-card-header">
        <h2 class="h6 fw-bold mb-0">Fine Assessments (<?= count($fines) ?>)</h2>
    </div>
    <?php if (empty($fines)): ?>
        <div class="lx-empty-state">
            <i class="bi bi-check-circle text-teal"></i>
            <div class="fw-semibold">No overdue fines on your account</div>
            <small>Returning books on or before the due date keeps your balance at zero.</small>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover mb-0 small">
                <thead>
                    <tr>
                        <th>TXN &amp; Book</th>
                        <th>Due &rarr; Returned</th>
                        <th>Calculation</th>
                        <th>Fine</th>
                        <th>Paid</th>
                        <th>Balance</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($fines as $f): ?>
                        <?php
                        $isOpen  = in_array($f['status'], ['unpaid', 'partial'], true);
                        $balance = $isOpen ? max(0.0, round((float)$f['fine_amount'] - (float)$f['paid_amount'], 2)) : 0.0;
                        ?>
                        <tr>
                            <td>
                                <div class="fw-semibold text-indigo"><?= e($f['transaction_code']) ?></div>
                                <div><?= e($f['book_title']) ?></div>
                            </td>
                            <td><?= e(formatDate($f['due_date'])) ?> &rarr; <?= e(formatDate($f['return_date'])) ?></td>
                            <td><?= (int)$f['overdue_days'] ?>d &times; <?= e(formatCurrency($f['daily_rate'])) ?></td>
                            <td class="fw-semibold"><?= e(formatCurrency($f['fine_amount'])) ?></td>
                            <td class="text-teal"><?= e(formatCurrency($f['paid_amount'])) ?></td>
                            <td class="fw-bold <?= $balance > 0 ? 'text-danger' : 'text-muted' ?>"><?= e(formatCurrency($balance)) ?></td>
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

<!-- Payment Receipts History -->
<div class="lx-card overflow-hidden">
    <div class="lx-card-header">
        <h2 class="h6 fw-bold mb-0">My Payment Receipts (<?= count($payments) ?>)</h2>
    </div>
    <?php if (empty($payments)): ?>
        <div class="lx-empty-state py-4">No fine payment receipts recorded yet.</div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover mb-0 small">
                <thead>
                    <tr>
                        <th>Receipt #</th>
                        <th>Book &amp; TXN</th>
                        <th>Method</th>
                        <th>Date</th>
                        <th>Amount Paid</th>
                        <th class="text-end">Receipt</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($payments as $p): ?>
                        <tr>
                            <td class="fw-semibold text-indigo"><code><?= e($p['receipt_number']) ?></code></td>
                            <td>
                                <div class="fw-medium"><?= e($p['book_title']) ?></div>
                                <small class="text-muted"><?= e($p['transaction_code']) ?></small>
                            </td>
                            <td><span class="badge badge-soft-teal"><?= e($p['payment_method']) ?></span></td>
                            <td><?= e(formatDate($p['payment_date'], 'd M Y, h:i A')) ?></td>
                            <td class="fw-bold text-teal"><?= e(formatCurrency($p['amount_paid'])) ?></td>
                            <td class="text-end">
                                <a href="<?= BASE_URL ?>/receipt.php?id=<?= (int)$p['id'] ?>" target="_blank" class="btn btn-outline-indigo btn-sm">
                                    <i class="bi bi-printer me-1"></i>View / Print
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>