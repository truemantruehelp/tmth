(() => {
    const panel = document.querySelector('#tmth-gp-service');
    const token = document.querySelector('#tmth-chat-form input[name="token"]');
    if (!panel || !token) return;

    let generation = 0;
    let privateTimer;
    const fieldInfo = {
        qualifications: ['Qualifications', 255],
        specialty: ['Specialty', 120],
        designation: ['Designation', 120],
        availability: ['Availability', 255],
        work_email: ['Work email', 150, 'email'],
        work_phone: ['Work phone', 40, 'tel'],
    };

    function text(tag, value) {
        const node = document.createElement(tag);
        node.textContent = value;
        return node;
    }

    function form(parent, label, fields, action, onSuccess = showAccount) {
        const node = document.createElement('form');
        node.className = 'border rounded p-3 my-2';
        for (const [name, title, type, max, value, optional] of fields) {
            const wrapper = text('label', title);
            wrapper.className = 'd-block mb-2';
            const input = document.createElement(type === 'textarea' ? 'textarea' : 'input');
            input.className = 'form-control';
            input.name = name;
            if (type !== 'textarea') input.type = type;
            input.maxLength = max;
            input.required = !optional;
            input.value = value ?? '';
            input.autocomplete = name === 'code' ? 'one-time-code' : name === 'new_password' ? 'new-password' : 'off';
            if (name === 'code') input.inputMode = 'numeric';
            wrapper.append(input);
            node.append(wrapper);
        }
        const feedback = text('p', '');
        feedback.setAttribute('role', 'status');
        const submit = text('button', label);
        submit.type = 'submit';
        submit.className = 'btn btn-success';
        node.append(submit, feedback);
        node.addEventListener('submit', async event => {
            event.preventDefault();
            const sequence = generation;
            submit.disabled = true;
            feedback.textContent = 'Please wait…';
            try {
                const reply = await request(action, new FormData(node));
                if (sequence !== generation) return;
                if (reply.error) feedback.textContent = reply.error;
                else onSuccess(reply);
            } catch {
                feedback.textContent = 'Could not connect. Please try again.';
            } finally {
                submit.disabled = false;
            }
        });
        parent.append(node);
        return node;
    }

    async function request(action, body = new FormData()) {
        body.set('token', token.value);
        body.set('action', action);
        const response = await fetch('gp-doctor-chat.php', {method: 'POST', body, cache: 'no-store'});
        return response.json();
    }

    function reset(title) {
        generation++;
        window.clearTimeout(privateTimer);
        panel.hidden = false;
        panel.className = 'border rounded p-3 mb-3';
        panel.replaceChildren(text('h2', title));
        return panel;
    }

    function showCode(reply) {
        reset('Verify your doctor account').append(text('p', reply.message));
        form(panel, 'Verify code', [['code', 'Email verification code', 'text', 8]], 'verify')
            .querySelector('input').focus();
    }

    function showAccount(reply) {
        const account = reply.dashboard;
        if (!account) return;
        reset('My doctor account').append(text('p', reply.message), text('p', account.name + ' · ' + account.status));
        privateTimer = window.setTimeout(() => {
            reset('Doctor services').append(text('p', 'The private session expired. Use Doctor status to verify again.'));
        }, account.secondsRemaining * 1000);
        panel.append(text('h3', 'Messages and announcements'));
        if (account.messageKey) {
            const details = document.createElement('details');
            details.append(text('summary', 'Message TMTH admin'));
            details.append(text('p', 'Use this for availability, contact updates or account questions. Keep patient details out of this inbox.'));
            const messageForm = form(details, 'Send message to admin', [
                ['message', 'Your message', 'textarea', 1000],
            ], 'message_admin');
            const key = document.createElement('input');
            key.type = 'hidden';
            key.name = 'submission_key';
            key.value = account.messageKey;
            messageForm.append(key);
            panel.append(details);
        }
        if (!account.notices.length) panel.append(text('p', 'No messages yet.'));
        for (const item of account.notices) {
            const audience = {all: 'All doctors', private: 'TMTH admin', sent: 'You → TMTH admin'}[item.audience] ?? 'Message';
            panel.append(text('p', audience + ' · ' + item.created_at + ' · ' + item.message));
        }
        const pages = [
            [account.noticePage > 0, 'Newer messages', account.noticePage - 1],
            [account.moreNotices, 'Older messages', account.noticePage + 1],
        ];
        for (const [available, label, page] of pages) {
            if (!available) continue;
            const button = text('button', label);
            button.type = 'button';
            button.className = 'btn btn-outline-secondary me-2 mb-2';
            button.addEventListener('click', async () => {
                const sequence = generation;
                const body = new FormData();
                body.set('notice_page', page);
                button.disabled = true;
                try {
                    const reply = await request('status', body);
                    if (sequence !== generation) return;
                    if (reply.error) panel.append(text('p', reply.error));
                    else showAccount(reply);
                } catch {
                    if (sequence === generation) panel.append(text('p', 'Messages could not be loaded.'));
                } finally {
                    button.disabled = false;
                }
            });
            panel.append(button);
        }
        panel.append(text('h3', 'Service certificates'));
        if (!account.certificates.length) panel.append(text('p', 'No service certificates issued yet.'));
        for (const item of account.certificates) {
            const link = text('a', item.service_role + ' · ' + item.served_from + ' to ' + item.served_until);
            link.href = 'gp-my-certificate.php?id=' + encodeURIComponent(item.certificate_id);
            link.target = '_blank';
            link.rel = 'noopener noreferrer';
            const row = document.createElement('p');
            row.append(link);
            panel.append(row);
        }
        if (account.profile) {
            const details = document.createElement('details');
            details.append(text('summary', account.profilePending ? 'Profile update pending review' : 'Request a profile update'));
            const fields = Object.entries(fieldInfo).map(([key, [label, length, type]]) =>
                [key, label, type ?? 'text', length, account.profile[key], true]);
            form(details, 'Send profile update for review', fields, 'profile');
            panel.append(details);
        }
        if (account.canPassword) {
            const details = document.createElement('details');
            details.append(text('summary', 'Set or reset doctor dashboard password'));
            form(details, 'Save dashboard password', [
                ['new_password', 'New password (minimum 12 characters)', 'password', 72],
            ], 'password');
            const dashboard = text('a', 'Sign in to the doctor dashboard');
            dashboard.href = 'login.php?next=programs';
            dashboard.target = '_top';
            panel.append(details, dashboard);
        }
        const end = text('button', 'Close private session');
        end.type = 'button';
        end.className = 'btn btn-outline-secondary d-block mt-2';
        end.addEventListener('click', async () => {
            end.disabled = true;
            try {
                await request('end');
                reset('Doctor services').append(text('p', 'Private session closed.'));
            } catch {
                reset('Doctor services').append(text('p', 'The screen was cleared. Reload TMTH to verify again.'));
            }
        });
        panel.append(end);
    }

    function start(service) {
        if (service === 'register') {
            reset('Doctor registration').append(text('p', 'Enter your details here. TMTH will verify your email before submitting your application.'));
            form(panel, 'Send email verification code', [
                ['registration', 'BMDC registration number', 'text', 60],
                ['phone', 'Mobile number', 'tel', 30],
                ['name', 'Full professional name', 'text', 100],
                ['email', 'Email address', 'email', 100],
            ], 'register', showCode).querySelector('input').focus();
        } else {
            reset('Doctor status, profile and certificates').append(text('p', 'Enter your mobile or BMDC registration number to find your doctor account.'));
            form(panel, 'Continue', [['identifier', 'Mobile or BMDC registration number', 'text', 60]], 'lookup', showCode)
                .querySelector('input').focus();
        }
    }

    document.querySelectorAll('[data-gp-service]').forEach(button => {
        button.addEventListener('click', () => start(button.dataset.gpService));
    });

    window.tmthDoctorChat = {
        handle(question) {
            if (/\b(?:doctor|gp|bmdc|bmi)\b.*\b(?:register|registration|apply)\b|\bregister\b.*\bdoctor\b|চিকিৎসক.*নিবন্ধন|ডাক্তার.*নিবন্ধন/i.test(question)) {
                start('register');
                return true;
            }
            if (/\bmy\s+(?:doctor\s+)?(?:application\s+)?status\b|\b(?:doctor|bmdc|bmi)\b.*\b(?:status|profile|certificate)\b|\b(?:message|write to|contact)\b.{0,20}\b(?:tmth\s+)?admin\b|অ্যাডমিন.*মেসেজ|আমার.*অবস্থা|চিকিৎসক.*(?:অবস্থা|সনদ|প্রোফাইল)/i.test(question)) {
                start('lookup');
                return true;
            }
            return false;
        },
    };
})();
