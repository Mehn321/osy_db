<?php
header('Content-Type: application/json');
http_response_code(410);
echo json_encode([
    'success' => false,
    'message' => 'Automatic matching synchronization has been retired. Match scores are calculated when a youth applies to a job opening.'
]);
