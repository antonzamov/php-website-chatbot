<?php

declare(strict_types=1);

use AntonZamov\Chatbot\Config;

return new Config(
    // Used in the instructions: "You are the assistant on the website of ..."
    siteName: 'Example Bikes',

    // The assistant knows the pages in this sitemap and nothing else.
    sitemap: 'https://www.example.com/sitemap.xml',

    // Must be outside of the web root.
    database: __DIR__ . '/var/chatbot.sqlite',

    // If your host has no environment variables, paste the key here. This file
    // is outside of the web root too, and .gitignore keeps it out of Git.
    apiKey: getenv('ANTHROPIC_API_KEY') ?: '',

    // claude-sonnet-5-6 costs half as much and claude-haiku-5-5 a fraction.
    model: 'claude-opus-5-6',

    // Anything the assistant should know that is not on the site. Visitors can
    // talk it into repeating this, so do not write anything confidential here.
    instructions: '',

    // When the day's money is spent, the chat says so and waits until midnight UTC.
    dollarsPerDay: 2.00,
    questionsPerHour: 20,

    // Only if a proxy or a CDN stands in front of your server: its addresses.
    trustedProxies: [],
);
