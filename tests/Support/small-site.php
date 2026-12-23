<?php

declare(strict_types=1);

$own = 'http://' . $_SERVER['HTTP_HOST'];

switch ($_SERVER['REQUEST_URI']) {
    case '/sitemap.xml':
        echo '<urlset>';
        foreach (['page', 'moved', 'missing', 'huge'] as $page) {
            echo "<url><loc>$own/$page</loc></url>";
        }
        echo '</urlset>';
        break;
    case '/page':
        header('Content-Encoding: gzip');
        echo gzencode('<title>Page</title><main>Hello</main>');
        break;
    case '/moved':
        header("Location: $own/page");
        break;
    case '/huge':
        for ($i = 0; $i < 400; $i++) {
            echo str_repeat('0123456789abcdef', 640);
        }
        break;
    default:
        http_response_code(404);
}
