<?php
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

$currentUser = requireRole($pdo, 'admin');
$pageTitle   = 'Members Directory';$breadcrumbs = [
    ['label' => 'Admin', 'url' => BASE_URL . '/admin/dashboard.php'],
    ['label' => 'Members', 'url' => ''],
];

// Handle Activate / Deactivate Member (Syncs both `members` and `users` atomically)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'toggle_status') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        setFlash('danger', 'Invalid security token. Please try again.');
        redirect('admin/members/index.php');
    }

    $memberId = (int)($_POST['member_id'] ?? 0);
    $stmt =$pdo->prepare(
        "SELECT m.id, m.user_id, m.member_code, m.membership_status, u.full_name
         FROM members m
         INNER JOIN users u ON u.id = m.user_id
         WHERE m.id = ?
         LIMIT 1"
    );
    $stmt->execute([$memberId]);
    $member =$stmt->fetch();

    if (!$member) {
        setFlash('warning', 'Member record not found.');
        redirect('admin/members/index.php');
    }

    $newStatus =$member['membership_status'] === 'active' ? 'inactive' : 'active';

    try {
        $pdo->beginTransaction();$pdo->prepare('UPDATE members SET membership_status = ? WHERE id = ?')
            ->execute([$newStatus, $memberId]);$pdo->prepare('UPDATE users SET status = ? WHERE id = ?')
            ->execute([$newStatus, (int)$member['user_id']]);$pdo->commit();

        $actionCode =$newStatus === 'active' ? 'MEMBER_ACTIVATED' : 'MEMBER_DEACTIVATED';
        logActivity(
            $pdo,
            (int)$currentUser['id'],$actionCode,
            ucfirst($newStatus) . " membership for {$member['full_name']} ({$member['member_code']}).",
            'member',
            $memberId
        );
        setFlash('success', "Member {$member['full_name']} is now " . ucfirst($newStatus) . '.');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {$pdo->rollBack();
        }
        setFlash('danger', 'Unable to update membership status. Please try again.');
    }

    redirect('admin/members/index.php');
}

// Search, Filters & Pagination
$search     = trim($_GET['q'] ?? '');$department = trim($_GET['department'] ?? '');$status     = trim($_GET['status'] ?? '');$page       = max(1, (int)($_GET['page'] ?? 1));$perPage    = 10;

$departments =$pdo->query('SELECT DISTINCT department FROM members ORDER BY department ASC')->fetchAll(PDO::FETCH_COLUMN);

$where  = [];$params = [];

if ($search !== '') {$where[] = '(u.full_name LIKE ? OR u.email LIKE ? OR m.member_code LIKE ? OR m.institutional_id LIKE ? OR m.phone LIKE ?)';
    $like = '\%' .$search . '%';
    array_push($params,$like, $like,$like, $like,$like);
}

if ($department !== '') {$where[]  = 'm.department = ?';
    $params[] =$department;
}

if (in_array($status, ['active', 'inactive'], true)) {$where[]  = 'm.membership_status = ?';
    $params[] =$status;
} else {
    $status = '';
}

$whereSql = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';

$countStmt =$pdo->prepare(
    "SELECT COUNT(*)
     FROM members m
     INNER JOIN users u ON u.id = m.user_id
     {$whereSql}"
);
$countStmt->execute($params);$totalRows  = (int)$countStmt->fetchColumn();$totalPages = max(1, (int)ceil($totalRows / $perPage));
$page       = min($page, $totalPages);$offset     = ($page - 1) *$perPage;

$dataStmt =$pdo->prepare(
    "SELECT m.*, u.full_name, u.email, u.avatar,
            (SELECT COUNT(*) FROM book_issues bi WHERE bi.member_id = m.id AND bi.status IN ('issued', 'overdue')) AS active_loans,
            (SELECT COALESCE(SUM(f.fine_amount - f.paid_amount), 0) FROM fines f WHERE f.member_id = m.id AND f.status IN ('unpaid', 'partial')) AS unpaid_fines
     FROM members m
     INNER JOIN users u ON u.id = m.user_id
     {$whereSql}
     ORDER BY m.id DESC
     LIMIT {$perPage} OFFSET {$offset}"
);
$dataStmt->execute($params);
$members =$dataStmt->fetchAll();

$queryParams = array_filter([
    'q'          => $search,
    'department' => $department,
    'status'     => $status,
]);

require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <h1 class="h4 fw-bold mb-1">Registered Members</h1>
        <p class="small text-muted mb-0">Showing <?= count($members) ?> of <?= number_format($totalRows) ?> member(s).</p>
    </div>
    <a href="<?= BASE_URL ?>/admin/members/create.php" class="btn btn-indigo btn-sm px-3">
        <i class="bi bi-person-plus-fill me-1"></i>Register New Member
    </a>
</div>

