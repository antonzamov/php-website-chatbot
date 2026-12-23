<?php

declare(strict_types=1);

use AntonZamov\Chatbot\Config;

$port = getenv('DEMO_PORT') ?: '8080';

return new Config(
    siteName: 'Harbour Cycles',
    sitemap: "http://127.0.0.1:$port/sitemap.xml",
    database: sys_get_temp_dir() . "/chatbot-demo-$port.sqlite",
    apiKey: getenv('ANTHROPIC_API_KEY') ?: '',
);
