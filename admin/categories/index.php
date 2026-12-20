<?php
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

$currentUser = requireRole($pdo, 'admin');
$pageTitle   = 'Book Categories';
$breadcrumbs = [
    ['label' => 'Admin', 'url' => BASE_URL . '/admin/dashboard.php'],
    ['label' => 'Categories', 'url' => ''],
];

$error = '';
$editId = isset($_GET['edit']) ? (int)$_GET['edit'] : 0;
$editCategory = null;

if ($editId > 0) {
    $stmt = $pdo->prepare('SELECT * FROM categories WHERE id = ? LIMIT 1');
    $stmt->execute([$editId]);
    $editCategory = $stmt->fetch() ?: null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        setFlash('danger', 'Invalid security token. Please refresh and try again.');
        redirect('admin/categories/index.php');
    }

    $action = $_POST['action'] ?? '';

    if (in_array($action, ['create', 'update'], true)) {
        $name        = trim($_POST['name'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $categoryId  = (int)($_POST['category_id'] ?? 0);

        if (strlen($name) < 2) {
            $error = 'Category name must be at least 2 characters.';
        } else {
            $slug = generateSlug($name);

            if ($action === 'create') {
                $dupStmt = $pdo->prepare('SELECT id FROM categories WHERE name = ? OR slug = ? LIMIT 1');
                $dupStmt->execute([$name, $slug]);
            } else {
                $dupStmt = $pdo->prepare('SELECT id FROM categories WHERE (name = ? OR slug = ?) AND id != ? LIMIT 1');
                $dupStmt->execute([$name, $slug, $categoryId]);
            }

            if ($dupStmt->fetch()) {
                $error = 'A category with this name already exists.';
            } elseif ($action === 'create') {
                $insStmt = $pdo->prepare('INSERT INTO categories (name, slug, description) VALUES (?, ?, ?)');
                $insStmt->execute([$name, $slug, $description !== '' ? $description : null]);
                $newId = (int)$pdo->lastInsertId();

                logActivity($pdo, (int)$currentUser['id'], 'CATEGORY_ADDED', "Added category \"{$name}\".", 'category', $newId);
                setFlash('success', "Category \"{$name}\" added successfully.");
                redirect('admin/categories/index.php');
            } else {
                $updStmt = $pdo->prepare('UPDATE categories SET name = ?, slug = ?, description = ? WHERE id = ?');
                $updStmt->execute([$name, $slug, $description !== '' ? $description : null, $categoryId]);

                logActivity($pdo, (int)$currentUser['id'], 'CATEGORY_UPDATED', "Updated category \"{$name}\".", 'category', $categoryId);
                setFlash('success', "Category \"{$name}\" updated successfully.");
                redirect('admin/categories/index.php');
            }
        }
    } elseif ($action === 'delete') {
        $categoryId = (int)($_POST['category_id'] ?? 0);

        $catStmt = $pdo->prepare('SELECT id, name FROM categories WHERE id = ? LIMIT 1');
        $catStmt->execute([$categoryId]);
        $cat = $catStmt->fetch();

        if (!$cat) {
            setFlash('warning', 'Category not found.');
            redirect('admin/categories/index.php');
        }

        // Protect referential integrity (matches ON DELETE RESTRICT)
        $bookCountStmt = $pdo->prepare('SELECT COUNT(*) FROM books WHERE category_id = ?');
        $bookCountStmt->execute([$categoryId]);
        $assignedBooks = (int)$bookCountStmt->fetchColumn();

        if ($assignedBooks > 0) {
            setFlash('warning', "Cannot delete \"{$cat['name']}\" because {$assignedBooks} book(s) belong to it. Reassign those books first.");
            redirect('admin/categories/index.php');
        }

        $pdo->prepare('DELETE FROM categories WHERE id = ?')->execute([$categoryId]);
        logActivity($pdo, (int)$currentUser['id'], 'CATEGORY_DELETED', "Deleted category \"{$cat['name']}\".", 'category', $categoryId);
        setFlash('success', "Category \"{$cat['name']}\" deleted.");
        redirect('admin/categories/index.php');
    }
}

// Search Filter
$search = trim($_GET['q'] ?? '');
$params = [];
$whereSql = '';

if ($search !== '') {
    $whereSql = 'WHERE c.name LIKE ? OR c.slug LIKE ? OR c.description LIKE ?';
    $like = '%' . $search . '%';
    $params = [$like, $like, $like];
}

$stmt = $pdo->prepare(
    "SELECT c.*, COUNT(b.id) AS book_count, COALESCE(SUM(b.total_copies), 0) AS copy_count
     FROM categories c
     LEFT JOIN books b ON b.category_id = c.id
     {$whereSql}
     GROUP BY c.id
     ORDER BY c.name ASC"
);
$stmt->execute($params);
$categories = $stmt->fetchAll();

require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h1 class="h4 fw-bold mb-1">Book Categories</h1>
        <p class="small text-muted mb-0">Organize academic disciplines and library subjects across <?= count($categories) ?> category record(s).</p>
    </div>
    <a href="<?= BASE_URL ?>/admin/books/index.php" class="btn btn-outline-indigo btn-sm px-3">
        <i class="bi bi-journal-bookmark me-1"></i>Back to Books
    </a>
</div>

<?php if ($error !== ''): ?>
    <div class="alert alert-danger py-2 small">
        <i class="bi bi-exclamation-circle me-1"></i><?= e($error) ?>
    </div>
<?php endif; ?>

<div class="row g-4">
    <!-- Add / Edit Category Form -->
    <div class="col-lg-4">
        <div class="lx-card p-4">
            <h2 class="h6 fw-bold mb-3">
                <i class="bi <?= $editCategory ? 'bi-pencil-square' : 'bi-plus-circle' ?> text-indigo me-1"></i>
                <?= $editCategory ? 'Edit Category' : 'Add New Category' ?>
            </h2>

            <form method="POST"
                  action="<?= BASE_URL ?>/admin/categories/index.php<?= $editCategory ? '?edit=' . (int)$editCategory['id'] : '' ?>"
                  data-loading>
                <?= csrfField() ?>
                <input type="hidden" name="action" value="<?= $editCategory ? 'update' : 'create' ?>">
                <?php if ($editCategory): ?>
                    <input type="hidden" name="category_id" value="<?= (int)$editCategory['id'] ?>">
                <?php endif; ?>

                <div class="mb-3">
                    <label for="name" class="form-label small fw-semibold">Category Name *</label>
                    <input type="text" id="name" name="name" class="form-control"
                           placeholder="e.g. Data Science & AI"
                           value="<?= e($_POST['name'] ?? ($editCategory['name'] ?? '')) ?>" required>
                </div>

                <div class="mb-4">
                    <label for="description" class="form-label small fw-semibold">Description</label>
                    <textarea id="description" name="description" class="form-control" rows="3"
                              placeholder="Short summary of subjects covered..."><?= e($_POST['description'] ?? ($editCategory['description'] ?? '')) ?></textarea>
                </div>

                <div class="d-flex gap-2">
                    <button type="submit" class="btn btn-indigo flex-grow-1 fw-semibold" data-loading-text="Saving...">
                        <i class="bi bi-check2-circle me-1"></i><?= $editCategory ? 'Update' : 'Create Category' ?>
                    </button>
                    <?php if ($editCategory): ?>
                        <a href="<?= BASE_URL ?>/admin/categories/index.php" class="btn btn-outline-secondary">Cancel</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>

    <!-- Categories Table & Search -->
    <div class="col-lg-8">
        <div class="lx-card p-3 mb-3">
            <form method="GET" action="<?= BASE_URL ?>/admin/categories/index.php" class="row g-2 align-items-center">
                <div class="col-sm-8">
                    <input type="search" name="q" class="form-control form-control-sm"
                           placeholder="Search categories by name, slug, or description..."
                           value="<?= e($search) ?>">
                </div>
                <div class="col-auto d-flex gap-2">
                    <button type="submit" class="btn btn-indigo btn-sm px-3">Search</button>
                    <?php if ($search !== ''): ?>
                        <a href="<?= BASE_URL ?>/admin/categories/index.php" class="btn btn-outline-secondary btn-sm">Reset</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>

        <div class="lx-card overflow-hidden">
            <?php if (empty($categories)): ?>
                <div class="lx-empty-state">
                    <i class="bi bi-tags"></i>
                    <div class="fw-semibold">No categories found</div>
                    <small><?= $search !== '' ? 'Try a different keyword or reset the search.' : 'Add your first book category using the form.' ?></small>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover mb-0 small">
                        <thead>
                            <tr>
                                <th>Category &amp; Slug</th>
                                <th>Description</th>
                                <th>Titles / Copies</th>
                                <th class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($categories as $cat): ?>
                                <tr>
                                    <td>
                                        <div class="fw-semibold"><?= e($cat['name']) ?></div>
                                        <code class="text-muted" style="font-size: 0.72rem;"><?= e($cat['slug']) ?></code>
                                    </td>
                                    <td class="text-muted">
                                        <?= e($cat['description'] ?: '—') ?>
                                    </td>
                                    <td>
                                        <span class="badge badge-soft-indigo"><?= (int)$cat['book_count'] ?> titles</span>
                                        <span class="badge badge-soft-teal"><?= (int)$cat['copy_count'] ?> copies</span>
                                    </td>
                                    <td class="text-end">
                                        <div class="d-inline-flex gap-1">
                                            <a href="<?= BASE_URL ?>/admin/categories/index.php?edit=<?= (int)$cat['id'] ?>"
                                               class="btn btn-outline-indigo btn-sm" title="Edit Category">
                                                <i class="bi bi-pencil"></i>
                                            </a>
                                            <form method="POST"
                                                  action="<?= BASE_URL ?>/admin/categories/index.php"
                                                  data-confirm="Delete category '<?= e($cat['name']) ?>'? This action cannot be undone.">
                                                <?= csrfField() ?>
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="category_id" value="<?= (int)$cat['id'] ?>">
                                                <button type="submit" class="btn btn-outline-danger btn-sm" title="Delete Category">
                                                    <i class="bi bi-trash"></i>
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>