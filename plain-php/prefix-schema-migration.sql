-- Prefix-Based Naming Convention Migration
-- Tables: tblEntityName
-- Primary keys: pkEntityName
-- Foreign keys: fkReferencedEntity
-- Normal/date/status/amount fields: fldFieldName
--
-- IMPORTANT:
-- 1. Back up the database before running this migration.
-- 2. Run during maintenance time.
-- 3. This migration renames physical tables/columns and creates legacy
--    compatibility views so the current PHP modules can keep running while
--    raw SQL is migrated module-by-module to the strict names.

DELIMITER $$

DROP PROCEDURE IF EXISTS rename_table_if_exists $$
CREATE PROCEDURE rename_table_if_exists(IN old_name VARCHAR(128), IN new_name VARCHAR(128))
BEGIN
    IF EXISTS (
        SELECT 1 FROM information_schema.TABLES
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = old_name AND TABLE_TYPE = 'BASE TABLE'
    ) AND NOT EXISTS (
        SELECT 1 FROM information_schema.TABLES
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = new_name
    ) THEN
        SET @sql = CONCAT('RENAME TABLE `', old_name, '` TO `', new_name, '`');
        PREPARE stmt FROM @sql;
        EXECUTE stmt;
        DEALLOCATE PREPARE stmt;
    END IF;
END $$

DROP PROCEDURE IF EXISTS rename_column_if_exists $$
CREATE PROCEDURE rename_column_if_exists(
    IN table_name VARCHAR(128),
    IN old_name VARCHAR(128),
    IN new_name VARCHAR(128),
    IN column_definition TEXT
)
BEGIN
    IF EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = table_name AND COLUMN_NAME = old_name
    ) AND NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = table_name AND COLUMN_NAME = new_name
    ) THEN
        SET @sql = CONCAT('ALTER TABLE `', table_name, '` CHANGE `', old_name, '` `', new_name, '` ', column_definition);
        PREPARE stmt FROM @sql;
        EXECUTE stmt;
        DEALLOCATE PREPARE stmt;
    END IF;
END $$

DELIMITER ;

CALL rename_table_if_exists('users', 'tblUser');
CALL rename_table_if_exists('halls', 'tblHall');
CALL rename_table_if_exists('bookings', 'tblBooking');
CALL rename_table_if_exists('payments', 'tblPayment');
CALL rename_table_if_exists('reports', 'tblReport');
CALL rename_table_if_exists('notifications', 'tblNotification');
CALL rename_table_if_exists('payment_refunds', 'tblPaymentRefund');
CALL rename_table_if_exists('payment_transactions', 'tblPaymentTransaction');
CALL rename_table_if_exists('final_vouchers', 'tblFinalVoucher');
CALL rename_table_if_exists('financial_reports', 'tblFinancialReport');
CALL rename_table_if_exists('paid_booking_records', 'tblPaidBookingRecord');
CALL rename_table_if_exists('community_events', 'tblCommunityEvent');
CALL rename_table_if_exists('event_images', 'tblEventImage');
CALL rename_table_if_exists('event_likes', 'tblEventLike');
CALL rename_table_if_exists('event_comments', 'tblEventComment');
CALL rename_table_if_exists('saved_events', 'tblSavedEvent');
CALL rename_table_if_exists('event_reports', 'tblEventReport');

