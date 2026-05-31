<?php

declare(strict_types=1);

$config = require __DIR__ . '/config.php';

$dsn = sprintf(
    'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
    $config['db_host'],
    $config['db_port'],
    $config['db_name']
);

if (!function_exists('ensure_table_columns')) {
    function ensure_table_columns(PDO $pdo, string $tableName, array $columnSqlByName): void
    {
        foreach ($columnSqlByName as $columnName => $columnSql) {
            $columnStmt = $pdo->query("SHOW COLUMNS FROM {$tableName} LIKE " . $pdo->quote((string) $columnName));
            if ($columnStmt->fetch(PDO::FETCH_ASSOC)) {
                continue;
            }

            $pdo->exec("ALTER TABLE {$tableName} {$columnSql}");
        }
    }
}

if (!function_exists('insert_payment_transaction')) {
    function insert_payment_transaction(PDO $pdo, array $data): void
    {
        $stmt = $pdo->prepare(
            "INSERT INTO payment_transactions (
                booking_id,
                payment_id,
                user_id,
                actor_user_id,
                actor_role,
                action_type,
                action_detail,
                amount,
                previous_status,
                new_status,
                journal_number,
                reference_number,
                created_at
            ) VALUES (
                :booking_id,
                :payment_id,
                :user_id,
                :actor_user_id,
                :actor_role,
                :action_type,
                :action_detail,
                :amount,
                :previous_status,
                :new_status,
                :journal_number,
                :reference_number,
                :created_at
            )"
        );

        $stmt->execute([
            ':booking_id' => $data['booking_id'] ?? null,
            ':payment_id' => $data['payment_id'] ?? null,
            ':user_id' => $data['user_id'] ?? null,
            ':actor_user_id' => $data['actor_user_id'] ?? null,
            ':actor_role' => $data['actor_role'] ?? null,
            ':action_type' => $data['action_type'] ?? 'unknown',
            ':action_detail' => $data['action_detail'] ?? null,
            ':amount' => isset($data['amount']) ? (float) $data['amount'] : null,
            ':previous_status' => $data['previous_status'] ?? null,
            ':new_status' => $data['new_status'] ?? null,
            ':journal_number' => $data['journal_number'] ?? null,
            ':reference_number' => $data['reference_number'] ?? null,
            ':created_at' => $data['created_at'] ?? date('Y-m-d H:i:s'),
        ]);
    }
}

