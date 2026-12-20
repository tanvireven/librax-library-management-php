<?php
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth.php';

$currentUser = requireRole($pdo, 'librarian');
$pageTitle   = 'Members & Borrowing History';
$breadcrumbs = [
    ['label' => 'Librarian', 'url' => BASE_URL . '/librarian/dashboard.php'],
    ['label' => 'Members', 'url' => ''],
];

$departments = [
    'Computer Science & Engineering',
    'Electrical & Electronic Eng.',
    'Agriculture',
    'Fisheries',
    'Business Administration',
    'Nutrition & Food Science',
    'Disaster Management',
    'Law & Land Administration',
    'Veterinary Medicine',
];

$regError = '';

// Handle New Member Registration by Librarian
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'register_member') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        setFlash('danger', 'Invalid security token. Please try again.');
        redirect('librarian/members.php');
    }

    $result = registerMemberAccount($pdo, [
        'full_name'        => $_POST['full_name'] ?? '',
        'email'            => $_POST['email'] ?? '',
        'institutional_id' => $_POST['institutional_id'] ?? '',
        'phone'            => $_POST['phone'] ?? '',
        'department'       => $_POST['department'] ?? '',
        'designation'      => $_POST['designation'] ?? '',
        'address'          => $_POST['address'] ?? '',
        'password'         => $_POST['password'] ?? '',
        'confirm_password' => $_POST['password'] ?? '',
    ]);

    if ($result['success']) {
        logActivity(
            $pdo,
            (int)$currentUser['id'],
            'MEMBER_REGISTERED',
            "Librarian registered member " . trim($_POST['full_name'] ?? '') . " ({$result['member_code']}).",
            'member',
            null
        );
        setFlash('success', 'New member registered with code ' . $result['member_code'] . '.');
        redirect('librarian/members.php?q=' . rawurlencode($result['member_code']));
    } else {
        $regError = $result['error'];
    }
}

// Optional Member Borrowing History Inspection (?view=ID)
$viewId = isset($_GET['view']) ? (int)$_GET['view'] : 0;
$selectedMember = null;
$memberHistory  = [];
$memberFines    = [];

if ($viewId > 0) {
    $mStmt = $pdo->prepare(
        "SELECT m.*, u.full_name, u.email, u.avatar
         FROM members m
         INNER JOIN users u ON u.id = m.user_id
         WHERE m.id = ?
         LIMIT 1"
    );
    $mStmt->execute([$viewId]);
    $selectedMember = $mStmt->fetch() ?: null;

    if ($selectedMember) {
        $hStmt = $pdo->prepare(
            "SELECT bi.transaction_code, bi.issue_date, bi.due_date, bi.return_date, bi.status,
                    b.title AS book_title, b.isbn
             FROM book_issues bi
             INNER JOIN books b ON b.id = bi.book_id
             WHERE bi.member_id = ?
             ORDER BY bi.id DESC
             LIMIT 20"
        );
        $hStmt->execute([$viewId]);
        $memberHistory = $hStmt->fetchAll();

        $fStmt = $pdo->prepare(
            "SELECT f.overdue_days, f.fine_amount, f.paid_amount, f.status, bi.transaction_code
             FROM fines f
             INNER JOIN book_issues bi ON bi.id = f.issue_id
             WHERE f.member_id = ?
             ORDER BY f.id DESC"
        );
        $fStmt->execute([$viewId]);
        $memberFines = $fStmt->fetchAll();
    }
}

// Search & Pagination
$search  = trim($_GET['q'] ?? '');
$status  = trim($_GET['status'] ?? '');
$page    = max(1, (int)($_GET['page'] ?? 1));
$perPage = 10;

$where  = [];
$params = [];

if ($search !== '') {
    $where[] = '(u.full_name LIKE ? OR u.email LIKE ? OR m.member_code LIKE ? OR m.institutional_id LIKE ? OR m.phone LIKE ?)';
    $like = '%' . $search . '%';
    array_push($params, $like, $like, $like, $like, $like);
}
if (in_array($status, ['active', 'inactive'], true)) {
    $where[]  = 'm.membership_status = ?';
    $params[] = $status;
} else {
    $status = '';
}

$whereSql = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM members m INNER JOIN users u ON u.id = m.user_id {$whereSql}");
$countStmt->execute($params);
$totalRows  = (int)$countStmt->fetchColumn();
$totalPages = max(1, (int)ceil($totalRows / $perPage));
$page       = min($page, $totalPages);
$offset     = ($page - 1) * $perPage;

