(() => {
    const form = document.querySelector('#tmth-chat-form');
    const messages = document.querySelector('#tmth-messages');
    const input = document.querySelector('#tmth-question');
    const send = form.querySelector('button[type="submit"]');

    const bangla = document.documentElement.lang === 'bn';
    const sendLabel = send.textContent;

    function addMessage(label, value, links = []) {
        const card = document.createElement('section');
        card.className = 'border rounded p-3';
        const heading = document.createElement('strong');
        heading.textContent = label;
        const text = document.createElement('p');
        text.className = 'mb-0 mt-1';
        text.style.whiteSpace = 'pre-wrap';
        text.style.overflowWrap = 'anywhere';
        text.textContent = value;
        card.append(heading, text);
        if (links.length) {
            const list = document.createElement('ul');
            list.className = 'mb-0 mt-2';
            for (const link of links) {
                const item = document.createElement('li');
                const anchor = document.createElement('a');
                anchor.textContent = link.label;
                anchor.href = link.url;
                item.append(anchor);
                list.append(item);
            }
            card.append(list);
        }
        messages.append(card);
    }

    document.querySelectorAll('[data-chat-question]').forEach(button => {
        button.addEventListener('click', () => {
            if (send.disabled) return;
            input.value = button.dataset.chatQuestion;
            form.requestSubmit();
        });
    });

    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (send.disabled) return;
        const question = input.value.trim();
        if (!question) return;
        if (window.tmthDoctorChat?.handle(question)) {
            input.value = '';
            return;
        }
        const body = new FormData(form);
        addMessage(bangla ? 'আপনি' : 'You', /password|passcode|\botp\b|পাসওয়ার্ড|ওটিপি/i.test(question) ? 'Account access question' : question);
        input.value = '';
        send.disabled = true;
        send.textContent = bangla ? 'পাঠানো হচ্ছে…' : 'Sending…';
        try {
            const response = await fetch('tmth_chat.php', {method: 'POST', body, cache: 'no-store'});
            const result = await response.json();
            addMessage('TMTH Assistant', result.text, result.links);
        } catch {
            addMessage('TMTH Assistant', bangla ? 'উত্তর পাওয়া যায়নি। আবার চেষ্টা করুন।' : 'Could not load an answer. Please try again.');
        } finally {
            send.disabled = false;
            send.textContent = sendLabel;
            input.focus();
        }
    });
})();
