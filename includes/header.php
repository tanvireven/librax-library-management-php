<?php
$pageTitle    = $pageTitle ?? 'Dashboard';
$breadcrumbs  = $breadcrumbs ?? [];
$libraryName  = getSetting($pdo, 'library_name', 'LibraX — PSTU Central Library');
$flash        = consumeFlash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> — <?= e(APP_NAME) ?></title>

    <!-- Prevent Dark Mode Flash Before Paint -->
    <script>
        (function () {
            if (localStorage.getItem('librax_theme') === 'dark') {
                document.documentElement.setAttribute('data-theme', 'dark');
            }
        })();
    </script>

    <!-- Google Fonts: Plus Jakarta Sans & Inter -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">

    <!-- Bootstrap 5.3.9 & Bootstrap Icons 1.13.2 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.2/font/bootstrap-icons.min.css" rel="stylesheet">

    <!-- LibraX Custom SaaS Theme -->
    <link href="<?= BASE_URL ?>/assets/css/style.css" rel="stylesheet">
</head>
<body>

<div class="lx-shell">
    <?php require __DIR__ . '/sidebar.php'; ?>

    <div class="lx-main">
        <?php require __DIR__ . '/navbar.php'; ?>

        <!-- Toast Notifications Container -->
        <?php if ($flash): ?>
            <?php
            $toastColor = match ($flash['type']) {
                'success' => 'text-bg-success',
                'danger'  => 'text-bg-danger',
                'warning' => 'text-bg-warning',
                default   => 'text-bg-primary',
            };
            ?>
            <div class="toast-container position-fixed top-0 end-0 p-3 lx-no-print" style="z-index: 1090; margin-top: 64px;">
                <div class="toast lx-auto-toast align-items-center <?= $toastColor ?> border-0 shadow" role="alert" aria-live="assertive" aria-atomic="true">
                    <div class="d-flex">
                        <div class="toast-body fw-medium">
                            <?= e($flash['message']) ?>
                        </div>
                        <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <main class="lx-content">
            <?php if (!empty($breadcrumbs)): ?>
                <nav aria-label="breadcrumb" class="mb-3 lx-no-print">
                    <ol class="breadcrumb small mb-0">
                        <?php foreach ($breadcrumbs as $idx => $crumb): ?>
                            <?php $isLast = ($idx === count($breadcrumbs) - 1); ?>
                            <?php if ($isLast || empty($crumb['url'])): ?>
                                <li class="breadcrumb-item active" aria-current="page"><?= e($crumb['label']) ?></li>
                            <?php else: ?>
                                <li class="breadcrumb-item">
                                    <a href="<?= e($crumb['url']) ?>"><?= e($crumb['label']) ?></a>
                                </li>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </ol>
                </nav>
            <?php endif; ?>