$listStmt = $pdo->prepare(
    "SELECT m.*, u.full_name, u.email, u.avatar,
            (SELECT COUNT(*) FROM book_issues bi WHERE bi.member_id = m.id AND bi.status IN ('issued', 'overdue')) AS active_loans,
            (SELECT COALESCE(SUM(f.fine_amount - f.paid_amount), 0) FROM fines f WHERE f.member_id = m.id AND f.status IN ('unpaid', 'partial')) AS unpaid_fines
     FROM members m
     INNER JOIN users u ON u.id = m.user_id
     {$whereSql}
     ORDER BY m.id DESC
     LIMIT {$perPage} OFFSET {$offset}"
);
$listStmt->execute($params);
$members = $listStmt->fetchAll();

$queryParams = array_filter(['q' => $search, 'status' => $status]);

require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h1 class="h4 fw-bold mb-1">Library Members</h1>
        <p class="small text-muted mb-0">Register new readers, verify active status, and inspect borrowing history.</p>
    </div>
    <button type="button" class="btn btn-indigo btn-sm px-3" data-bs-toggle="modal" data-bs-target="#registerMemberModal">
        <i class="bi bi-person-plus-fill me-1"></i>Register New Member
    </button>
</div>

<?php if ($regError !== ''): ?>
    <div class="alert alert-danger py-2 small">
        <i class="bi bi-exclamation-circle me-1"></i><?= e($regError) ?>
    </div>
<?php endif; ?>

<!-- Member Borrowing History Panel (When ?view=ID is active) -->
<?php if ($selectedMember): ?>
    <div class="lx-card p-4 mb-4 border-primary" style="border-color: var(--lx-indigo) !important;">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-3">
            <div class="d-flex align-items-center gap-3">
                <img src="<?= e(getAvatarUrl($selectedMember['avatar'], $selectedMember['full_name'])) ?>"
                     alt="<?= e($selectedMember['full_name']) ?>"
                     class="rounded-circle border object-fit-cover" width="52" height="52">
                <div>
                    <h2 class="h6 fw-bold mb-0"><?= e($selectedMember['full_name']) ?></h2>
                    <div class="small text-muted">
                        <strong class="text-indigo"><?= e($selectedMember['member_code']) ?></strong> &middot;
                        <?= e($selectedMember['institutional_id']) ?> &middot;
                        <?= e($selectedMember['department']) ?> &middot; <?= e($selectedMember['phone']) ?>
                    </div>
                </div>
            </div>
            <div class="d-flex gap-2">
                <?php if ($selectedMember['membership_status'] === 'active'): ?>
                    <a href="<?= BASE_URL ?>/librarian/issue-book.php?member_id=<?= (int)$selectedMember['id'] ?>" class="btn btn-teal btn-sm">
                        <i class="bi bi-box-arrow-up-right me-1"></i>Issue Book
                    </a>
                <?php endif; ?>
                <a href="<?= BASE_URL ?>/librarian/members.php" class="btn btn-outline-secondary btn-sm">Close Panel</a>
            </div>
        </div>

        <div class="row g-3">
            <div class="col-lg-8">
                <div class="fw-semibold small mb-2">Borrowing History (<?= count($memberHistory) ?>)</div>
                <?php if (empty($memberHistory)): ?>
                    <div class="small text-muted">No borrowing history yet.</div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-sm table-hover mb-0 small">
                            <thead>
                                <tr>
                                    <th>TXN</th>
                                    <th>Book</th>
                                    <th>Issued / Due</th>
                                    <th>Returned</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($memberHistory as $h): ?>
                                    <tr>
                                        <td class="fw-semibold text-indigo"><?= e($h['transaction_code']) ?></td>
                                        <td><?= e($h['book_title']) ?></td>
                                        <td><?= e(formatDate($h['issue_date'])) ?> &rarr; <?= e(formatDate($h['due_date'])) ?></td>
                                        <td><?= e(formatDate($h['return_date'])) ?></td>
                                        <td><span class="badge <?= e(getStatusBadgeClass($h['status'])) ?>"><?= e(ucfirst($h['status'])) ?></span></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
            <div class="col-lg-4">
                <div class="fw-semibold small mb-2">Fines (<?= count($memberFines) ?>)</div>
                <?php if (empty($memberFines)): ?>
                    <div class="small text-muted">No fines recorded.</div>
                <?php else: ?>
                    <div class="list-group list-group-flush small">
                        <?php foreach ($memberFines as $mf): ?>
                            <?php $bal = max(0, (float)$mf['fine_amount'] - (float)$mf['paid_amount']); ?>
                            <div class="list-group-item bg-transparent px-0 py-2 d-flex justify-content-between align-items-center">
                                <div>
                                    <div class="fw-semibold"><?= e($mf['transaction_code']) ?></div>
                                    <small class="text-muted"><?= (int)$mf['overdue_days'] ?>d late &middot; Total <?= e(formatCurrency($mf['fine_amount'])) ?></small>
                                </div>
                                <span class="badge <?= e(getStatusBadgeClass($mf['status'])) ?>">
                                    <?= $bal > 0 ? e(formatCurrency($bal)) . ' due' : ucfirst($mf['status']) ?>
                                </span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
