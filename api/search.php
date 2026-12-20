<?php
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth.php';

header('Content-Type: application/json; charset=UTF-8');

$currentUser = getCurrentUser($pdo);
if (!$currentUser) {
    http_response_code(401);
    echo json_encode(['query' => '', 'results' => []]);
    exit;
}

$q = trim($_GET['q'] ?? '');
if (strlen($q) < 2) {
    echo json_encode(['query' => $q, 'results' => []]);
    exit;
}

$role = $currentUser['role'];
$like = '%' . $q . '%';
$results = [];

// 1. Search Books (All Roles)
$bookStmt = $pdo->prepare(
    "SELECT id, title, author, isbn, available_copies
     FROM books
     WHERE title LIKE ? OR author LIKE ? OR isbn LIKE ?
     ORDER BY title ASC
     LIMIT 5"
);
$bookStmt->execute([$like, $like, $like]);

foreach ($bookStmt->fetchAll() as $b) {
    $bookUrl = match ($role) {
        'admin'     => BASE_URL . '/admin/books/view.php?id=' . (int)$b['id'],
        'librarian' => BASE_URL . '/librarian/catalog.php?q=' . rawurlencode($b['isbn']),
        default     => BASE_URL . '/member/book-details.php?id=' . (int)$b['id'],
    };

    $avail = (int)$b['available_copies'];
    $results[] = [
        'title'       => $b['title'],
        'subtitle'    => $b['author'] . ' · ISBN ' . $b['isbn'] . ' · ' . ($avail > 0 ? $avail . ' avail' : 'Out'),
        'url'         => $bookUrl,
        'type_label'  => 'Book',
        'badge_class' => $avail > 0 ? 'badge-soft-indigo' : 'badge-soft-danger',
    ];
}

// 2. Search Members & Issue Transactions (Admin & Librarian Only)
if ($role === 'admin' || $role === 'librarian') {
    $memberStmt = $pdo->prepare(
        "SELECT m.id, m.member_code, m.institutional_id, m.department, u.full_name
         FROM members m
         INNER JOIN users u ON u.id = m.user_id
         WHERE u.full_name LIKE ? OR m.member_code LIKE ? OR m.institutional_id LIKE ? OR u.email LIKE ?
         ORDER BY u.full_name ASC
         LIMIT 4"
    );
    $memberStmt->execute([$like, $like, $like, $like]);

    foreach ($memberStmt->fetchAll() as $m) {
        $memberUrl = $role === 'admin'
            ? BASE_URL . '/admin/members/view.php?id=' . (int)$m['id']
            : BASE_URL . '/librarian/members.php?q=' . rawurlencode($m['member_code']);

        $results[] = [
            'title'       => $m['full_name'] . ' (' . $m['institutional_id'] . ')',
            'subtitle'    => $m['member_code'] . ' · ' . $m['department'],
            'url'         => $memberUrl,
            'type_label'  => 'Member',
            'badge_class' => 'badge-soft-teal',
        ];
    }

    $issueStmt = $pdo->prepare(
        "SELECT bi.transaction_code, bi.status, b.title, u.full_name AS member_name
         FROM book_issues bi
         INNER JOIN books b ON b.id = bi.book_id
         INNER JOIN members m ON m.id = bi.member_id
         INNER JOIN users u ON u.id = m.user_id
         WHERE bi.transaction_code LIKE ? OR b.title LIKE ? OR u.full_name LIKE ?
         ORDER BY bi.id DESC
         LIMIT 3"
    );
    $issueStmt->execute([$like, $like, $like]);

    foreach ($issueStmt->fetchAll() as $tx) {
        $txUrl = $role === 'admin'
            ? BASE_URL . '/admin/returns/index.php?q=' . rawurlencode($tx['transaction_code'])
            : BASE_URL . '/librarian/return-book.php?q=' . rawurlencode($tx['transaction_code']);

        $results[] = [
            'title'       => $tx['transaction_code'] . ' — ' . $tx['title'],
            'subtitle'    => $tx['member_name'] . ' · Status: ' . ucfirst($tx['status']),
            'url'         => $txUrl,
            'type_label'  => 'Issue',
            'badge_class' => getStatusBadgeClass($tx['status']),
        ];
    }
}

echo json_encode([
    'query'   => $q,
    'results' => $results,
], JSON_UNESCAPED_UNICODE);