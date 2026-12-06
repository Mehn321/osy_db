<?php
require 'init.php';

$database->execute("UPDATE users SET email = 'dummyseeker22@gmail.com' WHERE username = 'lydo_admin'");

echo "Done.\n";
