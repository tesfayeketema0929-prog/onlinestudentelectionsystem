<?php
// Basic configuration for the E-Voting system

require_once __DIR__ . '/vendor/autoload.php';

use PHPMailer\PHPMailer\Exception as PHPMailerException;
use PHPMailer\PHPMailer\PHPMailer;

// Database configuration - adjust if needed for your XAMPP setup
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'evote_db');

// Timezone for voting window and server-side comparisons (use your server/timezone, e.g. 'Africa/Dar_es_Salaam')
define('APP_TIMEZONE', 'UTC');
define('OTP_EXPIRY_SECONDS', 30);
define('MAIL_FROM_ADDRESS', 'mulukenh724@gmail.com');
define('MAIL_FROM_NAME', 'University E-Voting System');
define('SMTP_HOST', 'smtp.gmail.com');
define('SMTP_PORT', 587);
define('SMTP_ENCRYPTION', PHPMailer::ENCRYPTION_STARTTLS);
define('SMTP_USERNAME', 'lshuremu@gmail.com');
define('SMTP_PASSWORD', 'jgay lhdv lstl wxdc');
// define('SMTP_PASSWORD', getenv('EVOTE_GMAIL_APP_PASSWORD') ?: ''); used in production with environment variable for better security

// Start a session for the whole application
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set(APP_TIMEZONE);

/**
 * Get a shared MySQLi connection using the configured credentials.
 */
function get_db_connection(): mysqli
{
    static $conn = null;
    if ($conn === null) {
        $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
        if ($conn->connect_error) {
            die('Database connection failed: ' . $conn->connect_error);
        }
        $conn->set_charset('utf8mb4');
        ensure_schema_extensions($conn);
    }
    return $conn;
}

/**
 * Simple helper to escape text for HTML output.
 */
function h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

/**
 * Normalize datetime from HTML datetime-local (Y-m-d\TH:i) to MySQL format (Y-m-d H:i:s).
 * Returns null for empty string.
 */
function normalize_datetime_for_db(?string $value): ?string
{
    if ($value === null || $value === '') {
        return null;
    }
    $ts = strtotime($value);
    if ($ts === false) {
        return null;
    }
    return date('Y-m-d H:i:s', $ts);
}

/**
 * Current server time in MySQL datetime format for voting window comparison.
 */
function voting_now(): string
{
    return date('Y-m-d H:i:s');
}

/**
 * Keep the database compatible by adding only missing fields/tables.
 */
