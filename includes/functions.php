<?php
// ============================================================================
// LibraX - Reusable Security, Formatting, Upload, Audit & UI Helpers
// ============================================================================

/**
 * Escape HTML output to prevent XSS vulnerabilities.
 */
function e(?string $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

/**
 * Redirect relative to BASE_URL and stop script execution.
 */
function redirect(string $path): void
{
    $url = BASE_URL . '/' . ltrim($path, '/');
    header("Location: {$url}");
    exit;
}

/**
 * Store a one-time toast notification in the session.
 * Types: success, danger, warning, info
 */
function setFlash(string $type, string $message): void
{
    $_SESSION['flash'] = [
        'type'    => $type,
        'message' => $message,
    ];
}

/**
 * Retrieve and clear the current flash notification.
 */
function consumeFlash(): ?array
{
    if (empty($_SESSION['flash'])) {
        return null;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

/**
 * Generate (or reuse) a cryptographically secure CSRF token.
 */
function generateCsrfToken(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Render a hidden CSRF input field for HTML POST forms.
 */
function csrfField(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(generateCsrfToken()) . '">';
}

/**
 * Verify a submitted CSRF token using timing-safe comparison.
 */
function verifyCsrfToken(?string $token): bool
{
    if (empty($_SESSION['csrf_token']) || empty($token)) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Format monetary amounts using APP_CURRENCY (safe UTF-8 ৳).
 */
function formatCurrency($amount): string
{
    return APP_CURRENCY . number_format((float)$amount, 2);
}

/**
 * Format MySQL dates safely for display.
 */
function formatDate(?string $date, string $format = 'd M Y'): string
{
    if (empty($date)) {
        return '—';
    }
    $ts = strtotime($date);
    return $ts ? date($format, $ts) : '—';
}

/**
 * Generate a URL-friendly slug from text.
 */
function generateSlug(string $text): string
{
    $slug = strtolower(trim($text));
    $slug = preg_replace('/[^a-z0-9]+/', '-', $slug);
    $slug = trim((string)$slug, '-');
    return $slug !== '' ? $slug : 'item-' . time();
}

/**
 * Generate sequential unique reference codes (e.g., MEM-2026-0006, TXN-2026-0011).
 */
function generateUniqueCode(PDO $pdo, string $table, string $column, string $prefix): string
{
    $allowedTables = [
        'members'       => 'member_code',
        'book_issues'   => 'transaction_code',
        'fine_payments' => 'receipt_number',
    ];

    if (!isset($allowedTables[$table]) || $allowedTables[$table] !== $column) {
        throw new InvalidArgumentException('Invalid table/column for code generation.');
    }

    $year = date('Y');
    $pattern = $prefix . '-' . $year . '-%';

    $stmt = $pdo->prepare(
        "SELECT `{$column}` FROM `{$table}` WHERE `{$column}` LIKE ? ORDER BY id DESC LIMIT 1"
    );
    $stmt->execute([$pattern]);
    $lastCode = $stmt->fetchColumn();

    $nextSeq = 1;
    if ($lastCode && preg_match('/(\d+)$/', (string)$lastCode, $matches)) {
        $nextSeq = (int)$matches[1] + 1;
    }

    return sprintf('%s-%s-%04d', $prefix, $year, $nextSeq);
}

/**
 * Load all system settings once per request with safe defaults.
 */
function getSystemSettings(PDO $pdo, bool $forceRefresh = false): array
{
    static $cached = null;

    if ($cached !== null && !$forceRefresh) {
        return $cached;
    }

    $defaults = [
        'library_name'         => 'LibraX — PSTU Central Library',
        'university_name'      => 'Patuakhali Science and Technology University',
        'contact_email'        => 'library@pstu.ac.bd',
        'max_borrow_limit'     => '3',
        'borrow_duration_days' => '14',
        'daily_fine_rate'      => '5.00',
    ];

    try {
        $rows = $pdo->query('SELECT setting_key, setting_value FROM system_settings')->fetchAll(PDO::FETCH_KEY_PAIR);
        $cached = array_merge($defaults, $rows ?: []);
    } catch (Throwable $e) {
        $cached = $defaults;
    }

    return $cached;
}

/**
 * Get a single system setting value.
 */
function getSetting(PDO $pdo, string $key, string $default = ''): string
{
    $settings = getSystemSettings($pdo);
    return isset($settings[$key]) ? (string)$settings[$key] : $default;
}

/**
 * Record an important system event inside activity_logs.
 */
function logActivity(
    PDO $pdo,
    ?int $userId,
    string $action,
    string $description,
    ?string $entityType = null,
    ?int $entityId = null
): void {
    try {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
        $stmt = $pdo->prepare(
            'INSERT INTO activity_logs (user_id, action, entity_type, entity_id, description, ip_address)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $userId,
            strtoupper(trim($action)),
            $entityType,
            $entityId,
            $description,
            substr((string)$ip, 0, 45),
        ]);
    } catch (Throwable $e) {
        // Never crash primary workflow if audit insert fails
    }
}

/**
 * Automatically promote past-due issued records to 'overdue' once per request.
 */
function syncOverdueIssues(PDO $pdo): void
{
    static $synced = false;
    if ($synced) {
        return;
    }
    $synced = true;

    try {
        $pdo->exec(
            "UPDATE book_issues
             SET status = 'overdue'
             WHERE status = 'issued' AND due_date < CURDATE()"
        );
    } catch (Throwable $e) {
        // Ignore silently if table unavailable
    }
}

/**
 * Return public URL for a book cover or a crisp inline SVG placeholder.
 */
function getBookCoverUrl(?string $filename, string $title = 'LibraX'): string
{
    if (!empty($filename)) {
        $safeFile = basename($filename);
        if (file_exists(ROOT_PATH . '/uploads/books/' . $safeFile)) {
            return BASE_URL . '/uploads/books/' . rawurlencode($safeFile);
        }
    }

    $cleanTitle = trim($title) !== '' ? trim($title) : 'LibraX';
    if (function_exists('mb_strimwidth')) {
        $short = mb_strimwidth($cleanTitle, 0, 22, '...');
    } else {
        $short = strlen($cleanTitle) > 22 ? substr($cleanTitle, 0, 19) . '...' : $cleanTitle;
    }
    $safeTitle = htmlspecialchars($short, ENT_QUOTES, 'UTF-8');

    $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="240" height="320" viewBox="0 0 240 320">'
         . '<defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1">'
         . '<stop offset="0%" stop-color="#172033"/><stop offset="100%" stop-color="#4F46E5"/>'
         . '</linearGradient></defs>'
         . '<rect width="240" height="320" rx="12" fill="url(#g)"/>'
         . '<rect x="18" y="18" width="204" height="284" rx="8" fill="none" stroke="rgba(255,255,255,0.2)" stroke-width="2"/>'
         . '<text x="120" y="145" text-anchor="middle" fill="#99F6E4" font-family="sans-serif" font-size="13" font-weight="700" letter-spacing="2">LIBRAX</text>'
         . '<text x="120" y="175" text-anchor="middle" fill="#FFFFFF" font-family="sans-serif" font-size="14" font-weight="600">' . $safeTitle . '</text>'
         . '</svg>';

    return 'data:image/svg+xml;charset=UTF-8,' . rawurlencode($svg);
}

/**
 * Return public URL for a user avatar or a clean SVG initials badge.
 */
function getAvatarUrl(?string $filename, string $fullName = 'User'): string
{
    if (!empty($filename)) {
        $safeFile = basename($filename);
        if (file_exists(ROOT_PATH . '/uploads/profiles/' . $safeFile)) {
            return BASE_URL . '/uploads/profiles/' . rawurlencode($safeFile);
        }
    }

    $parts = preg_split('/\s+/', trim($fullName)) ?: ['U'];
    $initials = strtoupper(substr($parts[0], 0, 1) . (isset($parts[1]) ? substr($parts[1], 0, 1) : ''));
    $safeInitials = htmlspecialchars($initials !== '' ? $initials : 'U', ENT_QUOTES, 'UTF-8');

    $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="96" height="96" viewBox="0 0 96 96">'
         . '<rect width="96" height="96" rx="48" fill="#4F46E5"/>'
         . '<text x="50%" y="54%" dominant-baseline="middle" text-anchor="middle" fill="#FFFFFF" '
         . 'font-family="sans-serif" font-size="34" font-weight="700">' . $safeInitials . '</text>'
         . '</svg>';

    return 'data:image/svg+xml;charset=UTF-8,' . rawurlencode($svg);
}

/**
 * Securely validate and upload an image to uploads/{subDir}/.
 * Returns ['success' => bool, 'filename' => ?string, 'error' => ?string]
 */
function uploadImage(array $file, string $subDir, string $prefix = 'img'): array
{
    if (!isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return ['success' => true, 'filename' => null, 'error' => null];
    }

    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['success' => false, 'filename' => null, 'error' => 'File upload failed. Please try again.'];
    }

    $allowedDirs = ['books', 'profiles'];
    if (!in_array($subDir, $allowedDirs, true)) {
        return ['success' => false, 'filename' => null, 'error' => 'Invalid upload destination.'];
    }

    // 2 MB maximum file size
    $maxSize = 2 * 1024 * 1024;
    if ((int)$file['size'] > $maxSize) {
        return ['success' => false, 'filename' => null, 'error' => 'Image file must be 2 MB or smaller.'];
    }

    // Validate real binary MIME type (not filename extension)
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mimeType = $finfo->file($file['tmp_name']);
    $allowedMime = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];

    if (!isset($allowedMime[$mimeType])) {
        return ['success' => false, 'filename' => null, 'error' => 'Only JPG, PNG, and WEBP images are allowed.'];
    }

    $uploadDir = ROOT_PATH . '/uploads/' . $subDir . '/';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }

    $newFilename = $prefix . '_' . bin2hex(random_bytes(8)) . '.' . $allowedMime[$mimeType];
    $destination = $uploadDir . $newFilename;

    if (!move_uploaded_file($file['tmp_name'], $destination)) {
        return ['success' => false, 'filename' => null, 'error' => 'Unable to save uploaded image on server.'];
    }

    return ['success' => true, 'filename' => $newFilename, 'error' => null];
}

/**
 * Return consistent soft status badge classes.
 */
function getStatusBadgeClass(string $status): string
{
    return match (strtolower(trim($status))) {
        'active', 'returned', 'paid'            => 'badge-soft-success',
        'issued', 'info'                        => 'badge-soft-indigo',
        'partial', 'pending', 'waived'          => 'badge-soft-warning',
        'overdue', 'unpaid', 'inactive', 'lost' => 'badge-soft-danger',
        default                                 => 'badge-soft-secondary',
    };
}

/**
 * Check if current request URI matches a sidebar navigation segment.
 */
function isNavActive(string $segment): bool
{
    $uri = $_SERVER['REQUEST_URI'] ?? '';
    return str_contains($uri, $segment);
}

/**
 * Render clean Bootstrap 5 pagination links preserving query parameters.
 */
function renderPagination(int $currentPage, int $totalPages, array $queryParams = []): string
{
    if ($totalPages <= 1) {
        return '';
    }

    $buildUrl = static function (int $page) use ($queryParams): string {
        $params = array_merge($queryParams, ['page' => $page]);
        return '?' . http_build_query($params);
    };

    $html = '<nav aria-label="Pagination"><ul class="pagination pagination-sm mb-0 justify-content-end">';

    $prevDisabled = $currentPage <= 1 ? ' disabled' : '';
    $html .= '<li class="page-item' . $prevDisabled . '"><a class="page-link" href="' . e($buildUrl(max(1, $currentPage - 1))) . '">&laquo;</a></li>';

    $start = max(1, $currentPage - 2);
    $end   = min($totalPages, $currentPage + 2);

    for ($p = $start; $p <= $end; $p++) {
        $active = $p === $currentPage ? ' active' : '';
        $html .= '<li class="page-item' . $active . '"><a class="page-link" href="' . e($buildUrl($p)) . '">' . $p . '</a></li>';
    }

    $nextDisabled = $currentPage >= $totalPages ? ' disabled' : '';
    $html .= '<li class="page-item' . $nextDisabled . '"><a class="page-link" href="' . e($buildUrl(min($totalPages, $currentPage + 1))) . '">&raquo;</a></li>';

    $html .= '</ul></nav>';
    return $html;
}