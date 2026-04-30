<?php
header('Content-Type: text/plain');
if (file_exists(__DIR__ . '/api/send_log.txt')) {
    echo file_get_contents(__DIR__ . '/api/send_log.txt');
} else {
    echo "Log not found.";
}