-- tblUser
CALL rename_column_if_exists('tblUser', 'id', 'pkUser', 'BIGINT UNSIGNED NOT NULL AUTO_INCREMENT');
CALL rename_column_if_exists('tblUser', 'name', 'fldUserName', 'VARCHAR(120) NOT NULL');
CALL rename_column_if_exists('tblUser', 'gender', 'fldGender', 'VARCHAR(50) NULL');
CALL rename_column_if_exists('tblUser', 'email', 'fldEmail', 'VARCHAR(255) NOT NULL');
CALL rename_column_if_exists('tblUser', 'phone', 'fldPhone', 'VARCHAR(32) NULL');
CALL rename_column_if_exists('tblUser', 'password', 'fldPassword', 'VARCHAR(255) NOT NULL');
CALL rename_column_if_exists('tblUser', 'role', 'fldRole', 'VARCHAR(64) NOT NULL');
CALL rename_column_if_exists('tblUser', 'account_status', 'fldAccountStatus', 'VARCHAR(20) NOT NULL DEFAULT ''approved''');
CALL rename_column_if_exists('tblUser', 'account_status_updated_at', 'fldAccountStatusUpdatedDate', 'DATETIME NULL');
CALL rename_column_if_exists('tblUser', 'account_status_updated_by', 'fkAccountStatusUpdatedByUser', 'INT NULL');
CALL rename_column_if_exists('tblUser', 'remember_selector', 'fldRememberSelector', 'VARCHAR(32) NULL');
CALL rename_column_if_exists('tblUser', 'remember_token_hash', 'fldRememberTokenHash', 'VARCHAR(64) NULL');
CALL rename_column_if_exists('tblUser', 'remember_token_expires_at', 'fldRememberTokenExpiresDate', 'DATETIME NULL');
CALL rename_column_if_exists('tblUser', 'avatar_path', 'fldAvatarPath', 'VARCHAR(255) NULL');
CALL rename_column_if_exists('tblUser', 'pending_email', 'fldPendingEmail', 'VARCHAR(255) NULL');
CALL rename_column_if_exists('tblUser', 'pending_email_token', 'fldPendingEmailToken', 'VARCHAR(64) NULL');
CALL rename_column_if_exists('tblUser', 'pending_email_requested_at', 'fldPendingEmailRequestedDate', 'DATETIME NULL');
CALL rename_column_if_exists('tblUser', 'password_reset_code', 'fldPasswordResetCode', 'VARCHAR(10) NULL');
CALL rename_column_if_exists('tblUser', 'password_reset_expires_at', 'fldPasswordResetExpiresDate', 'DATETIME NULL');
CALL rename_column_if_exists('tblUser', 'is_deleted', 'fldIsDeleted', 'TINYINT(1) NOT NULL DEFAULT 0');
CALL rename_column_if_exists('tblUser', 'deleted_at', 'fldDeletedDate', 'DATETIME NULL');
CALL rename_column_if_exists('tblUser', 'director_position', 'fldDirectorPosition', 'VARCHAR(120) NULL');
CALL rename_column_if_exists('tblUser', 'director_bio', 'fldDirectorBio', 'TEXT NULL');
CALL rename_column_if_exists('tblUser', 'director_status', 'fldDirectorStatus', 'VARCHAR(16) NOT NULL DEFAULT ''active''');
CALL rename_column_if_exists('tblUser', 'created_at', 'fldCreatedDate', 'DATETIME NULL DEFAULT CURRENT_TIMESTAMP');
CALL rename_column_if_exists('tblUser', 'updated_at', 'fldUpdatedDate', 'DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP');

