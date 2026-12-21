<?php

// Router for `php -S` serves files in files/ as they are, so a PHP file is downloaded

$file = __DIR__ . '/files/' . basename((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
if (!is_file($file)) {
    http_response_code(404);

    return true;
}

header('Content-Type: text/plain');
readfile($file);

return true;
