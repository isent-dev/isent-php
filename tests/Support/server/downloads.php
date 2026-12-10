<?php

declare(strict_types=1);

// Router for `php -S`: bodies an attachment download must stop reading.
$uri = $_SERVER['REQUEST_URI'] ?? '/';
$path = parse_url(\is_string($uri) ? $uri : '/', \PHP_URL_PATH);
$chunk = str_repeat("\0", 65_536);
if ($path === '/endless.bin') {
    // No length, and more than the call's timeout allows: only a cut-off ends it early.
    header('Content-Type: application/octet-stream');
    for ($sent = 0; $sent < 512 * 1024 * 1024; $sent += \strlen($chunk)) {
        echo $chunk;
        flush();
        usleep(2_000);
    }

    return true;
}
if ($path === '/declared.bin') {
    // Says 10 MB up front, then sends slowly.
    header('Content-Type: application/octet-stream');
    header('Content-Length: ' . 10 * 1024 * 1024);
    for ($sent = 0; $sent < 10 * 1024 * 1024; $sent += \strlen($chunk)) {
        echo $chunk;
        flush();
        usleep(200_000);
    }

    return true;
}
if ($path === '/small.txt') {
    header('Content-Type: text/plain');
    echo 'hello';

    return true;
}
http_response_code(404);

return true;
