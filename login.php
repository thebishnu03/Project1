<?php
/**
 * login.php
 * Login page. Passwords are checked with password_verify(). After 5 wrong
 * attempts the account is locked for 5 minutes.
 */
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';

const MAX_ATTEMPTS = 5;

if (is_logged_in()) {
    go('index.php');
}

$error    = '';
$notice   = '';
$username = '';

$msg = $_GET['msg'] ?? '';
if ($msg === 'loggedout') {
    $notice = 'You have been logged out.';
} elseif ($msg === 'timeout') {
    $notice = 'Your session expired because of inactivity. '
            . 'Please log in again.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $u = $_POST['username'] ?? '';
    $p = $_POST['password'] ?? '';
    $username = is_string($u) ? trim($u) : '';
    $password = is_string($p) ? $p : '';

    if (!csrf_ok()) {
        $error = 'Your session expired. Please try again.';
    } elseif ($username === '' || $password === '') {
        $error = 'Enter both username and password.';
    } elseif (mb_strlen($username, 'UTF-8') > 50) {
        $error = 'Invalid username or password.';
    } else {
        try {
            $stmt = $conn->prepare(
                'SELECT id, username, full_name, password_hash, must_change, '
                . 'failed_attempts, '
                . '(locked_until IS NOT NULL AND locked_until > NOW()) '
                . 'AS is_locked, '
                . 'GREATEST(TIMESTAMPDIFF(SECOND, NOW(), locked_until), 0) '
                . 'AS wait_seconds '
                . 'FROM users WHERE username = ? LIMIT 1'
            );
            $stmt->bind_param('s', $username);
            $stmt->execute();
            $user = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if ($user && (int)$user['is_locked'] === 1) {
                $minutes = max(1, (int)ceil((int)$user['wait_seconds'] / 60));
                $error = 'Too many failed attempts. Try again after '
                       . $minutes . ' minute(s).';
            } elseif ($user
                      && password_verify($password, $user['password_hash'])) {
                $stmt = $conn->prepare(
                    'UPDATE users SET failed_attempts = 0, '
                    . 'locked_until = NULL WHERE id = ?'
                );
                $stmt->bind_param('i', $user['id']);
                $stmt->execute();
                $stmt->close();
                login_user($user);
                go((int)$user['must_change'] === 1
                    ? 'change_password.php' : 'index.php');
            } else {
                $error = 'Invalid username or password.';
                if ($user) {
                    $attempts = (int)$user['failed_attempts'] + 1;
                    $max      = MAX_ATTEMPTS;
                    $stmt = $conn->prepare(
                        'UPDATE users SET failed_attempts = ?, '
                        . 'locked_until = IF(? >= ?, '
                        . 'DATE_ADD(NOW(), INTERVAL 5 MINUTE), NULL) '
                        . 'WHERE id = ?'
                    );
                    $stmt->bind_param('iiii', $attempts, $attempts,
                                      $max, $user['id']);
                    $stmt->execute();
                    $stmt->close();
                    if ($attempts >= MAX_ATTEMPTS) {
                        $error = 'Too many failed attempts. The account '
                               . 'is locked for 5 minutes.';
                    }
                } else {
                    // Same waiting time as a real check (hides user names).
                    password_hash($password, PASSWORD_DEFAULT);
                }
            }
        } catch (mysqli_sql_exception $ex) {
            $error = 'A database error occurred.' . (DEBUG
                ? ' (' . $ex->getMessage() . ')' : '');
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Login - Student Record Management System</title>
<style>
<?= base_css() ?>
</style>
</head>
<body>
<div class="login-box">
    <h1>Student Record Management System</h1>

    <?php if ($notice !== ''): ?>
        <div class="alert info"><?= e($notice) ?></div>
    <?php endif; ?>
    <?php if ($error !== ''): ?>
        <div class="alert error"><?= e($error) ?></div>
    <?php endif; ?>

    <section class="card">
        <h2>Login</h2>
        <form id="login-form" method="post" action="login.php" novalidate
              onsubmit="return window.validateLogin
                        ? validateLogin(this) : true;">
            <?= csrf_field() ?>
            <label>Username
                <input type="text" name="username" maxlength="50"
                       autocomplete="username" autofocus
                       value="<?= e($username) ?>">
                <span class="field-error" id="err-username"></span>
            </label>
            <label>Password
                <input type="password" name="password" maxlength="64"
                       autocomplete="current-password">
                <span class="field-error" id="err-password"></span>
            </label>
            <label class="check">
                <input type="checkbox" id="show-password">
                Show password
            </label>
            <div class="buttons">
                <button type="submit" class="btn primary">Login</button>
            </div>
        </form>
    </section>
</div>

<?= modal_html() ?>
<script>
<?= popup_js() ?>
</script>
<script>
function validateLogin(form) {
    var problems = [];
    var first = null;
    [['username', 'Username is required.'],
     ['password', 'Password is required.']].forEach(function (f) {
        var input = form.elements[f[0]];
        var span = document.getElementById('err-' + f[0]);
        if (input.value.trim() === '') {
            problems.push(f[1]);
            span.textContent = '\u26A0 ' + f[1];
            input.classList.add('invalid');
            if (first === null) { first = input; }
        } else {
            span.textContent = '';
            input.classList.remove('invalid');
        }
    });
    if (problems.length > 0) {
        showWarning(problems, first);
        return false;
    }
    return true;
}

document.getElementById('show-password').addEventListener('change',
    function () {
        document.getElementById('login-form').elements['password'].type =
            this.checked ? 'text' : 'password';
    });
</script>
<?php if ($error !== ''): ?>
<script>
showWarning(<?= json_encode(
    [$error],
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
    | JSON_UNESCAPED_UNICODE
) ?>, null);
</script>
<?php endif; ?>
</body>
</html>