<?php endif; ?>

<!-- Search Bar -->
<div class="lx-card p-3 mb-4">
    <form method="GET" action="<?= BASE_URL ?>/librarian/members.php" class="row g-2 align-items-center">
        <div class="col-md-6">
            <input type="search" name="q" class="form-control form-control-sm"
                   placeholder="Search by name, member code, student ID, email, or phone..."
                   value="<?= e($search) ?>">
        </div>
        <div class="col-md-3">
            <select name="status" class="form-select form-select-sm">
                <option value="">All Status</option>
                <option value="active" <?= $status === 'active' ? 'selected' : '' ?>>Active Only</option>
                <option value="inactive" <?= $status === 'inactive' ? 'selected' : '' ?>>Inactive Only</option>
            </select>
        </div>
        <div class="col-md-3 d-flex gap-2">
            <button type="submit" class="btn btn-indigo btn-sm flex-grow-1">Search</button>
            <?php if (!empty($queryParams)): ?>
                <a href="<?= BASE_URL ?>/librarian/members.php" class="btn btn-outline-secondary btn-sm">Reset</a>
            <?php endif; ?>
        </div>
    </form>
</div>

<!-- Members Directory Table -->
<div class="lx-card overflow-hidden">
    <?php if (empty($members)): ?>
        <div class="lx-empty-state">
            <i class="bi bi-people"></i>
            <div class="fw-semibold">No members found</div>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover mb-0 small">
                <thead>
                    <tr>
                        <th>Member</th>
                        <th>Code &amp; Student ID</th>
                        <th>Department</th>
                        <th>Active Loans / Fines</th>
                        <th>Status</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($members as $m): ?>
                        <tr>
                            <td>
                                <div class="fw-semibold"><?= e($m['full_name']) ?></div>
                                <small class="text-muted"><?= e($m['phone']) ?> &middot; <?= e($m['email']) ?></small>
                            </td>
                            <td>
                                <div class="fw-semibold text-indigo"><?= e($m['member_code']) ?></div>
                                <small class="text-muted"><?= e($m['institutional_id']) ?></small>
                            </td>
                            <td>
                                <div><?= e($m['department']) ?></div>
                                <small class="text-muted"><?= e($m['designation']) ?></small>
                            </td>
                            <td>
                                <span class="badge badge-soft-indigo"><?= (int)$m['active_loans'] ?> active</span>
                                <?php if ((float)$m['unpaid_fines'] > 0): ?>
                                    <span class="badge badge-soft-danger"><?= e(formatCurrency($m['unpaid_fines'])) ?> due</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge <?= e(getStatusBadgeClass($m['membership_status'])) ?>">
                                    <?= e(ucfirst($m['membership_status'])) ?>
                                </span>
                            </td>
                            <td class="text-end">
                                <div class="d-inline-flex gap-1">
                                    <a href="<?= BASE_URL ?>/librarian/members.php?view=<?= (int)$m['id'] ?>"
                                       class="btn btn-outline-indigo btn-sm">History</a>
                                    <?php if ($m['membership_status'] === 'active'): ?>
                                        <a href="<?= BASE_URL ?>/librarian/issue-book.php?member_id=<?= (int)$m['id'] ?>"
                                           class="btn btn-teal btn-sm">Issue</a>
                                    <?php endif; ?>
                                </div>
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

<!-- Register New Member Modal -->
<div class="modal fade" id="registerMemberModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold fs-6">Register New Library Member</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="POST" action="<?= BASE_URL ?>/librarian/members.php" data-loading>
                <?= csrfField() ?>
                <input type="hidden" name="action" value="register_member">
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Full Name *</label>
                            <input type="text" name="full_name" class="form-control" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Email Address *</label>
                            <input type="email" name="email" class="form-control" placeholder="name@pstu.ac.bd" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Student / Employee ID *</label>
                            <input type="text" name="institutional_id" class="form-control" placeholder="e.g. CSE-2302010" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Phone Number *</label>
                            <input type="text" name="phone" class="form-control" placeholder="017XXXXXXXX" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Temporary Password *</label>
                            <input type="password" name="password" class="form-control" minlength="6" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Department *</label>
                            <select name="department" class="form-select" required>
                                <option value="">Select Department</option>
                                <?php foreach ($departments as $dept): ?>
                                    <option value="<?= e($dept) ?>"><?= e($dept) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Designation / Academic Level *</label>
                            <input type="text" name="designation" class="form-control" placeholder="e.g. B.Sc. Student (L2-S1)" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-semibold">Hall / Address</label>
                            <input type="text" name="address" class="form-control" placeholder="Hall or residential address">
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-indigo px-4" data-loading-text="Registering...">Register Member</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>