try {
    $pdoOptions = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ];

    if (!empty($config['db_ssl_ca'])) {
        $pdoOptions[PDO::MYSQL_ATTR_SSL_CA] = $config['db_ssl_ca'];
    }

    $pdo = new PDO($dsn, $config['db_user'], $config['db_pass'], $pdoOptions);

    $prefixedSchemaStmt = $pdo->query("SHOW TABLES LIKE 'tblUser'");
    if ($prefixedSchemaStmt && $prefixedSchemaStmt->fetch(PDO::FETCH_NUM)) {
        return;
    }

    $hallIdColumnStmt = $pdo->query("SHOW COLUMNS FROM halls LIKE 'id'");
    $hallIdColumn = $hallIdColumnStmt->fetch(PDO::FETCH_ASSOC);
    if ($hallIdColumn && stripos((string) ($hallIdColumn['Extra'] ?? ''), 'auto_increment') === false) {
        $zeroHallCount = (int) $pdo->query('SELECT COUNT(*) FROM halls WHERE id = 0')->fetchColumn();
        if ($zeroHallCount > 0) {
            $replacementHallId = (int) $pdo->query('SELECT COALESCE(MAX(id), 0) + 1 FROM halls')->fetchColumn();
            $hallReferenceStmt = $pdo->query(
                "SELECT TABLE_NAME
                 FROM INFORMATION_SCHEMA.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE()
                   AND COLUMN_NAME = 'hall_id'"
            );

            foreach ($hallReferenceStmt->fetchAll(PDO::FETCH_COLUMN) as $hallReferenceTable) {
                $quotedHallReferenceTable = '`' . str_replace('`', '``', (string) $hallReferenceTable) . '`';
                $pdo->exec("UPDATE {$quotedHallReferenceTable} SET hall_id = {$replacementHallId} WHERE hall_id = 0");
            }

            $pdo->exec("UPDATE halls SET id = {$replacementHallId} WHERE id = 0");
        }

        $pdo->exec('ALTER TABLE halls MODIFY id INT NOT NULL AUTO_INCREMENT');
        $nextHallId = (int) $pdo->query('SELECT COALESCE(MAX(id), 0) + 1 FROM halls')->fetchColumn();
        $pdo->exec('ALTER TABLE halls AUTO_INCREMENT = ' . max(1, $nextHallId));
    }

    $bookingIdColumnStmt = $pdo->query("SHOW COLUMNS FROM bookings LIKE 'id'");
    $bookingIdColumn = $bookingIdColumnStmt->fetch(PDO::FETCH_ASSOC);
    if ($bookingIdColumn && stripos((string) ($bookingIdColumn['Extra'] ?? ''), 'auto_increment') === false) {
        $zeroBookingCount = (int) $pdo->query('SELECT COUNT(*) FROM bookings WHERE id = 0')->fetchColumn();
        if ($zeroBookingCount > 0) {
            $replacementBookingId = (int) $pdo->query('SELECT COALESCE(MAX(id), 0) + 1 FROM bookings')->fetchColumn();
            $bookingReferenceTables = [
                'reports',
                'payments',
                'payment_refunds',
                'paid_booking_records',
            ];

            foreach ($bookingReferenceTables as $bookingReferenceTable) {
                $tableExistsStmt = $pdo->query('SHOW TABLES LIKE ' . $pdo->quote($bookingReferenceTable));
                if (!$tableExistsStmt->fetch(PDO::FETCH_NUM)) {
                    continue;
                }

                $bookingIdColumnExistsStmt = $pdo->query("SHOW COLUMNS FROM {$bookingReferenceTable} LIKE 'booking_id'");
                if ($bookingIdColumnExistsStmt->fetch(PDO::FETCH_ASSOC)) {
                    $pdo->exec("UPDATE {$bookingReferenceTable} SET booking_id = {$replacementBookingId} WHERE booking_id = 0");
                }
            }

            $notificationTableExistsStmt = $pdo->query("SHOW TABLES LIKE 'notifications'");
            if ($notificationTableExistsStmt->fetch(PDO::FETCH_NUM)) {
                $notificationBookingColumnStmt = $pdo->query("SHOW COLUMNS FROM notifications LIKE 'related_booking_id'");
                if ($notificationBookingColumnStmt->fetch(PDO::FETCH_ASSOC)) {
                    $pdo->exec("UPDATE notifications SET related_booking_id = {$replacementBookingId} WHERE related_booking_id = 0");
                }
            }

            $pdo->exec("UPDATE bookings SET id = {$replacementBookingId} WHERE id = 0");
        }

        $pdo->exec('ALTER TABLE bookings MODIFY id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT');
        $nextBookingId = (int) $pdo->query('SELECT COALESCE(MAX(id), 0) + 1 FROM bookings')->fetchColumn();
        $pdo->exec('ALTER TABLE bookings AUTO_INCREMENT = ' . max(1, $nextBookingId));
    }

    $bookingStatusColumnStmt = $pdo->query("SHOW COLUMNS FROM bookings LIKE 'status'");
    $bookingStatusColumn = $bookingStatusColumnStmt->fetch(PDO::FETCH_ASSOC);
    if ($bookingStatusColumn && str_starts_with(strtolower((string) ($bookingStatusColumn['Type'] ?? '')), 'enum(')) {
        $pdo->exec("ALTER TABLE bookings MODIFY status VARCHAR(50) NOT NULL DEFAULT 'pending'");
    }

    $endDateColumnExistsStmt = $pdo->query("SHOW COLUMNS FROM bookings LIKE 'end_date'");
    $hasEndDateColumn = (bool) $endDateColumnExistsStmt->fetch();
    if (!$hasEndDateColumn) {
        $pdo->exec("ALTER TABLE bookings ADD COLUMN end_date DATE NULL AFTER event_date");
        $pdo->exec("UPDATE bookings SET end_date = event_date WHERE end_date IS NULL");
    }

    $bookingAvailabilityIndexStmt = $pdo->query("SHOW INDEX FROM bookings WHERE Key_name = 'idx_bookings_availability'");
    if (!$bookingAvailabilityIndexStmt->fetch()) {
        $pdo->exec("ALTER TABLE bookings ADD INDEX idx_bookings_availability (hall_id, event_date, event_time, status)");
    }

    $paymentAmountColumnExistsStmt = $pdo->query("SHOW COLUMNS FROM bookings LIKE 'payment_amount'");
    $hasPaymentAmountColumn = (bool) $paymentAmountColumnExistsStmt->fetch();
    if (!$hasPaymentAmountColumn) {
        $pdo->exec("ALTER TABLE bookings ADD COLUMN payment_amount DECIMAL(10,2) NULL AFTER total_price");
    }

    $gstAmountColumnExistsStmt = $pdo->query("SHOW COLUMNS FROM bookings LIKE 'gst_amount'");
    $hasGstAmountColumn = (bool) $gstAmountColumnExistsStmt->fetch();
    if (!$hasGstAmountColumn) {
        $pdo->exec("ALTER TABLE bookings ADD COLUMN gst_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER total_price");
    }

    $paymentProofColumnExistsStmt = $pdo->query("SHOW COLUMNS FROM bookings LIKE 'payment_proof_path'");
    $hasPaymentProofColumn = (bool) $paymentProofColumnExistsStmt->fetch();
    if (!$hasPaymentProofColumn) {
        $pdo->exec("ALTER TABLE bookings ADD COLUMN payment_proof_path VARCHAR(255) NULL AFTER payment_amount");
    }

    $journalNumberColumnExistsStmt = $pdo->query("SHOW COLUMNS FROM bookings LIKE 'journal_number'");
    $hasJournalNumberColumn = (bool) $journalNumberColumnExistsStmt->fetch();
    if (!$hasJournalNumberColumn) {
        $pdo->exec("ALTER TABLE bookings ADD COLUMN journal_number VARCHAR(120) NULL AFTER payment_proof_path");
    }

    $contactNameColumnExistsStmt = $pdo->query("SHOW COLUMNS FROM bookings LIKE 'contact_name'");
    $hasContactNameColumn = (bool) $contactNameColumnExistsStmt->fetch();
    if (!$hasContactNameColumn) {
        $pdo->exec("ALTER TABLE bookings ADD COLUMN contact_name VARCHAR(120) NULL AFTER journal_number");
    }

    $contactEmailColumnExistsStmt = $pdo->query("SHOW COLUMNS FROM bookings LIKE 'contact_email'");
    $hasContactEmailColumn = (bool) $contactEmailColumnExistsStmt->fetch();
    if (!$hasContactEmailColumn) {
        $pdo->exec("ALTER TABLE bookings ADD COLUMN contact_email VARCHAR(255) NULL AFTER contact_name");
    }

    $contactPhoneColumnExistsStmt = $pdo->query("SHOW COLUMNS FROM bookings LIKE 'contact_phone'");
    $hasContactPhoneColumn = (bool) $contactPhoneColumnExistsStmt->fetch();
    if (!$hasContactPhoneColumn) {
        $pdo->exec("ALTER TABLE bookings ADD COLUMN contact_phone VARCHAR(32) NULL AFTER contact_email");
    }

    $agencyNameColumnExistsStmt = $pdo->query("SHOW COLUMNS FROM bookings LIKE 'agency_name'");
    $hasAgencyNameColumn = (bool) $agencyNameColumnExistsStmt->fetch();
    if (!$hasAgencyNameColumn) {
        $pdo->exec("ALTER TABLE bookings ADD COLUMN agency_name VARCHAR(255) NULL AFTER contact_phone");
    }

    $bookingForColumnExistsStmt = $pdo->query("SHOW COLUMNS FROM bookings LIKE 'booking_for'");
    $hasBookingForColumn = (bool) $bookingForColumnExistsStmt->fetch();
    if (!$hasBookingForColumn) {
        $pdo->exec("ALTER TABLE bookings ADD COLUMN booking_for VARCHAR(32) NULL AFTER event_time");
    }

    $bookingFromOthersColumnStmt = $pdo->query("SHOW COLUMNS FROM bookings LIKE 'booking_from_others'");
    if (!(bool) $bookingFromOthersColumnStmt->fetch()) {
        $pdo->exec("ALTER TABLE bookings ADD COLUMN booking_from_others TINYINT(1) NOT NULL DEFAULT 0 AFTER booking_for");
    }

    $eventNameColumnExistsStmt = $pdo->query("SHOW COLUMNS FROM bookings LIKE 'event_name'");
    $hasEventNameColumn = (bool) $eventNameColumnExistsStmt->fetch();
    if (!$hasEventNameColumn) {
        $pdo->exec("ALTER TABLE bookings ADD COLUMN event_name VARCHAR(255) NULL AFTER booking_for");
    }

    $guestCountColumnExistsStmt = $pdo->query("SHOW COLUMNS FROM bookings LIKE 'guest_count'");
    $hasGuestCountColumn = (bool) $guestCountColumnExistsStmt->fetch();
    if (!$hasGuestCountColumn) {
        $pdo->exec("ALTER TABLE bookings ADD COLUMN guest_count INT NULL AFTER event_name");
    }

    $specialInstructionsColumnExistsStmt = $pdo->query("SHOW COLUMNS FROM bookings LIKE 'special_instructions'");
    $hasSpecialInstructionsColumn = (bool) $specialInstructionsColumnExistsStmt->fetch();
    if (!$hasSpecialInstructionsColumn) {
        $pdo->exec("ALTER TABLE bookings ADD COLUMN special_instructions TEXT NULL AFTER guest_count");
    }

    $receiptNumberColumnStmt = $pdo->query("SHOW COLUMNS FROM bookings LIKE 'receipt_number'");
    if (!(bool) $receiptNumberColumnStmt->fetch()) {
        $pdo->exec("ALTER TABLE bookings ADD COLUMN receipt_number VARCHAR(80) NULL AFTER journal_number");
        $pdo->exec("ALTER TABLE bookings ADD COLUMN receipt_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER receipt_number");
        $pdo->exec("ALTER TABLE bookings ADD COLUMN receipt_paid_at DATETIME NULL AFTER receipt_amount");
        $pdo->exec("ALTER TABLE bookings ADD COLUMN receipt_payment_method VARCHAR(50) NULL AFTER receipt_paid_at");
        $pdo->exec("ALTER TABLE bookings ADD COLUMN receipt_payer_name VARCHAR(120) NULL AFTER receipt_payment_method");
        $pdo->exec("ALTER TABLE bookings ADD COLUMN receipt_payer_email VARCHAR(255) NULL AFTER receipt_payer_name");
        $pdo->exec("ALTER TABLE bookings ADD COLUMN receipt_payer_phone VARCHAR(32) NULL AFTER receipt_payer_email");
    }

    ensure_table_columns($pdo, 'bookings', [
        'original_amount' => 'ADD COLUMN original_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER total_price',
        'gst_percentage' => 'ADD COLUMN gst_percentage DECIMAL(5,2) NOT NULL DEFAULT 0.00 AFTER original_amount',
        'subtotal_amount' => 'ADD COLUMN subtotal_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER gst_amount',
        'discount_percentage' => 'ADD COLUMN discount_percentage DECIMAL(5,2) NOT NULL DEFAULT 0.00 AFTER subtotal_amount',
        'discount_amount' => 'ADD COLUMN discount_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER discount_percentage',
        'final_amount' => 'ADD COLUMN final_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER discount_amount',
        'payment_description' => 'ADD COLUMN payment_description TEXT NULL AFTER final_amount',
        'payment_requested_at' => 'ADD COLUMN payment_requested_at DATETIME NULL AFTER payment_description',
        'admin_notes' => 'ADD COLUMN admin_notes TEXT NULL AFTER payment_requested_at',
        'admin_action' => 'ADD COLUMN admin_action VARCHAR(50) NULL AFTER admin_notes',
        'payment_sent_at' => 'ADD COLUMN payment_sent_at DATETIME NULL AFTER admin_action',
        'advance_paid_amount' => 'ADD COLUMN advance_paid_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER payment_amount',
        'remaining_balance_amount' => 'ADD COLUMN remaining_balance_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER advance_paid_amount',
        'balance_payment_status' => "ADD COLUMN balance_payment_status VARCHAR(50) NOT NULL DEFAULT 'Not Due' AFTER remaining_balance_amount",
        'balance_due_at' => 'ADD COLUMN balance_due_at DATETIME NULL AFTER balance_payment_status',
        'balance_payment_method' => 'ADD COLUMN balance_payment_method VARCHAR(50) NULL AFTER balance_due_at',
        'balance_payment_proof_path' => 'ADD COLUMN balance_payment_proof_path VARCHAR(255) NULL AFTER balance_payment_method',
        'balance_journal_number' => 'ADD COLUMN balance_journal_number VARCHAR(120) NULL AFTER balance_payment_proof_path',
        'balance_receipt_number' => 'ADD COLUMN balance_receipt_number VARCHAR(80) NULL AFTER balance_journal_number',
        'balance_paid_at' => 'ADD COLUMN balance_paid_at DATETIME NULL AFTER balance_receipt_number',
        'program_completed_at' => 'ADD COLUMN program_completed_at DATETIME NULL AFTER balance_paid_at',
        'balance_due_notified_at' => 'ADD COLUMN balance_due_notified_at DATETIME NULL AFTER program_completed_at',
        'actual_finish_time' => 'ADD COLUMN actual_finish_time DATETIME NULL AFTER program_completed_at',
        'completion_status' => 'ADD COLUMN completion_status VARCHAR(50) NULL AFTER actual_finish_time',
        'guard_remarks' => 'ADD COLUMN guard_remarks TEXT NULL AFTER completion_status',
        'finished_by' => 'ADD COLUMN finished_by INT NULL AFTER guard_remarks',
        'finished_at' => 'ADD COLUMN finished_at DATETIME NULL AFTER finished_by',
    ]);

    $pdo->exec(
        "UPDATE bookings
         SET advance_paid_amount = COALESCE(total_price, payment_amount, 0),
             payment_amount = COALESCE(total_price, payment_amount, 0),
             remaining_balance_amount = 0,
             balance_payment_status = 'Fully Paid'
         WHERE COALESCE(total_price, 0) > 0
           AND advance_paid_amount = 0
           AND remaining_balance_amount = 0
           AND (COALESCE(payment_amount, 0) > 0 OR COALESCE(payment_proof_path, '') <> '' OR COALESCE(journal_number, '') <> '')"
    );

    $genderColumnExistsStmt = $pdo->query("SHOW COLUMNS FROM users LIKE 'gender'");
    $hasGenderColumn = (bool) $genderColumnExistsStmt->fetch();
    if (!$hasGenderColumn) {
        $pdo->exec("ALTER TABLE users ADD COLUMN gender VARCHAR(50) NULL AFTER name");
    }

    $phoneColumnExistsStmt = $pdo->query("SHOW COLUMNS FROM users LIKE 'phone'");
    $hasPhoneColumn = (bool) $phoneColumnExistsStmt->fetch();
    if (!$hasPhoneColumn) {
        $pdo->exec("ALTER TABLE users ADD COLUMN phone VARCHAR(32) NULL AFTER email");
    }

    ensure_table_columns($pdo, 'users', [
        'remember_selector' => 'ADD COLUMN remember_selector VARCHAR(32) NULL AFTER password',
        'remember_token_hash' => 'ADD COLUMN remember_token_hash VARCHAR(64) NULL AFTER remember_selector',
        'remember_token_expires_at' => 'ADD COLUMN remember_token_expires_at DATETIME NULL AFTER remember_token_hash',
        'account_status' => "ADD COLUMN account_status VARCHAR(20) NOT NULL DEFAULT 'approved' AFTER role",
        'account_status_updated_at' => 'ADD COLUMN account_status_updated_at DATETIME NULL AFTER account_status',
        'account_status_updated_by' => 'ADD COLUMN account_status_updated_by INT NULL AFTER account_status_updated_at',
    ]);

    $pdo->exec(
        "UPDATE users
         SET account_status = 'approved'
         WHERE account_status IS NULL
            OR TRIM(account_status) = ''
            OR LOWER(TRIM(account_status)) NOT IN ('pending', 'approved', 'rejected')"
    );

        // add avatar_path column if missing
        $avatarColumnExistsStmt = $pdo->query("SHOW COLUMNS FROM users LIKE 'avatar_path'");
        $hasAvatarColumn = (bool) $avatarColumnExistsStmt->fetch();
        if (!$hasAvatarColumn) {
            $pdo->exec("ALTER TABLE users ADD COLUMN avatar_path VARCHAR(255) NULL AFTER phone");
        }

        // add pending email fields for confirmation flow if missing
        $pendingEmailColumnExistsStmt = $pdo->query("SHOW COLUMNS FROM users LIKE 'pending_email'");
        $hasPendingEmailColumn = (bool) $pendingEmailColumnExistsStmt->fetch();
        if (!$hasPendingEmailColumn) {
            $pdo->exec("ALTER TABLE users ADD COLUMN pending_email VARCHAR(255) NULL AFTER avatar_path");
            $pdo->exec("ALTER TABLE users ADD COLUMN pending_email_token VARCHAR(64) NULL AFTER pending_email");
            $pdo->exec("ALTER TABLE users ADD COLUMN pending_email_requested_at DATETIME NULL AFTER pending_email_token");
        }

        $passwordResetCodeColumnExistsStmt = $pdo->query("SHOW COLUMNS FROM users LIKE 'password_reset_code'");
        $hasPasswordResetCodeColumn = (bool) $passwordResetCodeColumnExistsStmt->fetch();
        if (!$hasPasswordResetCodeColumn) {
            $pdo->exec("ALTER TABLE users ADD COLUMN password_reset_code VARCHAR(10) NULL AFTER pending_email_requested_at");
        }

        $passwordResetExpiresColumnExistsStmt = $pdo->query("SHOW COLUMNS FROM users LIKE 'password_reset_expires_at'");
        $hasPasswordResetExpiresColumn = (bool) $passwordResetExpiresColumnExistsStmt->fetch();
        if (!$hasPasswordResetExpiresColumn) {
            $pdo->exec("ALTER TABLE users ADD COLUMN password_reset_expires_at DATETIME NULL AFTER password_reset_code");
        }

        $isDeletedColumnExistsStmt = $pdo->query("SHOW COLUMNS FROM users LIKE 'is_deleted'");
        $hasIsDeletedColumn = (bool) $isDeletedColumnExistsStmt->fetch();
        if (!$hasIsDeletedColumn) {
            $pdo->exec("ALTER TABLE users ADD COLUMN is_deleted TINYINT(1) NOT NULL DEFAULT 0 AFTER password_reset_expires_at");
            $pdo->exec("ALTER TABLE users ADD COLUMN deleted_at DATETIME NULL AFTER is_deleted");
        }

        ensure_table_columns($pdo, 'users', [
            'director_position' => 'ADD COLUMN director_position VARCHAR(120) NULL AFTER role',
            'director_bio' => 'ADD COLUMN director_bio TEXT NULL AFTER director_position',
            'director_status' => "ADD COLUMN director_status VARCHAR(16) NOT NULL DEFAULT 'active' AFTER director_bio",
        ]);

        try {
            $usersPrimaryKeyStmt = $pdo->query("SHOW INDEX FROM users WHERE Key_name = 'PRIMARY'");
            $hasUsersPrimaryKey = (bool) $usersPrimaryKeyStmt->fetch(PDO::FETCH_ASSOC);
            $usersIdColumnStmt = $pdo->query("SHOW COLUMNS FROM users LIKE 'id'");
            $usersIdColumn = $usersIdColumnStmt->fetch(PDO::FETCH_ASSOC) ?: [];
            $usersIdExtra = strtolower((string) ($usersIdColumn['Extra'] ?? ''));

            if (!$hasUsersPrimaryKey || !str_contains($usersIdExtra, 'auto_increment')) {
                $nextUserId = (int) ($pdo->query('SELECT COALESCE(MAX(id), 0) + 1 FROM users')->fetchColumn() ?: 1);
                $nextUserId = max(1, $nextUserId);
                $updateUserIdStmt = $pdo->prepare('UPDATE users SET id = :new_id WHERE id = :old_id AND email = :email LIMIT 1');

                $invalidUserIdRows = $pdo->query(
                    "SELECT id, email
                     FROM users
                     WHERE id < 1
                     ORDER BY created_at, email"
                );

                foreach ($invalidUserIdRows->fetchAll(PDO::FETCH_ASSOC) as $row) {
                    $updateUserIdStmt->execute([
                        ':new_id' => $nextUserId++,
                        ':old_id' => (int) $row['id'],
                        ':email' => (string) $row['email'],
                    ]);
                }

                $duplicateUserRows = $pdo->query(
                    "SELECT u.id, u.email
                     FROM users u
                     JOIN (
                         SELECT id
                         FROM users
                         WHERE id > 0
                         GROUP BY id
                         HAVING COUNT(*) > 1
                     ) duplicate_user_ids ON duplicate_user_ids.id = u.id
                     ORDER BY u.id, u.created_at, u.email"
                );

                $lastDuplicateId = null;
                foreach ($duplicateUserRows->fetchAll(PDO::FETCH_ASSOC) as $row) {
                    $duplicateId = (int) $row['id'];
                    if ($lastDuplicateId !== $duplicateId) {
                        $lastDuplicateId = $duplicateId;
                        continue;
                    }

                    $updateUserIdStmt->execute([
                        ':new_id' => $nextUserId++,
                        ':old_id' => $duplicateId,
                        ':email' => (string) $row['email'],
                    ]);
                }
            }

            if (!$hasUsersPrimaryKey) {
                $duplicateUserIdStmt = $pdo->query(
                    "SELECT COUNT(*) FROM (
                        SELECT id
                        FROM users
                        GROUP BY id
                        HAVING COUNT(*) > 1
                    ) duplicate_user_ids"
                );
                $duplicateUserIds = (int) ($duplicateUserIdStmt->fetchColumn() ?: 0);
                if ($duplicateUserIds === 0) {
                    $pdo->exec('ALTER TABLE users MODIFY id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, ADD PRIMARY KEY (id)');
                } else {
                    error_log('Users table has duplicate ids; repair duplicate user ids before adding AUTO_INCREMENT primary key.');
                }
            } elseif (!str_contains($usersIdExtra, 'auto_increment')) {
                $pdo->exec('ALTER TABLE users MODIFY id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT');
            }
        } catch (Throwable $e) {
            error_log('Users table id auto-increment check failed: ' . $e->getMessage());
        }

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS notifications (
            id INT AUTO_INCREMENT PRIMARY KEY,
            recipient_user_id INT NULL,
            recipient_role VARCHAR(64) NULL,
            title VARCHAR(180) NOT NULL,
            message TEXT NOT NULL,
            link_url VARCHAR(255) NULL,
            is_read TINYINT(1) NOT NULL DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_notifications_user_read (recipient_user_id, is_read),
            INDEX idx_notifications_role_read (recipient_role, is_read),
            INDEX idx_notifications_created_at (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    // Create refunds audit table
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS payment_refunds (
            id INT AUTO_INCREMENT PRIMARY KEY,
            booking_id INT NOT NULL,
            refunded_by_user_id INT NOT NULL,
            refunded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            journal_number VARCHAR(120) NULL,
            note TEXT NULL,
            previous_status VARCHAR(64) NULL,
            INDEX idx_payment_refunds_booking (booking_id),
            INDEX idx_payment_refunds_user (refunded_by_user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    // Create reports table for booking reports
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS reports (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            booking_id INT NOT NULL,
            hall_name VARCHAR(255) NOT NULL,
            booking_date DATE NOT NULL,
            booking_time VARCHAR(100) NOT NULL,
            payment_status VARCHAR(50) NOT NULL DEFAULT 'Pending Payment',
            booking_status VARCHAR(50) NOT NULL DEFAULT 'Pending',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_reports_booking (booking_id),
            INDEX idx_reports_user (user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    // Create payments table for accountant view
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS payments (
            id INT AUTO_INCREMENT PRIMARY KEY,
            booking_id INT NOT NULL,
            user_id INT NOT NULL,
            amount DECIMAL(10,2) NOT NULL DEFAULT 0,
            payment_amount DECIMAL(10,2) NULL,
            gst_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            journal_number VARCHAR(120) NULL,
            payment_proof_path VARCHAR(255) NULL,
            method VARCHAR(50) NULL,
            payment_status VARCHAR(50) NOT NULL DEFAULT 'Pending Payment',
            booking_status VARCHAR(50) NOT NULL DEFAULT 'pending',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_payments_booking (booking_id),
            INDEX idx_payments_user (user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    // Create payment transaction audit table
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS payment_transactions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            booking_id INT NULL,
            payment_id INT NULL,
            user_id INT NULL,
            actor_user_id INT NULL,
            actor_role VARCHAR(64) NULL,
            action_type VARCHAR(64) NOT NULL,
            action_detail TEXT NULL,
            amount DECIMAL(10,2) NULL,
            previous_status VARCHAR(50) NULL,
            new_status VARCHAR(50) NULL,
            journal_number VARCHAR(120) NULL,
            reference_number VARCHAR(120) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_payment_transactions_booking (booking_id),
            INDEX idx_payment_transactions_payment (payment_id),
            INDEX idx_payment_transactions_actor (actor_user_id),
            INDEX idx_payment_transactions_date (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    $paymentsUserIdColumnStmt = $pdo->query("SHOW COLUMNS FROM payments LIKE 'user_id'");
    if (!(bool) $paymentsUserIdColumnStmt->fetch()) {
        $pdo->exec("ALTER TABLE payments ADD COLUMN user_id INT NOT NULL AFTER booking_id");
    }

    $paymentsAmountColumnStmt = $pdo->query("SHOW COLUMNS FROM payments LIKE 'amount'");
    if (!(bool) $paymentsAmountColumnStmt->fetch()) {
        $pdo->exec("ALTER TABLE payments ADD COLUMN amount DECIMAL(10,2) NOT NULL DEFAULT 0 AFTER user_id");
    }

    $paymentsPaymentAmountColumnStmt = $pdo->query("SHOW COLUMNS FROM payments LIKE 'payment_amount'");
    if (!(bool) $paymentsPaymentAmountColumnStmt->fetch()) {
        $pdo->exec("ALTER TABLE payments ADD COLUMN payment_amount DECIMAL(10,2) NULL AFTER amount");
    }

    $paymentsGstAmountColumnStmt = $pdo->query("SHOW COLUMNS FROM payments LIKE 'gst_amount'");
    if (!(bool) $paymentsGstAmountColumnStmt->fetch()) {
        $pdo->exec("ALTER TABLE payments ADD COLUMN gst_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER payment_amount");
    }

    $paymentsJournalColumnStmt = $pdo->query("SHOW COLUMNS FROM payments LIKE 'journal_number'");
    if (!(bool) $paymentsJournalColumnStmt->fetch()) {
        $pdo->exec("ALTER TABLE payments ADD COLUMN journal_number VARCHAR(120) NULL AFTER payment_amount");
    }

    $paymentsReceiptColumnStmt = $pdo->query("SHOW COLUMNS FROM payments LIKE 'receipt_number'");
    if (!(bool) $paymentsReceiptColumnStmt->fetch()) {
        $pdo->exec("ALTER TABLE payments ADD COLUMN receipt_number VARCHAR(80) NULL AFTER journal_number");
        $pdo->exec("ALTER TABLE payments ADD COLUMN receipt_paid_at DATETIME NULL AFTER receipt_number");
        $pdo->exec("ALTER TABLE payments ADD COLUMN payer_name VARCHAR(120) NULL AFTER receipt_paid_at");
        $pdo->exec("ALTER TABLE payments ADD COLUMN payer_email VARCHAR(255) NULL AFTER payer_name");
        $pdo->exec("ALTER TABLE payments ADD COLUMN payer_phone VARCHAR(32) NULL AFTER payer_email");
    }

    $paymentsProofColumnStmt = $pdo->query("SHOW COLUMNS FROM payments LIKE 'payment_proof_path'");
    if (!(bool) $paymentsProofColumnStmt->fetch()) {
        $pdo->exec("ALTER TABLE payments ADD COLUMN payment_proof_path VARCHAR(255) NULL AFTER journal_number");
    }

    $paymentsStatusDateIndexStmt = $pdo->query("SHOW INDEX FROM payments WHERE Key_name = 'idx_payments_status_date'");
    if (!$paymentsStatusDateIndexStmt->fetch()) {
        $pdo->exec("ALTER TABLE payments ADD INDEX idx_payments_status_date (payment_status, receipt_paid_at)");
    }

    $paymentsMethodColumnStmt = $pdo->query("SHOW COLUMNS FROM payments LIKE 'method'");
    if (!(bool) $paymentsMethodColumnStmt->fetch()) {
        $pdo->exec("ALTER TABLE payments ADD COLUMN method VARCHAR(50) NULL AFTER payment_proof_path");
    }

    $paymentsStatusColumnStmt = $pdo->query("SHOW COLUMNS FROM payments LIKE 'payment_status'");
    $paymentsStatusColumn = $paymentsStatusColumnStmt->fetch(PDO::FETCH_ASSOC);
    if (!$paymentsStatusColumn) {
        $pdo->exec("ALTER TABLE payments ADD COLUMN payment_status VARCHAR(50) NOT NULL DEFAULT 'Pending Payment' AFTER method");
    } elseif (str_starts_with(strtolower((string) ($paymentsStatusColumn['Type'] ?? '')), 'enum(')) {
        $pdo->exec("ALTER TABLE payments MODIFY payment_status VARCHAR(50) NOT NULL DEFAULT 'Pending Payment'");
    }

    $pdo->exec(
        "UPDATE payments
         SET payment_status = CASE
            WHEN LOWER(TRIM(booking_status)) IN ('pending_admin_approval', 'payment_confirmed', 'paid', 'approved') THEN 'Payment Approved'
            WHEN LOWER(TRIM(booking_status)) = 'refunded' THEN 'Refunded'
            WHEN LOWER(TRIM(booking_status)) IN ('cancelled', 'canceled', 'rejected') THEN 'Cancelled'
            ELSE 'Pending Payment'
         END
         WHERE TRIM(COALESCE(payment_status, '')) = ''
            OR LOWER(TRIM(payment_status)) IN ('pending', 'confirmed', 'paid')"
    );

    $paymentsBookingStatusColumnStmt = $pdo->query("SHOW COLUMNS FROM payments LIKE 'booking_status'");
    if (!(bool) $paymentsBookingStatusColumnStmt->fetch()) {
        $pdo->exec("ALTER TABLE payments ADD COLUMN booking_status VARCHAR(50) NOT NULL DEFAULT 'pending' AFTER payment_status");
    }

    $paymentsCreatedAtColumnStmt = $pdo->query("SHOW COLUMNS FROM payments LIKE 'created_at'");
    if (!(bool) $paymentsCreatedAtColumnStmt->fetch()) {
        $pdo->exec("ALTER TABLE payments ADD COLUMN created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP AFTER booking_status");
    }

    $paymentsUpdatedAtColumnStmt = $pdo->query("SHOW COLUMNS FROM payments LIKE 'updated_at'");
    if (!(bool) $paymentsUpdatedAtColumnStmt->fetch()) {
        $pdo->exec("ALTER TABLE payments ADD COLUMN updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER created_at");
    }

    $paymentsIndexStmt = $pdo->query("SHOW INDEX FROM payments WHERE Key_name = 'uq_payments_booking'");
    if (!$paymentsIndexStmt->fetch()) {
        $duplicatePaymentsStmt = $pdo->query(
            "SELECT booking_id, MAX(id) AS keep_id
             FROM payments
             GROUP BY booking_id
             HAVING COUNT(*) > 1"
        );

        foreach ($duplicatePaymentsStmt->fetchAll(PDO::FETCH_ASSOC) as $duplicate) {
            $stmt = $pdo->prepare("DELETE FROM payments WHERE booking_id = :booking_id AND id <> :keep_id");
            $stmt->execute([
                ':booking_id' => $duplicate['booking_id'],
                ':keep_id' => $duplicate['keep_id'],
            ]);
        }

        $pdo->exec("ALTER TABLE payments ADD UNIQUE KEY uq_payments_booking (booking_id)");
    }

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS final_vouchers (
            id INT AUTO_INCREMENT PRIMARY KEY,
            booking_id INT NOT NULL,
            voucher_number VARCHAR(80) NOT NULL,
            voucher_date DATE NULL,
            account_name VARCHAR(255) NULL,
            particulars TEXT NULL,
            amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            amount_words VARCHAR(255) NULL,
            payment_reference VARCHAR(120) NULL,
            prepared_by VARCHAR(120) NULL,
            authorised_by VARCHAR(120) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_final_vouchers_booking (booking_id),
            INDEX idx_final_vouchers_number (voucher_number)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );
    ensure_table_columns($pdo, 'final_vouchers', [
        'voucher_number' => 'ADD COLUMN voucher_number VARCHAR(80) NOT NULL AFTER booking_id',
        'voucher_date' => 'ADD COLUMN voucher_date DATE NULL AFTER voucher_number',
        'account_name' => 'ADD COLUMN account_name VARCHAR(255) NULL AFTER voucher_date',
        'particulars' => 'ADD COLUMN particulars TEXT NULL AFTER account_name',
        'amount' => 'ADD COLUMN amount DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER particulars',
        'amount_words' => 'ADD COLUMN amount_words VARCHAR(255) NULL AFTER amount',
        'payment_reference' => 'ADD COLUMN payment_reference VARCHAR(120) NULL AFTER amount_words',
        'prepared_by' => 'ADD COLUMN prepared_by VARCHAR(120) NULL AFTER payment_reference',
        'authorised_by' => 'ADD COLUMN authorised_by VARCHAR(120) NULL AFTER prepared_by',
        'created_at' => 'ADD COLUMN created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP AFTER authorised_by',
        'updated_at' => 'ADD COLUMN updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER created_at',
    ]);

    // Store monthly financial report snapshots used by the financial analysis page.
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS financial_reports (
            id INT AUTO_INCREMENT PRIMARY KEY,
            report_year INT NOT NULL,
            report_month TINYINT NOT NULL,
            revenue DECIMAL(14,2) NOT NULL DEFAULT 0.00,
            expenses DECIMAL(14,2) NOT NULL DEFAULT 0.00,
            gross_profit DECIMAL(14,2) NOT NULL DEFAULT 0.00,
            ebit DECIMAL(14,2) NOT NULL DEFAULT 0.00,
            tax DECIMAL(14,2) NOT NULL DEFAULT 0.00,
            net_profit DECIMAL(14,2) NOT NULL DEFAULT 0.00,
            margin_percent DECIMAL(8,2) NOT NULL DEFAULT 0.00,
            payment_count INT NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_financial_reports_period (report_year, report_month),
            INDEX idx_financial_reports_year (report_year)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );
    ensure_table_columns($pdo, 'financial_reports', [
        'payment_count' => 'ADD COLUMN payment_count INT NOT NULL DEFAULT 0 AFTER margin_percent',
    ]);

    $bookingPaymentBucketSchema = "
            id INT AUTO_INCREMENT PRIMARY KEY,
            booking_id INT NOT NULL,
            user_id INT NOT NULL,
            hall_id INT NULL,
            hall_name VARCHAR(255) NULL,
            event_date DATE NOT NULL,
            end_date DATE NULL,
            event_time VARCHAR(100) NULL,
            booking_for VARCHAR(32) NULL,
            booking_from_others TINYINT(1) NOT NULL DEFAULT 0,
            event_name VARCHAR(255) NULL,
            contact_name VARCHAR(120) NULL,
            contact_email VARCHAR(255) NULL,
            contact_phone VARCHAR(32) NULL,
            agency_name VARCHAR(255) NULL,
            total_price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            gst_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            payment_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            payment_status VARCHAR(50) NOT NULL DEFAULT 'Pending Payment',
            booking_status VARCHAR(50) NOT NULL DEFAULT 'pending',
            journal_number VARCHAR(120) NULL,
            receipt_number VARCHAR(80) NULL,
            receipt_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            receipt_paid_at DATETIME NULL,
            receipt_payment_method VARCHAR(50) NULL,
            receipt_payer_name VARCHAR(120) NULL,
            receipt_payer_email VARCHAR(255) NULL,
            receipt_payer_phone VARCHAR(32) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_paid_bucket_booking (booking_id),
            INDEX idx_paid_bucket_user (user_id),
            INDEX idx_paid_bucket_hall_date (hall_id, event_date)
        ";

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS paid_booking_records (
            {$bookingPaymentBucketSchema}
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    $bookingBucketColumnMigrations = [
        'hall_id' => 'ADD COLUMN hall_id INT NULL AFTER user_id',
        'hall_name' => 'ADD COLUMN hall_name VARCHAR(255) NULL AFTER hall_id',
        'end_date' => 'ADD COLUMN end_date DATE NULL AFTER event_date',
        'event_time' => 'ADD COLUMN event_time VARCHAR(100) NULL AFTER end_date',
        'booking_for' => 'ADD COLUMN booking_for VARCHAR(32) NULL AFTER event_time',
        'booking_from_others' => 'ADD COLUMN booking_from_others TINYINT(1) NOT NULL DEFAULT 0 AFTER booking_for',
        'event_name' => 'ADD COLUMN event_name VARCHAR(255) NULL AFTER booking_from_others',
        'contact_name' => 'ADD COLUMN contact_name VARCHAR(120) NULL AFTER event_name',
        'contact_email' => 'ADD COLUMN contact_email VARCHAR(255) NULL AFTER contact_name',
        'contact_phone' => 'ADD COLUMN contact_phone VARCHAR(32) NULL AFTER contact_email',
        'agency_name' => 'ADD COLUMN agency_name VARCHAR(255) NULL AFTER contact_phone',
        'total_price' => 'ADD COLUMN total_price DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER agency_name',
        'gst_amount' => 'ADD COLUMN gst_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER total_price',
        'payment_amount' => 'ADD COLUMN payment_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER gst_amount',
        'payment_status' => "ADD COLUMN payment_status VARCHAR(50) NOT NULL DEFAULT 'Pending Payment' AFTER payment_amount",
        'booking_status' => "ADD COLUMN booking_status VARCHAR(50) NOT NULL DEFAULT 'pending' AFTER payment_status",
        'journal_number' => 'ADD COLUMN journal_number VARCHAR(120) NULL AFTER booking_status',
        'receipt_number' => 'ADD COLUMN receipt_number VARCHAR(80) NULL AFTER journal_number',
        'receipt_amount' => 'ADD COLUMN receipt_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER receipt_number',
        'receipt_paid_at' => 'ADD COLUMN receipt_paid_at DATETIME NULL AFTER receipt_amount',
        'receipt_payment_method' => 'ADD COLUMN receipt_payment_method VARCHAR(50) NULL AFTER receipt_paid_at',
        'receipt_payer_name' => 'ADD COLUMN receipt_payer_name VARCHAR(120) NULL AFTER receipt_payment_method',
        'receipt_payer_email' => 'ADD COLUMN receipt_payer_email VARCHAR(255) NULL AFTER receipt_payer_name',
        'receipt_payer_phone' => 'ADD COLUMN receipt_payer_phone VARCHAR(32) NULL AFTER receipt_payer_email',
        'created_at' => 'ADD COLUMN created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP AFTER receipt_payer_phone',
        'updated_at' => 'ADD COLUMN updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER created_at',
    ];
    ensure_table_columns($pdo, 'paid_booking_records', $bookingBucketColumnMigrations);

    foreach (['bookings', 'paid_booking_records'] as $bookingStorageTable) {
        foreach (['booked_by_name', 'booked_by_email'] as $bookedByColumn) {
            $columnStmt = $pdo->query("SHOW COLUMNS FROM {$bookingStorageTable} LIKE " . $pdo->quote($bookedByColumn));
            if ((bool) $columnStmt->fetch()) {
                $pdo->exec("ALTER TABLE {$bookingStorageTable} DROP COLUMN {$bookedByColumn}");
            }
        }
    }

    $pdo->exec('DROP TABLE IF EXISTS no_payment_booking_records');

    $pdo->exec(
        "UPDATE bookings
         SET payment_amount = NULL,
             payment_proof_path = NULL,
             journal_number = NULL,
             receipt_number = NULL,
             receipt_amount = 0.00,
             receipt_paid_at = NULL,
             receipt_payment_method = NULL,
             receipt_payer_name = NULL,
             receipt_payer_email = NULL,
             receipt_payer_phone = NULL
         WHERE COALESCE(total_price, 0) <= 0
           AND (
                payment_amount IS NOT NULL
                OR payment_proof_path IS NOT NULL
                OR journal_number IS NOT NULL
                OR receipt_number IS NOT NULL
                OR receipt_amount <> 0
                OR receipt_paid_at IS NOT NULL
                OR receipt_payment_method IS NOT NULL
                OR receipt_payer_name IS NOT NULL
                OR receipt_payer_email IS NOT NULL
                OR receipt_payer_phone IS NOT NULL
           )"
    );

    $pdo->exec(
        "DELETE p
         FROM payments p
         LEFT JOIN bookings b ON b.id = p.booking_id
         WHERE COALESCE(b.total_price, p.amount, 0) <= 0
           AND COALESCE(b.payment_amount, p.payment_amount, 0) <= 0"
    );

    // Backfill reports for existing bookings if missing
    $pdo->exec(
        "INSERT INTO reports (user_id, booking_id, hall_name, booking_date, booking_time, payment_status, booking_status, created_at)
         SELECT b.user_id,
                b.id,
                COALESCE(h.name, 'Unknown Hall') AS hall_name,
                b.event_date,
                COALESCE(b.event_time, '') AS booking_time,
                CASE
                    WHEN COALESCE(b.total_price, 0) <= 0 THEN 'No Payment Required'
                    WHEN b.status IN ('paid', 'payment_confirmed', 'approved') THEN 'Paid'
                    WHEN b.status IN ('refunded') THEN 'Refunded'
                    WHEN b.status IN ('cancelled', 'canceled', 'rejected') THEN 'Cancelled'
                    ELSE 'Pending'
                END AS payment_status,
                b.status AS booking_status,
                b.created_at
         FROM bookings b
         LEFT JOIN halls h ON h.id = b.hall_id
         LEFT JOIN reports r ON r.booking_id = b.id
         WHERE r.booking_id IS NULL"
    );

    $pdo->exec(
        "UPDATE reports r
         INNER JOIN bookings b ON b.id = r.booking_id
         SET r.payment_status = 'No Payment Required'
         WHERE COALESCE(b.total_price, 0) <= 0
           AND r.payment_status <> 'No Payment Required'"
    );

    // Backfill payments for existing bookings if missing
    $pdo->exec(
        "INSERT INTO payments (booking_id, user_id, amount, payment_amount, journal_number, payment_proof_path, method, payment_status, booking_status, created_at, updated_at)
         SELECT b.id,
                b.user_id,
                COALESCE(NULLIF(b.payment_amount, 0), b.total_price, 0) AS amount,
                NULLIF(b.payment_amount, 0) AS payment_amount,
                b.journal_number,
                b.payment_proof_path,
                CASE
                    WHEN (b.payment_proof_path IS NOT NULL AND b.payment_proof_path <> '')
                        OR (COALESCE(b.payment_amount, 0) > 0)
                        OR (b.journal_number IS NOT NULL AND TRIM(b.journal_number) <> '') THEN 'Online'
                    ELSE 'Cash'
                END AS method,
                CASE
                    WHEN b.status IN ('paid', 'payment_confirmed', 'approved') THEN 'Paid'
                    WHEN b.status IN ('refunded') THEN 'Refunded'
                    WHEN b.status IN ('cancelled', 'canceled', 'rejected') THEN 'Cancelled'
                    ELSE 'Pending'
                END AS payment_status,
                b.status AS booking_status,
                b.created_at,
                b.updated_at
         FROM bookings b
         LEFT JOIN payments p ON p.booking_id = b.id
         WHERE p.booking_id IS NULL
           AND COALESCE(NULLIF(b.payment_amount, 0), NULLIF(b.total_price, 0), NULLIF(b.receipt_amount, 0), 0) > 0"
    );

    $paidBucketSelectSql = "
         SELECT b.id AS booking_id,
                b.user_id,
                b.hall_id,
                COALESCE(h.name, 'Unknown Hall') AS hall_name,
                b.event_date,
                b.end_date,
                COALESCE(b.event_time, '') AS event_time,
                b.booking_for,
                COALESCE(b.booking_from_others, 0) AS booking_from_others,
                b.event_name,
                b.contact_name,
                b.contact_email,
                b.contact_phone,
                b.agency_name,
                COALESCE(b.total_price, 0) AS total_price,
                COALESCE(b.gst_amount, 0) AS gst_amount,
                COALESCE(NULLIF(p.amount, 0), NULLIF(b.payment_amount, 0), NULLIF(b.receipt_amount, 0), b.total_price, 0) AS payment_amount,
                COALESCE(p.payment_status, 'Pending Payment') AS payment_status,
                COALESCE(p.booking_status, b.status, 'pending') AS booking_status,
                COALESCE(p.journal_number, b.journal_number) AS journal_number,
                COALESCE(p.receipt_number, b.receipt_number) AS receipt_number,
                COALESCE(b.receipt_amount, p.amount, 0) AS receipt_amount,
                COALESCE(p.receipt_paid_at, b.receipt_paid_at) AS receipt_paid_at,
                COALESCE(p.method, b.receipt_payment_method) AS receipt_payment_method,
                COALESCE(p.payer_name, b.receipt_payer_name) AS receipt_payer_name,
                COALESCE(p.payer_email, b.receipt_payer_email) AS receipt_payer_email,
                COALESCE(p.payer_phone, b.receipt_payer_phone) AS receipt_payer_phone,
                b.created_at,
                b.updated_at
         FROM bookings b
         LEFT JOIN halls h ON h.id = b.hall_id
         LEFT JOIN payments p ON p.booking_id = b.id";

    $bookingBucketColumns = "booking_id, user_id, hall_id, hall_name, event_date, end_date, event_time, booking_for, booking_from_others, event_name, contact_name, contact_email, contact_phone, agency_name, total_price, gst_amount, payment_amount, payment_status, booking_status, journal_number, receipt_number, receipt_amount, receipt_paid_at, receipt_payment_method, receipt_payer_name, receipt_payer_email, receipt_payer_phone, created_at, updated_at";
    $bookingBucketUpdateSql = "user_id = VALUES(user_id),
                hall_id = VALUES(hall_id),
                hall_name = VALUES(hall_name),
                event_date = VALUES(event_date),
                end_date = VALUES(end_date),
                event_time = VALUES(event_time),
                booking_for = VALUES(booking_for),
                booking_from_others = VALUES(booking_from_others),
                event_name = VALUES(event_name),
                contact_name = VALUES(contact_name),
                contact_email = VALUES(contact_email),
                contact_phone = VALUES(contact_phone),
                agency_name = VALUES(agency_name),
                total_price = VALUES(total_price),
                gst_amount = VALUES(gst_amount),
                payment_amount = VALUES(payment_amount),
                payment_status = VALUES(payment_status),
                booking_status = VALUES(booking_status),
                journal_number = VALUES(journal_number),
                receipt_number = VALUES(receipt_number),
                receipt_amount = VALUES(receipt_amount),
                receipt_paid_at = VALUES(receipt_paid_at),
                receipt_payment_method = VALUES(receipt_payment_method),
                receipt_payer_name = VALUES(receipt_payer_name),
                receipt_payer_email = VALUES(receipt_payer_email),
                receipt_payer_phone = VALUES(receipt_payer_phone),
                updated_at = VALUES(updated_at)";
    $pdo->exec(
        "INSERT INTO paid_booking_records ({$bookingBucketColumns})
         {$paidBucketSelectSql}
         WHERE COALESCE(NULLIF(p.amount, 0), NULLIF(b.payment_amount, 0), NULLIF(b.receipt_amount, 0), b.total_price, 0) > 0
            OR COALESCE(p.receipt_number, b.receipt_number, '') <> ''
         ON DUPLICATE KEY UPDATE {$bookingBucketUpdateSql}"
    );

    $pdo->exec(
        "DELETE paid
         FROM paid_booking_records paid
         LEFT JOIN bookings b ON b.id = paid.booking_id
         WHERE COALESCE(NULLIF(b.payment_amount, 0), NULLIF(b.receipt_amount, 0), b.total_price, 0) <= 0
           AND COALESCE(b.receipt_number, '') = ''"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS community_events (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            title VARCHAR(180) NOT NULL,
            description TEXT NOT NULL,
            banner_path VARCHAR(255) NULL,
            event_date DATE NOT NULL,
            start_time TIME NOT NULL,
            end_time TIME NULL,
            location VARCHAR(255) NOT NULL,
            category VARCHAR(60) NOT NULL,
            tags VARCHAR(255) NULL,
            organizer_contact VARCHAR(255) NULL,
            approval_status VARCHAR(24) NOT NULL DEFAULT 'pending',
            rejection_reason TEXT NULL,
            approved_by_user_id INT NULL,
            approved_at DATETIME NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_events_approval_date (approval_status, event_date),
            INDEX idx_events_user (user_id),
            INDEX idx_events_category (category)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS event_likes (
            id INT AUTO_INCREMENT PRIMARY KEY,
            event_id INT NOT NULL,
            user_id INT NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_event_likes_user (event_id, user_id),
            INDEX idx_event_likes_event (event_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS event_comments (
            id INT AUTO_INCREMENT PRIMARY KEY,
            event_id INT NOT NULL,
            user_id INT NOT NULL,
            comment TEXT NOT NULL,
            is_deleted TINYINT(1) NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_event_comments_event (event_id, is_deleted)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS saved_events (
            id INT AUTO_INCREMENT PRIMARY KEY,
            event_id INT NOT NULL,
            user_id INT NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_saved_events_user (event_id, user_id),
            INDEX idx_saved_events_user (user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS event_reports (
            id INT AUTO_INCREMENT PRIMARY KEY,
            event_id INT NOT NULL,
            user_id INT NULL,
            reason VARCHAR(255) NOT NULL,
            details TEXT NULL,
            status VARCHAR(24) NOT NULL DEFAULT 'open',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_event_reports_status (status),
            INDEX idx_event_reports_event (event_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );
} catch (PDOException $e) {
    http_response_code(500);
    echo 'Database connection failed: ' . $e->getMessage();
    exit;
}
