<?php
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/circulation.php';

$currentUser = requireRole($pdo, 'librarian');
$pageTitle   = 'Return Book';
$breadcrumbs = [
    ['label' => 'Librarian', 'url' => BASE_URL . '/librarian/dashboard.php'],
    ['label' => 'Return Book', 'url' => ''],
];

$dailyFineRate = (float)getSetting($pdo, 'daily_fine_rate', '5.00');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'process_return') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        setFlash('danger', 'Invalid security token. Please try again.');
        redirect('librarian/return-book.php');
    }

    $issueId    = (int)($_POST['issue_id'] ?? 0);
    $returnDate = trim($_POST['return_date'] ?? date('Y-m-d'));
    $remarks    = trim($_POST['remarks'] ?? '');

    $result = returnBookTransaction($pdo, $issueId, (int)$currentUser['id'], $returnDate, $remarks);

    if ($result['success']) {
        $_SESSION['return_confirmation'] = $result;
        setFlash('success', "Return processed for {$result['transaction_code']}.");
    } else {
        setFlash('danger', $result['error']);
    }
    redirect('librarian/return-book.php');
}

$returnConfirmation = $_SESSION['return_confirmation'] ?? null;
unset($_SESSION['return_confirmation']);

$search = trim($_GET['q'] ?? '');
$status = trim($_GET['status'] ?? '');

$where  = ["bi.status IN ('issued', 'overdue')"];
$params = [];

if ($status === 'overdue') {
    $where = ["bi.status = 'overdue'"];
} elseif ($status === 'issued') {
    $where = ["bi.status = 'issued'"];
} else {
    $status = '';
}

if ($search !== '') {
    $where[] = '(bi.transaction_code LIKE ? OR b.title LIKE ? OR b.isbn LIKE ? OR u.full_name LIKE ? OR m.member_code LIKE ? OR m.institutional_id LIKE ?)';
    $like = '%' . $search . '%';
    array_push($params, $like, $like, $like, $like, $like, $like);
}

$stmt = $pdo->prepare(
    "SELECT bi.*, DATEDIFF(CURDATE(), bi.due_date) AS days_past_due,
            b.title AS book_title, b.isbn,
            m.member_code, m.institutional_id, u.full_name AS member_name
     FROM book_issues bi
     INNER JOIN books b ON b.id = bi.book_id
     INNER JOIN members m ON m.id = bi.member_id
     INNER JOIN users u ON u.id = m.user_id
     WHERE " . implode(' AND ', $where) . "
     ORDER BY CASE WHEN bi.status = 'overdue' THEN 0 ELSE 1 END, bi.due_date ASC"
);
$stmt->execute($params);
$activeLoans = $stmt->fetchAll();

require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h1 class="h4 fw-bold mb-1">Return Book Desk</h1>
        <p class="small text-muted mb-0">
            Search active loans, verify overdue days, and record returns atomically (Fine rate: <?= e(formatCurrency($dailyFineRate)) ?>/day).
        </p>
    </div>
    <a href="<?= BASE_URL ?>/librarian/fines.php" class="btn btn-outline-indigo btn-sm px-3">
        <i class="bi bi-cash-coin me-1"></i>Collect Fines
    </a>
</div>

<?php if ($returnConfirmation): ?>
    <div class="lx-card p-4 mb-4 border-success" style="border-color: var(--lx-teal) !important;">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div>
                <span class="badge badge-soft-success mb-2"><i class="bi bi-check-circle-fill me-1"></i>Return Confirmed</span>
                <div class="fw-bold"><?= e($returnConfirmation['book_title']) ?> (<?= e($returnConfirmation['transaction_code']) ?>)</div>
                <div class="small text-muted">
                    <?= e($returnConfirmation['member_name']) ?> &middot; Returned <?= e(formatDate($returnConfirmation['return_date'])) ?>
                </div>
            </div>
            <div class="text-md-end">
                <?php if ((int)$returnConfirmation['overdue_days'] > 0): ?>
                    <div class="small text-danger fw-semibold"><?= (int)$returnConfirmation['overdue_days'] ?> day(s) overdue</div>
                    <div class="fs-5 fw-bold text-danger">Fine: <?= e(formatCurrency($returnConfirmation['fine_amount'])) ?></div>
                    <a href="<?= BASE_URL ?>/librarian/fines.php" class="btn btn-sm btn-indigo mt-2">Collect Fine</a>
                <?php else: ?>
                    <div class="fw-bold text-teal">On Time &mdash; Fine: <?= e(formatCurrency(0)) ?></div>
                <?php endif; ?>
            </div>
        </div>
    </div>
