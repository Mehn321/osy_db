<?php

require_once __DIR__ . '/../init.php';

header('Content-Type: application/json');

if (!$user->isLoggedIn() || ($_SESSION['role'] ?? '') !== 'lydo') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$accounts = $database->fetchAll(
    "SELECT p.id AS profile_id,
            p.created_by,
            p.first_name,
            p.middle_name,
            p.last_name,
            CONCAT_WS(' ', p.first_name, p.middle_name, p.last_name) AS fullname,
            p.profile_type,
            u.role,
            u.status AS account_status,
            CASE
                WHEN u.status = 'Active' AND COALESCE(u.is_active, 1) = 1 THEN u.id
                ELSE NULL
            END AS linked_user_id
     FROM osy_profiles p
     LEFT JOIN users u ON u.id = p.created_by AND u.role = 'youth'
     WHERE COALESCE(p.status, 'Active') NOT IN ('Deactivated', 'Inactive')
       AND LOWER(TRIM(COALESCE(p.verification_status, ''))) = 'verified'
     ORDER BY fullname ASC"
);

session_write_close();

echo json_encode([
    'success' => true,
    'accounts' => $accounts,
]);
