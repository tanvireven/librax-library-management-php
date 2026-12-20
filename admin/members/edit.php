<?php
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

$currentUser = requireRole($pdo, 'admin');
$memberId = isset($_GET['id']) ? (int)$_GET['id'] : 0;

$stmt = $pdo->prepare(
    "SELECT m.*, u.full_name, u.email, u.avatar, u.status AS user_status
     FROM members m
     INNER JOIN users u ON u.id = m.user_id
     WHERE m.id = ?
     LIMIT 1"
);
$stmt->execute([$memberId]);
$member = $stmt->fetch();

if (!$member) {
    setFlash('warning', 'Member record not found.');
    redirect('admin/members/index.php');
}

$pageTitle = 'Edit Member — ' . $member['full_name'];
$breadcrumbs = [
    ['label' => 'Admin', 'url' => BASE_URL . '/admin/dashboard.php'],
    ['label' => 'Members', 'url' => BASE_URL . '/admin/members/index.php'],
    ['label' => 'Edit Member', 'url' => ''],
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
if (!in_array($member['department'], $departments, true)) {
    $departments[] = $member['department'];
}

$error = '';
$form = [
    'full_name'         => $member['full_name'],
    'email'             => $member['email'],
    'phone'             => $member['phone'],
    'institutional_id'  => $member['institutional_id'],
    'department'        => $member['department'],
    'designation'       => $member['designation'],
    'address'           => (string)($member['address'] ?? ''),
    'registration_date' => $member['registration_date'],
    'membership_status' => $member['membership_status'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($form as $k => $_) {
        $form[$k] = trim($_POST[$k] ?? '');
    }
    $newPassword = (string)($_POST['new_password'] ?? '');
    $form['email']             = strtolower($form['email']);
    $form['institutional_id']  = strtoupper($form['institutional_id']);
    $form['membership_status'] = $form['membership_status'] === 'inactive' ? 'inactive' : 'active';

    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid security token. Please refresh and try again.';
    } elseif (strlen($form['full_name']) < 3) {
        $error = 'Full name must be at least 3 characters.';
    } elseif (!filter_var($form['email'], FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } elseif (strlen($form['institutional_id']) < 3 || strlen($form['phone']) < 7) {
        $error = 'Valid Student/Employee ID and Phone Number are required.';
    } elseif ($form['department'] === '' || $form['designation'] === '') {
        $error = 'Department and Designation / Academic Level are required.';
    } elseif ($newPassword !== '' && strlen($newPassword) < 6) {
        $error = 'New password must be at least 6 characters (or leave blank to keep current password).';
    } else {
        $emailDup = $pdo->prepare('SELECT id FROM users WHERE email = ? AND id != ? LIMIT 1');
        $emailDup->execute([$form['email'], (int)$member['user_id']]);

        $idDup = $pdo->prepare('SELECT id FROM members WHERE institutional_id = ? AND id != ? LIMIT 1');
        $idDup->execute([$form['institutional_id'], $memberId]);

        if ($emailDup->fetch()) {
            $error = 'Another user already uses this email address.';
        } elseif ($idDup->fetch()) {
            $error = 'Another member already uses this Student / Employee ID.';
        } else {
            $avatarFilename = $member['avatar'];

            if (!empty($_FILES['avatar']) && $_FILES['avatar']['error'] !== UPLOAD_ERR_NO_FILE) {
                $upload = uploadImage($_FILES['avatar'], 'profiles', 'avatar');
                if (!$upload['success']) {
                    $error = $upload['error'];
                } else {
                    if (!empty($avatarFilename)) {
                        $oldPath = ROOT_PATH . '/uploads/profiles/' . basename($avatarFilename);
                        if (file_exists($oldPath)) {
                            @unlink($oldPath);
                        }
                    }
                    $avatarFilename = $upload['filename'];
                }
            }

            if ($error === '') {
                try {
                    $pdo->beginTransaction();

                    if ($newPassword !== '') {
                        $updUser = $pdo->prepare(
                            'UPDATE users SET full_name = ?, email = ?, password_hash = ?, status = ?, avatar = ? WHERE id = ?'
                        );
                        $updUser->execute([
                            $form['full_name'],
                            $form['email'],
                            password_hash($newPassword, PASSWORD_DEFAULT),
                            $form['membership_status'],
                            $avatarFilename,
                            (int)$member['user_id'],
                        ]);
                    } else {
                        $updUser = $pdo->prepare(
                            'UPDATE users SET full_name = ?, email = ?, status = ?, avatar = ? WHERE id = ?'
                        );
                        $updUser->execute([
                            $form['full_name'],
                            $form['email'],
                            $form['membership_status'],
                            $avatarFilename,
                            (int)$member['user_id'],
                        ]);
                    }

                    $updMember = $pdo->prepare(
                        'UPDATE members
                         SET institutional_id = ?, phone = ?, department = ?, designation = ?,
                             address = ?, registration_date = ?, membership_status = ?
                         WHERE id = ?'
                    );
                    $updMember->execute([
                        $form['institutional_id'],
                        $form['phone'],
                        $form['department'],
                        $form['designation'],
                        $form['address'] !== '' ? $form['address'] : null,
                        $form['registration_date'] !== '' ? $form['registration_date'] : $member['registration_date'],
                        $form['membership_status'],
                        $memberId,
                    ]);

                    $pdo->commit();

                    logActivity(
                        $pdo,
                        (int)$currentUser['id'],
                        'MEMBER_UPDATED',
                        "Updated member profile for {$form['full_name']} ({$member['member_code']}).",
                        'member',
                        $memberId
                    );

                    setFlash('success', "Member {$form['full_name']} updated successfully.");
                    redirect('admin/members/view.php?id=' . $memberId);
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    $error = 'Failed to update member details. Please try again.';
                }
            }
        }
    }
}

require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h4 fw-bold mb-1">Edit Member Profile</h1>
        <p class="small text-muted mb-0">Member Code: <strong><?= e($member['member_code']) ?></strong></p>
    </div>
    <a href="<?= BASE_URL ?>/admin/members/view.php?id=<?= $memberId ?>" class="btn btn-outline-secondary btn-sm">
        <i class="bi bi-arrow-left me-1"></i>Back to Profile
    </a>
</div>

<?php if ($error !== ''): ?>
    <div class="alert alert-danger py-2 small">
        <i class="bi bi-exclamation-circle me-1"></i><?= e($error) ?>
    </div>
<?php endif; ?>

<div class="row g-4">
    <div class="col-lg-3">
        <div class="lx-card p-4 text-center">
            <img src="<?= e(getAvatarUrl($member['avatar'], $member['full_name'])) ?>"
                 alt="<?= e($member['full_name']) ?>"
                 class="rounded-circle border object-fit-cover mb-3" width="92" height="92">
            <div class="fw-bold"><?= e($member['full_name']) ?></div>
            <div class="small text-indigo fw-semibold"><?= e($member['member_code']) ?></div>
            <div class="mt-2">
                <span class="badge <?= e(getStatusBadgeClass($member['membership_status'])) ?>">
                    <?= e(ucfirst($member['membership_status'])) ?>
                </span>
            </div>
        </div>
    </div>

    <div class="col-lg-9">
        <div class="lx-card p-4">
            <form method="POST" action="<?= BASE_URL ?>/admin/members/edit.php?id=<?= $memberId ?>" enctype="multipart/form-data" data-loading>
                <?= csrfField() ?>

                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="full_name" class="form-label small fw-semibold">Full Name *</label>
                        <input type="text" id="full_name" name="full_name" class="form-control" value="<?= e($form['full_name']) ?>" required>
                    </div>

                    <div class="col-md-6">
                        <label for="email" class="form-label small fw-semibold">Email Address *</label>
                        <input type="email" id="email" name="email" class="form-control" value="<?= e($form['email']) ?>" required>
                    </div>

                    <div class="col-md-4">
                        <label for="institutional_id" class="form-label small fw-semibold">Student / Employee ID *</label>
                        <input type="text" id="institutional_id" name="institutional_id" class="form-control" value="<?= e($form['institutional_id']) ?>" required>
                    </div>

                    <div class="col-md-4">
                        <label for="phone" class="form-label small fw-semibold">Phone Number *</label>
                        <input type="text" id="phone" name="phone" class="form-control" value="<?= e($form['phone']) ?>" required>
                    </div>

                    <div class="col-md-4">
                        <label for="membership_status" class="form-label small fw-semibold">Membership Status</label>
                        <select id="membership_status" name="membership_status" class="form-select">
                            <option value="active" <?= $form['membership_status'] === 'active' ? 'selected' : '' ?>>Active</option>
                            <option value="inactive" <?= $form['membership_status'] === 'inactive' ? 'selected' : '' ?>>Inactive</option>
                        </select>
                    </div>

                    <div class="col-md-4">
                        <label for="department" class="form-label small fw-semibold">Department *</label>
                        <select id="department" name="department" class="form-select" required>
                            <?php foreach ($departments as $dept): ?>
                                <option value="<?= e($dept) ?>" <?= $form['department'] === $dept ? 'selected' : '' ?>>
                                    <?= e($dept) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-4">
                        <label for="designation" class="form-label small fw-semibold">Designation / Academic Level *</label>
                        <input type="text" id="designation" name="designation" class="form-control" value="<?= e($form['designation']) ?>" required>
                    </div>

                    <div class="col-md-4">
                        <label for="registration_date" class="form-label small fw-semibold">Registration Date *</label>
                        <input type="date" id="registration_date" name="registration_date" class="form-control" value="<?= e($form['registration_date']) ?>" required>
                    </div>

                    <div class="col-md-6">
                        <label for="address" class="form-label small fw-semibold">Address</label>
                        <input type="text" id="address" name="address" class="form-control" value="<?= e($form['address']) ?>">
                    </div>

                    <div class="col-md-3">
                        <label for="avatar" class="form-label small fw-semibold">Update Photo</label>
                        <input type="file" id="avatar" name="avatar" class="form-control" accept=".jpg,.jpeg,.png,.webp">
                    </div>

                    <div class="col-md-3">
                        <label for="new_password" class="form-label small fw-semibold">Reset Password</label>
                        <input type="password" id="new_password" name="new_password" class="form-control"
                               minlength="6" placeholder="Leave blank to keep">
                    </div>
                </div>

                <div class="mt-4 d-flex gap-2">
                    <button type="submit" class="btn btn-indigo px-4 fw-semibold" data-loading-text="Saving...">
                        <i class="bi bi-check2-circle me-1"></i>Save Changes
                    </button>
                    <a href="<?= BASE_URL ?>/admin/members/index.php" class="btn btn-outline-secondary">Cancel</a>
                </div>
            </form>
        </div>
    </div>
</div>

<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>