-- tblHall
CALL rename_column_if_exists('tblHall', 'id', 'pkHall', 'INT NOT NULL AUTO_INCREMENT');
CALL rename_column_if_exists('tblHall', 'name', 'fldHallName', 'VARCHAR(255) NOT NULL');
CALL rename_column_if_exists('tblHall', 'type_key', 'fldHallType', 'VARCHAR(60) NULL');
CALL rename_column_if_exists('tblHall', 'type_tag', 'fldHallTypeTag', 'VARCHAR(120) NULL');
CALL rename_column_if_exists('tblHall', 'type_image_url', 'fldHallTypeImageUrl', 'VARCHAR(1024) NULL');
CALL rename_column_if_exists('tblHall', 'detail_headline', 'fldDetailHeadline', 'VARCHAR(255) NULL');
CALL rename_column_if_exists('tblHall', 'detail_heading', 'fldDetailHeading', 'VARCHAR(255) NULL');
CALL rename_column_if_exists('tblHall', 'location', 'fldLocation', 'VARCHAR(255) NULL');
CALL rename_column_if_exists('tblHall', 'capacity', 'fldCapacity', 'INT NULL');
CALL rename_column_if_exists('tblHall', 'price', 'fldPrice', 'DECIMAL(10,2) NOT NULL DEFAULT 0.00');
CALL rename_column_if_exists('tblHall', 'gst_rate', 'fldGstRate', 'DECIMAL(5,2) NOT NULL DEFAULT 5.00');
CALL rename_column_if_exists('tblHall', 'description', 'fldDescription', 'TEXT NULL');
CALL rename_column_if_exists('tblHall', 'support_points', 'fldSupportPoints', 'TEXT NULL');
CALL rename_column_if_exists('tblHall', 'image_url_1', 'fldImageUrl1', 'VARCHAR(1024) NULL');
CALL rename_column_if_exists('tblHall', 'image_url_2', 'fldImageUrl2', 'VARCHAR(1024) NULL');
CALL rename_column_if_exists('tblHall', 'image_url_3', 'fldImageUrl3', 'VARCHAR(1024) NULL');
CALL rename_column_if_exists('tblHall', 'image_url_4', 'fldImageUrl4', 'VARCHAR(1024) NULL');
CALL rename_column_if_exists('tblHall', 'image_url_5', 'fldImageUrl5', 'VARCHAR(1024) NULL');
CALL rename_column_if_exists('tblHall', 'status', 'fldAvailabilityStatus', 'VARCHAR(50) NOT NULL DEFAULT ''available''');
CALL rename_column_if_exists('tblHall', 'created_at', 'fldCreatedDate', 'DATETIME NULL DEFAULT CURRENT_TIMESTAMP');
CALL rename_column_if_exists('tblHall', 'updated_at', 'fldUpdatedDate', 'DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP');

