<?php
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';
require_once dirname(__DIR__, 2) . '/includes/circulation.php';

$currentUser = requireRole($pdo, 'admin');
$pageTitle   = 'Issue Books';
$breadcrumbs = [
    ['label' => 'Admin', 'url' => BASE_URL . '/admin/dashboard.php'],
    ['label' => 'Issue Books', 'url' => ''],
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
        redirect('admin/issues/index.php');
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
        redirect('admin/issues/index.php');
    }

    $error = $result['error'];
}

// Active members with current loan counts for dropdown
$membersList = $pdo->query(
    "SELECT m.id, m.member_code, m.institutional_id, m.department, u.full_name,
            (SELECT COUNT(*) FROM book_issues bi WHERE bi.member_id = m.id AND bi.status IN ('issued', 'overdue')) AS active_loans
     FROM members m
     INNER JOIN users u ON u.id = m.user_id
     WHERE m.membership_status = 'active' AND u.status = 'active'
     ORDER BY u.full_name ASC"
)->fetchAll();

// Available books for dropdown
$booksList = $pdo->query(
    "SELECT id, isbn, title, author, available_copies, total_copies, shelf_location
     FROM books
     WHERE available_copies > 0
     ORDER BY title ASC"
)->fetchAll();

// Filter & paginate issue records table
$search  = trim($_GET['q'] ?? '');
$status  = trim($_GET['status'] ?? '');
$page    = max(1, (int)($_GET['page'] ?? 1));
$perPage = 10;

$where  = [];
$params = [];

if ($search !== '') {
    $where[] = '(bi.transaction_code LIKE ? OR b.title LIKE ? OR b.isbn LIKE ? OR u.full_name LIKE ? OR m.member_code LIKE ? OR m.institutional_id LIKE ?)';
    $like = '%' . $search . '%';
    array_push($params, $like, $like, $like, $like, $like, $like);
}
if (in_array($status, ['issued', 'overdue', 'returned'], true)) {
    $where[]  = 'bi.status = ?';
    $params[] = $status;
} else {
    $status = '';
}

$whereSql = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';

$countStmt = $pdo->prepare(
    "SELECT COUNT(*)
     FROM book_issues bi
     INNER JOIN books b ON b.id = bi.book_id
     INNER JOIN members m ON m.id = bi.member_id
     INNER JOIN users u ON u.id = m.user_id
     {$whereSql}"
);
$countStmt->execute($params);
$totalRows  = (int)$countStmt->fetchColumn();
$totalPages = max(1, (int)ceil($totalRows / $perPage));
$page       = min($page, $totalPages);
$offset     = ($page - 1) * $perPage;

$issuesStmt = $pdo->prepare(
    "SELECT bi.*, b.title AS book_title, b.isbn,
            m.member_code, m.institutional_id, u.full_name AS member_name,
            staff.full_name AS issued_by_name
     FROM book_issues bi
     INNER JOIN books b ON b.id = bi.book_id
     INNER JOIN members m ON m.id = bi.member_id
     INNER JOIN users u ON u.id = m.user_id
     INNER JOIN users staff ON staff.id = bi.issued_by
     {$whereSql}
     ORDER BY bi.id DESC
     LIMIT {$perPage} OFFSET {$offset}"
);
$issuesStmt->execute($params);
$issues = $issuesStmt->fetchAll();

$queryParams = array_filter(['q' => $search, 'status' => $status]);
$defaultIssueDate = $_POST['issue_date'] ?? date('Y-m-d');
$defaultDueDate   = $_POST['due_date'] ?? date('Y-m-d', strtotime("+{$durationDays} days"));

require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h1 class="h4 fw-bold mb-1">Book Issue Management</h1>
        <p class="small text-muted mb-0">
            Policy: Max <strong><?= $maxBorrowLimit ?></strong> books &middot;
            Duration <strong><?= $durationDays ?> days</strong> &middot;
            Late Fine <strong><?= e(formatCurrency($dailyFineRate)) ?>/day</strong>
        </p>
    </div>
    <a href="<?= BASE_URL ?>/admin/returns/index.php" class="btn btn-outline-teal btn-sm px-3">
        <i class="bi bi-arrow-return-left me-1"></i>Go to Return Desk
    </a>
</div>

<?php if ($error !== ''): ?>
    <div class="alert alert-danger py-2 small">
        <i class="bi bi-exclamation-circle me-1"></i><?= e($error) ?>
    </div>
<?php endif; ?>

