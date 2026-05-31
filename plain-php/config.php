<?php

declare(strict_types=1);

$dotenvCandidates = [
    dirname(__DIR__) . '/.env',
    __DIR__ . '/.env',
];

foreach ($dotenvCandidates as $dotenvPath) {
    if (!is_file($dotenvPath) || !is_readable($dotenvPath)) {
        continue;
    }

    $lines = file($dotenvPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        continue;
    }

    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }

        $delimiterPos = strpos($line, '=');
        if ($delimiterPos === false || $delimiterPos === 0) {
            continue;
        }

        $key = trim(substr($line, 0, $delimiterPos));
        $value = trim(substr($line, $delimiterPos + 1));

        if ($key === '' || getenv($key) !== false) {
            continue;
        }

        if (
            (str_starts_with($value, '"') && str_ends_with($value, '"'))
            || (str_starts_with($value, "'") && str_ends_with($value, "'"))
        ) {
            $value = substr($value, 1, -1);
        }

        putenv($key . '=' . $value);
        $_ENV[$key] = $value;
        $_SERVER[$key] = $value;
    }

    break;
}

$databaseUrl = getenv('DATABASE_URL') ?: '';
$databaseUrlConfig = [];

if ($databaseUrl !== '') {
    $databaseParts = parse_url($databaseUrl);

    if (is_array($databaseParts)) {
        $databaseUrlConfig = [
            'db_host' => $databaseParts['host'] ?? null,
            'db_port' => isset($databaseParts['port']) ? (string) $databaseParts['port'] : null,
            'db_name' => isset($databaseParts['path']) ? ltrim((string) $databaseParts['path'], '/') : null,
            'db_user' => isset($databaseParts['user']) ? rawurldecode((string) $databaseParts['user']) : null,
            'db_pass' => isset($databaseParts['pass']) ? rawurldecode((string) $databaseParts['pass']) : null,
        ];
    }
}

return [
    'db_host' => getenv('DB_HOST') ?: ($databaseUrlConfig['db_host'] ?? '127.0.0.1'),
    'db_port' => getenv('DB_PORT') ?: ($databaseUrlConfig['db_port'] ?? '3306'),
    'db_name' => getenv('DB_NAME') ?: ($databaseUrlConfig['db_name'] ?? 'rim_event_booking'),
    'db_user' => getenv('DB_USER') ?: ($databaseUrlConfig['db_user'] ?? 'root'),
    'db_pass' => getenv('DB_PASS') ?: ($databaseUrlConfig['db_pass'] ?? ''),
    'db_ssl_ca' => getenv('DB_SSL_CA') ?: '',
    'mail_driver' => getenv('MAIL_DRIVER') ?: 'mail',
    'mail_host' => getenv('MAIL_HOST') ?: '',
    'mail_port' => (int) (getenv('MAIL_PORT') ?: 587),
    'mail_encryption' => getenv('MAIL_ENCRYPTION') ?: 'tls',
    'mail_username' => getenv('MAIL_USERNAME') ?: '',
    'mail_password' => getenv('MAIL_PASSWORD') ?: '',
    'mail_from_address' => getenv('MAIL_FROM_ADDRESS') ?: 'no-reply@rim-event-booking.local',
    'mail_from_name' => getenv('MAIL_FROM_NAME') ?: 'RIM Event Booking',
    'mail_admin_address' => getenv('MAIL_ADMIN_ADDRESS') ?: 'karmaslhadon19@gmail.com',
    'mail_admin_name' => getenv('MAIL_ADMIN_NAME') ?: 'RIM Event Booking Admin',
    'mail_timeout' => (int) (getenv('MAIL_TIMEOUT') ?: 15),
    'mail_verify_peer' => filter_var(getenv('MAIL_VERIFY_PEER') ?: 'true', FILTER_VALIDATE_BOOLEAN),
];