<?php endif; ?>

<div class="lx-card p-3 mb-4">
    <form method="GET" action="<?= BASE_URL ?>/librarian/return-book.php" class="row g-2 align-items-center">
        <div class="col-md-6">
            <input type="search" name="q" class="form-control form-control-sm"
                   placeholder="Search TXN code, book title, member name, or student ID..." value="<?= e($search) ?>">
        </div>
        <div class="col-md-3">
            <select name="status" class="form-select form-select-sm">
                <option value="">All Active &amp; Overdue</option>
                <option value="overdue" <?= $status === 'overdue' ? 'selected' : '' ?>>Overdue Only</option>
                <option value="issued" <?= $status === 'issued' ? 'selected' : '' ?>>On-Time Only</option>
            </select>
        </div>
        <div class="col-md-3 d-flex gap-2">
            <button type="submit" class="btn btn-indigo btn-sm flex-grow-1">Search</button>
            <?php if ($search !== '' || $status !== ''): ?>
                <a href="<?= BASE_URL ?>/librarian/return-book.php" class="btn btn-outline-secondary btn-sm">Reset</a>
            <?php endif; ?>
        </div>
    </form>
</div>

<div class="lx-card overflow-hidden">
    <?php if (empty($activeLoans)): ?>
        <div class="lx-empty-state">
            <i class="bi bi-check2-all text-teal"></i>
            <div class="fw-semibold">No active loans to return</div>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover mb-0 small">
                <thead>
                    <tr>
                        <th>TXN</th>
                        <th>Book</th>
                        <th>Member</th>
                        <th>Due Date</th>
                        <th>Status</th>
                        <th>Est. Fine</th>
                        <th class="text-end">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($activeLoans as $loan): ?>
                        <?php
                        $lateDays = max(0, (int)$loan['days_past_due']);
                        $estFine  = $lateDays * $dailyFineRate;
                        ?>
                        <tr>
                            <td class="fw-semibold text-indigo"><?= e($loan['transaction_code']) ?></td>
                            <td class="fw-medium"><?= e($loan['book_title']) ?></td>
                            <td>
                                <div><?= e($loan['member_name']) ?></div>
                                <small class="text-muted"><?= e($loan['institutional_id']) ?></small>
                            </td>
                            <td class="<?= $lateDays > 0 ? 'text-danger fw-semibold' : '' ?>">
                                <?= e(formatDate($loan['due_date'])) ?>
                            </td>
                            <td>
                                <span class="badge <?= e(getStatusBadgeClass($loan['status'])) ?>">
                                    <?= $lateDays > 0 ? "Overdue ({$lateDays}d)" : 'Issued' ?>
                                </span>
                            </td>
                            <td class="fw-bold <?= $estFine > 0 ? 'text-danger' : 'text-teal' ?>">
                                <?= e(formatCurrency($estFine)) ?>
                            </td>
                            <td class="text-end">
                                <button type="button"
                                        class="btn btn-teal btn-sm open-return-modal"
                                        data-bs-toggle="modal"
                                        data-bs-target="#returnBookModal"
                                        data-issue-id="<?= (int)$loan['id'] ?>"
                                        data-txn="<?= e($loan['transaction_code']) ?>"
                                        data-book="<?= e($loan['book_title']) ?>"
                                        data-member="<?= e($loan['member_name']) ?> (<?= e($loan['member_code']) ?>)"
                                        data-issue-date="<?= e($loan['issue_date']) ?>"
                                        data-due-date="<?= e($loan['due_date']) ?>">
                                    Return
                                </button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<!-- Return Modal -->
