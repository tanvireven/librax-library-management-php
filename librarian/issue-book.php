<?php
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/circulation.php';

$currentUser = requireRole($pdo, 'librarian');
$pageTitle   = 'Issue Book';
$breadcrumbs = [
    ['label' => 'Librarian', 'url' => BASE_URL . '/librarian/dashboard.php'],
    ['label' => 'Issue Book', 'url' => ''],
];

$maxBorrowLimit = max(1, (int)getSetting($pdo, 'max_borrow_limit', '3'));
$durationDays   = max(1, (int)getSetting($pdo, 'borrow_duration_days', '14'));
$dailyFineRate  = (float)getSetting($pdo, 'daily_fine_rate', '5.00');

$preMemberId = isset($_GET['member_id']) ? (int)$_GET['member_id'] : 0;
$preBookId   = isset($_GET['book_id']) ? (int)$_GET['book_id'] : 0;
$error       = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'issue_book') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        setFlash('danger', 'Invalid security token. Please try again.');
        redirect('librarian/issue-book.php');
    }

    $memberId      = (int)($_POST['member_id'] ?? 0);
    $bookId        = (int)($_POST['book_id'] ?? 0);
    $issueDate     = trim($_POST['issue_date'] ?? date('Y-m-d'));
    $customDueDate = trim($_POST['due_date'] ?? '');
    $remarks       = trim($_POST['remarks'] ?? '');

    $preMemberId = $memberId;
    $preBookId   = $bookId;

    $result = issueBookTransaction($pdo, $memberId, $bookId, (int)$currentUser['id'], $issueDate, $customDueDate, $remarks);

    if ($result['success']) {
        setFlash(
            'success',
            "Issued \"{$result['book_title']}\" to {$result['member_name']} — TXN: {$result['transaction_code']} (Due: " . formatDate($result['due_date']) . ').'
        );
        redirect('librarian/issue-book.php');
    }

    $error = $result['error'];
}

$membersList = $pdo->query(
    "SELECT m.id, m.member_code, m.institutional_id, u.full_name,
            (SELECT COUNT(*) FROM book_issues bi WHERE bi.member_id = m.id AND bi.status IN ('issued', 'overdue')) AS active_loans
     FROM members m
     INNER JOIN users u ON u.id = m.user_id
     WHERE m.membership_status = 'active' AND u.status = 'active'
     ORDER BY u.full_name ASC"
)->fetchAll();

$booksList = $pdo->query(
    "SELECT id, isbn, title, available_copies, shelf_location
     FROM books
     WHERE available_copies > 0
     ORDER BY title ASC"
)->fetchAll();

$recentIssues = $pdo->query(
    "SELECT bi.transaction_code, bi.issue_date, bi.due_date, bi.status,
            b.title AS book_title, m.member_code, u.full_name AS member_name
     FROM book_issues bi
     INNER JOIN books b ON b.id = bi.book_id
     INNER JOIN members m ON m.id = bi.member_id
     INNER JOIN users u ON u.id = m.user_id
     ORDER BY bi.id DESC
     LIMIT 12"
)->fetchAll();

$defaultIssueDate = $_POST['issue_date'] ?? date('Y-m-d');
$defaultDueDate   = $_POST['due_date'] ?? date('Y-m-d', strtotime("+{$durationDays} days"));

require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h1 class="h4 fw-bold mb-1">Issue Book Desk</h1>
        <p class="small text-muted mb-0">
            Limit: <strong><?= $maxBorrowLimit ?> books</strong> &middot;
            Duration: <strong><?= $durationDays ?> days</strong> &middot;
            Overdue Fine: <strong><?= e(formatCurrency($dailyFineRate)) ?>/day</strong>
        </p>
    </div>
    <a href="<?= BASE_URL ?>/librarian/return-book.php" class="btn btn-outline-teal btn-sm px-3">
        <i class="bi bi-arrow-return-left me-1"></i>Return Desk
    </a>
</div>

<?php if ($error !== ''): ?>
    <div class="alert alert-danger py-2 small">
        <i class="bi bi-exclamation-circle me-1"></i><?= e($error) ?>
    </div>
<?php endif; ?>

