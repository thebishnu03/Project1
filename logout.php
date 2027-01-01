<?php
/**
 * logout.php
 * Ends the session. Only a POST request with a valid CSRF token logs the
 * user out, so a link on another site cannot log the user out.
 */
require_once __DIR__ . '/auth.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_ok()) {
    logout_user();
    go('login.php?msg=loggedout');
}
go('index.php');
