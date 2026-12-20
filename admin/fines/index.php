<?php
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';
require_once dirname(__DIR__, 2) . '/includes/circulation.php';

$currentUser = requireRole($pdo, 'admin');
$pageTitle   = 'Fine Management';
$breadcrumbs = [
    ['label' => 'Admin', 'url' => BASE_URL . '/admin/dashboard.php'],
    ['label' => 'Fine Management', 'url' => ''],
];

// Handle Manual Payment Recording & Admin Fine Waiver
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        setFlash('danger', 'Invalid security token. Please try again.');
        redirect('admin/fines/index.php');
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'record_payment') {
        $fineId        = (int)($_POST['fine_id'] ?? 0);
        $amountPaid    = (float)($_POST['amount_paid'] ?? 0);
        $paymentMethod = trim($_POST['payment_method'] ?? 'Cash');
        $referenceNote = trim($_POST['reference_note'] ?? '');

        $result = recordFinePaymentTransaction(
            $pdo,
            $fineId,
            $amountPaid,
            $paymentMethod,
            (int)$currentUser['id'],
            $referenceNote
        );

        if ($result['success']) {
            $_SESSION['last_receipt_id'] = (int)$result['payment_id'];
            setFlash(
                'success',
                "Payment of " . formatCurrency($result['amount_paid']) . " recorded (Receipt: {$result['receipt_number']})."
            );
        } else {
            setFlash('danger', $result['error']);
        }
        redirect('admin/fines/index.php');
    } elseif ($action === 'waive_fine') {
        $fineId = (int)($_POST['fine_id'] ?? 0);
        $result = waiveFineTransaction($pdo, $fineId, (int)$currentUser['id']);

        if ($result['success']) {
            setFlash('info', "Fine #{$fineId} has been waived.");
        } else {
            setFlash('danger', $result['error']);
        }
        redirect('admin/fines/index.php');
    }
}

$lastReceiptId = $_SESSION['last_receipt_id'] ?? null;
unset($_SESSION['last_receipt_id']);

// Live KPI Summary Metrics
$kpi = $pdo->query(
    "SELECT
        COALESCE(SUM(CASE WHEN status != 'waived' THEN fine_amount ELSE 0 END), 0) AS total_assessed,
        COALESCE(SUM(paid_amount), 0) AS total_collected,
        COALESCE(SUM(CASE WHEN status IN ('unpaid', 'partial') THEN fine_amount - paid_amount ELSE 0 END), 0) AS outstanding_balance,
        SUM(CASE WHEN status IN ('unpaid', 'partial') THEN 1 ELSE 0 END) AS open_fines_count
     FROM fines"
)->fetch();

// Search, Filter & Pagination for Fines Table
$search  = trim($_GET['q'] ?? '');
$status  = trim($_GET['status'] ?? '');
$page    = max(1, (int)($_GET['page'] ?? 1));
$perPage = 10;

$where  = [];
$params = [];

if ($search !== '') {
    $where[] = '(bi.transaction_code LIKE ? OR b.title LIKE ? OR u.full_name LIKE ? OR m.member_code LIKE ? OR m.institutional_id LIKE ?)';
    $like = '%' . $search . '%';
    array_push($params, $like, $like, $like, $like, $like);
}

if (in_array($status, ['unpaid', 'partial', 'paid', 'waived'], true)) {
    $where[]  = 'f.status = ?';
    $params[] = $status;
} else {
    $status = '';
}

$whereSql = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';

$countStmt = $pdo->prepare(
    "SELECT COUNT(*)
     FROM fines f
     INNER JOIN book_issues bi ON bi.id = f.issue_id
     INNER JOIN books b ON b.id = bi.book_id
     INNER JOIN members m ON m.id = f.member_id
     INNER JOIN users u ON u.id = m.user_id
     {$whereSql}"
);
$countStmt->execute($params);
$totalRows  = (int)$countStmt->fetchColumn();$totalPages = max(1, (int)ceil($totalRows / $perPage));
$page       = min($page, $totalPages);$offset     = ($page - 1) *$perPage;

$finesStmt =$pdo->prepare(
    "SELECT f.*, bi.transaction_code, bi.due_date, bi.return_date,
            b.title AS book_title,
            m.member_code, m.institutional_id, u.full_name AS member_name
     FROM fines f
     INNER JOIN book_issues bi ON bi.id = f.issue_id
     INNER JOIN books b ON b.id = bi.book_id
     INNER JOIN members m ON m.id = f.member_id
     INNER JOIN users u ON u.id = m.user_id
     {$whereSql}
     ORDER BY CASE WHEN f.status IN ('unpaid', 'partial') THEN 0 ELSE 1 END, f.id DESC
     LIMIT {$perPage} OFFSET {$offset}"
);
$finesStmt->execute($params);
$fines =$finesStmt->fetchAll();

