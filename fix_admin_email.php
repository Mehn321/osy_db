<?php
require 'init.php';

// Release the email from lydo_admin
$database->execute("UPDATE users SET email = 'lydo_admin_old@example.com' WHERE username = 'lydo_admin'");

// Update the primary LYDO account used by the login and OTP flow.
$database->execute("UPDATE users SET email = 'dummyseeker22@gmail.com' WHERE username = 'admin1' AND role = 'lydo'");

$user = $database->fetchOne("SELECT id, username, email FROM users WHERE username = 'admin1' AND role = 'lydo'");
echo "LYDO email is now {$user['email']} for Username: {$user['username']} (ID: {$user['id']})\n";
