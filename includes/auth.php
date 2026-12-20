<?php
// ============================================================================
// LibraX - Session Authentication & Role-Based Access Control (RBAC)
// ============================================================================

/**
 * Check if a user session is active.
 */
function isLoggedIn(): bool
{
    return !empty($_SESSION['user_id']) && !empty($_SESSION['user_role']);
}

/**
 * Return logged-in user ID or null.
 */
function currentUserId(): ?int
{
    return isLoggedIn() ? (int)$_SESSION['user_id'] : null;
}

/**
 * Return logged-in user role ('admin', 'librarian', 'member', or '').
 */
function currentUserRole(): string
{
    return isLoggedIn() ? (string)$_SESSION['user_role'] : '';
}

/**
 * Map each role to its dedicated dashboard path.
 */
function getDashboardPathByRole(string $role): string
{
    return match ($role) {
        'admin'     => 'admin/dashboard.php',
        'librarian' => 'librarian/dashboard.php',
        'member'    => 'member/dashboard.php',
        default     => 'login.php',
    };
}

/**
 * Fetch the fresh authenticated user (and member profile if applicable).
 */
function getCurrentUser(PDO $pdo): ?array
{
    static $cachedUser = false;

    if ($cachedUser !== false) {
        return $cachedUser;
    }

    if (!isLoggedIn()) {
        $cachedUser = null;
        return null;
    }

    $stmt = $pdo->prepare(
        "SELECT u.id, u.full_name, u.email, u.role, u.status, u.avatar, u.last_login_at, u.created_at,
                m.id AS member_id, m.member_code, m.institutional_id, m.phone,
                m.department, m.designation, m.address, m.registration_date, m.membership_status
         FROM users u
         LEFT JOIN members m ON m.user_id = u.id
         WHERE u.id = ?
         LIMIT 1"
    );
    $stmt->execute([(int)$_SESSION['user_id']]);
    $user = $stmt->fetch();

    if (!$user || $user['status'] !== 'active') {
        destroySessionOnly();
        $cachedUser = null;
        return null;
    }

    if ($user['role'] === 'member' && ($user['membership_status'] ?? 'inactive') !== 'active') {
        destroySessionOnly();
        $cachedUser = null;
        return null;
    }

    // Keep session display metadata synced
    $_SESSION['user_name']   = $user['full_name'];
    $_SESSION['user_role']   = $user['role'];
    $_SESSION['user_avatar'] = $user['avatar'];
    $_SESSION['member_id']   = $user['member_id'] ? (int)$user['member_id'] : null;

    $cachedUser = $user;
    return $cachedUser;
}

/**
 * Enforce login for any authenticated portal page.
 */
function requireLogin(PDO $pdo): array
{
    $user = getCurrentUser($pdo);
    if (!$user) {
        setFlash('warning', 'Please sign in to access LibraX.');
        redirect('login.php');
    }
    syncOverdueIssues($pdo);
    return $user;
}

/**
 * Enforce strict server-side role authorization on restricted pages.
 * Example: requireRole($pdo, 'admin') or requireRole($pdo, ['admin', 'librarian'])
 */
function requireRole(PDO $pdo, $allowedRoles): array
{
    $user = requireLogin($pdo);
    $roles = is_array($allowedRoles) ? $allowedRoles : [$allowedRoles];

    if (!in_array($user['role'], $roles, true)) {
        setFlash('danger', 'Access denied. You do not have permission to view that section.');
        redirect(getDashboardPathByRole($user['role']));
    }

    return $user;
}

/**
 * Authenticate a user by email and password with bcrypt verification.
 * Returns ['success' => bool, 'error' => ?string, 'role' => ?string]
 */
function loginUser(PDO $pdo, string $email, string $password): array
{
    $email = strtolower(trim($email));

    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
        return ['success' => false, 'error' => 'Please enter a valid email address and password.', 'role' => null];
    }

    $stmt = $pdo->prepare(
        "SELECT u.id, u.full_name, u.email, u.password_hash, u.role, u.status, u.avatar,
                m.id AS member_id, m.membership_status
         FROM users u
         LEFT JOIN members m ON m.user_id = u.id
         WHERE u.email = ?
         LIMIT 1"
    );
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['password_hash'])) {
        return ['success' => false, 'error' => 'Invalid email address or password.', 'role' => null];
    }

    if ($user['status'] !== 'active') {
        return ['success' => false, 'error' => 'Your account is currently deactivated. Contact the library administrator.', 'role' => null];
    }

    if ($user['role'] === 'member' && ($user['membership_status'] ?? '') !== 'active') {
        return ['success' => false, 'error' => 'Your library membership is inactive. Please contact the circulation desk.', 'role' => null];
    }

    // Regenerate session ID to prevent session fixation
    session_regenerate_id(true);

    $_SESSION['user_id']     = (int)$user['id'];
    $_SESSION['user_name']   = $user['full_name'];
    $_SESSION['user_email']  = $user['email'];
    $_SESSION['user_role']   = $user['role'];
    $_SESSION['user_avatar'] = $user['avatar'];
    $_SESSION['member_id']   = $user['member_id'] ? (int)$user['member_id'] : null;

    // Update last login timestamp and record audit log
    $pdo->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?')->execute([(int)$user['id']]);
    logActivity($pdo, (int)$user['id'], 'USER_LOGIN', $user['full_name'] . ' (' . ucfirst($user['role']) . ') signed in.', 'user', (int)$user['id']);

    return ['success' => true, 'error' => null, 'role' => $user['role']];
}

