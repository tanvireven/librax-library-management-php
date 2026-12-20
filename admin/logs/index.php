<?php
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

$currentUser = requireRole($pdo, 'admin');
$pageTitle   = 'Activity Logs';
$breadcrumbs = [
    ['label' => 'Admin', 'url' => BASE_URL . '/admin/dashboard.php'],
    ['label' => 'Activity Logs', 'url' => ''],
];

$search     = trim($_GET['q'] ?? '');
$actionType = trim($_GET['action_type'] ?? '');
$userId     = isset($_GET['user_id']) ? (int)$_GET['user_id'] : 0;
$page       = max(1, (int)($_GET['page'] ?? 1));
$perPage    = 15;

$actionOptions = $pdo->query('SELECT DISTINCT action FROM activity_logs ORDER BY action ASC')->fetchAll(PDO::FETCH_COLUMN);
$userOptions   = $pdo->query('SELECT id, full_name, role FROM users ORDER BY full_name ASC')->fetchAll();

$where  = [];
$params = [];

if ($search !== '') {
    $where[] = '(al.description LIKE ? OR al.action LIKE ? OR u.full_name LIKE ? OR al.ip_address LIKE ?)';
    $like = '%' . $search . '%';
    array_push($params, $like, $like, $like, $like);
}
if ($actionType !== '') {
    $where[]  = 'al.action = ?';
    $params[] = $actionType;
}
if ($userId > 0) {
    $where[]  = 'al.user_id = ?';
    $params[] = $userId;
}

$whereSql = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';

$countStmt = $pdo->prepare(
    "SELECT COUNT(*)
     FROM activity_logs al
     LEFT JOIN users u ON u.id = al.user_id
     {$whereSql}"
);
$countStmt->execute($params);
$totalRows  = (int)$countStmt->fetchColumn();
$totalPages = max(1, (int)ceil($totalRows / $perPage));
$page       = min($page, $totalPages);
$offset     = ($page - 1) * $perPage;

$logsStmt = $pdo->prepare(
    "SELECT al.*, u.full_name AS actor_name, u.role AS actor_role
     FROM activity_logs al
     LEFT JOIN users u ON u.id = al.user_id
     {$whereSql}
     ORDER BY al.id DESC
     LIMIT {$perPage} OFFSET {$offset}"
);
$logsStmt->execute($params);
$logs = $logsStmt->fetchAll();

$queryParams = array_filter([
    'q'           => $search,
    'action_type' => $actionType,
    'user_id'     => $userId ?: null,
]);

require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h1 class="h4 fw-bold mb-1">System Activity Logs</h1>
        <p class="small text-muted mb-0">Immutable audit trail across <?= number_format($totalRows) ?> recorded system event(s).</p>
    </div>
</div>

<!-- Filters -->
<div class="lx-card p-3 mb-4">
    <form method="GET" action="<?= BASE_URL ?>/admin/logs/index.php" class="row g-2 align-items-center">
        <div class="col-md-4">
            <input type="search" name="q" class="form-control form-control-sm"
                   placeholder="Search description, user, action, or IP..." value="<?= e($search) ?>">
        </div>
        <div class="col-sm-6 col-md-3">
            <select name="action_type" class="form-select form-select-sm">
                <option value="">All Actions</option>
                <?php foreach ($actionOptions as $act): ?>
                    <option value="<?= e($act) ?>" <?= $actionType === $act ? 'selected' : '' ?>>
                        <?= e(str_replace('_', ' ', $act)) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-sm-6 col-md-3">
            <select name="user_id" class="form-select form-select-sm">
                <option value="">All Users</option>
                <?php foreach ($userOptions as $uo): ?>
                    <option value="<?= (int)$uo['id'] ?>" <?= $userId === (int)$uo['id'] ? 'selected' : '' ?>>
                        <?= e($uo['full_name']) ?> (<?= e(ucfirst($uo['role'])) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2 d-flex gap-2">
            <button type="submit" class="btn btn-indigo btn-sm flex-grow-1">Filter</button>
            <?php if (!empty($queryParams)): ?>
                <a href="<?= BASE_URL ?>/admin/logs/index.php" class="btn btn-outline-secondary btn-sm">Reset</a>
            <?php endif; ?>
        </div>
    </form>
</div>

<!-- Logs Table -->
<div class="lx-card overflow-hidden">
    <?php if (empty($logs)): ?>
        <div class="lx-empty-state">
            <i class="bi bi-clock-history"></i>
            <div class="fw-semibold">No activity logs found</div>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover mb-0 small">
                <thead>
                    <tr>
                        <th>Timestamp</th>
                        <th>User</th>
                        <th>Action</th>
                        <th>Description</th>
                        <th>IP Address</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($logs as $log): ?>
                        <tr>
                            <td class="text-nowrap text-muted">
                                <?= e(formatDate($log['created_at'], 'd M Y, h:i:s A')) ?>
                            </td>
                            <td>
                                <div class="fw-semibold"><?= e($log['actor_name'] ?? 'System') ?></div>
                                <?php if (!empty($log['actor_role'])): ?>
                                    <small class="text-muted text-uppercase"><?= e($log['actor_role']) ?></small>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge badge-soft-indigo">
                                    <?= e(str_replace('_', ' ', $log['action'])) ?>
                                </span>
                            </td>
                            <td><?= e($log['description']) ?></td>
                            <td><code class="text-muted"><?= e($log['ip_address'] ?: '—') ?></code></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($totalPages > 1): ?>
            <div class="px-3 py-3 border-top d-flex flex-wrap justify-content-between align-items-center gap-2"
                 style="border-color: var(--lx-border) !important;">
                <small class="text-muted">Page <?= $page ?> of <?= $totalPages ?></small>
                <?= renderPagination($page, $totalPages, $queryParams) ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>