// Recent Payment Receipts Ledger
$payments =$pdo->query(
    "SELECT fp.*, bi.transaction_code, m.member_code,
            u.full_name AS member_name, staff.full_name AS received_by_name
     FROM fine_payments fp
     INNER JOIN fines f ON f.id = fp.fine_id
     INNER JOIN book_issues bi ON bi.id = f.issue_id
     INNER JOIN members m ON m.id = fp.member_id
     INNER JOIN users u ON u.id = m.user_id
     INNER JOIN users staff ON staff.id = fp.received_by
     ORDER BY fp.payment_date DESC, fp.id DESC
     LIMIT 12"
)->fetchAll();

$queryParams = array_filter(['q' =>$search, 'status' => $status]);$paymentMethods = ['Cash', 'Bank Deposit', 'University Slip', 'Mobile Banking (Manual)'];

require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h1 class="h4 fw-bold mb-1">Fine Management &amp; Receipts</h1>
        <p class="small text-muted mb-0">
            Track overdue fines, record manual academic counter payments, issue receipts, or waive fees.
        </p>
    </div>
    <a href="<?= BASE_URL ?>/admin/returns/index.php" class="btn btn-outline-teal btn-sm px-3">
        <i class="bi bi-arrow-return-left me-1"></i>Return Desk
    </a>
</div>

<?php if ($lastReceiptId): ?>
    <div class="alert alert-success d-flex flex-wrap justify-content-between align-items-center gap-2 py-2 small mb-4">
        <span><i class="bi bi-receipt-cutoff me-1"></i>Fine payment recorded successfully. Your official printable receipt is ready.</span>
        <a href="<?= BASE_URL ?>/receipt.php?id=<?= (int)$lastReceiptId ?>" target="_blank" class="btn btn-sm btn-success">
            <i class="bi bi-printer me-1"></i>Print Receipt
        </a>
    </div>
<?php endif; ?>

<!-- Fine KPIs -->
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <div class="lx-kpi-card d-flex justify-content-between align-items-center">
            <div>
                <div class="lx-kpi-label">Outstanding Balance</div>
                <div class="lx-kpi-value text-danger"><?= e(formatCurrency($kpi['outstanding_balance'] ?? 0)) ?></div>
            </div>
            <span class="lx-kpi-icon badge-soft-danger"><i class="bi bi-exclamation-circle-fill"></i></span>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="lx-kpi-card d-flex justify-content-between align-items-center">
            <div>
                <div class="lx-kpi-label">Total Collected</div>
                <div class="lx-kpi-value text-teal"><?= e(formatCurrency($kpi['total_collected'] ?? 0)) ?></div>
            </div>
            <span class="lx-kpi-icon badge-soft-success"><i class="bi bi-cash-stack"></i></span>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="lx-kpi-card d-flex justify-content-between align-items-center">
            <div>
                <div class="lx-kpi-label">Total Assessed</div>
                <div class="lx-kpi-value"><?= e(formatCurrency($kpi['total_assessed'] ?? 0)) ?></div>
            </div>
            <span class="lx-kpi-icon badge-soft-indigo"><i class="bi bi-calculator"></i></span>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="lx-kpi-card d-flex justify-content-between align-items-center">
            <div>
                <div class="lx-kpi-label">Unsettled Fines</div>
                <div class="lx-kpi-value text-warning"><?= number_format((int)($kpi['open_fines_count'] ?? 0)) ?></div>
            </div>
            <span class="lx-kpi-icon badge-soft-warning"><i class="bi bi-hourglass-split"></i></span>
        </div>
    </div>
</div>

<!-- Search & Filter Bar -->
<div class="lx-card p-3 mb-4">
    <form method="GET" action="<?= BASE_URL ?>/admin/fines/index.php" class="row g-2 align-items-center">
        <div class="col-md-6">
            <input type="search" name="q" class="form-control form-control-sm"
                   placeholder="Search TXN code, book title, member name, code, or student ID..."
                   value="<?= e($search) ?>">
        </div>
        <div class="col-md-3">
            <select name="status" class="form-select form-select-sm">
                <option value="">All Status</option>
                <option value="unpaid" <?= $status === 'unpaid' ? 'selected' : '' ?>>Unpaid</option>
                <option value="partial" <?= $status === 'partial' ? 'selected' : '' ?>>Partially Paid</option>
                <option value="paid" <?= $status === 'paid' ? 'selected' : '' ?>>Paid</option>
                <option value="waived" <?= $status === 'waived' ? 'selected' : '' ?>>Waived</option>
            </select>
        </div>
        <div class="col-md-3 d-flex gap-2">
            <button type="submit" class="btn btn-indigo btn-sm flex-grow-1">Filter</button>
            <?php if (!empty($queryParams)): ?>
                <a href="<?= BASE_URL ?>/admin/fines/index.php" class="btn btn-outline-secondary btn-sm">Reset</a>
            <?php endif; ?>
        </div>
    </form>