<div class="modal fade" id="returnBookModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold fs-6">Process Book Return</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="POST" action="<?= BASE_URL ?>/librarian/return-book.php" data-loading>
                <?= csrfField() ?>
                <input type="hidden" name="action" value="process_return">
                <input type="hidden" name="issue_id" id="modalIssueId">

                <div class="modal-body small">
                    <div class="p-3 rounded-3 mb-3" style="background-color: var(--lx-surface-subtle);">
                        <div class="fw-bold text-indigo" id="modalTxnCode"></div>
                        <div class="fw-semibold" id="modalBookTitle"></div>
                        <div class="text-muted" id="modalMemberInfo"></div>
                        <div class="mt-1">Due Date: <strong id="modalDueDateLabel"></strong></div>
                    </div>

                    <div class="mb-3">
                        <label for="modalReturnDate" class="form-label fw-semibold">Return Date *</label>
                        <input type="date" id="modalReturnDate" name="return_date" class="form-control"
                               value="<?= date('Y-m-d') ?>" required>
                    </div>

                    <div class="p-3 rounded-3 border mb-3 d-flex justify-content-between align-items-center"
                         style="border-color: var(--lx-border) !important;">
                        <div>
                            <div class="text-muted">Overdue Days</div>
                            <div class="fw-bold" id="modalOverduePreview">0 day(s)</div>
                        </div>
                        <div class="text-end">
                            <div class="text-muted">Applicable Fine</div>
                            <div class="fw-bold fs-5" id="modalFinePreview"><?= e(formatCurrency(0)) ?></div>
                        </div>
                    </div>

                    <div>
                        <label for="modalRemarks" class="form-label fw-semibold">Remarks</label>
                        <input type="text" id="modalRemarks" name="remarks" class="form-control"
                               placeholder="Condition or note">
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-teal px-4 fw-semibold" data-loading-text="Processing...">
                        Confirm Return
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
    const dailyRate = {$dailyFineRate};
    const currency  = {$currencyJs};
    const retDateInput = document.getElementById('modalReturnDate');
    const overdueEl    = document.getElementById('modalOverduePreview');
    const fineEl       = document.getElementById('modalFinePreview');
    let activeDueDate  = '';

    function updateFinePreview() {
        if (!activeDueDate || !retDateInput.value) return;
        const due = new Date(activeDueDate + 'T00:00:00');
        const ret = new Date(retDateInput.value + 'T00:00:00');
        const diffDays = Math.max(0, Math.round((ret - due) / 86400000));
        const fine = (diffDays * dailyRate).toFixed(2);

        overdueEl.textContent = diffDays + ' day(s)';
        fineEl.textContent = currency + fine;
        fineEl.className = 'fw-bold fs-5 ' + (diffDays > 0 ? 'text-danger' : 'text-teal');
    }

    document.querySelectorAll('.open-return-modal').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.getElementById('modalIssueId').value = this.dataset.issueId;
            document.getElementById('modalTxnCode').textContent = this.dataset.txn;
            document.getElementById('modalBookTitle').textContent = this.dataset.book;
            document.getElementById('modalMemberInfo').textContent = this.dataset.member;
            document.getElementById('modalDueDateLabel').textContent = this.dataset.dueDate;
            retDateInput.min = this.dataset.issueDate;
            retDateInput.value = new Date().toISOString().split('T')[0];
            activeDueDate = this.dataset.dueDate;
            updateFinePreview();
        });
    });

    retDateInput?.addEventListener('change', updateFinePreview);
});
</script>
HTML;

require_once dirname(__DIR__) . '/includes/footer.php';
?>