-- tblBooking
CALL rename_column_if_exists('tblBooking', 'id', 'pkBooking', 'INT NOT NULL AUTO_INCREMENT');
CALL rename_column_if_exists('tblBooking', 'user_id', 'fkUser', 'INT NOT NULL');
CALL rename_column_if_exists('tblBooking', 'hall_id', 'fkHall', 'INT NOT NULL');
CALL rename_column_if_exists('tblBooking', 'event_date', 'fldEventDate', 'DATE NOT NULL');
CALL rename_column_if_exists('tblBooking', 'end_date', 'fldEndDate', 'DATE NULL');
CALL rename_column_if_exists('tblBooking', 'event_time', 'fldEventTime', 'VARCHAR(100) NOT NULL');
CALL rename_column_if_exists('tblBooking', 'booking_for', 'fldBookingFor', 'VARCHAR(32) NULL');
CALL rename_column_if_exists('tblBooking', 'booking_from_others', 'fldBookingFromOthers', 'TINYINT(1) NOT NULL DEFAULT 0');
CALL rename_column_if_exists('tblBooking', 'event_name', 'fldEventName', 'VARCHAR(255) NULL');
CALL rename_column_if_exists('tblBooking', 'guest_count', 'fldGuestCount', 'INT NULL');
CALL rename_column_if_exists('tblBooking', 'special_instructions', 'fldSpecialInstructions', 'TEXT NULL');
CALL rename_column_if_exists('tblBooking', 'total_price', 'fldTotalAmount', 'DECIMAL(10,2) NOT NULL DEFAULT 0.00');
CALL rename_column_if_exists('tblBooking', 'original_amount', 'fldOriginalAmount', 'DECIMAL(10,2) NOT NULL DEFAULT 0.00');
CALL rename_column_if_exists('tblBooking', 'gst_percentage', 'fldGstPercentage', 'DECIMAL(5,2) NOT NULL DEFAULT 0.00');
CALL rename_column_if_exists('tblBooking', 'gst_amount', 'fldGstAmount', 'DECIMAL(10,2) NOT NULL DEFAULT 0.00');
CALL rename_column_if_exists('tblBooking', 'subtotal_amount', 'fldSubtotalAmount', 'DECIMAL(10,2) NOT NULL DEFAULT 0.00');
CALL rename_column_if_exists('tblBooking', 'discount_percentage', 'fldDiscountPercentage', 'DECIMAL(5,2) NOT NULL DEFAULT 0.00');
CALL rename_column_if_exists('tblBooking', 'discount_amount', 'fldDiscountAmount', 'DECIMAL(10,2) NOT NULL DEFAULT 0.00');
CALL rename_column_if_exists('tblBooking', 'final_amount', 'fldFinalAmount', 'DECIMAL(10,2) NOT NULL DEFAULT 0.00');
CALL rename_column_if_exists('tblBooking', 'payment_amount', 'fldPaymentAmount', 'DECIMAL(10,2) NULL');
CALL rename_column_if_exists('tblBooking', 'advance_paid_amount', 'fldAdvancePaidAmount', 'DECIMAL(10,2) NOT NULL DEFAULT 0.00');
CALL rename_column_if_exists('tblBooking', 'remaining_balance_amount', 'fldRemainingBalanceAmount', 'DECIMAL(10,2) NOT NULL DEFAULT 0.00');
CALL rename_column_if_exists('tblBooking', 'balance_payment_status', 'fldBalancePaymentStatus', 'VARCHAR(50) NOT NULL DEFAULT ''Not Due''');
CALL rename_column_if_exists('tblBooking', 'balance_due_at', 'fldBalanceDueDate', 'DATETIME NULL');
CALL rename_column_if_exists('tblBooking', 'balance_payment_method', 'fldBalancePaymentMethod', 'VARCHAR(50) NULL');
CALL rename_column_if_exists('tblBooking', 'balance_payment_proof_path', 'fldBalancePaymentProofPath', 'VARCHAR(255) NULL');
CALL rename_column_if_exists('tblBooking', 'balance_journal_number', 'fldBalanceJournalNumber', 'VARCHAR(120) NULL');
CALL rename_column_if_exists('tblBooking', 'balance_receipt_number', 'fldBalanceReceiptNumber', 'VARCHAR(80) NULL');
CALL rename_column_if_exists('tblBooking', 'balance_paid_at', 'fldBalancePaidDate', 'DATETIME NULL');
CALL rename_column_if_exists('tblBooking', 'balance_due_notified_at', 'fldBalanceDueNotifiedDate', 'DATETIME NULL');
CALL rename_column_if_exists('tblBooking', 'payment_description', 'fldPaymentDescription', 'TEXT NULL');
CALL rename_column_if_exists('tblBooking', 'payment_requested_at', 'fldPaymentRequestedDate', 'DATETIME NULL');
CALL rename_column_if_exists('tblBooking', 'payment_sent_at', 'fldPaymentSentDate', 'DATETIME NULL');
CALL rename_column_if_exists('tblBooking', 'payment_proof_path', 'fldPaymentProofPath', 'VARCHAR(255) NULL');
CALL rename_column_if_exists('tblBooking', 'journal_number', 'fldJournalNumber', 'VARCHAR(120) NULL');
CALL rename_column_if_exists('tblBooking', 'receipt_number', 'fldReceiptNumber', 'VARCHAR(80) NULL');
CALL rename_column_if_exists('tblBooking', 'receipt_amount', 'fldReceiptAmount', 'DECIMAL(10,2) NOT NULL DEFAULT 0.00');
CALL rename_column_if_exists('tblBooking', 'receipt_paid_at', 'fldReceiptPaidDate', 'DATETIME NULL');
CALL rename_column_if_exists('tblBooking', 'receipt_payment_method', 'fldReceiptPaymentMethod', 'VARCHAR(50) NULL');
CALL rename_column_if_exists('tblBooking', 'receipt_payer_name', 'fldReceiptPayerName', 'VARCHAR(120) NULL');
CALL rename_column_if_exists('tblBooking', 'receipt_payer_email', 'fldReceiptPayerEmail', 'VARCHAR(255) NULL');
CALL rename_column_if_exists('tblBooking', 'receipt_payer_phone', 'fldReceiptPayerPhone', 'VARCHAR(32) NULL');
CALL rename_column_if_exists('tblBooking', 'contact_name', 'fldContactName', 'VARCHAR(120) NULL');
CALL rename_column_if_exists('tblBooking', 'contact_email', 'fldContactEmail', 'VARCHAR(255) NULL');
CALL rename_column_if_exists('tblBooking', 'contact_phone', 'fldContactPhone', 'VARCHAR(32) NULL');
CALL rename_column_if_exists('tblBooking', 'agency_name', 'fldAgencyName', 'VARCHAR(255) NULL');
CALL rename_column_if_exists('tblBooking', 'status', 'fldBookingStatus', 'VARCHAR(50) NOT NULL DEFAULT ''pending''');
CALL rename_column_if_exists('tblBooking', 'admin_notes', 'fldAdminNotes', 'TEXT NULL');
CALL rename_column_if_exists('tblBooking', 'admin_action', 'fldAdminAction', 'VARCHAR(50) NULL');
CALL rename_column_if_exists('tblBooking', 'program_completed_at', 'fldProgramCompletedDate', 'DATETIME NULL');
CALL rename_column_if_exists('tblBooking', 'actual_finish_time', 'fldActualFinishDate', 'DATETIME NULL');
CALL rename_column_if_exists('tblBooking', 'completion_status', 'fldCompletionStatus', 'VARCHAR(50) NULL');
CALL rename_column_if_exists('tblBooking', 'guard_remarks', 'fldGuardRemarks', 'TEXT NULL');
CALL rename_column_if_exists('tblBooking', 'finished_by', 'fkFinishedByUser', 'INT NULL');
CALL rename_column_if_exists('tblBooking', 'finished_at', 'fldFinishedDate', 'DATETIME NULL');
CALL rename_column_if_exists('tblBooking', 'created_at', 'fldCreatedDate', 'DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP');
CALL rename_column_if_exists('tblBooking', 'updated_at', 'fldUpdatedDate', 'DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP');

