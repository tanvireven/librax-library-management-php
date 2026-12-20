<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';

$currentUser = requireLogin($pdo);
$paymentId   = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($paymentId <= 0) {
    setFlash('warning', 'Invalid receipt requested.');
    redirect(getDashboardPathByRole($currentUser['role']));
}

$sql = "SELECT fp.*,
               f.overdue_days, f.daily_rate, f.fine_amount, f.paid_amount AS total_fine_paid, f.status AS fine_status,
               bi.transaction_code, bi.issue_date, bi.due_date, bi.return_date,
               b.title AS book_title, b.isbn,
               m.member_code, m.institutional_id, m.department, m.phone,
               u.full_name AS member_name, u.email AS member_email,
               staff.full_name AS received_by_name
        FROM fine_payments fp
        INNER JOIN fines f ON f.id = fp.fine_id
        INNER JOIN book_issues bi ON bi.id = f.issue_id
        INNER JOIN books b ON b.id = bi.book_id
        INNER JOIN members m ON m.id = fp.member_id
        INNER JOIN users u ON u.id = m.user_id
        INNER JOIN users staff ON staff.id = fp.received_by
        WHERE fp.id = ?";

$params = [$paymentId];

// Strict IDOR protection: Members can only view their own payment receipts
if ($currentUser['role'] === 'member') {
    $sql .= ' AND fp.member_id = ?';
    $params[] = (int)$currentUser['member_id'];
}

$sql .= ' LIMIT 1';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$receipt = $stmt->fetch();

if (!$receipt) {
    setFlash('danger', 'Payment receipt not found or access denied.');
    redirect(getDashboardPathByRole($currentUser['role']));
}