<div class="row g-4">
    <div class="col-lg-5">
        <div class="lx-card p-4">
            <h2 class="h6 fw-bold mb-3">
                <i class="bi bi-box-arrow-up-right text-indigo me-1"></i>New Book Issue
            </h2>

            <form method="POST" action="<?= BASE_URL ?>/librarian/issue-book.php" data-loading>
                <?= csrfField() ?>
                <input type="hidden" name="action" value="issue_book">

                <div class="mb-3">
                    <label for="member_id" class="form-label small fw-semibold">Active Member *</label>
                    <select id="member_id" name="member_id" class="form-select" required>
                        <option value="">-- Select Registered Member --</option>
                        <?php foreach ($membersList as $mem): ?>
                            <?php $atLimit = (int)$mem['active_loans'] >= $maxBorrowLimit; ?>
                            <option value="<?= (int)$mem['id'] ?>"
                                    <?= $preMemberId === (int)$mem['id'] ? 'selected' : '' ?>
                                    <?= $atLimit ? 'disabled' : '' ?>>
                                <?= e($mem['full_name']) ?> (<?= e($mem['institutional_id']) ?>)
                                — <?= (int)$mem['active_loans'] ?>/<?= $maxBorrowLimit ?><?= $atLimit ? ' [LIMIT]' : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="mb-3">
                    <label for="book_id" class="form-label small fw-semibold">Available Book *</label>
                    <select id="book_id" name="book_id" class="form-select" required>
                        <option value="">-- Select Book Copy --</option>
                        <?php foreach ($booksList as $bk): ?>
                            <option value="<?= (int)$bk['id'] ?>" <?= $preBookId === (int)$bk['id'] ? 'selected' : '' ?>>
                                <?= e($bk['title']) ?> [<?= (int)$bk['available_copies'] ?> avail · <?= e($bk['shelf_location']) ?>]
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="row g-2 mb-3">
                    <div class="col-6">
                        <label for="issue_date" class="form-label small fw-semibold">Issue Date *</label>
                        <input type="date" id="issue_date" name="issue_date" class="form-control form-control-sm"
                               value="<?= e($defaultIssueDate) ?>" required>
                    </div>
                    <div class="col-6">
                        <label for="due_date" class="form-label small fw-semibold">Due Date *</label>
                        <input type="date" id="due_date" name="due_date" class="form-control form-control-sm"
                               value="<?= e($defaultDueDate) ?>" required>
                    </div>
                </div>

                <div class="mb-4">
                    <label for="remarks" class="form-label small fw-semibold">Remarks</label>
                    <input type="text" id="remarks" name="remarks" class="form-control form-control-sm"
                           placeholder="Optional desk note" value="<?= e($_POST['remarks'] ?? '') ?>">
                </div>

                <button type="submit" class="btn btn-indigo w-100 fw-semibold" data-loading-text="Issuing...">
                    <i class="bi bi-check2-circle me-1"></i>Issue Book Now
                </button>
            </form>
        </div>
    </div>

    <div class="col-lg-7">
        <div class="lx-card overflow-hidden">
            <div class="lx-card-header">
                <h2 class="h6 fw-bold mb-0">Recent Issue Transactions</h2>
            </div>
            <?php if (empty($recentIssues)): ?>
                <div class="lx-empty-state">No circulation records yet.</div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover mb-0 small">
                        <thead>
                            <tr>
                                <th>TXN &amp; Book</th>
                                <th>Member</th>
                                <th>Due Date</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recentIssues as $iss): ?>
                                <tr>
                                    <td>
                                        <div class="fw-semibold text-indigo"><?= e($iss['transaction_code']) ?></div>
                                        <div><?= e($iss['book_title']) ?></div>
                                    </td>
                                    <td>
                                        <div><?= e($iss['member_name']) ?></div>
                                        <small class="text-muted"><?= e($iss['member_code']) ?></small>
                                    </td>
                                    <td><?= e(formatDate($iss['due_date'])) ?></td>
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
</div>

<?php
$extraScripts = <<<HTML
<script>
document.getElementById('issue_date')?.addEventListener('change', function () {
    const dueInput = document.getElementById('due_date');
    if (!this.value || !dueInput) return;
    const d = new Date(this.value + 'T00:00:00');
    d.setDate(d.getDate() + {$durationDays});
    dueInput.value = d.toISOString().split('T')[0];
});
</script>
HTML;

require_once dirname(__DIR__) . '/includes/footer.php';
?>