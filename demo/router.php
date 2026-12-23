<?php

declare(strict_types=1);

// For PHP's built-in server: the pages of demo/site, with the chat under /chatbot/.

use AntonZamov\Chatbot\Demo\QuotingModel;
use AntonZamov\Chatbot\Http\ChatEndpoint;

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

if ($path === '/chatbot/chat.php') {
    require __DIR__ . '/../autoload.php';
    require __DIR__ . '/QuotingModel.php';

    $config = require __DIR__ . '/config.php';
    (new ChatEndpoint($config, $_SERVER, $config->apiKey === '' ? new QuotingModel() : null))->run();

    return;
}

$files = [
    '/' => ['site/index.html', 'text/html; charset=utf-8'],
    '/index.html' => ['site/index.html', 'text/html; charset=utf-8'],
    '/repairs.html' => ['site/repairs.html', 'text/html; charset=utf-8'],
    '/rental.html' => ['site/rental.html', 'text/html; charset=utf-8'],
    '/returns.html' => ['site/returns.html', 'text/html; charset=utf-8'],
    '/reviews.html' => ['site/reviews.html', 'text/html; charset=utf-8'],
    '/style.css' => ['site/style.css', 'text/css'],
    '/sitemap.xml' => ['site/sitemap.xml', 'application/xml'],
    '/chatbot/widget.js' => ['../public/widget.js', 'text/javascript'],
    '/chatbot/widget.css' => ['../public/widget.css', 'text/css'],
];

if (!isset($files[$path])) {
    http_response_code(404);
    echo 'Not found';

    return;
}

// The chat works under a strict policy, without 'unsafe-inline'.
header("Content-Security-Policy: default-src 'self'");
header('Content-Type: ' . $files[$path][1]);

// The sitemap is written for port 8080.
echo str_replace(':8080/', ":{$_SERVER['SERVER_PORT']}/", (string) file_get_contents(__DIR__ . '/' . $files[$path][0]));
