# Website chatbot for PHP

An AI assistant that answers visitors' questions from the pages of your own website and shows which page it used.

It is plain PHP with SQLite and curl. There is no framework, no vector database and nothing to compile, so it runs on
ordinary shared hosting. The answers come from Claude, through the Anthropic API.

![The chat window on the example website, with an answer and a link to the page it came from](docs/screenshot.png)

Security is often a sentence in the prompt of a chatbot. Here it is part of the design: the model can search your public
pages and do nothing else. It has no access to your database, no secrets and no tool that changes anything. Somebody who
tricks it wins a strange answer in their own chat window.

## Try it

You need PHP 8.2 or newer with the usual extensions (curl, dom, mbstring, pdo_sqlite).

```
git clone https://github.com/antonzamov/php-website-chatbot.git
cd php-website-chatbot
php bin/demo
```

This starts a small example shop on http://127.0.0.1:8080/. Without an API key the chat only quotes the passage that fits
best. Set `ANTHROPIC_API_KEY` before you start the demo to get real answers.

## Put it on your website

1. Copy the project to your server, **outside** of the web root.

2. Copy `config.example.php` to `config.php` and fill in the name of the site, the address of the sitemap and your
   [API key](https://platform.claude.com/settings/keys).

3. Let it read your pages, and add the same command to cron so that it notices changes:

   ```
   php bin/index
   ```

4. Make the `public` folder available as `/chatbot`, with a symbolic link or an alias. If your host allows neither, copy
   the folder and correct the path in `chat.php`.

5. Add one line to your pages:

   ```html
   <script src="/chatbot/widget.js" defer></script>
   ```

`php bin/ask "Do you repair e-bikes?"` asks a question from the command line and prints what it cost.

The colours and the font are CSS variables, explained at the top of `public/widget.css`. All texts of the window can be
translated with a `data-texts` attribute, see `public/widget.js`. The assistant itself answers in the language of the
question.

## Limits that protect your money

| Setting | Default | |
| --- | --- | --- |
| `dollarsPerDay` | 2.00 | For all visitors together. The money is reserved before each request, so many questions at the same moment cannot get past it. |
| `questionsPerHour` | 20 | For one visitor. An IPv6 network counts as one visitor. |
| `questionsPerConversation` | 12 | Long conversations are expensive, because the model reads all of it again every time. |
| `maxQuestionLength` | 500 | In characters. |

By the price list, a question with one search costs about two cents with the default model, Claude Opus 5.6. Sonnet costs
half of that and Haiku much less. It is one line in the configuration, so try which one is good enough for your pages.

As a second safety net, set a spending limit in the Anthropic console too.

## How it works

`bin/index` reads the sitemap, takes the visible text of every page apart by headings and stores it in an SQLite full-text
index. When a visitor asks something, the model gets one tool, `search_site`. It picks the search words itself, reads the
passages and answers, or searches again with other words. That replaces the usual embeddings: the model already knows that
someone who asks about "sending it back" should look for "returns".

Conversations are stored on the server for two hours. The browser has only a random id. The links under an answer come
from the citations of the API and are checked against the index, so the model cannot make one up.

[SECURITY.md](SECURITY.md) describes the attacks I had in mind and what stops each of them.

## Use it in your own code

```php
$bot = Chatbot::create(new Config(
    siteName: 'Example Bikes',
    sitemap: 'https://www.example.com/sitemap.xml',
    database: '/home/example/chatbot.sqlite',
    apiKey: $key,
));

$answer = $bot->ask('Do you repair e-bikes?', visitor: $ipAddress);

echo $answer->text;
```

For another provider, write a class with the three methods of [`Model`](src/Model.php) and pass it as the second argument
of `Chatbot::create()`.

## What it does not do

- It reads HTML as your server sends it. Text that only appears through JavaScript is missing.
- It finds words, not syllables. That suits European languages, but not Chinese, Japanese or Thai, where words are written
  without spaces.
- It can still be wrong. The window says so, and shows the page next to the answer.
- It does not hand over to a person. If the pages have no answer, it suggests to contact you.

Questions and the passages found for them are sent to Anthropic. The default model requires that they are kept there for
30 days. Your privacy policy should mention it.

## Tests

```
composer install
composer test
```

The tests use a fake API server that sends its answers in tiny pieces, start real web servers for the attacks and let
several processes fight for the last cent of the budget. `vendor/bin/phpunit --group live` asks the real model and needs an
API key.

## License

MIT. Written by [Anton Zamov](https://zamsec.com/anton/). If you want help with an AI feature on your website, or a
security review of one you already have, [write to me](https://zamsec.com/contact).