/**
 * Self-register a new university Member atomically across `users` and `members`.
 * Returns ['success' => bool, 'error' => ?string, 'member_code' => ?string]
 */
function registerMemberAccount(PDO $pdo, array $data): array
{
    $fullName        = trim($data['full_name'] ?? '');
    $email           = strtolower(trim($data['email'] ?? ''));
    $password        = (string)($data['password'] ?? '');
    $confirmPassword = (string)($data['confirm_password'] ?? '');
    $institutionalId = strtoupper(trim($data['institutional_id'] ?? ''));
    $phone           = trim($data['phone'] ?? '');
    $department      = trim($data['department'] ?? '');
    $designation     = trim($data['designation'] ?? '');
    $address         = trim($data['address'] ?? '');

    if (strlen($fullName) < 3) {
        return ['success' => false, 'error' => 'Full name must be at least 3 characters.', 'member_code' => null];
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['success' => false, 'error' => 'Please enter a valid university or personal email address.', 'member_code' => null];
    }
    if (strlen($institutionalId) < 3) {
        return ['success' => false, 'error' => 'Please enter your Student ID or Employee ID.', 'member_code' => null];
    }
    if (strlen($phone) < 7) {
        return ['success' => false, 'error' => 'Please enter a valid contact phone number.', 'member_code' => null];
    }
    if ($department === '' || $designation === '') {
        return ['success' => false, 'error' => 'Department and designation / academic level are required.', 'member_code' => null];
    }
    if (strlen($password) < 6) {
        return ['success' => false, 'error' => 'Password must be at least 6 characters long.', 'member_code' => null];
    }
    if ($password !== $confirmPassword) {
        return ['success' => false, 'error' => 'Password and confirmation password do not match.', 'member_code' => null];
    }

    // Check duplicate email
    $emailCheck = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
    $emailCheck->execute([$email]);
    if ($emailCheck->fetch()) {
        return ['success' => false, 'error' => 'An account with this email already exists.', 'member_code' => null];
    }

    // Check duplicate Student / Employee ID
    $idCheck = $pdo->prepare('SELECT id FROM members WHERE institutional_id = ? LIMIT 1');
    $idCheck->execute([$institutionalId]);
    if ($idCheck->fetch()) {
        return ['success' => false, 'error' => 'This Student ID / Employee ID is already registered.', 'member_code' => null];
    }

    try {
        $pdo->beginTransaction();

        $hash = password_hash($password, PASSWORD_DEFAULT);
        $userStmt = $pdo->prepare(
            "INSERT INTO users (full_name, email, password_hash, role, status)
             VALUES (?, ?, ?, 'member', 'active')"
        );
        $userStmt->execute([$fullName, $email, $hash]);
        $userId = (int)$pdo->lastInsertId();

        $memberCode = generateUniqueCode($pdo, 'members', 'member_code', 'MEM');

        $memberStmt = $pdo->prepare(
            "INSERT INTO members
             (user_id, member_code, institutional_id, phone, department, designation, address, registration_date, membership_status)
             VALUES (?, ?, ?, ?, ?, ?, ?, CURDATE(), 'active')"
        );
        $memberStmt->execute([
            $userId,
            $memberCode,
            $institutionalId,
            $phone,
            $department,
            $designation,
            $address !== '' ? $address : null,
        ]);
        $memberId = (int)$pdo->lastInsertId();

        $pdo->commit();

        logActivity(
            $pdo,
            $userId,
            'MEMBER_REGISTERED',
            "New member {$fullName} ({$memberCode} / {$institutionalId}) registered.",
            'member',
            $memberId
        );

        return ['success' => true, 'error' => null, 'member_code' => $memberCode];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['success' => false, 'error' => 'Registration failed. Please verify your details and try again.', 'member_code' => null];
    }
}

/**
 * Destroy PHP session cookie and storage safely.
 */
function destroySessionOnly(): void
{
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }

    session_destroy();
}

/**
 * Log audit trail and sign out current user.
 */
function logoutUser(PDO $pdo): void
{
    if (isLoggedIn()) {
        $uid  = (int)$_SESSION['user_id'];
        $name = (string)($_SESSION['user_name'] ?? 'User');
        logActivity($pdo, $uid, 'USER_LOGOUT', "{$name} signed out.", 'user', $uid);
    }
    destroySessionOnly();
}