<?php
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth.php';

$currentUser = requireRole($pdo, 'member');
$pageTitle   = 'Browse Book Catalog';
$breadcrumbs = [
    ['label' => 'Member Portal', 'url' => BASE_URL . '/member/dashboard.php'],
    ['label' => 'Browse Catalog', 'url' => ''],
];

$search       = trim($_GET['q'] ?? '');
$categoryId   = isset($_GET['category']) ? (int)$_GET['category'] : 0;
$availability = trim($_GET['availability'] ?? '');
$sort         = trim($_GET['sort'] ?? 'title_asc');
$page         = max(1, (int)($_GET['page'] ?? 1));
$perPage      = 8;

$categories = $pdo->query('SELECT id, name FROM categories ORDER BY name ASC')->fetchAll();

$where = [];
$params = [];

if ($search !== '') {
    $where[] = '(b.title LIKE ? OR b.author LIKE ? OR b.isbn LIKE ? OR b.description LIKE ?)';
    $like = '%' . $search . '%';
    array_push($params, $like, $like, $like, $like);
}
if ($categoryId > 0) {
    $where[] = 'b.category_id = ?';
    $params[] = $categoryId;
}
if ($availability === 'available') {
    $where[] = 'b.available_copies > 0';
} elseif ($availability === 'unavailable') {
    $where[] = 'b.available_copies = 0';
} else {
    $availability = '';
}

$whereSql = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';

$orderBy = match ($sort) {
    'newest'    => 'b.added_date DESC, b.id DESC',
    'year_desc' => 'b.publication_year DESC, b.title ASC',
    'avail'     => 'b.available_copies DESC, b.title ASC',
    default     => 'b.title ASC',
};

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM books b {$whereSql}");
$countStmt->execute($params);
$totalRows  = (int)$countStmt->fetchColumn();
$totalPages = max(1, (int)ceil($totalRows / $perPage));
$page       = min($page, $totalPages);
$offset     = ($page - 1) * $perPage;

$stmt = $pdo->prepare(
    "SELECT b.*, c.name AS category_name
     FROM books b
     INNER JOIN categories c ON c.id = b.category_id
     {$whereSql}
     ORDER BY {$orderBy}
     LIMIT {$perPage} OFFSET {$offset}"
);
$stmt->execute($params);
$books = $stmt->fetchAll();

$queryParams = array_filter([
    'q'            => $search,
    'category'     => $categoryId ?: null,
    'availability' => $availability,
    'sort'         => $sort !== 'title_asc' ? $sort : null,
]);

require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h1 class="h4 fw-bold mb-1">University Book Catalog</h1>
        <p class="small text-muted mb-0">Explore <?= number_format($totalRows) ?> book(s) and check real-time shelf availability.</p>
    </div>
</div>

<!-- Search & Filter Bar -->
<div class="lx-card p-3 mb-4">
    <form method="GET" action="<?= BASE_URL ?>/member/catalog.php" class="row g-2 align-items-center">
        <div class="col-md-4">
            <input type="search" name="q" class="form-control form-control-sm"
                   placeholder="Search by title, author, or ISBN..." value="<?= e($search) ?>">
        </div>
        <div class="col-sm-6 col-md-3">
            <select name="category" class="form-select form-select-sm">
                <option value="">All Categories</option>
                <?php foreach ($categories as $cat): ?>
                    <option value="<?= (int)$cat['id'] ?>" <?= $categoryId === (int)$cat['id'] ? 'selected' : '' ?>>
                        <?= e($cat['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-sm-6 col-md-2">
            <select name="availability" class="form-select form-select-sm">
                <option value="">Any Availability</option>
                <option value="available" <?= $availability === 'available' ? 'selected' : '' ?>>Available Now</option>
                <option value="unavailable" <?= $availability === 'unavailable' ? 'selected' : '' ?>>Currently Out</option>
            </select>
        </div>
        <div class="col-sm-6 col-md-2">
            <select name="sort" class="form-select form-select-sm">
                <option value="title_asc" <?= $sort === 'title_asc' ? 'selected' : '' ?>>Title (A–Z)</option>
                <option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>Newest Arrivals</option>
                <option value="avail" <?= $sort === 'avail' ? 'selected' : '' ?>>Most Available</option>
                <option value="year_desc" <?= $sort === 'year_desc' ? 'selected' : '' ?>>Latest Edition Year</option>
            </select>
        </div>
        <div class="col-sm-6 col-md-1 d-grid">
            <button type="submit" class="btn btn-indigo btn-sm">Go</button>
        </div>
        <?php if (!empty($queryParams)): ?>
            <div class="col-12 pt-1">
                <a href="<?= BASE_URL ?>/member/catalog.php" class="small text-decoration-none text-muted">
                    <i class="bi bi-x-circle me-1"></i>Reset filters
                </a>
            </div>
        <?php endif; ?>
    </form>
</div>

<?php if (empty($books)): ?>
    <div class="lx-card">
        <div class="lx-empty-state">
            <i class="bi bi-journal-x"></i>
            <div class="fw-semibold">No books found</div>
            <small>Try a broader keyword or switch to All Categories.</small>
        </div>
    </div>
<?php else: ?>
    <div class="row g-3 mb-4">
        <?php foreach ($books as $book): ?>
            <?php $avail = (int)$book['available_copies']; ?>
            <div class="col-sm-6 col-lg-3">
                <div class="lx-card h-100 overflow-hidden d-flex flex-column">
                    <a href="<?= BASE_URL ?>/member/book-details.php?id=<?= (int)$book['id'] ?>">
                        <img src="<?= e(getBookCoverUrl($book['cover_image'], $book['title'])) ?>"
                             alt="<?= e($book['title']) ?>"
                             class="w-100 object-fit-cover" style="height: 185px;">
                    </a>
                    <div class="p-3 d-flex flex-column flex-grow-1">
                        <span class="badge badge-soft-teal align-self-start mb-2"><?= e($book['category_name']) ?></span>
                        <a href="<?= BASE_URL ?>/member/book-details.php?id=<?= (int)$book['id'] ?>"
                           class="fw-bold small text-decoration-none mb-1" style="color: var(--lx-text);">
                            <?= e($book['title']) ?>
                        </a>
                        <div class="text-muted small mb-2"><?= e($book['author']) ?></div>
                        <div class="text-muted mb-3" style="font-size: 0.74rem;">
                            <i class="bi bi-geo-alt me-1"></i>Shelf: <strong><?= e($book['shelf_location']) ?></strong>
                        </div>
                        <div class="mt-auto d-flex justify-content-between align-items-center">
                            <span class="badge <?= $avail > 0 ? 'badge-soft-success' : 'badge-soft-danger' ?>">
                                <?= $avail > 0 ? $avail . ' Available' : 'Checked Out' ?>
                            </span>
                            <a href="<?= BASE_URL ?>/member/book-details.php?id=<?= (int)$book['id'] ?>"
                               class="btn btn-sm btn-outline-indigo">View</a>
                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <?php if ($totalPages > 1): ?>
        <div class="d-flex justify-content-between align-items-center">
            <small class="text-muted">Page <?= $page ?> of <?= $totalPages ?></small>
            <?= renderPagination($page, $totalPages, $queryParams) ?>
        </div>
    <?php endif; ?>
<?php endif; ?>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>