<?php

/**
 * Access control helpers for RBAC enforcement.
 */

/**
 * Return the correct login page for the current (or pending) user role.
 */
function getLoginPageForRole($role = null)
{
    if ($role === null) {
        // Try session role, then pending_auth role, then cookie fallback
        $role = $_SESSION['role']
            ?? $_SESSION['pending_auth']['user']['role']
            ?? $_COOKIE['last_login_role']
            ?? null;
    }
    if (is_string($role) && strtolower(trim($role)) === 'admin') {
        $role = 'lydo';
    }
    switch ($role) {
        case 'lydo':              return 'lydo-login.php';
        case 'sk_chairman':      return 'sk-login.php';
        case 'employer':         return 'peso-login.php';
        case 'training_provider': return 'tesda-login.php';
        case 'youth':
            return 'youth-login.php';
        default:
            return '../index.php';
    }
}

function getPublicPageUrl(string $page): string
{
    $requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
    $requestPath = is_string($requestPath) ? str_replace('\\', '/', $requestPath) : '';
    $markerPositions = [];

    foreach (['/pages/', '/api/'] as $marker) {
        $position = strpos($requestPath, $marker);
        if ($position !== false) {
            $markerPositions[] = $position;
        }
    }

    $applicationPrefix = $markerPositions
        ? substr($requestPath, 0, min($markerPositions))
        : '';

    return rtrim($applicationPrefix, '/') . '/pages/' . ltrim($page, '/');
}

function hasPendingAttachmentDownload(): bool
{
    $attachmentId = filter_var($_SESSION['pending_attachment_download_id'] ?? null, FILTER_VALIDATE_INT);
    return $attachmentId !== false && $attachmentId > 0;
}

function getPendingAttachmentDownloadUrl(): ?string
{
    if (($_SESSION['role'] ?? '') !== 'youth') {
        return null;
    }

    $attachmentId = filter_var($_SESSION['pending_attachment_download_id'] ?? null, FILTER_VALIDATE_INT);
    if ($attachmentId === false || $attachmentId <= 0) {
        return null;
    }

    return '../api/download_attachment.php?id=' . $attachmentId;
}

function requireLogin()
{
    global $user;
    if (!isset($user) || !$user->isLoggedIn()) {
        $loginPage = getLoginPageForRole();
        header('Location: ' . getPublicPageUrl($loginPage));
        exit;
    }
}

function requireRole($roles)
{
    global $user;
    if (!isset($user) || !$user->isLoggedIn()) {
        $loginPage = getLoginPageForRole();
        header('Location: ' . getPublicPageUrl($loginPage));
        exit;
    }

    if (is_string($roles)) {
        $roles = [$roles];
    }

    $currentRole = $_SESSION['role'] ?? null;

    if (!in_array($currentRole, $roles, true)) {
        $dashboardPath = 'dashboard.php';
        header('Location: ' . $dashboardPath);
        exit;
    }
}

function requireAnyRole(array $roles)
{
    requireRole($roles);
}

function currentUser()
{
    global $user;
    return isset($user) ? $user->getCurrentUser() : null;
}

function isLYDO()
{
    return isset($_SESSION['role']) && $_SESSION['role'] === 'lydo';
}

function isSKChairman()
{
    return isset($_SESSION['role']) && $_SESSION['role'] === 'sk_chairman';
}

function isYouth()
{
    return isset($_SESSION['role']) && $_SESSION['role'] === 'youth';
}

function isEmployer()
{
    return isset($_SESSION['role']) && $_SESSION['role'] === 'employer';
}

function isTrainingProvider()
{
    return isset($_SESSION['role']) && $_SESSION['role'] === 'training_provider';
}

function authorizeBarangay($barangay)
{
    if (isSKChairman()) {
        $assigned = $_SESSION['barangay'] ?? null;
        if (!$assigned || strcasecmp(trim($barangay), trim($assigned)) !== 0) {
            header('Location: dashboard.php');
            exit;
        }
    }
}
