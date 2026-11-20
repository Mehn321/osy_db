<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script must be run from the command line.\n");
}

fwrite(STDERR, "Background matching is disabled; match scores are calculated during job applications.\n");
exit(0);
