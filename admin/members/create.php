<?php
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

$currentUser = requireRole($pdo, 'admin');
$pageTitle   = 'Register New Member';
$breadcrumbs = [
    ['label' => 'Admin', 'url' => BASE_URL . '/admin/dashboard.php'],
    ['label' => 'Members', 'url' => BASE_URL . '/admin/members/index.php'],
    ['label' => 'Register Member', 'url' => ''],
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

$error = '';
$form = [
    'full_name'         => '',
    'email'             => '',
    'phone'             => '',
    'institutional_id'  => '',
    'department'        => '',
    'designation'       => '',
    'address'           => '',
    'registration_date' => date('Y-m-d'),
    'membership_status' => 'active',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($form as $k => $_) {
        $form[$k] = trim($_POST[$k] ?? '');
    }
    $password = (string)($_POST['password'] ?? '');
    $form['email']            = strtolower($form['email']);
    $form['institutional_id'] = strtoupper($form['institutional_id']);
    $form['membership_status'] = $form['membership_status'] === 'inactive' ? 'inactive' : 'active';

    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid security token. Please refresh and try again.';
    } elseif (strlen($form['full_name']) < 3) {
        $error = 'Full name must be at least 3 characters.';
    } elseif (!filter_var($form['email'], FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } elseif (strlen($form['institutional_id']) < 3) {
        $error = 'Student ID or Employee ID is required.';
    } elseif (strlen($form['phone']) < 7) {
        $error = 'Please enter a valid phone number.';
    } elseif ($form['department'] === '' || $form['designation'] === '') {
        $error = 'Department and Designation / Academic Level are required.';
    } elseif (strlen($password) < 6) {
        $error = 'Initial password must be at least 6 characters long.';
    } else {
        // Check duplicate email or institutional ID
        $emailDup = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
        $emailDup->execute([$form['email']]);

        $idDup = $pdo->prepare('SELECT id FROM members WHERE institutional_id = ? LIMIT 1');
        $idDup->execute([$form['institutional_id']]);

        if ($emailDup->fetch()) {
            $error = 'An account with this email address already exists.';
        } elseif ($idDup->fetch()) {
            $error = 'This Student / Employee ID is already registered.';
        } else {
            // Optional Profile Photo Upload
            $avatarFilename = null;
            if (!empty($_FILES['avatar']) && $_FILES['avatar']['error'] !== UPLOAD_ERR_NO_FILE) {
                $upload = uploadImage($_FILES['avatar'], 'profiles', 'avatar');
                if (!$upload['success']) {
                    $error = $upload['error'];
                } else {
                    $avatarFilename = $upload['filename'];
                }
            }

            if ($error === '') {
                try {
                    $pdo->beginTransaction();

                    $hash = password_hash($password, PASSWORD_DEFAULT);
                    $userStmt = $pdo->prepare(
                        "INSERT INTO users (full_name, email, password_hash, role, status, avatar)
                         VALUES (?, ?, ?, 'member', ?, ?)"
                    );
                    $userStmt->execute([
                        $form['full_name'],
                        $form['email'],
                        $hash,
                        $form['membership_status'],
                        $avatarFilename,
                    ]);
                    $newUserId = (int)$pdo->lastInsertId();

                    $memberCode = generateUniqueCode($pdo, 'members', 'member_code', 'MEM');
                    $regDate    = $form['registration_date'] !== '' ? $form['registration_date'] : date('Y-m-d');

                    $memStmt = $pdo->prepare(
                        "INSERT INTO members
                         (user_id, member_code, institutional_id, phone, department, designation, address, registration_date, membership_status)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
                    );
                    $memStmt->execute([
                        $newUserId,
                        $memberCode,
                        $form['institutional_id'],
                        $form['phone'],
                        $form['department'],
                        $form['designation'],
                        $form['address'] !== '' ? $form['address'] : null,
                        $regDate,
                        $form['membership_status'],
                    ]);
                    $newMemberId = (int)$pdo->lastInsertId();

                    $pdo->commit();

                    logActivity(
                        $pdo,
                        (int)$currentUser['id'],
                        'MEMBER_REGISTERED',
                        "Admin registered member {$form['full_name']} ({$memberCode} / {$form['institutional_id']}).",
                        'member',
                        $newMemberId
                    );

                    setFlash('success', "Member {$form['full_name']} ({$memberCode}) registered successfully.");
                    redirect('admin/members/view.php?id=' . $newMemberId);
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    $error = 'Failed to register member. Please verify the inputs and try again.';
                }
            }
        }
    }
}

require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h4 fw-bold mb-1">Register New Member</h1>
        <p class="small text-muted mb-0">Create a university student or faculty library membership with login access.</p>
    </div>
    <a href="<?= BASE_URL ?>/admin/members/index.php" class="btn btn-outline-secondary btn-sm">
        <i class="bi bi-arrow-left me-1"></i>Back to Members
    </a>
</div>

<?php if ($error !== ''): ?>
    <div class="alert alert-danger py-2 small">
        <i class="bi bi-exclamation-circle me-1"></i><?= e($error) ?>
    </div>
<?php endif; ?>

<div class="lx-card p-4">
    <form method="POST" action="<?= BASE_URL ?>/admin/members/create.php" enctype="multipart/form-data" data-loading>
        <?= csrfField() ?>

        <div class="row g-3">
            <div class="col-md-6">
                <label for="full_name" class="form-label small fw-semibold">Full Name *</label>
                <input type="text" id="full_name" name="full_name" class="form-control"
                       value="<?= e($form['full_name']) ?>" required>
            </div>

            <div class="col-md-6">
                <label for="email" class="form-label small fw-semibold">Email Address *</label>
                <input type="email" id="email" name="email" class="form-control"
                       placeholder="student@pstu.ac.bd" value="<?= e($form['email']) ?>" required>
            </div>

            <div class="col-md-4">
                <label for="institutional_id" class="form-label small fw-semibold">Student / Employee ID *</label>
                <input type="text" id="institutional_id" name="institutional_id" class="form-control"
                       placeholder="e.g. CSE-2202011" value="<?= e($form['institutional_id']) ?>" required>
            </div>

            <div class="col-md-4">
                <label for="phone" class="form-label small fw-semibold">Phone Number *</label>
                <input type="text" id="phone" name="phone" class="form-control"
                       placeholder="017XXXXXXXX" value="<?= e($form['phone']) ?>" required>
            </div>

            <div class="col-md-4">
                <label for="password" class="form-label small fw-semibold">Initial Login Password *</label>
                <input type="password" id="password" name="password" class="form-control"
                       minlength="6" placeholder="Min. 6 characters" required>
            </div>

            <div class="col-md-4">
                <label for="department" class="form-label small fw-semibold">Department *</label>
                <select id="department" name="department" class="form-select" required>
                    <option value="">Select Department</option>
                    <?php foreach ($departments as $dept): ?>
                        <option value="<?= e($dept) ?>" <?= $form['department'] === $dept ? 'selected' : '' ?>>
                            <?= e($dept) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-md-4">
                <label for="designation" class="form-label small fw-semibold">Designation / Academic Level *</label>
                <input type="text" id="designation" name="designation" class="form-control"
                       placeholder="e.g. B.Sc. Student (L4-S1) / Lecturer"
                       value="<?= e($form['designation']) ?>" required>
            </div>

            <div class="col-md-4">
                <label for="registration_date" class="form-label small fw-semibold">Registration Date *</label>
                <input type="date" id="registration_date" name="registration_date" class="form-control"
                       value="<?= e($form['registration_date']) ?>" required>
            </div>

            <div class="col-md-4">
                <label for="membership_status" class="form-label small fw-semibold">Membership Status</label>
                <select id="membership_status" name="membership_status" class="form-select">
                    <option value="active" <?= $form['membership_status'] === 'active' ? 'selected' : '' ?>>Active</option>
                    <option value="inactive" <?= $form['membership_status'] === 'inactive' ? 'selected' : '' ?>>Inactive</option>
                </select>
            </div>

            <div class="col-md-4">
                <label for="avatar" class="form-label small fw-semibold">Profile Photo (Optional)</label>
                <input type="file" id="avatar" name="avatar" class="form-control" accept=".jpg,.jpeg,.png,.webp">
                <div class="form-text">JPG, PNG, or WEBP (Max 2 MB).</div>
            </div>

            <div class="col-md-4">
                <label for="address" class="form-label small fw-semibold">Campus / Residential Address</label>
                <input type="text" id="address" name="address" class="form-control"
                       placeholder="Hall or residential address" value="<?= e($form['address']) ?>">
            </div>
        </div>

        <div class="mt-4 d-flex gap-2">
            <button type="submit" class="btn btn-indigo px-4 fw-semibold" data-loading-text="Registering...">
                <i class="bi bi-check2-circle me-1"></i>Register Member
            </button>
            <a href="<?= BASE_URL ?>/admin/members/index.php" class="btn btn-outline-secondary">Cancel</a>
        </div>
    </form>
</div>

<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>