# Plain PHP Hall Availability

This folder is a standalone version of hall availability search using plain PHP and MySQL (no Laravel).

## Files

- `index.php`: Search form with check in/check out dates.
- `halls.php`: Search results page.
- `login.php`: User login.
- `register.php`: User registration.
- `logout.php`: Logout.
- `book.php`: Submit hall booking.
- `my-bookings.php`: View your own bookings.
- `auth.php`: Session/auth helpers.
- `config.php`: Database settings.
- `db.php`: PDO connection.

## How to run (XAMPP)

1. Start Apache and MySQL in XAMPP.
2. Make sure database `rim_event_booking` exists with `halls` and `bookings` tables.
3. Open in browser:
   - `http://localhost/rim_event_booking/plain-php/index.php`

## Date meaning

- Check in = starting date.
- Check out = ending date.

## Flow

1. Search hall availability in `index.php`.
2. Open results in `halls.php`.
3. Login/register if needed.
4. Book a hall from `book.php`.
5. See your records in `my-bookings.php`.

## Email setup (registration success email)

When a user registers successfully, the app sends a welcome email from `register.php` using `mailer.php`.

Set these environment variables in Apache/XAMPP before opening the app:

- `MAIL_DRIVER=smtp`
- `MAIL_HOST=smtp.gmail.com`
- `MAIL_PORT=587`
- `MAIL_ENCRYPTION=tls`
- `MAIL_USERNAME=your_email@example.com`
- `MAIL_PASSWORD=your_app_password`
- `MAIL_FROM_ADDRESS=your_email@example.com`
- `MAIL_FROM_NAME=RIM Event Booking`
- `MAIL_VERIFY_PEER=true`

Notes:

- For Gmail, use an App Password (not your normal Gmail password).
- If you use a local test SMTP server with a self-signed certificate, set `MAIL_VERIFY_PEER=false`.
