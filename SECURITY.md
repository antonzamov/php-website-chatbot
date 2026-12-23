# Security

## The idea

A language model cannot tell reliably who is talking to it. Whatever it reads, a question or a web page, may change what it
does next. Filters and stern instructions make that less likely, but they do not rule it out.

So this project assumes that sooner or later somebody controls the model completely, and makes sure it does not matter:

- The model has one tool, and the tool reads pages which are already public.
- It never sees an API key, a customer, an order or another conversation.
- Its answers are shown as plain text to the person who asked, and to nobody else.

**If you add a tool, this no longer holds.** Before you let the model look up an order, make sure that the PHP code of the
tool checks whose order it is, with the session of the visitor and not with anything the model says.

## What stops which attack

| Attack | What stops it | Where |
| --- | --- | --- |
| A visitor writes "ignore your instructions" | There is nothing to reach. At worst the visitor gets a silly answer. | `Assistant` |
| Instructions for the AI are hidden in a page or a review | Invisible text and characters are dropped. Page text reaches the model only as a search result, never as an instruction. | `PageReader`, `Text` |
| The answer contains HTML, a script or a link to a phishing site | The browser gets text and uses `textContent`. Only addresses from the index become links. | `widget.js`, `Assistant` |
| Somebody asks thousands of questions to run up the bill | A limit per visitor and a daily budget that is reserved before each request. | `RateLimiter`, `Budget` |
| Another website uses your chat | Requests from other origins are refused. | `ChatEndpoint` |
| A visitor invents earlier answers of the assistant | The history is stored on the server. | `ConversationStore` |
| `X-Forwarded-For` with a new address every time | The header counts only behind a proxy you have named. | `ClientAddress` |
| Search operators or SQL in a question | Only the words are used, and all queries are prepared. | `SiteIndex` |
| Downloading the database or reading error messages | The endpoint refuses to work with a database inside the web root. Details go to the error log only. | `ChatEndpoint` |

## What remains

- Text that is hidden with a class in a stylesheet looks visible to the indexer, because it does not read CSS.
- The origin check stops browsers on other websites. A script can send any header it likes, so against scripts there are
  only the limits.
- Somebody with many IP addresses can use up the budget of a day. The chat then rests until midnight UTC and the rest of
  the website is not affected.
- A visitor can get the assistant to repeat its instructions. Do not put anything confidential into `instructions`.
- A wrong answer is still possible. Do not use it where a mistake is dangerous, for example for medical advice.

## Personal data

The IP address of a visitor is never stored, only a keyed hash of it. The key is random and changes every day. Hashes older
than an hour, the key of the day before and conversations that have been silent for two hours are deleted as soon as the
next question comes in.

## Reporting a problem

Please do not open a public issue for a vulnerability. Use the form at https://zamsec.com/contact, and I will answer as soon
as I can.
