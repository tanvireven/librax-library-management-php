<?php
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth.php';

$currentUser = requireRole($pdo, 'member');
$userId      = (int)$currentUser['id'];
$memberId    = (int)$currentUser['member_id'];

$pageTitle   = 'My Profile';
$breadcrumbs = [
    ['label' => 'Member Portal', 'url' => BASE_URL . '/member/dashboard.php'],
    ['label' => 'My Profile', 'url' => ''],
];

$profileError  = '';
$passwordError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        setFlash('danger', 'Invalid security token. Please try again.');
        redirect('member/profile.php');
    }

    $formType = $_POST['form_type'] ?? '';

    if ($formType === 'update_profile') {
        $fullName    = trim($_POST['full_name'] ?? '');
        $phone       = trim($_POST['phone'] ?? '');
        $designation = trim($_POST['designation'] ?? '');
        $address     = trim($_POST['address'] ?? '');

        if (strlen($fullName) < 3) {
            $profileError = 'Full name must be at least 3 characters.';
        } elseif (strlen($phone) < 7) {
            $profileError = 'Please enter a valid phone number.';
        } elseif ($designation === '') {
            $profileError = 'Academic level / designation cannot be empty.';
        } else {
            $avatarFilename = $currentUser['avatar'];

            if (!empty($_FILES['avatar']) && $_FILES['avatar']['error'] !== UPLOAD_ERR_NO_FILE) {
                $upload = uploadImage($_FILES['avatar'], 'profiles', 'avatar');
                if (!$upload['success']) {
                    $profileError = $upload['error'];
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

            if ($profileError === '') {
                try {
                    $pdo->beginTransaction();

                    // Strictly bound to authenticated $userId and $memberId (prevents modifying other members)
                    $pdo->prepare('UPDATE users SET full_name = ?, avatar = ? WHERE id = ?')
                        ->execute([$fullName, $avatarFilename, $userId]);

                    $pdo->prepare('UPDATE members SET phone = ?, designation = ?, address = ? WHERE id = ? AND user_id = ?')
                        ->execute([$phone, $designation, $address !== '' ? $address : null, $memberId, $userId]);

                    $pdo->commit();

                    $_SESSION['user_name']   = $fullName;
                    $_SESSION['user_avatar'] = $avatarFilename;

                    logActivity($pdo, $userId, 'PROFILE_UPDATED', "{$fullName} updated their member profile.", 'member', $memberId);
                    setFlash('success', 'Your profile has been updated successfully.');
                    redirect('member/profile.php');
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    $profileError = 'Unable to save profile changes. Please try again.';
                }
            }
        }
    } elseif ($formType === 'change_password') {
        $currentPassword = (string)($_POST['current_password'] ?? '');
        $newPassword     = (string)($_POST['new_password'] ?? '');
        $confirmPassword = (string)($_POST['confirm_password'] ?? '');

        $hashStmt = $pdo->prepare('SELECT password_hash FROM users WHERE id = ? LIMIT 1');
        $hashStmt->execute([$userId]);
        $storedHash = $hashStmt->fetchColumn();

        if (!$storedHash || !password_verify($currentPassword, (string)$storedHash)) {
            $passwordError = 'Your current password is incorrect.';
        } elseif (strlen($newPassword) < 6) {
            $passwordError = 'New password must be at least 6 characters long.';
        } elseif ($newPassword !== $confirmPassword) {
            $passwordError = 'New password and confirmation password do not match.';
        } else {
            $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
                ->execute([password_hash($newPassword, PASSWORD_DEFAULT), $userId]);

            logActivity($pdo, $userId, 'PASSWORD_CHANGED', "{$currentUser['full_name']} changed their account password.", 'user', $userId);
            setFlash('success', 'Your password has been updated.');
            redirect('member/profile.php');
        }
    }
}

require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h1 class="h4 fw-bold mb-1">My Library Profile</h1>
        <p class="small text-muted mb-0">
            Member Code: <strong class="text-indigo"><?= e($currentUser['member_code']) ?></strong> &middot;
            Joined <?= e(formatDate($currentUser['registration_date'])) ?>
        </p>
    </div>
    <a href="<?= BASE_URL ?>/member/my-books.php" class="btn btn-outline-teal btn-sm">
        <i class="bi bi-book me-1"></i>My Borrowed Books
    </a>
</div>

<div class="row g-4">
    <!-- Membership ID Card & Editable Info -->
    <div class="col-lg-7">
        <div class="lx-card p-4 h-100">
            <div class="d-flex align-items-center gap-3 pb-3 mb-4 border-bottom" style="border-color: var(--lx-border) !important;">
                <img src="<?= e(getAvatarUrl($currentUser['avatar'] ?? null, $currentUser['full_name'])) ?>"
                     alt="<?= e($currentUser['full_name']) ?>"
                     class="rounded-circle border object-fit-cover" width="68" height="68">
                <div>
                    <div class="fw-bold fs-5"><?= e($currentUser['full_name']) ?></div>
                    <div class="small text-muted"><?= e($currentUser['email']) ?></div>
                    <div class="mt-1 d-flex flex-wrap gap-1">
                        <span class="badge badge-soft-indigo"><?= e($currentUser['member_code']) ?></span>
                        <span class="badge badge-soft-teal"><?= e($currentUser['institutional_id']) ?></span>
                        <span class="badge badge-soft-success"><?= e(ucfirst($currentUser['membership_status'])) ?></span>
                    </div>
                </div>
            </div>

            <?php if ($profileError !== ''): ?>
                <div class="alert alert-danger py-2 small">
                    <i class="bi bi-exclamation-circle me-1"></i><?= e($profileError) ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="<?= BASE_URL ?>/member/profile.php" enctype="multipart/form-data" data-loading>
                <?= csrfField() ?>
                <input type="hidden" name="form_type" value="update_profile">

                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Department</label>
                        <input type="text" class="form-control" value="<?= e($currentUser['department']) ?>" disabled>
                        <div class="form-text">Managed by library administration.</div>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Student / Employee ID</label>
                        <input type="text" class="form-control" value="<?= e($currentUser['institutional_id']) ?>" disabled>
                    </div>

                    <div class="col-md-6">
                        <label for="full_name" class="form-label small fw-semibold">Full Name *</label>
                        <input type="text" id="full_name" name="full_name" class="form-control"
                               value="<?= e($_POST['full_name'] ?? $currentUser['full_name']) ?>" required>
                    </div>

                    <div class="col-md-6">
                        <label for="phone" class="form-label small fw-semibold">Phone Number *</label>
                        <input type="text" id="phone" name="phone" class="form-control"
                               value="<?= e($_POST['phone'] ?? $currentUser['phone']) ?>" required>
                    </div>

                    <div class="col-md-6">
                        <label for="designation" class="form-label small fw-semibold">Academic Level / Designation *</label>
                        <input type="text" id="designation" name="designation" class="form-control"
                               value="<?= e($_POST['designation'] ?? $currentUser['designation']) ?>" required>
                    </div>

                    <div class="col-md-6">
                        <label for="avatar" class="form-label small fw-semibold">Profile Photo</label>
                        <input type="file" id="avatar" name="avatar" class="form-control" accept=".jpg,.jpeg,.png,.webp">
                    </div>

                    <div class="col-12">
                        <label for="address" class="form-label small fw-semibold">Hall / Residential Address</label>
                        <textarea id="address" name="address" class="form-control" rows="2"><?= e($_POST['address'] ?? ($currentUser['address'] ?? '')) ?></textarea>
                    </div>
                </div>

                <button type="submit" class="btn btn-indigo mt-4 px-4 fw-semibold" data-loading-text="Saving...">
                    <i class="bi bi-check2-circle me-1"></i>Save Profile Changes
                </button>
            </form>
        </div>
    </div>

    <!-- Change Password -->
    <div class="col-lg-5">
        <div class="lx-card p-4 h-100">
            <h2 class="h6 fw-bold mb-1">Account Security</h2>
            <p class="small text-muted mb-4">Change your password regularly to keep your library account protected.</p>

            <?php if ($passwordError !== ''): ?>
                <div class="alert alert-danger py-2 small">
                    <i class="bi bi-exclamation-circle me-1"></i><?= e($passwordError) ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="<?= BASE_URL ?>/member/profile.php" data-loading>
                <?= csrfField() ?>
                <input type="hidden" name="form_type" value="change_password">

                <div class="mb-3">
                    <label for="current_password" class="form-label small fw-semibold">Current Password *</label>
                    <input type="password" id="current_password" name="current_password" class="form-control" required>
                </div>

                <div class="mb-3">
                    <label for="new_password" class="form-label small fw-semibold">New Password *</label>
                    <input type="password" id="new_password" name="new_password" class="form-control"
                           minlength="6" placeholder="Min. 6 characters" required>
                </div>

                <div class="mb-4">
                    <label for="confirm_password" class="form-label small fw-semibold">Confirm New Password *</label>
                    <input type="password" id="confirm_password" name="confirm_password" class="form-control"
                           minlength="6" required>
                </div>

                <button type="submit" class="btn btn-outline-indigo px-4 fw-semibold" data-loading-text="Updating...">
                    <i class="bi bi-shield-lock me-1"></i>Update Password
                </button>
            </form>
        </div>
    </div>
</div>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>