<div class="row g-4">
    <!-- Issue Book Form -->
    <div class="col-lg-4">
        <div class="lx-card p-4">
            <h2 class="h6 fw-bold mb-3">
                <i class="bi bi-box-arrow-up-right text-indigo me-1"></i>Issue a Book Copy
            </h2>

            <form method="POST" action="<?= BASE_URL ?>/admin/issues/index.php" data-loading>
                <?= csrfField() ?>
                <input type="hidden" name="action" value="issue_book">

                <div class="mb-3">
                    <label for="member_id" class="form-label small fw-semibold">Select Active Member *</label>
                    <select id="member_id" name="member_id" class="form-select" required>
                        <option value="">-- Choose Registered Member --</option>
                        <?php foreach ($membersList as $mem): ?>
                            <?php $atLimit = (int)$mem['active_loans'] >= $maxBorrowLimit; ?>
                            <option value="<?= (int)$mem['id'] ?>"
                                    <?= $preMemberId === (int)$mem['id'] ? 'selected' : '' ?>
                                    <?= $atLimit ? 'disabled' : '' ?>>
                                <?= e($mem['full_name']) ?> (<?= e($mem['institutional_id']) ?>)
                                — <?= (int)$mem['active_loans'] ?>/<?= $maxBorrowLimit ?> loans<?= $atLimit ? ' [LIMIT]' : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div class="form-text">Only active members are eligible.</div>
                </div>

                <div class="mb-3">
                    <label for="book_id" class="form-label small fw-semibold">Select Available Book *</label>
                    <select id="book_id" name="book_id" class="form-select" required>
                        <option value="">-- Choose Available Title --</option>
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
                    <label for="remarks" class="form-label small fw-semibold">Remarks (Optional)</label>
                    <input type="text" id="remarks" name="remarks" class="form-control form-control-sm"
                           placeholder="e.g. Regular 14-day loan"
                           value="<?= e($_POST['remarks'] ?? '') ?>">
                </div>

                <button type="submit" class="btn btn-indigo w-100 fw-semibold" data-loading-text="Issuing...">
                    <i class="bi bi-check2-circle me-1"></i>Confirm Book Issue
                </button>
            </form>
        </div>
    </div>

    <!-- Issue Ledger -->
    <div class="col-lg-8">
        <div class="lx-card p-3 mb-3">
            <form method="GET" action="<?= BASE_URL ?>/admin/issues/index.php" class="row g-2 align-items-center">
                <div class="col-md-6">
                    <input type="search" name="q" class="form-control form-control-sm"
                           placeholder="Search TXN code, book, ISBN, member, or student ID..."
                           value="<?= e($search) ?>">
                </div>
                <div class="col-md-3">
                    <select name="status" class="form-select form-select-sm">
                        <option value="">All Status</option>
                        <option value="issued" <?= $status === 'issued' ? 'selected' : '' ?>>Issued</option>
                        <option value="overdue" <?= $status === 'overdue' ? 'selected' : '' ?>>Overdue</option>
                        <option value="returned" <?= $status === 'returned' ? 'selected' : '' ?>>Returned</option>
                    </select>
                </div>
                <div class="col-md-3 d-flex gap-2">
                    <button type="submit" class="btn btn-indigo btn-sm flex-grow-1">Filter</button>
                    <?php if (!empty($queryParams)): ?>
                        <a href="<?= BASE_URL ?>/admin/issues/index.php" class="btn btn-outline-secondary btn-sm">Reset</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>

        <div class="lx-card overflow-hidden">
            <?php if (empty($issues)): ?>
                <div class="lx-empty-state">
                    <i class="bi bi-journal-arrow-up"></i>
                    <div class="fw-semibold">No issue transactions found</div>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover mb-0 small">
                        <thead>
                            <tr>
                                <th>TXN &amp; Book</th>
                                <th>Member</th>
                                <th>Issue / Due</th>
                                <th>Issued By</th>
                                <th>Status</th>
                                <th class="text-end">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($issues as $iss): ?>
                                <tr>
                                    <td>
                                        <div class="fw-semibold text-indigo"><?= e($iss['transaction_code']) ?></div>
                                        <div class="fw-medium"><?= e($iss['book_title']) ?></div>
                                    </td>
                                    <td>
                                        <div><?= e($iss['member_name']) ?></div>
                                        <small class="text-muted"><?= e($iss['member_code']) ?> &middot; <?= e($iss['institutional_id']) ?></small>
                                    </td>
                                    <td>
                                        <div><?= e(formatDate($iss['issue_date'])) ?></div>
                                        <small class="<?= $iss['status'] === 'overdue' ? 'text-danger fw-semibold' : 'text-muted' ?>">
                                            Due: <?= e(formatDate($iss['due_date'])) ?>
                                        </small>
                                    </td>
                                    <td class="text-muted"><?= e($iss['issued_by_name']) ?></td>
                                    <td>
                                        <span class="badge <?= e(getStatusBadgeClass($iss['status'])) ?>">
                                            <?= e(ucfirst($iss['status'])) ?>
                                        </span>
                                    </td>
                                    <td class="text-end">
                                        <?php if (in_array($iss['status'], ['issued', 'overdue'], true)): ?>
                                            <a href="<?= BASE_URL ?>/admin/returns/index.php?q=<?= rawurlencode($iss['transaction_code']) ?>"
                                               class="btn btn-outline-teal btn-sm">Return</a>
                                        <?php else: ?>
                                            <span class="text-muted"><?= e(formatDate($iss['return_date'])) ?></span>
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
                        <?= renderPagination($page, $totalPages, $queryParams) ?>
                    </div>
                <?php endif; ?>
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

require_once dirname(__DIR__, 2) . '/includes/footer.php';
?>