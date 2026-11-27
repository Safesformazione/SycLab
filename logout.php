<?php
require __DIR__ . '/includes/bootstrap.php';

// Logout solo via POST + CSRF (evita il logout forzato da link/immagini di terzi).
if (!is_post()) {
    redirect(url('index.php'));
}
require_csrf();
auth_logout();
