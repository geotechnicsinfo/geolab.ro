<?php
declare(strict_types=1);
define('GL_PORTAL', true);
require __DIR__ . '/_lib/core.php';

gl_session();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    gl_check_csrf();
    if (!empty($_SESSION['cont'])) {
        gl_log('logout');
    }
    gl_logout();
}
header('Location: ' . gl_url('login.php'));
