<?php
require 'init.php';

$database->execute("UPDATE users SET email = 'dummyseeker22@gmail.com' WHERE username = 'admin1' AND role = 'lydo'");

echo "Done.\n";
