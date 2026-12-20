<?php
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

$currentUser = requireRole($pdo, 'admin');
$bookId = isset($_GET['id']) ? (int)$_GET['id'] : 0;

$bookStmt = $pdo->prepare('SELECT * FROM books WHERE id = ? LIMIT 1');
$bookStmt->execute([$bookId]);
$book = $bookStmt->fetch();

if (!$book) {
    setFlash('warning', 'Book not found.');
    redirect('admin/books/index.php');
}

// Count currently issued/overdue copies so total_copies cannot drop below active loans
$activeIssuedStmt = $pdo->prepare(
    "SELECT COUNT(*) FROM book_issues WHERE book_id = ? AND status IN ('issued', 'overdue')"
);
$activeIssuedStmt->execute([$bookId]);
$activeIssued = (int)$activeIssuedStmt->fetchColumn();

$categories = $pdo->query('SELECT id, name FROM categories ORDER BY name ASC')->fetchAll();
$pageTitle  = 'Edit Book';
$breadcrumbs = [
    ['label' => 'Admin', 'url' => BASE_URL . '/admin/dashboard.php'],
    ['label' => 'Books', 'url' => BASE_URL . '/admin/books/index.php'],
    ['label' => 'Edit Book', 'url' => ''],
];

$error = '';
$form = [
    'isbn'             => $book['isbn'],
    'title'            => $book['title'],
    'author'           => $book['author'],
    'publisher'        => (string)($book['publisher'] ?? ''),
    'category_id'      => (string)$book['category_id'],
    'publication_year' => (string)($book['publication_year'] ?? ''),
    'edition'          => (string)($book['edition'] ?? ''),
    'language'         => (string)$book['language'],
    'total_copies'     => (string)$book['total_copies'],
    'shelf_location'   => $book['shelf_location'],
    'added_date'       => $book['added_date'],
    'description'      => (string)($book['description'] ?? ''),
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($form as $k => $_) {
        $form[$k] = trim($_POST[$k] ?? '');
    }

    $newTotalCopies = (int)$form['total_copies'];

    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid security token. Please refresh and try again.';
    } elseif ($form['isbn'] === '' || $form['title'] === '' || $form['author'] === '' || $form['shelf_location'] === '') {
        $error = 'ISBN, Title, Author, and Shelf/Rack Location are required.';
    } elseif ((int)$form['category_id'] <= 0) {
        $error = 'Please select a valid category.';
    } elseif ($newTotalCopies < 1) {
        $error = 'Total copies must be at least 1.';
    } elseif ($newTotalCopies < $activeIssued) {
        $error = "Total copies cannot be less than {$activeIssued}, because {$activeIssued} copy/copies are currently issued to members.";
    } else {
        // Check duplicate ISBN excluding current book
        $dupStmt = $pdo->prepare('SELECT id FROM books WHERE isbn = ? AND id != ? LIMIT 1');
        $dupStmt->execute([$form['isbn'], $bookId]);
        if ($dupStmt->fetch()) {
            $error = 'Another book already uses this ISBN.';
        } else {
            $coverFilename = $book['cover_image'];

            if (!empty($_FILES['cover_image']) && $_FILES['cover_image']['error'] !== UPLOAD_ERR_NO_FILE) {
                $upload = uploadImage($_FILES['cover_image'], 'books', 'book');
                if (!$upload['success']) {
                    $error = $upload['error'];
                } else {
                    // Remove old uploaded cover file
                    if (!empty($coverFilename)) {
                        $oldPath = ROOT_PATH . '/uploads/books/' . basename($coverFilename);
                        if (file_exists($oldPath)) {
                            @unlink($oldPath);
                        }
                    }
                    $coverFilename = $upload['filename'];
                }
            }

            if ($error === '') {
                $newAvailableCopies = $newTotalCopies - $activeIssued;
                $pubYear            = $form['publication_year'] !== '' ? (int)$form['publication_year'] : null;

                $updStmt = $pdo->prepare(
                    "UPDATE books
                     SET isbn = ?, title = ?, author = ?, publisher = ?, category_id = ?,
                         publication_year = ?, edition = ?, language = ?, description = ?,
                         cover_image = ?, total_copies = ?, available_copies = ?,
                         shelf_location = ?, added_date = ?
                     WHERE id = ?"
                );
                $updStmt->execute([
                    $form['isbn'],
                    $form['title'],
                    $form['author'],
                    $form['publisher'] !== '' ? $form['publisher'] : null,
                    (int)$form['category_id'],
                    $pubYear,
                    $form['edition'] !== '' ? $form['edition'] : null,
                    $form['language'] !== '' ? $form['language'] : 'English',
                    $form['description'] !== '' ? $form['description'] : null,
                    $coverFilename,
                    $newTotalCopies,
                    $newAvailableCopies,
                    strtoupper($form['shelf_location']),
                    $form['added_date'] !== '' ? $form['added_date'] : $book['added_date'],
                    $bookId,
                ]);

                logActivity(
                    $pdo,
                    (int)$currentUser['id'],
                    'BOOK_UPDATED',
                    "Updated book \"{$form['title']}\" (Total: {$newTotalCopies}, Available: {$newAvailableCopies}).",
                    'book',
                    $bookId
                );

                setFlash('success', "Book \"{$form['title']}\" updated successfully.");
                redirect('admin/books/view.php?id=' . $bookId);
            }
        }
    }
}

