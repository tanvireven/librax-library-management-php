<?php
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

$currentUser = requireRole($pdo, 'admin');
$pageTitle   = 'Staff & Librarians';
$breadcrumbs = [
    ['label' => 'Admin', 'url' => BASE_URL . '/admin/dashboard.php'],
    ['label' => 'Staff & Librarians', 'url' => ''],
];

$error = '';
$editId = isset($_GET['edit']) ? (int)$_GET['edit'] : 0;
$editStaff = null;

if ($editId > 0) {
    $stmt = $pdo->prepare("SELECT id, full_name, email, role, status FROM users WHERE id = ? AND role IN ('admin', 'librarian') LIMIT 1");
    $stmt->execute([$editId]);
    $editStaff = $stmt->fetch() ?: null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        setFlash('danger', 'Invalid security token. Please try again.');
        redirect('admin/users/index.php');
    }

    $action = $_POST['action'] ?? '';

    if (in_array($action, ['create', 'update'], true)) {
        $staffId  = (int)($_POST['staff_id'] ?? 0);
        $fullName = trim($_POST['full_name'] ?? '');
        $email    = strtolower(trim($_POST['email'] ?? ''));
        $role     = ($_POST['role'] ?? 'librarian') === 'admin' ? 'admin' : 'librarian';
        $status   = ($_POST['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active';
        $password = (string)($_POST['password'] ?? '');

        if (strlen($fullName) < 3) {
            $error = 'Full name must be at least 3 characters.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Please enter a valid email address.';
        } elseif ($action === 'create' && strlen($password) < 6) {
            $error = 'Password must be at least 6 characters long.';
        } elseif ($action === 'update' && $password !== '' && strlen($password) < 6) {
            $error = 'New password must be at least 6 characters (or leave blank to keep current password).';
        } elseif ($action === 'update' && $staffId === (int)$currentUser['id'] && ($status !== 'active' || $role !== 'admin')) {
            $error = 'You cannot deactivate or demote your own active Administrator account.';
        } else {
            if ($action === 'create') {
                $dupStmt = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
                $dupStmt->execute([$email]);
            } else {
                $dupStmt = $pdo->prepare('SELECT id FROM users WHERE email = ? AND id != ? LIMIT 1');
                $dupStmt->execute([$email, $staffId]);
            }

            if ($dupStmt->fetch()) {
                $error = 'An account with this email address already exists.';
            } elseif ($action === 'create') {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $ins = $pdo->prepare(
                    'INSERT INTO users (full_name, email, password_hash, role, status) VALUES (?, ?, ?, ?, ?)'
                );
                $ins->execute([$fullName, $email, $hash, $role, $status]);
                $newId = (int)$pdo->lastInsertId();

                logActivity($pdo, (int)$currentUser['id'], 'STAFF_ADDED', "Created {$role} account for {$fullName} ({$email}).", 'user', $newId);
                setFlash('success', ucfirst($role) . " account for {$fullName} created successfully.");
                redirect('admin/users/index.php');
            } else {
                if ($password !== '') {
                    $upd = $pdo->prepare(
                        "UPDATE users SET full_name = ?, email = ?, password_hash = ?, role = ?, status = ?
                         WHERE id = ? AND role IN ('admin', 'librarian')"
                    );
                    $upd->execute([$fullName, $email, password_hash($password, PASSWORD_DEFAULT), $role, $status, $staffId]);
                } else {
                    $upd = $pdo->prepare(
                        "UPDATE users SET full_name = ?, email = ?, role = ?, status = ?
                         WHERE id = ? AND role IN ('admin', 'librarian')"
                    );
                    $upd->execute([$fullName, $email, $role, $status, $staffId]);
                }

                logActivity($pdo, (int)$currentUser['id'], 'STAFF_UPDATED', "Updated staff account for {$fullName} ({$role} / {$status}).", 'user', $staffId);
                setFlash('success', "Staff account for {$fullName} updated.");
                redirect('admin/users/index.php');
            }
        }
    } elseif ($action === 'toggle_status') {
        $staffId = (int)($_POST['staff_id'] ?? 0);
        if ($staffId === (int)$currentUser['id']) {
            setFlash('warning', 'You cannot deactivate your own active administrator account.');
            redirect('admin/users/index.php');
        }

        $stmt = $pdo->prepare("SELECT id, full_name, status FROM users WHERE id = ? AND role IN ('admin', 'librarian') LIMIT 1");
        $stmt->execute([$staffId]);
        $staff = $stmt->fetch();

        if ($staff) {
            $newStatus = $staff['status'] === 'active' ? 'inactive' : 'active';
            $pdo->prepare('UPDATE users SET status = ? WHERE id = ?')->execute([$newStatus, $staffId]);
            logActivity($pdo, (int)$currentUser['id'], 'STAFF_STATUS_CHANGED', ucfirst($newStatus) . " staff account {$staff['full_name']}.", 'user', $staffId);
            setFlash('success', "{$staff['full_name']} is now " . ucfirst($newStatus) . '.');
        }
        redirect('admin/users/index.php');
    }
}

$staffList = $pdo->query(
    "SELECT u.id, u.full_name, u.email, u.role, u.status, u.avatar, u.last_login_at, u.created_at,
            (SELECT COUNT(*) FROM book_issues bi WHERE bi.issued_by = u.id) AS issues_processed
     FROM users u
     WHERE u.role IN ('admin', 'librarian')
     ORDER BY FIELD(u.role, 'admin', 'librarian'), u.full_name ASC"
)->fetchAll();

require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h1 class="h4 fw-bold mb-1">Staff &amp; Librarians</h1>
        <p class="small text-muted mb-0">Manage administrator and circulation-desk librarian accounts.</p>
    </div>
</div>

<?php if ($error !== ''): ?>
    <div class="alert alert-danger py-2 small">
        <i class="bi bi-exclamation-circle me-1"></i><?= e($error) ?>
    </div>
<?php endif; ?>

<div class="row g-4">
    <!-- Add / Edit Staff Form -->
    <div class="col-lg-4">
        <div class="lx-card p-4">
            <h2 class="h6 fw-bold mb-3">
                <i class="bi <?= $editStaff ? 'bi-pencil-square' : 'bi-person-plus-fill' ?> text-indigo me-1"></i>
                <?= $editStaff ? 'Edit Staff Account' : 'Add Staff / Librarian' ?>
            </h2>

            <form method="POST"
                  action="<?= BASE_URL ?>/admin/users/index.php<?= $editStaff ? '?edit=' . (int)$editStaff['id'] : '' ?>"
                  data-loading>
                <?= csrfField() ?>
                <input type="hidden" name="action" value="<?= $editStaff ? 'update' : 'create' ?>">
                <?php if ($editStaff): ?>
                    <input type="hidden" name="staff_id" value="<?= (int)$editStaff['id'] ?>">
                <?php endif; ?>

                <div class="mb-3">
                    <label for="full_name" class="form-label small fw-semibold">Full Name *</label>
                    <input type="text" id="full_name" name="full_name" class="form-control"
                           value="<?= e($_POST['full_name'] ?? ($editStaff['full_name'] ?? '')) ?>" required>
                </div>

                <div class="mb-3">
                    <label for="email" class="form-label small fw-semibold">Official Email *</label>
                    <input type="email" id="email" name="email" class="form-control"
                           placeholder="librarian@pstu.ac.bd"
                           value="<?= e($_POST['email'] ?? ($editStaff['email'] ?? '')) ?>" required>
                </div>

                <div class="row g-2 mb-3">
                    <div class="col-6">
                        <label for="role" class="form-label small fw-semibold">Role *</label>
                        <?php $selectedRole = $_POST['role'] ?? ($editStaff['role'] ?? 'librarian'); ?>
                        <select id="role" name="role" class="form-select">
                            <option value="librarian" <?= $selectedRole === 'librarian' ? 'selected' : '' ?>>Librarian</option>
                            <option value="admin" <?= $selectedRole === 'admin' ? 'selected' : '' ?>>Administrator</option>
                        </select>
                    </div>
                    <div class="col-6">
                        <label for="status" class="form-label small fw-semibold">Status</label>
                        <?php $selectedStatus = $_POST['status'] ?? ($editStaff['status'] ?? 'active'); ?>
                        <select id="status" name="status" class="form-select">
                            <option value="active" <?= $selectedStatus === 'active' ? 'selected' : '' ?>>Active</option>
                            <option value="inactive" <?= $selectedStatus === 'inactive' ? 'selected' : '' ?>>Inactive</option>
                        </select>
                    </div>
                </div>

                <div class="mb-4">
                    <label for="password" class="form-label small fw-semibold">
                        <?= $editStaff ? 'Reset Password (Optional)' : 'Password *' ?>
                    </label>
                    <input type="password" id="password" name="password" class="form-control"
                           minlength="6"
                           placeholder="<?= $editStaff ? 'Leave blank to keep existing' : 'Min. 6 characters' ?>"
                           <?= $editStaff ? '' : 'required' ?>>
                </div>

                <div class="d-flex gap-2">
                    <button type="submit" class="btn btn-indigo flex-grow-1 fw-semibold" data-loading-text="Saving...">
                        <i class="bi bi-check2-circle me-1"></i><?= $editStaff ? 'Update Account' : 'Create Account' ?>
                    </button>
                    <?php if ($editStaff): ?>
                        <a href="<?= BASE_URL ?>/admin/users/index.php" class="btn btn-outline-secondary">Cancel</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>

    <!-- Staff Table -->
    <div class="col-lg-8">
        <div class="lx-card overflow-hidden">
            <div class="lx-card-header">
                <h2 class="h6 fw-bold mb-0">Authorized Staff Accounts (<?= count($staffList) ?>)</h2>
            </div>
            <div class="table-responsive">
                <table class="table table-hover mb-0 small">
                    <thead>
                        <tr>
                            <th>Staff Member</th>
                            <th>Role</th>
                            <th>Issues Handled</th>
                            <th>Last Sign-In</th>
                            <th>Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($staffList as $s): ?>
                            <?php
                            $isSelf   = (int)$s['id'] === (int)$currentUser['id'];
                            $isActive = $s['status'] === 'active';
                            ?>
                            <tr>
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <img src="<?= e(getAvatarUrl($s['avatar'], $s['full_name'])) ?>"
                                             alt="<?= e($s['full_name']) ?>"
                                             class="rounded-circle border object-fit-cover" width="36" height="36">
                                        <div>
                                            <div class="fw-semibold">
                                                <?= e($s['full_name']) ?>
                                                <?php if ($isSelf): ?>
                                                    <span class="badge badge-soft-secondary ms-1">You</span>
                                                <?php endif; ?>
                                            </div>
                                            <small class="text-muted"><?= e($s['email']) ?></small>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <span class="badge <?= $s['role'] === 'admin' ? 'badge-soft-indigo' : 'badge-soft-teal' ?> text-uppercase">
                                        <?= e($s['role']) ?>
                                    </span>
                                </td>
                                <td><?= number_format((int)$s['issues_processed']) ?></td>
                                <td class="text-muted"><?= e(formatDate($s['last_login_at'], 'd M Y, h:i A')) ?></td>
                                <td>
                                    <span class="badge <?= e(getStatusBadgeClass($s['status'])) ?>">
                                        <?= e(ucfirst($s['status'])) ?>
                                    </span>
                                </td>
                                <td class="text-end">
                                    <div class="d-inline-flex gap-1">
                                        <a href="<?= BASE_URL ?>/admin/users/index.php?edit=<?= (int)$s['id'] ?>"
                                           class="btn btn-outline-indigo btn-sm" title="Edit Staff">
                                            <i class="bi bi-pencil"></i>
                                        </a>
                                        <?php if (!$isSelf): ?>
                                            <form method="POST"
                                                  action="<?= BASE_URL ?>/admin/users/index.php"
                                                  data-confirm="<?= $isActive ? 'Deactivate' : 'Activate' ?> staff account for <?= e($s['full_name']) ?>?">
                                                <?= csrfField() ?>
                                                <input type="hidden" name="action" value="toggle_status">
                                                <input type="hidden" name="staff_id" value="<?= (int)$s['id'] ?>">
                                                <button type="submit"
                                                        class="btn btn-sm <?= $isActive ? 'btn-outline-danger' : 'btn-outline-teal' ?>"
                                                        title="<?= $isActive ? 'Deactivate' : 'Activate' ?>">
                                                    <i class="bi <?= $isActive ? 'bi-person-slash' : 'bi-person-check' ?>"></i>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>