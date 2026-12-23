<?php

declare(strict_types=1);

use AntonZamov\Chatbot\Config;

return new Config(
    siteName: 'Harbour Cycles',
    sitemap: 'http://127.0.0.1:8080/sitemap.xml',
    database: sys_get_temp_dir() . '/chatbot-demo.sqlite',
    apiKey: getenv('ANTHROPIC_API_KEY') ?: '',
);
