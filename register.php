<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';

$activeUser = getCurrentUser($pdo);
if ($activeUser) {
    redirect(getDashboardPathByRole($activeUser['role']));
}

$error = '';
$form = [
    'full_name'        => '',
    'email'            => '',
    'institutional_id' => '',
    'phone'            => '',
    'department'       => '',
    'designation'      => '',
    'address'          => '',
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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($form as $key => $_) {
        $form[$key] = trim($_POST[$key] ?? '');
    }

    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid security token. Please refresh and try again.';
    } else {
        $result = registerMemberAccount($pdo, $_POST);
        if ($result['success']) {
            setFlash('success', 'Membership registered (' . $result['member_code'] . ')! You may now sign in.');
            redirect('login.php');
        }
        $error = $result['error'];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Member Registration — <?= e(APP_NAME) ?></title>
    <script>
        if (localStorage.getItem('librax_theme') === 'dark') {
            document.documentElement.setAttribute('data-theme', 'dark');
        }
    </script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.2/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="<?= BASE_URL ?>/assets/css/style.css" rel="stylesheet">
</head>
<body class="py-4 px-3">
<div class="container">
    <div class="row justify-content-center">
        <div class="col-lg-7 col-xl-6">
            <div class="text-center mb-4">
                <a href="<?= BASE_URL ?>/login.php" class="d-inline-flex align-items-center gap-2 text-decoration-none">
                    <span class="lx-brand-logo"><i class="bi bi-book-half"></i></span>
                    <span class="fw-bold fs-4" style="color: var(--lx-text);"><?= e(APP_NAME) ?></span>
                </a>
                <p class="small text-muted mt-1 mb-0">University Library Membership Registration</p>
            </div>

            <div class="lx-card p-4 p-md-5">
                <h1 class="h4 fw-bold mb-1">Create Member Account</h1>
                <p class="small text-muted mb-4">Register with your Student or Employee ID to browse and borrow library books.</p>

                <?php if ($error !== ''): ?>
                    <div class="alert alert-danger py-2 small">
                        <i class="bi bi-exclamation-circle me-1"></i><?= e($error) ?>
                    </div>
                <?php endif; ?>

                <form method="POST" action="<?= BASE_URL ?>/register.php" data-loading>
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

                        <div class="col-md-6">
                            <label for="institutional_id" class="form-label small fw-semibold">Student / Employee ID *</label>
                            <input type="text" id="institutional_id" name="institutional_id" class="form-control"
                                   placeholder="e.g. CSE-2202015" value="<?= e($form['institutional_id']) ?>" required>
                        </div>

                        <div class="col-md-6">
                            <label for="phone" class="form-label small fw-semibold">Phone Number *</label>
                            <input type="text" id="phone" name="phone" class="form-control"
                                   placeholder="017XXXXXXXX" value="<?= e($form['phone']) ?>" required>
                        </div>

                        <div class="col-md-6">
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

                        <div class="col-md-6">
                            <label for="designation" class="form-label small fw-semibold">Academic Level / Designation *</label>
                            <input type="text" id="designation" name="designation" class="form-control"
                                   placeholder="e.g. B.Sc. Student (L3-S1) / Lecturer"
                                   value="<?= e($form['designation']) ?>" required>
                        </div>

                        <div class="col-12">
                            <label for="address" class="form-label small fw-semibold">Hall / Campus Address</label>
                            <input type="text" id="address" name="address" class="form-control"
                                   placeholder="e.g. Sher-e-Bangla Hall-1, PSTU, Dumki"
                                   value="<?= e($form['address']) ?>">
                        </div>

                        <div class="col-md-6">
                            <label for="password" class="form-label small fw-semibold">Password *</label>
                            <input type="password" id="password" name="password" class="form-control"
                                   minlength="6" placeholder="Min. 6 characters" required>
                        </div>

                        <div class="col-md-6">
                            <label for="confirm_password" class="form-label small fw-semibold">Confirm Password *</label>
                            <input type="password" id="confirm_password" name="confirm_password" class="form-control"
                                   minlength="6" placeholder="Re-enter password" required>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-indigo w-100 py-2 fw-semibold mt-4" data-loading-text="Creating account...">
                        <i class="bi bi-person-plus-fill me-1"></i>Complete Registration
                    </button>
                </form>

                <p class="text-center small text-muted mt-3 mb-0">
                    Already registered?
                    <a href="<?= BASE_URL ?>/login.php" class="fw-semibold text-decoration-none">Sign in here</a>
                </p>
            </div>
        </div>
    </div>
</div>
</body>
</html>