<!-- Search & Filter Bar -->
<div class="lx-card p-3 mb-4">
    <form method="GET" action="<?= BASE_URL ?>/admin/members/index.php" class="row g-2 align-items-center">
        <div class="col-md-5">
            <input type="search" name="q" class="form-control form-control-sm"
                   placeholder="Search name, email, member code, student ID, or phone..."
                   value="<?= e($search) ?>">
        </div>
        <div class="col-sm-6 col-md-3">
            <select name="department" class="form-select form-select-sm">
                <option value="">All Departments</option>
                <?php foreach ($departments as$dept): ?>
                    <option value="<?= e($dept) ?>" <?= $department ===$dept ? 'selected' : '' ?>>
                        <?= e($dept) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-sm-6 col-md-2">
            <select name="status" class="form-select form-select-sm">
                <option value="">All Status</option>
                <option value="active" <?= $status === 'active' ? 'selected' : '' ?>>Active</option>
                <option value="inactive" <?= $status === 'inactive' ? 'selected' : '' ?>>Inactive</option>
            </select>
        </div>
        <div class="col-md-2 d-flex gap-2">
            <button type="submit" class="btn btn-indigo btn-sm flex-grow-1">Filter</button>
            <?php if (!empty($queryParams)): ?>
                <a href="<?= BASE_URL ?>/admin/members/index.php" class="btn btn-outline-secondary btn-sm">Reset</a>
            <?php endif; ?>
        </div>
    </form>
</div>

<!-- Members Table -->
<div class="lx-card overflow-hidden">
    <?php if (empty($members)): ?>
        <div class="lx-empty-state">
            <i class="bi bi-people"></i>
            <div class="fw-semibold">No members matched your criteria</div>
            <small>Try clearing the search filters or register a new member.</small>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover mb-0 small">
                <thead>
                    <tr>
                        <th>Member</th>
                        <th>IDs &amp; Contact</th>
                        <th>Department &amp; Level</th>
                        <th>Loans / Fines</th>
                        <th>Status</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($members as$m): ?>
                        <?php $isActive =$m['membership_status'] === 'active'; ?>
                        <tr>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <img src="<?= e(getAvatarUrl($m['avatar'],$m['full_name'])) ?>"
                                         alt="<?= e($m['full_name']) ?>"
                                         class="rounded-circle border object-fit-cover flex-shrink-0"
                                         width="38" height="38">
                                    <div>
                                        <a href="<?= BASE_URL ?>/admin/members/view.php?id=<?= (int)$m['id'] ?>"
                                           class="fw-semibold text-decoration-none d-block">
                                            <?= e($m['full_name']) ?>
                                        </a>
                                        <small class="text-muted"><?= e($m['email']) ?></small>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <div class="fw-semibold text-indigo"><?= e($m['member_code']) ?></div>
                                <div class="text-muted"><?= e($m['institutional_id']) ?> &middot; <?= e($m['phone']) ?></div>
                            </td>
                            <td>
                                <div class="fw-medium"><?= e($m['department']) ?></div>
                                <small class="text-muted"><?= e($m['designation']) ?></small>
                            </td>
                            <td>
                                <span class="badge badge-soft-indigo"><?= (int)$m['active_loans'] ?> active</span>
                                <?php if ((float)$m['unpaid_fines'] > 0): ?>
                                    <span class="badge badge-soft-danger"><?= e(formatCurrency($m['unpaid_fines'])) ?> due</span>
                                <?php else: ?>
                                    <span class="badge badge-soft-success">No dues</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge <?= e(getStatusBadgeClass($m['membership_status'])) ?>">
                                    <?= e(ucfirst($m['membership_status'])) ?>
                                </span>
                            </td>
                            <td class="text-end">
                                <div class="d-inline-flex gap-1">
                                    <a href="<?= BASE_URL ?>/admin/members/view.php?id=<?= (int)$m['id'] ?>"
                                       class="btn btn-outline-secondary btn-sm" title="View Profile & History">
                                        <i class="bi bi-eye"></i>
                                    </a>
                                    <a href="<?= BASE_URL ?>/admin/members/edit.php?id=<?= (int)$m['id'] ?>"
                                       class="btn btn-outline-indigo btn-sm" title="Edit Member">
                                        <i class="bi bi-pencil"></i>
                                    </a>
                                    <form method="POST"
                                          action="<?= BASE_URL ?>/admin/members/index.php"
                                          data-confirm="<?= $isActive ? 'Deactivate' : 'Reactivate' ?> membership for <?= e($m['full_name']) ?>?">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="action" value="toggle_status">
                                        <input type="hidden" name="member_id" value="<?= (int)$m['id'] ?>">
                                        <button type="submit"
                                                class="btn btn-sm <?= $isActive ? 'btn-outline-danger' : 'btn-outline-teal' ?>"
                                                title="<?= $isActive ? 'Deactivate Member' : 'Activate Member' ?>">
                                            <i class="bi <?= $isActive ? 'bi-person-slash' : 'bi-person-check' ?>"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($totalPages > 1): ?>
            <div class="px-3 py-3 border-top d-flex flex-wrap justify-content-between align-items-center gap-2"
                 style="border-color: var(--lx-border) !important;">
                <small class="text-muted">Page <?= $page ?> of <?= $totalPages ?></small>
                <?= renderPagination($page, $totalPages,$queryParams) ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>