</div>

<!-- Fines Ledger Table -->
<div class="lx-card overflow-hidden mb-4">
    <div class="lx-card-header">
        <h2 class="h6 fw-bold mb-0">Fine Records (<?= number_format($totalRows) ?>)</h2>
    </div>
    <?php if (empty($fines)): ?>
        <div class="lx-empty-state">
            <i class="bi bi-cash-coin"></i>
            <div class="fw-semibold">No fine records match your filter</div>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover mb-0 small">
                <thead>
                    <tr>
                        <th>TXN &amp; Book</th>
                        <th>Member</th>
                        <th>Calculation</th>
                        <th>Assessed / Paid</th>
                        <th>Balance</th>
                        <th>Status</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($fines as$f): ?>
                        <?php
                        $balance = max(0.0, round((float)$f['fine_amount'] - (float)$f['paid_amount'], 2));
                        $isOpen  = in_array($f['status'], ['unpaid', 'partial'], true);
                        ?>
                        <tr>
                            <td>
                                <div class="fw-semibold text-indigo"><?= e($f['transaction_code']) ?></div>
                                <div class="fw-medium"><?= e($f['book_title']) ?></div>
                                <small class="text-muted">Returned <?= e(formatDate($f['return_date'])) ?></small>
                            </td>
                            <td>
                                <div class="fw-medium"><?= e($f['member_name']) ?></div>
                                <small class="text-muted"><?= e($f['member_code']) ?> &middot; <?= e($f['institutional_id']) ?></small>
                            </td>
                            <td>
                                <div><?= (int)$f['overdue_days'] ?> day(s) &times; <?= e(formatCurrency($f['daily_rate'])) ?></div>
                                <small class="text-muted">Due: <?= e(formatDate($f['due_date'])) ?></small>
                            </td>
                            <td>
                                <div class="fw-semibold"><?= e(formatCurrency($f['fine_amount'])) ?></div>
                                <small class="text-teal">Paid: <?= e(formatCurrency($f['paid_amount'])) ?></small>
                            </td>
                            <td class="fw-bold <?= ($isOpen &&$balance > 0) ? 'text-danger' : 'text-muted' ?>">
                                <?= e(formatCurrency($isOpen ? $balance : 0)) ?>
                            </td>
                            <td>
                                <span class="badge <?= e(getStatusBadgeClass($f['status'])) ?>">
                                    <?= e(ucfirst($f['status'])) ?>
                                </span>
                            </td>
                            <td class="text-end">
                                <?php if ($isOpen): ?>
                                    <div class="d-inline-flex gap-1">
                                        <button type="button"
                                                class="btn btn-teal btn-sm open-pay-modal"
                                                data-bs-toggle="modal"
                                                data-bs-target="#recordPaymentModal"
                                                data-fine-id="<?= (int)$f['id'] ?>"
                                                data-txn="<?= e($f['transaction_code']) ?>"
                                                data-member="<?= e($f['member_name']) ?> (<?= e($f['member_code']) ?>)"
                                                data-book="<?= e($f['book_title']) ?>"
                                                data-balance="<?= number_format($balance, 2, '.', '') ?>">
                                            <i class="bi bi-cash me-1"></i>Pay
                                        </button>
                                        <form method="POST"
                                              action="<?= BASE_URL ?>/admin/fines/index.php"
                                              data-confirm="Waive remaining balance of <?= e(formatCurrency($balance)) ?> for <?= e($f['member_name']) ?>?">
                                            <?= csrfField() ?>
                                            <input type="hidden" name="action" value="waive_fine">
                                            <input type="hidden" name="fine_id" value="<?= (int)$f['id'] ?>">
                                            <button type="submit" class="btn btn-outline-warning btn-sm" title="Waive Fine">
                                                Waive
                                            </button>
                                        </form>
                                    </div>
                                <?php else: ?>
                                    <span class="text-muted small">Settled</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($totalPages > 1): ?>
            <div class="px-3 py-3 border-top d-flex justify-content-between align-items-center"
                 style="border-color: var(--lx-border) !important;">
                <small class="text-muted">Page <?= $page ?> of <?= $totalPages ?></small>
                <?= renderPagination($page, $totalPages,$queryParams) ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<!-- Manual Fine Payment Receipts Ledger -->