-- tblPayment / tblReport / audit tables
CALL rename_column_if_exists('tblPayment', 'id', 'pkPayment', 'INT NOT NULL AUTO_INCREMENT');
CALL rename_column_if_exists('tblPayment', 'booking_id', 'fkBooking', 'INT NOT NULL');
CALL rename_column_if_exists('tblPayment', 'user_id', 'fkUser', 'INT NOT NULL');
CALL rename_column_if_exists('tblPayment', 'amount', 'fldAmount', 'DECIMAL(10,2) NOT NULL DEFAULT 0.00');
CALL rename_column_if_exists('tblPayment', 'payment_amount', 'fldPaymentAmount', 'DECIMAL(10,2) NULL');
CALL rename_column_if_exists('tblPayment', 'gst_amount', 'fldGstAmount', 'DECIMAL(10,2) NOT NULL DEFAULT 0.00');
CALL rename_column_if_exists('tblPayment', 'journal_number', 'fldJournalNumber', 'VARCHAR(120) NULL');
CALL rename_column_if_exists('tblPayment', 'receipt_number', 'fldReceiptNumber', 'VARCHAR(80) NULL');
CALL rename_column_if_exists('tblPayment', 'receipt_paid_at', 'fldReceiptPaidDate', 'DATETIME NULL');
CALL rename_column_if_exists('tblPayment', 'payer_name', 'fldPayerName', 'VARCHAR(120) NULL');
CALL rename_column_if_exists('tblPayment', 'payer_email', 'fldPayerEmail', 'VARCHAR(255) NULL');
CALL rename_column_if_exists('tblPayment', 'payer_phone', 'fldPayerPhone', 'VARCHAR(32) NULL');
CALL rename_column_if_exists('tblPayment', 'payment_proof_path', 'fldPaymentProofPath', 'VARCHAR(255) NULL');
CALL rename_column_if_exists('tblPayment', 'method', 'fldPaymentMethod', 'VARCHAR(50) NULL');
CALL rename_column_if_exists('tblPayment', 'payment_status', 'fldPaymentStatus', 'VARCHAR(50) NOT NULL DEFAULT ''Pending Payment''');
CALL rename_column_if_exists('tblPayment', 'booking_status', 'fldBookingStatus', 'VARCHAR(50) NOT NULL DEFAULT ''pending''');
CALL rename_column_if_exists('tblPayment', 'created_at', 'fldCreatedDate', 'DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP');
CALL rename_column_if_exists('tblPayment', 'updated_at', 'fldUpdatedDate', 'DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP');

