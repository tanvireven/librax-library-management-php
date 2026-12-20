<?php
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/circulation.php';

$currentUser = requireRole($pdo, 'librarian');
$pageTitle   = 'Fines & Receipts';
$breadcrumbs = [
    ['label' => 'Librarian', 'url' => BASE_URL . '/librarian/dashboard.php'],
    ['label' => 'Fines & Receipts', 'url' => ''],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'record_payment') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        setFlash('danger', 'Invalid security token. Please try again.');
        redirect('librarian/fines.php');
    }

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
        setFlash('success', "Payment recorded (Receipt: {$result['receipt_number']}).");
    } else {
        setFlash('danger', $result['error']);
    }
    redirect('librarian/fines.php');
}

$lastReceiptId = $_SESSION['last_receipt_id'] ?? null;
unset($_SESSION['last_receipt_id']);

$search = trim($_GET['q'] ?? '');
$status = trim($_GET['status'] ?? '');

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

$stmt = $pdo->prepare(
    "SELECT f.*, bi.transaction_code, bi.return_date, b.title AS book_title,
            m.member_code, m.institutional_id, u.full_name AS member_name
     FROM fines f
     INNER JOIN book_issues bi ON bi.id = f.issue_id
     INNER JOIN books b ON b.id = bi.book_id
     INNER JOIN members m ON m.id = f.member_id
     INNER JOIN users u ON u.id = m.user_id
     {$whereSql}
     ORDER BY CASE WHEN f.status IN ('unpaid', 'partial') THEN 0 ELSE 1 END, f.id DESC
     LIMIT 30"
);
$stmt->execute($params);
$fines = $stmt->fetchAll();

$recentPayments = $pdo->query(
    "SELECT fp.*, bi.transaction_code, m.member_code, u.full_name AS member_name
     FROM fine_payments fp
     INNER JOIN fines f ON f.id = fp.fine_id
     INNER JOIN book_issues bi ON bi.id = f.issue_id
     INNER JOIN members m ON m.id = fp.member_id
     INNER JOIN users u ON u.id = m.user_id
     ORDER BY fp.payment_date DESC, fp.id DESC
     LIMIT 10"
)->fetchAll();

$paymentMethods = ['Cash', 'Bank Deposit', 'University Slip', 'Mobile Banking (Manual)'];

require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h1 class="h4 fw-bold mb-1">Fine Collection Desk</h1>
        <p class="small text-muted mb-0">Collect overdue fine payments manually and generate official receipts.</p>
    </div>
    <a href="<?= BASE_URL ?>/librarian/return-book.php" class="btn btn-outline-teal btn-sm px-3">
        <i class="bi bi-arrow-return-left me-1"></i>Return Desk
    </a>
</div>

<?php if ($lastReceiptId): ?>
    <div class="alert alert-success d-flex flex-wrap justify-content-between align-items-center gap-2 py-2 small mb-4">
        <span><i class="bi bi-receipt-cutoff me-1"></i>Fine payment recorded. Print the receipt for the member.</span>
        <a href="<?= BASE_URL ?>/receipt.php?id=<?= (int)$lastReceiptId ?>" target="_blank" class="btn btn-sm btn-success">
            <i class="bi bi-printer me-1"></i>Print Receipt
        </a>
    </div>
<?php endif; ?>

<div class="lx-card p-3 mb-4">
    <form method="GET" action="<?= BASE_URL ?>/librarian/fines.php" class="row g-2 align-items-center">
        <div class="col-md-6">
            <input type="search" name="q" class="form-control form-control-sm"
                   placeholder="Search member name, code, student ID, book, or TXN..." value="<?= e($search) ?>">
        </div>
        <div class="col-md-3">
            <select name="status" class="form-select form-select-sm">
                <option value="">All Status</option>
                <option value="unpaid" <?= $status === 'unpaid' ? 'selected' : '' ?>>Unpaid</option>
                <option value="partial" <?= $status === 'partial' ? 'selected' : '' ?>>Partial</option>
                <option value="paid" <?= $status === 'paid' ? 'selected' : '' ?>>Paid</option>
            </select>
        </div>
        <div class="col-md-3 d-flex gap-2">
            <button type="submit" class="btn btn-indigo btn-sm flex-grow-1">Search</button>
            <?php if ($search !== '' || $status !== ''): ?>
                <a href="<?= BASE_URL ?>/librarian/fines.php" class="btn btn-outline-secondary btn-sm">Reset</a>
            <?php endif; ?>
        </div>
    </form>
</div>

