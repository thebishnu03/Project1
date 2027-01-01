<?php
/**
 * auth.php
 * Session handling, login check and CSRF protection shared by all pages.
 * It also holds the small helper functions, the shared style sheet and
 * the warning pop-up used by every page.
 */
const IDLE_LIMIT = 1800;   // seconds without activity before auto logout

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
    session_start();
}

/* ---------------------------------------------------------------- */
/* Helper functions                                                  */
/* ---------------------------------------------------------------- */
function e(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function go(string $url): void
{
    header('Location: ' . $url);
    exit;
}

/* ---------------------------------------------------------------- */
/* CSRF protection                                                   */
/* ---------------------------------------------------------------- */
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="'
         . e(csrf_token()) . '">';
}

function csrf_ok(): bool
{
    $sent = $_POST['csrf'] ?? '';
    return is_string($sent) && hash_equals(csrf_token(), $sent);
}

/* ---------------------------------------------------------------- */
/* Login, logout and access control                                  */
/* ---------------------------------------------------------------- */
function login_user(array $user): void
{
    session_regenerate_id(true);
    $_SESSION['user_id']       = (int)$user['id'];
    $_SESSION['username']      = (string)$user['username'];
    $_SESSION['full_name']     = (string)$user['full_name'];
    $_SESSION['must_change']   = (int)$user['must_change'];
    $_SESSION['last_activity'] = time();
    $_SESSION['csrf']          = bin2hex(random_bytes(32));
}

function logout_user(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'],
                  $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

function is_logged_in(): bool
{
    return !empty($_SESSION['user_id'])
        && (time() - (int)($_SESSION['last_activity'] ?? 0)) <= IDLE_LIMIT;
}

// Call at the top of every page that only a logged-in user may open.
function require_login(bool $allowMustChange = false): void
{
    header('Cache-Control: no-store, no-cache, must-revalidate');
    if (empty($_SESSION['user_id'])) {
        go('login.php');
    }
    if ((time() - (int)($_SESSION['last_activity'] ?? 0)) > IDLE_LIMIT) {
        logout_user();
        go('login.php?msg=timeout');
    }
    $_SESSION['last_activity'] = time();
    if (!$allowMustChange && !empty($_SESSION['must_change'])) {
        go('change_password.php');
    }
}

/* ---------------------------------------------------------------- */
/* Shared page parts                                                 */
/* ---------------------------------------------------------------- */
function modal_html(): string
{
    return '<div id="warning-modal" class="modal" role="alertdialog" '
         . 'aria-modal="true" aria-labelledby="warning-title">'
         . '<div class="modal-box"><div class="modal-icon">&#9888;</div>'
         . '<h3 id="warning-title">Please correct the following</h3>'
         . '<ul id="warning-list"></ul>'
         . '<button type="button" class="btn primary" id="warning-ok">'
         . 'OK</button></div></div>';
}

function popup_js(): string
{
    return <<<'JS'
var pendingFocus = null;

function showWarning(messages, focusEl) {
    var list = document.getElementById('warning-list');
    list.innerHTML = '';
    messages.forEach(function (m) {
        var li = document.createElement('li');
        li.textContent = m;
        list.appendChild(li);
    });
    pendingFocus = focusEl || null;
    document.getElementById('warning-modal').style.display = 'flex';
    document.getElementById('warning-ok').focus();
}

function closeWarning() {
    document.getElementById('warning-modal').style.display = 'none';
    if (pendingFocus) { pendingFocus.focus(); }
    pendingFocus = null;
}

document.getElementById('warning-ok').addEventListener('click', closeWarning);
document.addEventListener('keydown', function (ev) {
    if (ev.key === 'Escape') { closeWarning(); }
});
JS;
}

function base_css(): string
{
    return <<<'CSS'
* { box-sizing: border-box; }
body { margin: 0; font-family: Arial, Helvetica, sans-serif;
       font-size: 15px; color: #1f2933; background: #f1f4f8; }
.container { max-width: 1100px; margin: 0 auto; padding: 20px; }
.login-box { max-width: 400px; margin: 50px auto; padding: 0 16px; }
h1 { text-align: center; color: #1f3864; margin: 10px 0 20px; }
h2 { font-size: 18px; margin: 0 0 12px; color: #1f3864; }
.count { font-size: 14px; font-weight: normal; color: #52606d; }
.topbar { display: flex; justify-content: space-between;
          align-items: center; flex-wrap: wrap; gap: 8px;
          background: #fff; border: 1px solid #d9e2ec; border-radius: 6px;
          padding: 8px 14px; margin-bottom: 14px; }
.card { background: #fff; border: 1px solid #d9e2ec; border-radius: 6px;
        padding: 16px; margin-bottom: 18px; }
.grid { display: grid; gap: 12px;
        grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); }
label { display: block; font-weight: bold; font-size: 14px; }
input[type="text"], input[type="password"], select {
        width: 100%; margin-top: 4px; padding: 8px;
        border: 1px solid #9fb3c8; border-radius: 4px; font-size: 15px; }
input.invalid { border-color: #e12d39; background: #fff5f5; }
.field-error { display: block; min-height: 16px; margin-top: 3px;
        font-size: 12px; font-weight: normal; color: #b42318; }
.check { font-weight: normal; font-size: 13px; margin-top: 4px; }
.check input { width: auto; margin-right: 6px; }
.filter { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; }
.filter input[type="text"], .filter select { width: auto; margin: 0; }
.filter input[type="text"] { flex: 1 1 220px; }
.buttons { margin-top: 14px; display: flex; gap: 10px; flex-wrap: wrap; }
.btn { display: inline-block; padding: 8px 16px; border: 1px solid #9fb3c8;
       border-radius: 4px; background: #fff; color: #1f2933;
       font-size: 14px; text-decoration: none; cursor: pointer; }
.btn.primary { background: #1f3864; border-color: #1f3864; color: #fff; }
.btn.danger { background: #b42318; border-color: #b42318; color: #fff; }
.btn.small { padding: 4px 10px; font-size: 13px; }
.alert { padding: 10px 14px; border-radius: 4px; margin-bottom: 14px; }
.alert.success { background: #e3f9e5; border: 1px solid #57ae5b; }
.alert.error { background: #ffe3e3; border: 1px solid #e12d39; }
.alert.info { background: #e6f0ff; border: 1px solid #5b8def; }
.table-wrap { overflow-x: auto; }
table { width: 100%; border-collapse: collapse; }
th, td { padding: 8px; border: 1px solid #d9e2ec; text-align: left; }
th { background: #1f3864; color: #fff; }
tbody tr:nth-child(even) { background: #f7f9fc; }
tbody tr.editing { background: #fff3cd; }
td.empty { text-align: center; color: #52606d; }
td.actions { white-space: nowrap; }
form.inline { display: inline; }
.modal { position: fixed; top: 0; left: 0; right: 0; bottom: 0;
         display: none; align-items: center; justify-content: center;
         background: rgba(15, 23, 42, 0.55); z-index: 1000; }
.modal-box { width: 92%; max-width: 440px; padding: 22px;
         border-radius: 8px; background: #fff; text-align: center;
         box-shadow: 0 10px 30px rgba(0, 0, 0, 0.35); }
.modal-icon { font-size: 44px; line-height: 1; color: #f59e0b; }
.modal-box h3 { margin: 8px 0 10px; color: #b42318; }
.modal-box ul { margin: 0 0 16px; padding-left: 22px; text-align: left; }
.modal-box li { margin-bottom: 4px; }
CSS;
}