CALL rename_column_if_exists('tblReport', 'id', 'pkReport', 'INT NOT NULL AUTO_INCREMENT');
CALL rename_column_if_exists('tblReport', 'user_id', 'fkUser', 'INT NOT NULL');
CALL rename_column_if_exists('tblReport', 'booking_id', 'fkBooking', 'INT NOT NULL');
CALL rename_column_if_exists('tblReport', 'hall_name', 'fldHallName', 'VARCHAR(255) NOT NULL');
CALL rename_column_if_exists('tblReport', 'booking_date', 'fldBookingDate', 'DATE NOT NULL');
CALL rename_column_if_exists('tblReport', 'booking_time', 'fldBookingTime', 'VARCHAR(100) NOT NULL');
CALL rename_column_if_exists('tblReport', 'payment_status', 'fldPaymentStatus', 'VARCHAR(50) NOT NULL DEFAULT ''Pending Payment''');
CALL rename_column_if_exists('tblReport', 'booking_status', 'fldBookingStatus', 'VARCHAR(50) NOT NULL DEFAULT ''Pending''');
CALL rename_column_if_exists('tblReport', 'created_at', 'fldCreatedDate', 'TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP');

-- Compatibility views for current PHP modules.
DROP VIEW IF EXISTS users;
CREATE VIEW users AS
SELECT pkUser AS id, fldUserName AS name, fldGender AS gender, fldEmail AS email, fldPhone AS phone,
       fldPassword AS password, fldRole AS role, fldAccountStatus AS account_status,
       fldAccountStatusUpdatedDate AS account_status_updated_at, fkAccountStatusUpdatedByUser AS account_status_updated_by,
       fldRememberSelector AS remember_selector, fldRememberTokenHash AS remember_token_hash,
       fldRememberTokenExpiresDate AS remember_token_expires_at, fldAvatarPath AS avatar_path,
       fldPendingEmail AS pending_email, fldPendingEmailToken AS pending_email_token,
       fldPendingEmailRequestedDate AS pending_email_requested_at, fldPasswordResetCode AS password_reset_code,
       fldPasswordResetExpiresDate AS password_reset_expires_at, fldIsDeleted AS is_deleted,
       fldDeletedDate AS deleted_at, fldDirectorPosition AS director_position, fldDirectorBio AS director_bio,
       fldDirectorStatus AS director_status, fldCreatedDate AS created_at, fldUpdatedDate AS updated_at
FROM tblUser;

DROP VIEW IF EXISTS halls;
CREATE VIEW halls AS
SELECT pkHall AS id, fldHallName AS name, fldHallType AS type_key, fldHallTypeTag AS type_tag,
       fldHallTypeImageUrl AS type_image_url, fldDetailHeadline AS detail_headline,
       fldDetailHeading AS detail_heading, fldLocation AS location, fldCapacity AS capacity,
       fldPrice AS price, fldGstRate AS gst_rate, fldDescription AS description,
       fldSupportPoints AS support_points, fldImageUrl1 AS image_url_1, fldImageUrl2 AS image_url_2,
       fldImageUrl3 AS image_url_3, fldImageUrl4 AS image_url_4, fldImageUrl5 AS image_url_5,
       fldAvailabilityStatus AS status, fldCreatedDate AS created_at, fldUpdatedDate AS updated_at
FROM tblHall;