function ensure_schema_extensions(mysqli $conn): void
{
    static $initialized = false;
    if ($initialized) {
        return;
    }

    if (!db_column_exists($conn, 'voters', 'email')) {
        $conn->query('ALTER TABLE voters ADD COLUMN email VARCHAR(190) NULL AFTER student_id');
    }

    if (!db_column_exists($conn, 'vote_time', 'ranking_limit')) {
        $conn->query('ALTER TABLE vote_time ADD COLUMN ranking_limit INT NOT NULL DEFAULT 3 AFTER end_time');
        $conn->query('UPDATE vote_time SET ranking_limit = 3 WHERE id = 1 AND (ranking_limit IS NULL OR ranking_limit < 1)');
    }

    $conn->query(
        'CREATE TABLE IF NOT EXISTS voter_otps (
            voter_id INT PRIMARY KEY,
            otp_hash CHAR(64) NOT NULL,
            expires_at DATETIME NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            CONSTRAINT fk_voter_otps_voter FOREIGN KEY (voter_id) REFERENCES voters(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );

    $initialized = true;
}

function db_column_exists(mysqli $conn, string $table, string $column): bool
{
    $safeTable = $conn->real_escape_string($table);
    $safeColumn = $conn->real_escape_string($column);
    $result = $conn->query("SHOW COLUMNS FROM `{$safeTable}` LIKE '{$safeColumn}'");
    return $result instanceof mysqli_result && $result->num_rows > 0;
}

function clear_pending_voter_session(): void
{
    unset(
        $_SESSION['pending_voter_id'],
        $_SESSION['pending_voter_name'],
        $_SESSION['pending_voter_student_id'],
        $_SESSION['pending_voter_email'],
        $_SESSION['pending_otp_expires_at']
    );
}

function clear_verified_voter_session(): void
{
    unset(
        $_SESSION['voter_id'],
        $_SESSION['voter_name'],
        $_SESSION['voter_student_id'],
        $_SESSION['otp_verified']
    );
}

function generate_otp_code(): string
{
    return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
}

function mask_email(string $email): string
{
    $parts = explode('@', $email, 2);
    if (count($parts) !== 2) {
        return $email;
    }

    $local = $parts[0];
    $domain = $parts[1];
    $maskedLocal = strlen($local) <= 2
        ? substr($local, 0, 1) . str_repeat('*', max(strlen($local) - 1, 1))
        : substr($local, 0, 2) . str_repeat('*', max(strlen($local) - 2, 2));

    return $maskedLocal . '@' . $domain;
}

function send_plain_email(string $to, string $subject, string $message): bool
{
    if (SMTP_PASSWORD === '') {
        set_last_mail_error('SMTP password is missing. Set EVOTE_GMAIL_APP_PASSWORD for mulukenh724@gmail.com.');
        return false;
    }

    try {
        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = SMTP_HOST;
        $mail->Port = SMTP_PORT;
        $mail->SMTPAuth = true;
        $mail->Username = SMTP_USERNAME;
        $mail->Password = SMTP_PASSWORD;
        $mail->SMTPSecure = SMTP_ENCRYPTION;
        $mail->CharSet = 'UTF-8';

        $mail->setFrom(MAIL_FROM_ADDRESS, MAIL_FROM_NAME);
        $mail->addAddress($to);
        $mail->Subject = $subject;
        $mail->Body = $message;
        $mail->isHTML(false);

        $mail->send();
        clear_last_mail_error();
        return true;
    } catch (PHPMailerException $e) {
        $errorInfo = isset($mail) ? $mail->ErrorInfo : $e->getMessage();
        set_last_mail_error($errorInfo !== '' ? $errorInfo : $e->getMessage());
        return false;
    }
}

function issue_voter_otp(mysqli $conn, array $voter): bool
{
    $otpCode = generate_otp_code();
    $expiresAt = date('Y-m-d H:i:s', time() + OTP_EXPIRY_SECONDS);

    $subject = 'Your University E-Voting OTP Code';
    $message = "Hello {$voter['full_name']},\n\n"
        . "Your one-time verification code is: {$otpCode}\n"
        . 'This code expires in ' . OTP_EXPIRY_SECONDS . " seconds.\n\n"
        . "If you did not request this code, please ignore this email.\n\n"
        . MAIL_FROM_NAME;

    if (!send_plain_email($voter['email'], $subject, $message)) {
        return false;
    }

    $otpHash = hash('sha256', $otpCode);
    $stmt = $conn->prepare(
        'INSERT INTO voter_otps (voter_id, otp_hash, expires_at)
         VALUES (?, ?, ?)
         ON DUPLICATE KEY UPDATE otp_hash = VALUES(otp_hash), expires_at = VALUES(expires_at), created_at = CURRENT_TIMESTAMP'
    );
    if (!$stmt) {
        return false;
    }

    $voterId = (int) $voter['id'];
    $stmt->bind_param('iss', $voterId, $otpHash, $expiresAt);
    $ok = $stmt->execute();
    $stmt->close();

    if ($ok) {
        $_SESSION['pending_voter_id'] = $voterId;
        $_SESSION['pending_voter_name'] = $voter['full_name'];
        $_SESSION['pending_voter_student_id'] = $voter['student_id'];
        $_SESSION['pending_voter_email'] = $voter['email'];
        $_SESSION['pending_otp_expires_at'] = $expiresAt;
    }

    return $ok;
}

function set_last_mail_error(string $message): void
{
    $_SESSION['last_mail_error'] = $message;
}

function get_last_mail_error(): string
{
    return $_SESSION['last_mail_error'] ?? '';
}

function clear_last_mail_error(): void
{
    unset($_SESSION['last_mail_error']);
}

function get_pending_otp_record(mysqli $conn, int $voterId): ?array
{
    $stmt = $conn->prepare('SELECT otp_hash, expires_at FROM voter_otps WHERE voter_id = ?');
    if (!$stmt) {
        return null;
    }

    $stmt->bind_param('i', $voterId);
    $stmt->execute();
    $result = $stmt->get_result();
    $record = $result->fetch_assoc() ?: null;
    $stmt->close();

    return $record;
}

function delete_pending_otp(mysqli $conn, int $voterId): void
{
    $stmt = $conn->prepare('DELETE FROM voter_otps WHERE voter_id = ?');
    if ($stmt) {
        $stmt->bind_param('i', $voterId);
        $stmt->execute();
        $stmt->close();
    }
}

function ranking_label(int $rank): string
{
    if ($rank % 100 >= 11 && $rank % 100 <= 13) {
        return $rank . 'th';
    }

    switch ($rank % 10) {
        case 1:
            return $rank . 'st';
        case 2:
            return $rank . 'nd';
        case 3:
            return $rank . 'rd';
        default:
            return $rank . 'th';
    }
}

