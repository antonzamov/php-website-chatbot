<?php

declare(strict_types=1);

use AntonZamov\Chatbot\Config;
use AntonZamov\Chatbot\Http\ChatEndpoint;

// The only PHP file which has to be reachable from the internet. If you copy
// this folder into your web root, let this line point to the rest.
$root = dirname(__DIR__);

require $root . '/autoload.php';

(new ChatEndpoint(Config::load($root . '/config.php'), $_SERVER))->run();