require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h4 fw-bold mb-1">Edit Book</h1>
        <p class="small text-muted mb-0">
            Currently issued copies: <strong><?= $activeIssued ?></strong> &middot;
            Available copies recalculate automatically when you adjust Total Copies.
        </p>
    </div>
    <a href="<?= BASE_URL ?>/admin/books/view.php?id=<?= $bookId ?>" class="btn btn-outline-secondary btn-sm">
        <i class="bi bi-arrow-left me-1"></i>Back to Book Details
    </a>
</div>

<?php if ($error !== ''): ?>
    <div class="alert alert-danger py-2 small">
        <i class="bi bi-exclamation-circle me-1"></i><?= e($error) ?>
    </div>
<?php endif; ?>

<div class="row g-4">
    <div class="col-lg-3">
        <div class="lx-card p-3 text-center">
            <img src="<?= e(getBookCoverUrl($book['cover_image'], $book['title'])) ?>"
                 alt="<?= e($book['title']) ?>"
                 class="img-fluid rounded border mb-2" style="max-height: 240px; object-fit: cover;">
            <div class="small fw-semibold"><?= e($book['title']) ?></div>
            <div class="small text-muted">ID #<?= (int)$book['id'] ?></div>
            <div class="mt-2">
                <span class="badge badge-soft-teal"><?= (int)$book['available_copies'] ?> available</span>
                <span class="badge badge-soft-indigo"><?= $activeIssued ?> issued</span>
            </div>
        </div>
    </div>

    <div class="col-lg-9">
        <div class="lx-card p-4">
            <form method="POST" action="<?= BASE_URL ?>/admin/books/edit.php?id=<?= $bookId ?>" enctype="multipart/form-data" data-loading>
                <?= csrfField() ?>

                <div class="row g-3">
                    <div class="col-md-4">
                        <label for="isbn" class="form-label small fw-semibold">ISBN *</label>
                        <input type="text" id="isbn" name="isbn" class="form-control" value="<?= e($form['isbn']) ?>" required>
                    </div>

                    <div class="col-md-8">
                        <label for="title" class="form-label small fw-semibold">Book Title *</label>
                        <input type="text" id="title" name="title" class="form-control" value="<?= e($form['title']) ?>" required>
                    </div>

                    <div class="col-md-6">
                        <label for="author" class="form-label small fw-semibold">Author(s) *</label>
                        <input type="text" id="author" name="author" class="form-control" value="<?= e($form['author']) ?>" required>
                    </div>

                    <div class="col-md-6">
                        <label for="publisher" class="form-label small fw-semibold">Publisher</label>
                        <input type="text" id="publisher" name="publisher" class="form-control" value="<?= e($form['publisher']) ?>">
                    </div>

                    <div class="col-md-4">
                        <label for="category_id" class="form-label small fw-semibold">Category *</label>
                        <select id="category_id" name="category_id" class="form-select" required>
                            <?php foreach ($categories as $cat): ?>
                                <option value="<?= (int)$cat['id'] ?>" <?= (int)$form['category_id'] === (int)$cat['id'] ? 'selected' : '' ?>>
                                    <?= e($cat['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-2">
                        <label for="publication_year" class="form-label small fw-semibold">Pub. Year</label>
                        <input type="number" id="publication_year" name="publication_year" class="form-control"
                               min="1450" max="<?= date('Y') + 1 ?>" value="<?= e($form['publication_year']) ?>">
                    </div>

                    <div class="col-md-3">
                        <label for="edition" class="form-label small fw-semibold">Edition</label>
                        <input type="text" id="edition" name="edition" class="form-control" value="<?= e($form['edition']) ?>">
                    </div>

                    <div class="col-md-3">
                        <label for="language" class="form-label small fw-semibold">Language</label>
                        <input type="text" id="language" name="language" class="form-control" value="<?= e($form['language']) ?>">
                    </div>

                    <div class="col-md-3">
                        <label for="total_copies" class="form-label small fw-semibold">Total Copies *</label>
                        <input type="number" id="total_copies" name="total_copies" class="form-control"
                               min="<?= max(1, $activeIssued) ?>" max="500" value="<?= e($form['total_copies']) ?>" required>
                        <div class="form-text">Min <?= max(1, $activeIssued) ?> (<?= $activeIssued ?> on loan)</div>
                    </div>

                    <div class="col-md-3">
                        <label for="shelf_location" class="form-label small fw-semibold">Shelf / Rack *</label>
                        <input type="text" id="shelf_location" name="shelf_location" class="form-control"
                               value="<?= e($form['shelf_location']) ?>" required>
                    </div>

                    <div class="col-md-3">
                        <label for="added_date" class="form-label small fw-semibold">Added Date *</label>
                        <input type="date" id="added_date" name="added_date" class="form-control"
                               value="<?= e($form['added_date']) ?>" required>
                    </div>

                    <div class="col-md-3">
                        <label for="cover_image" class="form-label small fw-semibold">Replace Cover</label>
                        <input type="file" id="cover_image" name="cover_image" class="form-control"
                               accept=".jpg,.jpeg,.png,.webp">
                    </div>

                    <div class="col-12">
                        <label for="description" class="form-label small fw-semibold">Description / Synopsis</label>
                        <textarea id="description" name="description" class="form-control" rows="4"><?= e($form['description']) ?></textarea>
                    </div>
                </div>

                <div class="mt-4 d-flex gap-2">
                    <button type="submit" class="btn btn-indigo px-4 fw-semibold" data-loading-text="Updating...">
                        <i class="bi bi-check2-circle me-1"></i>Save Changes
                    </button>
                    <a href="<?= BASE_URL ?>/admin/books/index.php" class="btn btn-outline-secondary">Cancel</a>
                </div>
            </form>
        </div>
    </div>
</div>

<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>