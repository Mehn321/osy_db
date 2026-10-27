<?php
require_once __DIR__ . '/../init.php';

if (!$user->isLoggedIn()) {
    header('Location: login.php');
    exit;
}

if (in_array($_SESSION['role'] ?? '', ['training_provider', 'lydo'], true)) {
    header('Location: training-programs.php');
    exit;
}

header('Location: dashboard.php');
exit;
