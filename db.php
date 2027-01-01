<?php
/**
 * db.php
 * Database connection using the MySQLi extension.
 * The database, the table and the unique key are created automatically
 * when they are missing, so the system also works if schema.sql was not
 * imported. Default XAMPP settings: user "root" with an empty password.
 */
const DEBUG = true;   // true = show technical details in error messages

// Administrator account created on first run (password must be changed).
const DEFAULT_ADMIN_USER     = 'admin';
const DEFAULT_ADMIN_PASSWORD = 'Admin@123';

if (DEBUG) {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
}
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$host   = 'localhost';
$user   = 'root';
$pass   = '';
$dbname = 'srms_db';

try {
    $conn = new mysqli($host, $user, $pass);
    $conn->set_charset('utf8mb4');
    $conn->query(
        'CREATE DATABASE IF NOT EXISTS `' . $dbname . '` '
        . 'CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'
    );
    $conn->select_db($dbname);
    $conn->query(
        'CREATE TABLE IF NOT EXISTS students ('
        . 'id INT NOT NULL AUTO_INCREMENT, '
        . 'student_name VARCHAR(100) NOT NULL, '
        . 'roll_number VARCHAR(20) NOT NULL, '
        . '`class` VARCHAR(20) NOT NULL, '
        . 'section VARCHAR(10) NOT NULL, '
        . 'address TEXT NOT NULL, '
        . 'contact VARCHAR(15) NOT NULL, '
        . 'PRIMARY KEY (id), '
        . 'UNIQUE KEY uq_class_section_roll (`class`, section, roll_number)'
        . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 '
        . 'COLLATE=utf8mb4_unicode_ci'
    );

    $conn->query(
        'CREATE TABLE IF NOT EXISTS users ('
        . 'id INT NOT NULL AUTO_INCREMENT, '
        . 'username VARCHAR(50) NOT NULL, '
        . 'password_hash VARCHAR(255) NOT NULL, '
        . "full_name VARCHAR(100) NOT NULL DEFAULT '', "
        . 'must_change TINYINT(1) NOT NULL DEFAULT 0, '
        . 'failed_attempts INT NOT NULL DEFAULT 0, '
        . 'locked_until DATETIME NULL DEFAULT NULL, '
        . 'created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, '
        . 'PRIMARY KEY (id), '
        . 'UNIQUE KEY uq_username (username)'
        . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 '
        . 'COLLATE=utf8mb4_unicode_ci'
    );

    // Create the default administrator when there is no user at all.
    $count = $conn->query('SELECT COUNT(*) AS n FROM users')->fetch_assoc();
    if ((int)$count['n'] === 0) {
        $hash = password_hash(DEFAULT_ADMIN_PASSWORD, PASSWORD_DEFAULT);
        $name = DEFAULT_ADMIN_USER;
        $full = 'Administrator';
        $stmt = $conn->prepare(
            'INSERT INTO users (username, password_hash, full_name, '
            . 'must_change) VALUES (?, ?, ?, 1)'
        );
        $stmt->bind_param('sss', $name, $hash, $full);
        $stmt->execute();
        $stmt->close();
    }

    // Make sure the unique key exists (for tables created in another way).
    $found = $conn->query(
        "SHOW INDEX FROM students WHERE Key_name = 'uq_class_section_roll'"
    );
    if ($found->num_rows === 0) {
        try {
            $conn->query(
                'ALTER TABLE students ADD UNIQUE KEY uq_class_section_roll '
                . '(`class`, section, roll_number)'
            );
        } catch (mysqli_sql_exception $ex) {
            // Repeated roll numbers already exist in the table. The PHP
            // check in index.php still rejects new repeated roll numbers.
        }
    }
} catch (mysqli_sql_exception $ex) {
    http_response_code(500);
    die('Database connection failed: ' . htmlspecialchars($ex->getMessage())
        . '. Start Apache and MySQL in the XAMPP Control Panel and check '
        . 'the settings in db.php.');
}