$libraryName = getSetting($pdo, 'library_name', 'LibraX — PSTU Central Library');
$uniName     = getSetting($pdo, 'university_name', 'Patuakhali Science and Technology University');
$email       = getSetting($pdo, 'contact_email', 'library@pstu.ac.bd');
$remaining   = max(0.0, round((float)$receipt['fine_amount'] - (float)$receipt['total_fine_paid'], 2));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Receipt <?= e($receipt['receipt_number']) ?> — <?= e(APP_NAME) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.2/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        body { background: #F8F7F4; color: #1E293B; font-family: system-ui, -apple-system, sans-serif; }
        .receipt-sheet {
            max-width: 720px;
            margin: 2rem auto;
            background: #FFFFFF;
            border: 1px solid #E2E8F0;
            border-radius: 14px;
            padding: 2.25rem;
            box-shadow: 0 10px 28px rgba(15, 23, 42, 0.08);
        }
        .receipt-header {
            border-bottom: 2px solid #172033;
            padding-bottom: 1.25rem;
            margin-bottom: 1.5rem;
        }
        @media print {
            body { background: #FFFFFF !important; }
            .no-print { display: none !important; }
            .receipt-sheet {
                margin: 0 !important;
                border: none !important;
                box-shadow: none !important;
                padding: 0 !important;
                max-width: 100% !important;
            }
        }
    </style>
</head>
<body>

<div class="container">
    <div class="d-flex justify-content-between align-items-center no-print mt-3" style="max-width: 720px; margin: 0 auto;">
        <a href="javascript:window.close();" onclick="if(history.length > 1){history.back(); return false;}" class="btn btn-sm btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i>Back
        </a>
        <button type="button" onclick="window.print()" class="btn btn-sm btn-primary" style="background: #4F46E5; border-color: #4F46E5;">
            <i class="bi bi-printer me-1"></i>Print / Save as PDF
        </button>
    </div>

    <div class="receipt-sheet">
        <div class="receipt-header d-flex flex-wrap justify-content-between align-items-start gap-3">
            <div>
                <div class="fw-bold fs-5" style="color: #172033;"><?= e($uniName) ?></div>
                <div class="fw-semibold" style="color: #4F46E5;"><?= e($libraryName) ?></div>
                <small class="text-muted"><?= e($email) ?></small>
            </div>
            <div class="text-md-end">
                <span class="badge text-bg-dark text-uppercase px-3 py-2 mb-1">Fine Payment Receipt</span>
                <div class="fw-bold fs-6 mt-1"><code><?= e($receipt['receipt_number']) ?></code></div>
                <small class="text-muted"><?= e(formatDate($receipt['payment_date'], 'd M Y, h:i A')) ?></small>
            </div>
        </div>

        <div class="row g-3 small mb-4">
            <div class="col-sm-6">
                <div class="text-muted text-uppercase fw-bold mb-1" style="font-size: 0.72rem;">Paid By (Member)</div>
                <div class="fw-bold fs-6"><?= e($receipt['member_name']) ?></div>
                <div>Member Code: <strong><?= e($receipt['member_code']) ?></strong></div>
                <div>Student / Emp ID: <strong><?= e($receipt['institutional_id']) ?></strong></div>
                <div class="text-muted"><?= e($receipt['department']) ?> &middot; <?= e($receipt['phone']) ?></div>
            </div>
            <div class="col-sm-6 text-sm-end">
                <div class="text-muted text-uppercase fw-bold mb-1" style="font-size: 0.72rem;">Circulation Reference</div>
                <div>Transaction: <strong style="color: #4F46E5;"><?= e($receipt['transaction_code']) ?></strong></div>
                <div>Issued: <?= e(formatDate($receipt['issue_date'])) ?></div>
                <div>Due: <?= e(formatDate($receipt['due_date'])) ?></div>
                <div>Returned: <strong><?= e(formatDate($receipt['return_date'])) ?></strong></div>
            </div>
        </div>

        <table class="table table-bordered small mb-4">
            <thead class="table-light">
                <tr>
                    <th>Book &amp; Fine Details</th>
                    <th class="text-center">Overdue</th>
                    <th class="text-end">Rate / Day</th>
                    <th class="text-end">Total Fine</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>
                        <div class="fw-semibold"><?= e($receipt['book_title']) ?></div>
                        <small class="text-muted">ISBN: <?= e($receipt['isbn']) ?></small>
                    </td>
                    <td class="text-center"><?= (int)$receipt['overdue_days'] ?> day(s)</td>
                    <td class="text-end"><?= e(formatCurrency($receipt['daily_rate'])) ?></td>
                    <td class="text-end fw-semibold"><?= e(formatCurrency($receipt['fine_amount'])) ?></td>
                </tr>
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="3" class="text-end fw-semibold">Amount Paid (This Receipt)</td>
                    <td class="text-end fw-bold fs-6" style="color: #0D9488;"><?= e(formatCurrency($receipt['amount_paid'])) ?></td>
                </tr>
                <tr>
                    <td colspan="3" class="text-end text-muted">Total Paid to Date</td>
                    <td class="text-end"><?= e(formatCurrency($receipt['total_fine_paid'])) ?></td>
                </tr>
                <tr>
                    <td colspan="3" class="text-end fw-semibold">Remaining Balance</td>
                    <td class="text-end fw-bold <?= $remaining > 0 ? 'text-danger' : 'text-success' ?>">
                        <?= e(formatCurrency($remaining)) ?> (<?= e(strtoupper($receipt['fine_status'])) ?>)
                    </td>
                </tr>
            </tfoot>
        </table>

        <div class="row g-3 small mb-5">
            <div class="col-sm-6">
                <div class="text-muted">Payment Method</div>
                <div class="fw-semibold"><?= e($receipt['payment_method']) ?></div>
            </div>
            <div class="col-sm-6">
                <div class="text-muted">Reference Note</div>
                <div><?= e($receipt['reference_note'] ?: 'Received at Central Library Circulation Counter') ?></div>
            </div>
        </div>

        <div class="row pt-4 mt-4 border-top small text-center">
            <div class="col-6">
                <div class="fw-semibold"><?= e($receipt['member_name']) ?></div>
                <div class="text-muted">Member Signature</div>
            </div>
            <div class="col-6">
                <div class="fw-semibold"><?= e($receipt['received_by_name']) ?></div>
                <div class="text-muted">Authorized Library Officer</div>
            </div>
        </div>

        <div class="text-center text-muted mt-4" style="font-size: 0.72rem;">
            Computer-generated academic library receipt via <?= e(APP_NAME) ?> LMS.
        </div>
    </div>
</div>
</body>
</html>