<?php
// ============================================================================
// LibraX - ACID Transactional Engine for Book Issue, Return & Fine Payments
// ============================================================================

/**
 * Issue a book to an active member inside an InnoDB transaction.
 * Enforces: active member, max borrow limit, no duplicate active loan, available copy > 0.
 */
function issueBookTransaction(
    PDO $pdo,
    int $memberId,
    int $bookId,
    int $staffUserId,
    string $issueDate,
    string $customDueDate = '',
    string $remarks = ''
): array {
    if ($memberId <= 0 || $bookId <= 0) {
        return ['success' => false, 'error' => 'Please select both a registered member and a book.'];
    }

    $issueDt = DateTimeImmutable::createFromFormat('Y-m-d',$issueDate);
    if (!$issueDt || $issueDt->format('Y-m-d') !==$issueDate) {
        return ['success' => false, 'error' => 'Please enter a valid issue date.'];
    }

    $maxBorrowLimit = max(1, (int)getSetting($pdo, 'max_borrow_limit', '3'));
    $durationDays   = max(1, (int)getSetting($pdo, 'borrow_duration_days', '14'));

    if ($customDueDate !== '') {
        $dueDt = DateTimeImmutable::createFromFormat('Y-m-d',$customDueDate);
        if (!$dueDt || $dueDt->format('Y-m-d') !==$customDueDate) {
            return ['success' => false, 'error' => 'Please enter a valid due date.'];
        }
        if ($dueDt <$issueDt) {
            return ['success' => false, 'error' => 'Due date cannot be earlier than the issue date.'];
        }
        $dueDate =$dueDt->format('Y-m-d');
    } else {
        $dueDate = $issueDt->modify("+{$durationDays} days")->format('Y-m-d');
    }

    try {
        $pdo->beginTransaction();

        // 1. Lock member record and validate active membership & user status
        $memStmt =$pdo->prepare(
            "SELECT m.id, m.member_code, m.institutional_id, m.membership_status,
                    u.full_name, u.status AS user_status
             FROM members m
             INNER JOIN users u ON u.id = m.user_id
             WHERE m.id = ?
             FOR UPDATE"
        );
        $memStmt->execute([$memberId]);
        $member =$memStmt->fetch();

        if (!$member) {$pdo->rollBack();
            return ['success' => false, 'error' => 'Selected member record does not exist.'];
        }

        if ($member['membership_status'] !== 'active' || $member['user_status'] !== 'active') {$pdo->rollBack();
            return [
                'success' => false,
                'error'   => "Cannot issue books to {$member['full_name']} ({$member['member_code']}) because their membership is inactive.",
            ];
        }

        // 2. Enforce configurable maximum borrowing limit
        $activeStmt =$pdo->prepare(
            "SELECT COUNT(*) FROM book_issues
             WHERE member_id = ? AND status IN ('issued', 'overdue')
             FOR UPDATE"
        );
        $activeStmt->execute([$memberId]);
        $activeCount = (int)$activeStmt->fetchColumn();

        if ($activeCount >= $maxBorrowLimit) {$pdo->rollBack();
            return [
                'success' => false,
                'error'   => "{$member['full_name']} already holds {$activeCount} active book(s). Maximum limit is {$maxBorrowLimit}.",
            ];
        }

        // 3. Prevent issuing a duplicate copy of the exact same title to the same member
        $dupStmt =$pdo->prepare(
            "SELECT transaction_code FROM book_issues
             WHERE member_id = ? AND book_id = ? AND status IN ('issued', 'overdue')
             LIMIT 1"
        );
        $dupStmt->execute([$memberId,$bookId]);
        $dupTxn =$dupStmt->fetchColumn();

        if ($dupTxn) {$pdo->rollBack();
            return [
                'success' => false,
                'error'   => "Duplicate loan blocked: {$member['full_name']} already has an active copy of this book ({$dupTxn}).",
            ];
        }

        // 4. Lock book inventory row and verify available copy count
        $bookStmt =$pdo->prepare(
            'SELECT id, title, isbn, total_copies, available_copies FROM books WHERE id = ? FOR UPDATE'
        );
        $bookStmt->execute([$bookId]);
        $book =$bookStmt->fetch();

        if (!$book) {$pdo->rollBack();
            return ['success' => false, 'error' => 'Selected book was not found in the catalog.'];
        }

        if ((int)$book['available_copies'] <= 0) {$pdo->rollBack();
            return [
                'success' => false,
                'error'   => "\"{$book['title']}\" currently has 0 available copies and cannot be issued.",
            ];
        }

        // 5. Create circulation transaction and decrement available_copies atomically
        $txnCode = generateUniqueCode($pdo, 'book_issues', 'transaction_code', 'TXN');
        $initialStatus = ($dueDate < date('Y-m-d')) ? 'overdue' : 'issued';

        $insStmt =$pdo->prepare(
            "INSERT INTO book_issues
             (transaction_code, member_id, book_id, issued_by, issue_date, due_date, status, remarks)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
        );
        $insStmt->execute([$txnCode,
            $memberId,$bookId,
            $staffUserId,$issueDate,
            $dueDate,$initialStatus,
            $remarks !== '' ? substr($remarks, 0, 255) : null,
        ]);
        $issueId = (int)$pdo->lastInsertId();

        $updBook =$pdo->prepare(
            'UPDATE books SET available_copies = available_copies - 1 WHERE id = ? AND available_copies > 0'
        );
        $updBook->execute([$bookId]);

        if ($updBook->rowCount() !== 1) {$pdo->rollBack();
            return ['success' => false, 'error' => 'Inventory changed concurrently. Please try again.'];
        }

        $pdo->commit();

        logActivity(
            $pdo,$staffUserId,
            'BOOK_ISSUED',
            "Issued \"{$book['title']}\" ({$txnCode}) to {$member['full_name']} ({$member['member_code']}), due {$dueDate}.",
            'issue',
            $issueId
        );

        return [
            'success'          => true,
            'issue_id'         => $issueId,
            'transaction_code' => $txnCode,
            'book_title'       => $book['title'],
            'member_name'      => $member['full_name'],
            'member_code'      => $member['member_code'],
            'issue_date'       => $issueDate,
            'due_date'         => $dueDate,
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {$pdo->rollBack();
        }
        return ['success' => false, 'error' => 'Transaction failed while issuing book. Please try again.'];
    }
}

/**
 * Process a book return inside an InnoDB transaction.
 * Atomically updates issue status, increments available_copies, and records any overdue fine.
 */
function returnBookTransaction(
    PDO $pdo,
    int $issueId,
    int $staffUserId,
    string $returnDate,
    string $remarks = ''
): array {
    if ($issueId <= 0) {
        return ['success' => false, 'error' => 'Invalid issue transaction ID.'];
    }

    $retDt = DateTimeImmutable::createFromFormat('Y-m-d',$returnDate);
    if (!$retDt || $retDt->format('Y-m-d') !==$returnDate) {
        return ['success' => false, 'error' => 'Please enter a valid return date.'];
    }

    $dailyFineRate = max(0.0, (float)getSetting($pdo, 'daily_fine_rate', '5.00'));

    try {
        $pdo->beginTransaction();

        // 1. Lock the active book_issues record
        $stmt =$pdo->prepare(
            "SELECT bi.*, b.title AS book_title, b.isbn,
                    m.member_code, u.full_name AS member_name
             FROM book_issues bi
             INNER JOIN books b ON b.id = bi.book_id
             INNER JOIN members m ON m.id = bi.member_id
             INNER JOIN users u ON u.id = m.user_id
             WHERE bi.id = ?
             FOR UPDATE"
        );
        $stmt->execute([$issueId]);
        $issue =$stmt->fetch();

        if (!$issue) {$pdo->rollBack();
            return ['success' => false, 'error' => 'Borrowing transaction record was not found.'];
        }

        if (!in_array($issue['status'], ['issued', 'overdue'], true)) {$pdo->rollBack();
            return ['success' => false, 'error' => "Transaction {$issue['transaction_code']} has already been closed."];
        }

        $issueDt = new DateTimeImmutable($issue['issue_date']);
        if ($retDt < $issueDt) {$pdo->rollBack();
            return ['success' => false, 'error' => 'Return date cannot be earlier than the issue date (' . $issue['issue_date'] . ').'];
        }

        // 2. Calculate overdue days & applicable fine (0 if returned on or before due date)
        $dueDt = new DateTimeImmutable($issue['due_date']);$overdueDays = 0;
        if ($retDt > $dueDt) {$overdueDays = (int)$dueDt->diff($retDt)->days;
        }
        $fineAmount = round($overdueDays * $dailyFineRate, 2);

        // 3. Mark issue record returned
        $finalRemarks =$remarks !== ''
            ? substr($remarks, 0, 255)
            : ($overdueDays > 0 ? "Returned {$overdueDays} day(s) late" : 'Returned on time');

        $updIssue =$pdo->prepare(
            "UPDATE book_issues
             SET return_date = ?, returned_by = ?, status = 'returned', remarks = ?
             WHERE id = ?"
        );
        $updIssue->execute([$returnDate,$staffUserId, $finalRemarks,$issueId]);

        // 4. Restore available copy count safely (never exceeding total_copies)
        $updBook =$pdo->prepare(
            'UPDATE books
             SET available_copies = LEAST(total_copies, available_copies + 1)
             WHERE id = ?'
        );
        $updBook->execute([(int)$issue['book_id']]);

        // 5. Automatically create fine record if overdue
        $fineId = null;
        if ($overdueDays > 0 &&$fineAmount > 0) {
            $fineStmt =$pdo->prepare(
                "INSERT INTO fines
                 (issue_id, member_id, overdue_days, daily_rate, fine_amount, paid_amount, status, calculated_at)
                 VALUES (?, ?, ?, ?, ?, 0.00, 'unpaid', NOW())"
            );
            $fineStmt->execute([$issueId,
                (int)$issue['member_id'],$overdueDays,
                $dailyFineRate,$fineAmount,
            ]);
            $fineId = (int)$pdo->lastInsertId();
        }

        $pdo->commit();

        logActivity(
            $pdo,$staffUserId,
            'BOOK_RETURNED',
            "Returned \"{$issue['book_title']}\" ({$issue['transaction_code']}) from {$issue['member_name']} ({$issue['member_code']}). Overdue: {$overdueDays} day(s).",
            'issue',
            $issueId
        );

        if ($fineId !== null) {
            logActivity(
                $pdo,$staffUserId,
                'FINE_RECORDED',
                "Auto-calculated overdue fine of " . formatCurrency($fineAmount) . " ({$overdueDays}d x " . formatCurrency($dailyFineRate) . ") for {$issue['transaction_code']}.",
                'fine',
                $fineId
            );
        }

        return [
            'success'          => true,
            'transaction_code' => $issue['transaction_code'],
            'book_title'       => $issue['book_title'],
            'member_name'      => $issue['member_name'],
            'member_code'      => $issue['member_code'],
            'issue_date'       => $issue['issue_date'],
            'due_date'         => $issue['due_date'],
            'return_date'      => $returnDate,
            'overdue_days'     => $overdueDays,
            'daily_rate'       => $dailyFineRate,
            'fine_amount'      => $fineAmount,
            'fine_id'          => $fineId,
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {$pdo->rollBack();
        }
        return ['success' => false, 'error' => 'Failed to process book return. Please try again.'];
    }
}

/**
 * Record a manual academic fine payment (full or partial) inside a transaction.
 */
function recordFinePaymentTransaction(
    PDO $pdo,
    int $fineId,
    float $amountPaid,
    string $paymentMethod,
    int $staffUserId,
    string $referenceNote = ''
): array {
    $allowedMethods = ['Cash', 'Bank Deposit', 'University Slip', 'Mobile Banking (Manual)'];

    if ($fineId <= 0) {
        return ['success' => false, 'error' => 'Invalid fine record selected.'];
    }
    if ($amountPaid <= 0) {
        return ['success' => false, 'error' => 'Payment amount must be greater than zero.'];
    }
    if (!in_array($paymentMethod,$allowedMethods, true)) {
        return ['success' => false, 'error' => 'Invalid payment method selected.'];
    }

    $amountPaid = round($amountPaid, 2);

    try {
        $pdo->beginTransaction();

        $stmt =$pdo->prepare(
            "SELECT f.*, bi.transaction_code, m.member_code, u.full_name AS member_name
             FROM fines f
             INNER JOIN book_issues bi ON bi.id = f.issue_id
             INNER JOIN members m ON m.id = f.member_id
             INNER JOIN users u ON u.id = m.user_id
             WHERE f.id = ?
             FOR UPDATE"
        );
        $stmt->execute([$fineId]);
        $fine =$stmt->fetch();

        if (!$fine) {$pdo->rollBack();
            return ['success' => false, 'error' => 'Fine record not found.'];
        }

        if (!in_array($fine['status'], ['unpaid', 'partial'], true)) {$pdo->rollBack();
            return ['success' => false, 'error' => 'This fine has already been settled or waived.'];
        }

        $remaining = round((float)$fine['fine_amount'] - (float)$fine['paid_amount'], 2);
        if ($amountPaid > $remaining + 0.001) {$pdo->rollBack();
            return [
                'success' => false,
                'error'   => 'Payment amount exceeds remaining balance of ' . formatCurrency($remaining) . '.',
            ];
        }

        $receiptNumber = generateUniqueCode($pdo, 'fine_payments', 'receipt_number', 'RCP');

        $payStmt =$pdo->prepare(
            "INSERT INTO fine_payments
             (receipt_number, fine_id, member_id, received_by, amount_paid, payment_method, payment_date, reference_note)
             VALUES (?, ?, ?, ?, ?, ?, NOW(), ?)"
        );
        $payStmt->execute([
            $receiptNumber,$fineId,
            (int)$fine['member_id'],$staffUserId,
            $amountPaid,$paymentMethod,
            $referenceNote !== '' ? substr($referenceNote, 0, 255) : null,
        ]);
        $paymentId = (int)$pdo->lastInsertId();

        $newPaid   = round((float)$fine['paid_amount'] + $amountPaid, 2);$newStatus = ($newPaid >= (float)$fine['fine_amount'] - 0.001) ? 'paid' : 'partial';

        $updFine =$pdo->prepare('UPDATE fines SET paid_amount = ?, status = ? WHERE id = ?');
        $updFine->execute([$newPaid, $newStatus,$fineId]);

        $pdo->commit();

        logActivity(
            $pdo,$staffUserId,
            'FINE_PAID',
            "Recorded {$paymentMethod} payment {$receiptNumber} of " . formatCurrency($amountPaid) . " for {$fine['member_name']} ({$fine['member_code']}).",
            'fine',
            $fineId
        );

        return [
            'success'        => true,
            'payment_id'     => $paymentId,
            'receipt_number' => $receiptNumber,
            'amount_paid'    => $amountPaid,
            'new_status'     => $newStatus,
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {$pdo->rollBack();
        }
        return ['success' => false, 'error' => 'Failed to record fine payment. Please try again.'];
    }
}

/**
 * Waive an unpaid/partial fine (Admin privilege).
 */
function waiveFineTransaction(PDO $pdo, int $fineId, int$staffUserId): array
{
    try {
        $pdo->beginTransaction();

        $stmt =$pdo->prepare(
            "SELECT f.id, f.status, f.fine_amount, m.member_code, u.full_name AS member_name
             FROM fines f
             INNER JOIN members m ON m.id = f.member_id
             INNER JOIN users u ON u.id = m.user_id
             WHERE f.id = ?
             FOR UPDATE"
        );
        $stmt->execute([$fineId]);
        $fine =$stmt->fetch();

        if (!$fine || !in_array($fine['status'], ['unpaid', 'partial'], true)) {$pdo->rollBack();
            return ['success' => false, 'error' => 'Only unpaid or partial fines can be waived.'];
        }

        $pdo->prepare("UPDATE fines SET status = 'waived' WHERE id = ?")->execute([$fineId]);$pdo->commit();

        logActivity(
            $pdo,$staffUserId,
            'FINE_WAIVED',
            "Waived fine #" . $fineId . " (" . formatCurrency($fine['fine_amount']) . ") for {$fine['member_name']} ({$fine['member_code']}).",
            'fine',
            $fineId
        );

        return ['success' => true];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {$pdo->rollBack();
        }
        return ['success' => false, 'error' => 'Failed to waive fine. Please try again.'];
    }
}