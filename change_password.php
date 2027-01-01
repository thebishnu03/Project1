<?php
/**
 * change_password.php
 * Lets the logged-in user set a new password. A user who still has the
 * default password is sent here after login and must change it first.
 */
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_login(true);

$mustChange = !empty($_SESSION['must_change']);
$errors     = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $cur = $_POST['current_password'] ?? '';
    $new = $_POST['new_password'] ?? '';
    $con = $_POST['confirm_password'] ?? '';
    $cur = is_string($cur) ? $cur : '';
    $new = is_string($new) ? $new : '';
    $con = is_string($con) ? $con : '';

    if (!csrf_ok()) {
        $errors[] = 'Your session expired. Please try again.';
    } else {
        try {
            $id   = (int)$_SESSION['user_id'];
            $stmt = $conn->prepare(
                'SELECT password_hash FROM users WHERE id = ?'
            );
            $stmt->bind_param('i', $id);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$row || !password_verify($cur, $row['password_hash'])) {
                $errors[] = 'Current password is incorrect.';
            }
            if (strlen($new) < 8 || strlen($new) > 64) {
                $errors[] = 'New password must be 8 to 64 characters long.';
            } elseif (!preg_match('/[A-Za-z]/', $new)
                      || !preg_match('/[0-9]/', $new)) {
                $errors[] = 'New password must contain at least one letter '
                          . 'and one digit.';
            }
            if ($new !== $con) {
                $errors[] = 'New password and confirm password do not match.';
            }
            if ($new !== '' && $new === $cur) {
                $errors[] = 'New password must be different from the '
                          . 'current password.';
            }

            if (!$errors) {
                $hash = password_hash($new, PASSWORD_DEFAULT);
                $stmt = $conn->prepare(
                    'UPDATE users SET password_hash = ?, must_change = 0 '
                    . 'WHERE id = ?'
                );
                $stmt->bind_param('si', $hash, $id);
                $stmt->execute();
                $stmt->close();
                $_SESSION['must_change'] = 0;
                session_regenerate_id(true);
                flash('success', 'Password changed successfully.');
                go('index.php');
            }
        } catch (mysqli_sql_exception $ex) {
            $errors[] = 'A database error occurred.' . (DEBUG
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
<title>Change Password - Student Record Management System</title>
<style>
<?= base_css() ?>
</style>
</head>
<body>
<div class="login-box">
    <h1>Student Record Management System</h1>

    <?php if ($mustChange): ?>
        <div class="alert info">
            You are using the default password. Please set a new password
            to continue.
        </div>
    <?php endif; ?>
    <?php if ($errors): ?>
        <div class="alert error"><?= nl2br(e(implode("\n", $errors))) ?></div>
    <?php endif; ?>

    <section class="card">
        <h2>Change Password</h2>
        <form id="password-form" method="post" action="change_password.php"
              novalidate onsubmit="return window.validatePasswords
                                   ? validatePasswords(this) : true;">
            <?= csrf_field() ?>
            <label>Current Password
                <input type="password" name="current_password" maxlength="64"
                       autocomplete="current-password">
                <span class="field-error" id="err-current_password"></span>
            </label>
            <label>New Password
                <input type="password" name="new_password" maxlength="64"
                       autocomplete="new-password">
                <span class="field-error" id="err-new_password"></span>
            </label>
            <label>Confirm New Password
                <input type="password" name="confirm_password" maxlength="64"
                       autocomplete="new-password">
                <span class="field-error" id="err-confirm_password"></span>
            </label>
            <label class="check">
                <input type="checkbox" id="show-password">
                Show passwords
            </label>
            <p class="count">Use 8 to 64 characters with at least one letter
                and one digit.</p>
            <div class="buttons">
                <button type="submit" class="btn primary">Save Password</button>
                <?php if (!$mustChange): ?>
                    <a class="btn" href="index.php">Cancel</a>
                <?php endif; ?>
            </div>
        </form>
        <form method="post" action="logout.php" style="margin-top:12px;">
            <?= csrf_field() ?>
            <button type="submit" class="btn small">Logout</button>
        </form>
    </section>
</div>

<?= modal_html() ?>
<script>
<?= popup_js() ?>
</script>
<script>
function validatePasswords(form) {
    var problems = [];
    var cur = form.elements['current_password'];
    var nw = form.elements['new_password'];
    var cf = form.elements['confirm_password'];
    var first = null;

    function mark(input, message) {
        var span = document.getElementById('err-' + input.name);
        span.textContent = message ? '\u26A0 ' + message : '';
        if (message) {
            input.classList.add('invalid');
            problems.push(message);
            if (first === null) { first = input; }
        } else {
            input.classList.remove('invalid');
        }
    }

    mark(cur, cur.value === '' ? 'Current password is required.' : '');
    var n = nw.value;
    var nm = '';
    if (n === '') { nm = 'New password is required.'; }
    else if (n.length < 8 || n.length > 64) {
        nm = 'New password must be 8 to 64 characters long.';
    } else if (!/[A-Za-z]/.test(n) || !/[0-9]/.test(n)) {
        nm = 'New password must contain at least one letter and one digit.';
    } else if (n === cur.value) {
        nm = 'New password must be different from the current password.';
    }
    mark(nw, nm);
    mark(cf, cf.value !== n ? 'New password and confirm password do not match.'
                            : '');

    if (problems.length > 0) {
        showWarning(problems, first);
        return false;
    }
    return true;
}

document.getElementById('show-password').addEventListener('change',
    function () {
        var type = this.checked ? 'text' : 'password';
        ['current_password', 'new_password', 'confirm_password'].forEach(
            function (n) {
                document.getElementById('password-form')
                        .elements[n].type = type;
            });
    });
</script>
<?php if ($errors): ?>
<script>
showWarning(<?= json_encode(
    $errors,
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
    | JSON_UNESCAPED_UNICODE
) ?>, null);
</script>
<?php endif; ?>
</body>
</html>
