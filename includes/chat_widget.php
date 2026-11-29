<style>
#tmth-chat-launch {
    position: fixed;
    z-index: 1031;
    inset: auto 1rem 4.65rem auto;
    min-height: 48px;
    padding: .65rem 1.1rem;
    border: 1px solid #09634a;
    border-radius: 999px;
    box-shadow: 0 8px 28px #143f3140;
    background: #09634a;
    color: #fff;
    font-weight: 700;
    text-decoration: none;
}
#tmth-side-chat {
    position: fixed;
    z-index: 1032;
    inset: auto 1rem 1rem auto;
    display: flex;
    flex-direction: column;
    width: min(27rem, calc(100vw - 2rem));
    height: min(41rem, calc(100vh - 5.25rem));
    height: min(41rem, calc(100dvh - 5.25rem));
    overflow: hidden;
    border: 1px solid #b4d4c8;
    border-radius: 1rem;
    background: #fff;
    box-shadow: 0 16px 58px #163d3250;
    visibility: hidden;
    transform: translateX(calc(100% + 1.5rem));
    transition: transform .24s ease, visibility 0s linear .24s;
}
#tmth-side-chat[data-open] { visibility: visible; transform: none; transition-delay: 0s; }
.tmth-side-chat-bar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: .45rem .85rem;
    background: #173e37;
    color: #fff;
}
.tmth-side-chat-bar button {
    width: 44px;
    height: 44px;
    border: 0;
    border-radius: .5rem;
    background: #2e5b51;
    color: #fff;
    font-size: 1.45rem;
    line-height: 1;
}
#tmth-side-chat iframe { display: block; width: 100%; height: 0; flex: 1 1 auto; border: 0; }
@media (prefers-reduced-motion: reduce) { #tmth-side-chat { transition: none; } }
</style>
<a id="tmth-chat-launch" href="tmth_chat.php" aria-controls="tmth-side-chat" aria-expanded="false" lang="bn">চ্যাট করুন</a>
<aside id="tmth-side-chat" aria-labelledby="tmth-side-chat-title" aria-hidden="true" inert>
    <div class="tmth-side-chat-bar">
        <strong id="tmth-side-chat-title">TMTH Assistant</strong>
        <button type="button" aria-label="চ্যাট বন্ধ করুন" lang="bn">×</button>
    </div>
    <iframe title="TMTH Assistant conversation" data-src="tmth_chat.php?embed=1"></iframe>
</aside>
<script>
(() => {
    const launcher = document.getElementById('tmth-chat-launch');
    const panel = document.getElementById('tmth-side-chat');
    const close = panel.querySelector('button');
    const frame = panel.querySelector('iframe');
    const storageKey = 'tmth-chat-greeting-seen';
    let opener = null;
    let welcomeTimer;

    function openPanel(trigger) {
        clearTimeout(welcomeTimer);
        opener = trigger;
        try { sessionStorage.setItem(storageKey, '1'); } catch {}
        if (!frame.hasAttribute('src')) frame.src = frame.dataset.src;
        panel.setAttribute('data-open', '');
        panel.removeAttribute('aria-hidden');
        panel.inert = false;
        launcher.setAttribute('aria-expanded', 'true');
        if (trigger) close.focus();
    }

    function closePanel() {
        if (panel.contains(document.activeElement)) (opener || launcher).focus();
        panel.removeAttribute('data-open');
        panel.setAttribute('aria-hidden', 'true');
        panel.inert = true;
        launcher.setAttribute('aria-expanded', 'false');
    }

    function onEscape(event) {
        if (event.key === 'Escape' && panel.hasAttribute('data-open')) closePanel();
    }

    for (const link of document.querySelectorAll('a[href="tmth_chat.php"]')) {
        link.addEventListener('click', event => {
            if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
            openPanel(link);
        });
    }
    close.addEventListener('click', closePanel);
    document.addEventListener('keydown', onEscape);
    frame.addEventListener('load', () => frame.contentDocument?.addEventListener('keydown', onEscape));

    try {
        if (!sessionStorage.getItem(storageKey)) {
            welcomeTimer = setTimeout(() => {
                if (document.activeElement !== document.body || document.visibilityState !== 'visible') return;
                openPanel(null);
            }, 1600);
        }
    } catch {}
})();
</script>