<div class="lx-card overflow-hidden">
    <div class="lx-card-header">
        <h2 class="h6 fw-bold mb-0">Recent Payment Receipts (<?= count($payments) ?>)</h2>
    </div>
    <?php if (empty($payments)): ?>
        <div class="lx-empty-state py-4">No fine payments recorded yet.</div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover mb-0 small">
                <thead>
                    <tr>
                        <th>Receipt #</th>
                        <th>Member &amp; TXN</th>
                        <th>Method</th>
                        <th>Payment Date</th>
                        <th>Received By</th>
                        <th>Amount</th>
                        <th class="text-end">Receipt</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($payments as$p): ?>
                        <tr>
                            <td class="fw-semibold text-indigo"><code><?= e($p['receipt_number']) ?></code></td>
                            <td>
                                <div class="fw-medium"><?= e($p['member_name']) ?></div>
                                <small class="text-muted"><?= e($p['member_code']) ?> &middot; <?= e($p['transaction_code']) ?></small>
                            </td>
                            <td><span class="badge badge-soft-teal"><?= e($p['payment_method']) ?></span></td>
                            <td><?= e(formatDate($p['payment_date'], 'd M Y, h:i A')) ?></td>
                            <td class="text-muted"><?= e($p['received_by_name']) ?></td>
                            <td class="fw-bold text-teal"><?= e(formatCurrency($p['amount_paid'])) ?></td>
                            <td class="text-end">
                                <a href="<?= BASE_URL ?>/receipt.php?id=<?= (int)$p['id'] ?>"
                                   target="_blank"
                                   class="btn btn-outline-indigo btn-sm">
                                    <i class="bi bi-printer me-1"></i>Print
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<!-- Manual Fine Payment Modal -->
<div class="modal fade" id="recordPaymentModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold fs-6">
                    <i class="bi bi-cash-coin text-teal me-2"></i>Record Manual Fine Payment
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="POST" action="<?= BASE_URL ?>/admin/fines/index.php" data-loading>
                <?= csrfField() ?>
                <input type="hidden" name="action" value="record_payment">
                <input type="hidden" name="fine_id" id="payFineId">

                <div class="modal-body small">
                    <div class="p-3 rounded-3 mb-3" style="background-color: var(--lx-surface-subtle);">
                        <div class="fw-bold text-indigo" id="payTxnCode"></div>
                        <div class="fw-semibold" id="payBookTitle"></div>
                        <div class="text-muted" id="payMemberInfo"></div>
                        <div class="mt-1">Outstanding Balance: <strong class="text-danger" id="payBalanceLabel"></strong></div>
                    </div>

                    <div class="mb-3">
                        <label for="payAmountInput" class="form-label fw-semibold">Amount Received (<?= e(APP_CURRENCY) ?>) *</label>
                        <input type="number" step="0.01" min="0.01" id="payAmountInput" name="amount_paid" class="form-control" required>
                        <div class="form-text">Supports full or partial counter payments.</div>
                    </div>

                    <div class="mb-3">
                        <label for="payMethodSelect" class="form-label fw-semibold">Payment Method *</label>
                        <select id="payMethodSelect" name="payment_method" class="form-select" required>
                            <?php foreach ($paymentMethods as$method): ?>
                                <option value="<?= e($method) ?>"><?= e($method) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div>
                        <label for="payRefNote" class="form-label fw-semibold">Counter Reference / Slip Note</label>
                        <input type="text" id="payRefNote" name="reference_note" class="form-control"
                               placeholder="e.g. Paid in cash at Central Library Desk / Bank Slip #...">
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-teal px-4 fw-semibold" data-loading-text="Recording...">
                        Record Payment &amp; Issue Receipt
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php
$currencyJs = json_encode(APP_CURRENCY, JSON_UNESCAPED_UNICODE);$extraScripts = <<<HTML
<script>
document.addEventListener('DOMContentLoaded', function () {
    const currency = {$currencyJs};
    document.querySelectorAll('.open-pay-modal').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.getElementById('payFineId').value = this.dataset.fineId;
            document.getElementById('payTxnCode').textContent = this.dataset.txn;
            document.getElementById('payBookTitle').textContent = this.dataset.book;
            document.getElementById('payMemberInfo').textContent = this.dataset.member;
            document.getElementById('payBalanceLabel').textContent = currency + this.dataset.balance;
            const amtInput = document.getElementById('payAmountInput');
            amtInput.value = this.dataset.balance;
            amtInput.max = this.dataset.balance;
        });
    });
});
</script>
HTML;

require_once dirname(__DIR__, 2) . '/includes/footer.php';
?>