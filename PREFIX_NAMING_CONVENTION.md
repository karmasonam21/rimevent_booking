# Prefix-Based Database Naming Convention

This project now uses the following strict naming convention for the physical database schema.

## Tables

All physical tables use the `tbl` prefix and singular PascalCase entity names.

Examples:

- `tblUser`
- `tblHall`
- `tblBooking`
- `tblPayment`
- `tblReport`
- `tblNotification`
- `tblPaymentRefund`
- `tblPaymentTransaction`
- `tblFinalVoucher`
- `tblFinancialReport`
- `tblPaidBookingRecord`
- `tblCommunityEvent`

## Primary Keys

Primary keys use the `pk` prefix.

Examples:

- `pkUser`
- `pkHall`
- `pkBooking`
- `pkPayment`
- `pkReport`

## Foreign Keys

Foreign key columns use the `fk` prefix and reference the target entity.

Examples:

- `fkUser`
- `fkHall`
- `fkBooking`
- `fkPayment`
- `fkFinishedByUser`

## Normal Fields

Normal fields use the `fld` prefix.

Examples:

- `fldUserName`
- `fldEmail`
- `fldPhone`
- `fldHallName`
- `fldEventName`
- `fldDescription`

## Date, Status, and Amount Fields

Date, status, and amount fields also use the `fld` prefix.

Examples:

- `fldCreatedDate`
- `fldBookingDate`
- `fldPaymentDate`
- `fldBookingStatus`
- `fldPaymentStatus`
- `fldAvailabilityStatus`
- `fldTotalAmount`
- `fldPaymentAmount`
- `fldRefundAmount`

## Migration Strategy

The migration file is:

- `plain-php/prefix-schema-migration.sql`

It renames the physical schema to the new strict names and creates compatibility views with the legacy names. This keeps existing Admin, Director, Guard, Accountant, reporting, and booking workflows available while raw SQL in individual PHP modules is migrated to the strict identifiers.

After the migration is run, `plain-php/db.php` detects `tblUser` and skips legacy auto-migrations that expect old physical table names.

## Required Long-Term Rule

New database work must use only:

- `tbl...` for tables
- `pk...` for primary keys
- `fk...` for foreign keys
- `fld...` for all other fields

Do not create new legacy names such as `id`, `user_id`, `created_at`, `status`, `bookings`, or `payments` in physical tables.