<div class="lx-card overflow-hidden mb-4">
    <div class="lx-card-header">
        <h2 class="h6 fw-bold mb-0">Member Fines</h2>
    </div>
    <?php if (empty($fines)): ?>
        <div class="lx-empty-state">
            <i class="bi bi-check2-circle text-teal"></i>
            <div class="fw-semibold">No fines found</div>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover mb-0 small">
                <thead>
                    <tr>
                        <th>TXN &amp; Book</th>
                        <th>Member</th>
                        <th>Overdue</th>
                        <th>Total / Paid</th>
                        <th>Balance</th>
                        <th>Status</th>
                        <th class="text-end">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($fines as $f): ?>
                        <?php
                        $balance = max(0.0, round((float)$f['fine_amount'] - (float)$f['paid_amount'], 2));
                        $isOpen  = in_array($f['status'], ['unpaid', 'partial'], true);
                        ?>
                        <tr>
                            <td>
                                <div class="fw-semibold text-indigo"><?= e($f['transaction_code']) ?></div>
                                <div><?= e($f['book_title']) ?></div>
                            </td>
                            <td>
                                <div class="fw-medium"><?= e($f['member_name']) ?></div>
                                <small class="text-muted"><?= e($f['institutional_id']) ?></small>
                            </td>
                            <td><?= (int)$f['overdue_days'] ?>d &times; <?= e(formatCurrency($f['daily_rate'])) ?></td>
                            <td>
                                <div><?= e(formatCurrency($f['fine_amount'])) ?></div>
                                <small class="text-teal">Paid: <?= e(formatCurrency($f['paid_amount'])) ?></small>
                            </td>
                            <td class="fw-bold <?= ($isOpen && $balance > 0) ? 'text-danger' : 'text-muted' ?>">
                                <?= e(formatCurrency($isOpen ? $balance : 0)) ?>
                            </td>
                            <td>
                                <span class="badge <?= e(getStatusBadgeClass($f['status'])) ?>">
                                    <?= e(ucfirst($f['status'])) ?>
                                </span>
                            </td>
                            <td class="text-end">
                                <?php if ($isOpen): ?>
                                    <button type="button"
                                            class="btn btn-teal btn-sm open-pay-modal"
                                            data-bs-toggle="modal"
                                            data-bs-target="#recordPaymentModal"
                                            data-fine-id="<?= (int)$f['id'] ?>"
                                            data-txn="<?= e($f['transaction_code']) ?>"
                                            data-member="<?= e($f['member_name']) ?> (<?= e($f['member_code']) ?>)"
                                            data-book="<?= e($f['book_title']) ?>"
                                            data-balance="<?= number_format($balance, 2, '.', '') ?>">
                                        Collect
                                    </button>
                                <?php else: ?>
                                    <span class="text-muted">Closed</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<div class="lx-card overflow-hidden">
    <div class="lx-card-header">
        <h2 class="h6 fw-bold mb-0">Recent Receipts</h2>
    </div>
    <?php if (empty($recentPayments)): ?>
        <div class="lx-empty-state py-4">No receipts issued yet.</div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover mb-0 small">
                <thead>
                    <tr>
                        <th>Receipt #</th>
                        <th>Member</th>
                        <th>Method</th>
                        <th>Date</th>
                        <th>Amount</th>
                        <th class="text-end">Print</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($recentPayments as $p): ?>
                        <tr>
                            <td class="fw-semibold text-indigo"><code><?= e($p['receipt_number']) ?></code></td>
                            <td><?= e($p['member_name']) ?> <small class="text-muted">(<?= e($p['member_code']) ?>)</small></td>
                            <td><span class="badge badge-soft-teal"><?= e($p['payment_method']) ?></span></td>
                            <td><?= e(formatDate($p['payment_date'], 'd M Y, h:i A')) ?></td>
                            <td class="fw-bold text-teal"><?= e(formatCurrency($p['amount_paid'])) ?></td>
                            <td class="text-end">
                                <a href="<?= BASE_URL ?>/receipt.php?id=<?= (int)$p['id'] ?>" target="_blank" class="btn btn-outline-indigo btn-sm">
                                    <i class="bi bi-printer"></i>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<!-- Collect Payment Modal -->
<div class="modal fade" id="recordPaymentModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold fs-6">Record Fine Payment</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="POST" action="<?= BASE_URL ?>/librarian/fines.php" data-loading>
                <?= csrfField() ?>
                <input type="hidden" name="action" value="record_payment">
                <input type="hidden" name="fine_id" id="payFineId">

                <div class="modal-body small">
                    <div class="p-3 rounded-3 mb-3" style="background-color: var(--lx-surface-subtle);">
                        <div class="fw-bold text-indigo" id="payTxnCode"></div>
                        <div class="fw-semibold" id="payBookTitle"></div>
                        <div class="text-muted" id="payMemberInfo"></div>
                        <div class="mt-1">Balance Due: <strong class="text-danger" id="payBalanceLabel"></strong></div>
                    </div>

                    <div class="mb-3">
                        <label for="payAmountInput" class="form-label fw-semibold">Amount Paid (<?= e(APP_CURRENCY) ?>) *</label>
                        <input type="number" step="0.01" min="0.01" id="payAmountInput" name="amount_paid" class="form-control" required>
                    </div>

                    <div class="mb-3">
                        <label for="payMethodSelect" class="form-label fw-semibold">Payment Method *</label>
                        <select id="payMethodSelect" name="payment_method" class="form-select" required>
                            <?php foreach ($paymentMethods as $method): ?>
                                <option value="<?= e($method) ?>"><?= e($method) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div>
                        <label for="payRefNote" class="form-label fw-semibold">Reference Note</label>
                        <input type="text" id="payRefNote" name="reference_note" class="form-control"
                               placeholder="Counter cash or bank slip number">
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-teal px-4 fw-semibold" data-loading-text="Saving...">
                        Confirm Payment
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php
$currencyJs = json_encode(APP_CURRENCY, JSON_UNESCAPED_UNICODE);
$extraScripts = <<<HTML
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

require_once dirname(__DIR__) . '/includes/footer.php';
?>