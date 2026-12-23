/*
 * The chat window. One line on every page is enough:
 *
 *     <script src="/chatbot/widget.js" defer></script>
 *
 * To translate it, or to change what it says, add the texts you want to replace:
 *
 *     data-texts='{"title": "Eine Frage?", "send": "Senden"}'
 */
(() => {
    'use strict';

    const script = document.currentScript;
    const endpoint = new URL('chat.php', script.src);
    const stylesheet = new URL('widget.css', script.src);

    const texts = {
        open: 'Ask a question',
        close: 'Close',
        restart: 'Start again',
        title: 'Ask us anything',
        subtitle: 'AI assistant. Please check important details.',
        welcome: 'Hello! I am an automated assistant and I know the pages of this website. What would you like to know?',
        placeholder: 'Your question',
        send: 'Send',
        searching: 'Looking through the website',
        sources: 'From these pages',
        cut_off: 'The answer became too long and was cut off.',
        bad_request: 'That did not work. Please reload the page and try again.',
        question_too_long: 'That question is too long for me. Could you shorten it?',
        too_many_questions: 'You have asked a lot of questions in a short time. Please try again in an hour.',
        conversation_full: 'This conversation has become long, so I have started a new one. Please ask again.',
        budget_spent: 'I have answered all the questions I can for today. Please contact us directly.',
        declined: 'I cannot help with that question.',
        unavailable: 'I cannot answer at the moment. Please try again later or contact us directly.',
        ...JSON.parse(script.dataset.texts || '{}'),
    };

    /* Kept until the tab is closed, so the chat survives a click on a link. */
    const storage = {
        key: 'chatbot:' + endpoint.pathname,
        load() {
            try {
                return JSON.parse(sessionStorage.getItem(this.key)) || {};
            } catch {
                return {};
            }
        },
        save(state) {
            try {
                sessionStorage.setItem(this.key, JSON.stringify(state));
            } catch {
                /* Private windows can refuse. The chat works without it. */
            }
        },
    };

    const state = { conversation: null, messages: [], isOpen: false, ...storage.load() };

    /* Text always goes in through textContent, so an answer can never become HTML. */
    function element(tag, attributes = {}, ...children) {
        const node = document.createElement(tag);
        for (const [name, value] of Object.entries(attributes)) {
            node.setAttribute(name, value);
        }
        node.append(...children);
        return node;
    }

    function icon(path) {
        const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        const shape = document.createElementNS('http://www.w3.org/2000/svg', 'path');
        svg.setAttribute('viewBox', '0 0 24 24');
        svg.setAttribute('aria-hidden', 'true');
        shape.setAttribute('d', path);
        svg.append(shape);
        return svg;
    }

    const launcher = element('button', { class: 'launcher', type: 'button', 'aria-label': texts.open, 'aria-expanded': 'false' },
        icon('M4 5h16v11H9l-5 4z'));
    const restart = element('button', { class: 'plain', type: 'button', 'aria-label': texts.restart, title: texts.restart },
        icon('M5 12a7 7 0 1 0 2-5M5 4v4h4'));
    const close = element('button', { class: 'plain', type: 'button', 'aria-label': texts.close, title: texts.close },
        icon('M6 6l12 12M18 6L6 18'));
    const log = element('div', { class: 'log', role: 'log', tabindex: '0', 'aria-label': texts.title });
    const input = element('textarea', { rows: '1', placeholder: texts.placeholder, 'aria-label': texts.placeholder, enterkeyhint: 'send' });
    const send = element('button', { class: 'send', type: 'submit', 'aria-label': texts.send }, icon('M5 12h13M12 5l7 7-7 7'));
    const form = element('form', {}, input, send);
    const panel = element('section', { class: 'panel', role: 'dialog', 'aria-label': texts.title, hidden: '' },
        element('header', {},
            element('div', {}, element('strong', {}, texts.title), element('small', {}, texts.subtitle)),
            restart, close),
        log, form);

    function addMessage(message) {
        const text = element('p', {}, message.text);
        const bubble = element('div', { class: 'message ' + message.from }, text);
        log.append(bubble);

        const show = {
            text(value) {
                text.textContent = value;
                bubble.classList.remove('waiting');
                log.scrollTop = log.scrollHeight;
            },
            wait(label) {
                if (text.textContent === '') {
                    bubble.classList.add('waiting');
                    bubble.dataset.label = label;
                }
            },
            sources(sources) {
                const links = sources.filter(({ url }) => /^https?:\/\//.test(url)).map(({ url, title }) =>
                    element('li', {}, element('a', { href: url }, title)));
                if (links.length > 0) {
                    bubble.append(element('div', { class: 'sources' }, texts.sources, element('ul', {}, ...links)));
                }
                log.scrollTop = log.scrollHeight;
            },
        };
        show.sources(message.sources || []);

        return show;
    }

    function drawAll() {
        log.replaceChildren();
        addMessage({ from: 'assistant', text: texts.welcome });
        state.messages.forEach(addMessage);
    }

    function remember(message) {
        state.messages.push(message);
        storage.save(state);
    }

    async function* readLines(response) {
        const reader = response.body.pipeThrough(new TextDecoderStream()).getReader();
        let rest = '';
        for (;;) {
            const { value, done } = await reader.read();
            if (done) {
                return;
            }
            const lines = (rest + value).split('\n');
            rest = lines.pop();
            for (const line of lines) {
                yield JSON.parse(line);
            }
        }
    }

    async function ask(question) {
        const asked = { from: 'visitor', text: question };
        addMessage(asked);
        remember(asked);

        const answer = { from: 'assistant', text: '', sources: [] };
        const bubble = addMessage(answer);
        bubble.wait('');

        let error = 'unavailable';
        try {
            const response = await fetch(endpoint, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ question, conversation: state.conversation }),
            });

            for await (const line of readLines(response)) {
                if (line.searching) {
                    answer.text = answer.text.trim() && answer.text.trim() + '\n\n';
                    bubble.wait(texts.searching);
                } else if (line.text) {
                    answer.text += line.text;
                    bubble.text(answer.text);
                } else if (line.done) {
                    error = line.complete ? null : 'cut_off';
                    state.conversation = line.conversation;
                    answer.sources = line.sources;
                    bubble.sources(answer.sources);
                } else if (line.error) {
                    error = line.error;
                }
            }
        } catch {
            /* No connection, or the reply was not ours. The visitor sees "unavailable". */
        }

        if (error === 'conversation_full') {
            state.conversation = null;
        }
        if (error) {
            answer.text = (answer.text && answer.text + '\n\n') + (texts[error] || texts.unavailable);
            bubble.text(answer.text);
        }
        remember(answer);
    }

    function toggle(isOpen) {
        state.isOpen = isOpen;
        storage.save(state);
        panel.hidden = !isOpen;
        launcher.setAttribute('aria-expanded', String(isOpen));
        log.scrollTop = log.scrollHeight;
    }

    launcher.addEventListener('click', () => {
        toggle(panel.hidden);
        if (!panel.hidden) {
            input.focus();
        }
    });

    close.addEventListener('click', () => {
        toggle(false);
        launcher.focus();
    });

    panel.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            close.click();
        }
    });

    restart.addEventListener('click', () => {
        if (!send.disabled) {
            state.conversation = null;
            state.messages = [];
            storage.save(state);
            drawAll();
            input.focus();
        }
    });

    input.addEventListener('keydown', (event) => {
        /* While isComposing, Enter picks a character in Chinese or Japanese. */
        if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
            event.preventDefault();
            form.requestSubmit();
        }
    });

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const question = input.value.trim();
        if (question === '' || send.disabled) {
            return;
        }

        input.value = '';
        send.disabled = true;
        /* Screen readers wait for the whole answer instead of reading every piece. */
        log.setAttribute('aria-busy', 'true');
        await ask(question);
        log.removeAttribute('aria-busy');
        send.disabled = false;
    });

    /* The shadow root keeps the styles of the website and of the chat apart. */
    const host = element('div', { hidden: '' });
    const styles = element('link', { rel: 'stylesheet', href: stylesheet });
    styles.addEventListener('load', () => {
        host.removeAttribute('hidden');
        log.scrollTop = log.scrollHeight;
    });
    host.attachShadow({ mode: 'open' }).append(styles, panel, launcher);

    drawAll();
    document.body.append(host);
    toggle(state.isOpen);
})();
