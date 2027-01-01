<?php
/**
 * check.php - setup checker. Open http://localhost/srms/check.php
 * It shows what is correct and what is wrong in the installation.
 */
ini_set('display_errors', '1');
error_reporting(E_ALL);
mysqli_report(MYSQLI_REPORT_OFF);

$rows = [];
function add_row(array &$rows, string $name, bool $ok, string $note): void
{
    $rows[] = [$name, $ok, $note];
}

add_row($rows, 'PHP version', version_compare(PHP_VERSION, '7.4', '>='),
        PHP_VERSION . ' (7.4 or newer is required)');
add_row($rows, 'mysqli extension', extension_loaded('mysqli'),
        'needed to talk to the database');
add_row($rows, 'mysqlnd (get_result)',
        function_exists('mysqli_stmt_get_result'),
        'needed to read query results');
add_row($rows, 'mbstring extension', extension_loaded('mbstring'),
        'needed to count characters');
add_row($rows, 'ctype extension', extension_loaded('ctype'),
        'needed to check digits');
add_row($rows, 'password hashing', function_exists('password_hash'),
        'needed to store passwords safely');
add_row($rows, 'session support', function_exists('session_start'),
        'needed for messages after saving');
add_row($rows, 'index.php exists', is_file(__DIR__ . '/index.php'), '');
add_row($rows, 'db.php exists', is_file(__DIR__ . '/db.php'), '');
foreach (['auth.php', 'login.php', 'logout.php', 'change_password.php']
         as $f) {
    add_row($rows, $f . ' exists', is_file(__DIR__ . '/' . $f), '');
}

$conn = null;
if (extension_loaded('mysqli')) {
    $conn = @new mysqli('localhost', 'root', '');
    $connected = ($conn && !$conn->connect_errno);
    add_row($rows, 'MySQL connection', $connected,
            $connected ? 'connected as root'
                       : 'failed: ' . ($conn ? $conn->connect_error : ''));
    if ($connected) {
        $res = $conn->query("SHOW DATABASES LIKE 'srms_db'");
        $hasDb = ($res && $res->num_rows > 0);
        add_row($rows, 'database srms_db', $hasDb,
                $hasDb ? 'exists'
                       : 'missing - open index.php once to create it');
        if ($hasDb) {
            $conn->select_db('srms_db');
            $cols = [];
            $res = $conn->query('SHOW COLUMNS FROM students');
            if ($res) {
                while ($c = $res->fetch_assoc()) { $cols[] = $c['Field']; }
            }
            $need = ['id', 'student_name', 'roll_number', 'class',
                     'section', 'address', 'contact'];
            $missing = array_diff($need, $cols);
            add_row($rows, 'table students', !$missing && $cols,
                    $cols ? ($missing ? 'missing columns: '
                        . implode(', ', $missing)
                        : 'columns: ' . implode(', ', $cols))
                    : 'table is missing');
            $res = $conn->query(
                "SHOW INDEX FROM students WHERE Key_name = "
                . "'uq_class_section_roll'"
            );
            $hasKey = ($res && $res->num_rows > 0);
            add_row($rows, 'unique key (class, section, roll)', $hasKey,
                    $hasKey ? 'present' : 'missing - open index.php once');
            $res = $conn->query(
                'SELECT COUNT(*) AS n FROM (SELECT 1 FROM students '
                . 'GROUP BY `class`, section, roll_number '
                . 'HAVING COUNT(*) > 1) AS d'
            );
            $dup = $res ? (int)$res->fetch_assoc()['n'] : -1;
            add_row($rows, 'repeated roll numbers in data', $dup === 0,
                    $dup === 0 ? 'none' : $dup . ' repeated group(s) found');
            $res = $conn->query('SHOW COLUMNS FROM users');
            $ucols = [];
            if ($res) {
                while ($c = $res->fetch_assoc()) { $ucols[] = $c['Field']; }
            }
            $uneed = ['id', 'username', 'password_hash', 'full_name',
                      'must_change', 'failed_attempts', 'locked_until'];
            $umiss = array_diff($uneed, $ucols);
            add_row($rows, 'table users', $ucols && !$umiss,
                    $ucols ? ($umiss ? 'missing columns: '
                        . implode(', ', $umiss) : 'columns present')
                    : 'missing - open index.php once to create it');
            if ($ucols && !$umiss) {
                $res = $conn->query(
                    'SELECT COUNT(*) AS n, SUM(must_change) AS m FROM users'
                );
                $u = $res->fetch_assoc();
                add_row($rows, 'login accounts', (int)$u['n'] > 0,
                        (int)$u['n'] . ' account(s); ' . (int)$u['m']
                        . ' still using the default password');
            }
            $res = $conn->query('SELECT COUNT(*) AS n FROM students');
            add_row($rows, 'records in table', true,
                    $res ? (string)$res->fetch_assoc()['n'] : '?');
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>SRMS setup check</title>
<style>
body { font-family: Arial, sans-serif; margin: 30px; }
table { border-collapse: collapse; }
td, th { border: 1px solid #bbb; padding: 6px 12px; text-align: left; }
.ok { color: #137333; font-weight: bold; }
.bad { color: #b42318; font-weight: bold; }
</style>
</head>
<body>
<h2>Student Record Management System - setup check</h2>
<table>
<tr><th>Check</th><th>Result</th><th>Details</th></tr>
<?php foreach ($rows as $r): ?>
<tr>
    <td><?= htmlspecialchars($r[0]) ?></td>
    <td class="<?= $r[1] ? 'ok' : 'bad' ?>"><?= $r[1] ? 'OK' : 'PROBLEM' ?></td>
    <td><?= htmlspecialchars($r[2]) ?></td>
</tr>
<?php endforeach; ?>
</table>
<p>If every line says OK, open <a href="index.php">index.php</a>.</p>
</body>
</html>
