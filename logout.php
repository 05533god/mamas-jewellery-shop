<?php
require_once __DIR__ . '/includes/auth.php';

$user = currentUser();
$roleSlug = $user['role_slug'] ?? '';

logoutUser();
setFlash('info', 'You have been signed out safely.');

if ($roleSlug === 'manager') {
    redirect('admin_login.php');
}
if ($roleSlug !== '' && $roleSlug !== 'customer') {
    redirect('manager_login.php');
}
redirect('login.php');
