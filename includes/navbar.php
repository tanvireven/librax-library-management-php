<?php
// Load live overdue alerts for the topbar notification bell
$notifItems = [];
$notifCount = 0;

if (($currentUser['role'] ?? '') === 'member' && !empty($currentUser['member_id'])) {
    $notifStmt = $pdo->prepare(
        "SELECT bi.transaction_code, bi.due_date, bi.status, b.title
         FROM book_issues bi
         INNER JOIN books b ON b.id = bi.book_id
         WHERE bi.member_id = ? AND bi.status IN ('overdue', 'issued') AND bi.due_date <= DATE_ADD(CURDATE(), INTERVAL 3 DAY)
         ORDER BY bi.due_date ASC
         LIMIT 5"
    );
    $notifStmt->execute([(int)$currentUser['member_id']]);
    $notifItems = $notifStmt->fetchAll();
    $notifCount = count($notifItems);
} else {
    $notifStmt = $pdo->query(
        "SELECT bi.transaction_code, bi.due_date, b.title, u.full_name AS member_name
         FROM book_issues bi
         INNER JOIN books b ON b.id = bi.book_id
         INNER JOIN members m ON m.id = bi.member_id
         INNER JOIN users u ON u.id = m.user_id
         WHERE bi.status = 'overdue'
         ORDER BY bi.due_date ASC
         LIMIT 5"
    );
    $notifItems = $notifStmt->fetchAll();
    $notifCount = (int)$pdo->query("SELECT COUNT(*) FROM book_issues WHERE status = 'overdue'")->fetchColumn();
}

$searchPlaceholder = ($currentUser['role'] ?? '') === 'member'
    ? 'Search books by title, author, or ISBN...'
    : 'Global search: books, ISBN, members, student ID, TXN...';
?>

<header class="lx-navbar">
    <div class="d-flex align-items-center gap-3 flex-grow-1 min-w-0">
        <button type="button" id="sidebarToggleBtn" class="lx-icon-btn" aria-label="Toggle sidebar">
            <i class="bi bi-list fs-5"></i>
        </button>

        <!-- Global Live AJAX Search -->
        <div class="lx-search-wrap d-none d-sm-block">
            <i class="bi bi-search lx-search-icon"></i>
            <input type="search"
                   id="globalSearchInput"
                   class="lx-search-input"
                   placeholder="<?= e($searchPlaceholder) ?>"
                   autocomplete="off"
                   data-endpoint="<?= BASE_URL ?>/api/search.php">
            <div id="globalSearchDropdown" class="lx-search-dropdown d-none"></div>
        </div>
    </div>

    <div class="d-flex align-items-center gap-2">
        <!-- Dark Mode Toggle -->
        <button type="button" id="themeToggleBtn" class="lx-icon-btn" title="Toggle Dark Mode" aria-label="Toggle Dark Mode">
            <i id="themeToggleIcon" class="bi bi-moon-stars"></i>
        </button>

        <!-- Notifications Dropdown (Live Overdue Alerts) -->
        <div class="dropdown">
            <button type="button" class="lx-icon-btn" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Notifications">
                <i class="bi bi-bell"></i>
                <?php if ($notifCount > 0): ?>
                    <span class="lx-notif-dot"><?= $notifCount > 9 ? '9+' : $notifCount ?></span>
                <?php endif; ?>
            </button>

            <div class="dropdown-menu dropdown-menu-end p-0" style="width: 320px;">
                <div class="px-3 py-2 border-bottom d-flex justify-content-between align-items-center">
                    <span class="fw-bold small">Library Alerts</span>
                    <span class="badge <?= $notifCount > 0 ? 'badge-soft-danger' : 'badge-soft-success' ?>">
                        <?= $notifCount ?> <?= ($currentUser['role'] ?? '') === 'member' ? 'Due/Overdue' : 'Overdue' ?>
                    </span>
                </div>

                <?php if (empty($notifItems)): ?>
                    <div class="p-3 text-center small text-muted">
                        <i class="bi bi-check-circle text-teal fs-4 d-block mb-1"></i>
                        No overdue alerts right now.
                    </div>
                <?php else: ?>
                    <div class="list-group list-group-flush">
                        <?php foreach ($notifItems as $item): ?>
                            <div class="list-group-item bg-transparent border-bottom px-3 py-2 small">
                                <div class="fw-semibold text-truncate"><?= e($item['title']) ?></div>
                                <div class="text-muted" style="font-size: 0.75rem;">
                                    <?php if (!empty($item['member_name'])): ?>
                                        <?= e($item['member_name']) ?> &middot;
                                    <?php endif; ?>
                                    Due: <span class="text-danger fw-semibold"><?= e(formatDate($item['due_date'])) ?></span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- User Profile Dropdown -->
        <div class="dropdown">
            <button type="button"
                    class="btn btn-sm d-flex align-items-center gap-2 border rounded-pill py-1 ps-1 pe-3 bg-transparent"
                    style="border-color: var(--lx-border) !important; color: var(--lx-text);"
                    data-bs-toggle="dropdown" aria-expanded="false">
                <img src="<?= e(getAvatarUrl($currentUser['avatar'] ?? null, $currentUser['full_name'] ?? 'User')) ?>"
                     alt="<?= e($currentUser['full_name'] ?? 'User') ?>"
                     class="rounded-circle object-fit-cover"
                     width="30" height="30">
                <span class="d-none d-md-inline small fw-semibold text-truncate" style="max-width: 130px;">
                    <?= e($currentUser['full_name'] ?? 'User') ?>
                </span>
                <i class="bi bi-chevron-down small text-muted"></i>
            </button>

            <div class="dropdown-menu dropdown-menu-end p-2" style="min-width: 220px;">
                <div class="px-2 py-2 border-bottom mb-1">
                    <div class="fw-bold small"><?= e($currentUser['full_name'] ?? '') ?></div>
                    <div class="text-muted text-truncate" style="font-size: 0.75rem;">
                        <?= e($currentUser['email'] ?? '') ?>
                    </div>
                    <span class="badge badge-soft-indigo mt-1 text-uppercase" style="font-size: 0.65rem;">
                        <?= e($currentUser['role'] ?? '') ?>
                    </span>
                </div>

                <?php if (($currentUser['role'] ?? '') === 'member'): ?>
                    <a class="dropdown-item small py-2" href="<?= BASE_URL ?>/member/profile.php">
                        <i class="bi bi-person me-2"></i>My Profile
                    </a>
                <?php elseif (($currentUser['role'] ?? '') === 'admin'): ?>
                    <a class="dropdown-item small py-2" href="<?= BASE_URL ?>/admin/settings/index.php">
                        <i class="bi bi-sliders me-2"></i>System Settings
                    </a>
                <?php endif; ?>

                <form method="POST" action="<?= BASE_URL ?>/logout.php" class="m-0">
                    <?= csrfField() ?>
                    <button type="submit" class="dropdown-item small py-2 text-danger">
                        <i class="bi bi-box-arrow-right me-2"></i>Sign Out
                    </button>
                </form>
            </div>
        </div>
    </div>
</header>