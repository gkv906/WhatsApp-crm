<?php
header('Content-Type: application/json');
echo json_encode([
    'GET' => $_GET,
    'URI' => $_SERVER['REQUEST_URI'],
    'METHOD' => $_SERVER['REQUEST_METHOD']
]);
