<?php
require __DIR__ . '/includes/bootstrap.php';

if (!users_exist()) {
    redirect(url('setup.php'));
}
redirect(url(auth_user() !== null ? 'clients.php' : 'login.php'));