DROP VIEW IF EXISTS bookings;
CREATE VIEW bookings AS
SELECT pkBooking AS id, fkUser AS user_id, fkHall AS hall_id, fldEventDate AS event_date,
       fldEndDate AS end_date, fldEventTime AS event_time, fldBookingFor AS booking_for,
       fldBookingFromOthers AS booking_from_others, fldEventName AS event_name,
       fldGuestCount AS guest_count, fldSpecialInstructions AS special_instructions,
       fldTotalAmount AS total_price, fldOriginalAmount AS original_amount,
       fldGstPercentage AS gst_percentage, fldGstAmount AS gst_amount,
       fldSubtotalAmount AS subtotal_amount, fldDiscountPercentage AS discount_percentage,
       fldDiscountAmount AS discount_amount, fldFinalAmount AS final_amount,
       fldPaymentAmount AS payment_amount, fldAdvancePaidAmount AS advance_paid_amount,
       fldRemainingBalanceAmount AS remaining_balance_amount, fldBalancePaymentStatus AS balance_payment_status,
       fldBalanceDueDate AS balance_due_at, fldBalancePaymentMethod AS balance_payment_method,
       fldBalancePaymentProofPath AS balance_payment_proof_path, fldBalanceJournalNumber AS balance_journal_number,
       fldBalanceReceiptNumber AS balance_receipt_number, fldBalancePaidDate AS balance_paid_at,
       fldBalanceDueNotifiedDate AS balance_due_notified_at, fldPaymentDescription AS payment_description,
       fldPaymentRequestedDate AS payment_requested_at, fldPaymentSentDate AS payment_sent_at,
       fldPaymentProofPath AS payment_proof_path, fldJournalNumber AS journal_number,
       fldReceiptNumber AS receipt_number, fldReceiptAmount AS receipt_amount,
       fldReceiptPaidDate AS receipt_paid_at, fldReceiptPaymentMethod AS receipt_payment_method,
       fldReceiptPayerName AS receipt_payer_name, fldReceiptPayerEmail AS receipt_payer_email,
       fldReceiptPayerPhone AS receipt_payer_phone, fldContactName AS contact_name,
       fldContactEmail AS contact_email, fldContactPhone AS contact_phone, fldAgencyName AS agency_name,
       fldBookingStatus AS status, fldAdminNotes AS admin_notes, fldAdminAction AS admin_action,
       fldProgramCompletedDate AS program_completed_at, fldActualFinishDate AS actual_finish_time,
       fldCompletionStatus AS completion_status, fldGuardRemarks AS guard_remarks,
       fkFinishedByUser AS finished_by, fldFinishedDate AS finished_at,
       fldCreatedDate AS created_at, fldUpdatedDate AS updated_at
FROM tblBooking;

DROP VIEW IF EXISTS payments;
CREATE VIEW payments AS
SELECT pkPayment AS id, fkBooking AS booking_id, fkUser AS user_id, fldAmount AS amount,
       fldPaymentAmount AS payment_amount, fldGstAmount AS gst_amount, fldJournalNumber AS journal_number,
       fldReceiptNumber AS receipt_number, fldReceiptPaidDate AS receipt_paid_at,
       fldPayerName AS payer_name, fldPayerEmail AS payer_email, fldPayerPhone AS payer_phone,
       fldPaymentProofPath AS payment_proof_path, fldPaymentMethod AS method,
       fldPaymentStatus AS payment_status, fldBookingStatus AS booking_status,
       fldCreatedDate AS created_at, fldUpdatedDate AS updated_at
FROM tblPayment;

DROP VIEW IF EXISTS reports;
CREATE VIEW reports AS
SELECT pkReport AS id, fkUser AS user_id, fkBooking AS booking_id, fldHallName AS hall_name,
       fldBookingDate AS booking_date, fldBookingTime AS booking_time,
       fldPaymentStatus AS payment_status, fldBookingStatus AS booking_status, fldCreatedDate AS created_at
FROM tblReport;

DROP PROCEDURE IF EXISTS rename_table_if_exists;
DROP PROCEDURE IF EXISTS rename_column_if_exists;
