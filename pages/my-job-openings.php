<?php
require_once __DIR__ . '/../init.php';

if (!$user->isLoggedIn()) {
    header('Location: login.php');
    exit;
}

if (($_SESSION['role'] ?? '') === 'employer') {
    header('Location: job-openings.php');
    exit;
}

if (($_SESSION['role'] ?? '') === 'lydo') {
    header('Location: job-openings.php');
    exit;
}

header('Location: dashboard.php');
exit;
