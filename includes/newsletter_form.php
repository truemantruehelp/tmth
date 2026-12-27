<section lang="bn" class="tmth-news" aria-labelledby="tmth-news-title">
<style>
.tmth-news{background:#123f35;color:#fff;padding:36px max(5%,(100% - 1120px)/2);display:flex;align-items:center;gap:24px;flex-wrap:wrap;border-bottom:1px solid #ffffff30;text-align:left}
.tmth-news div,.tmth-news form{flex:1 1 360px;min-width:0;margin:0}
.tmth-news h2{font:700 25px/1.45 system-ui;color:white;margin:0 0 6px}
.tmth-news p{font:16px/1.6 system-ui;color:#d4e9df;margin:0}
.tmth-news form{display:flex;flex-wrap:wrap;gap:8px}
.tmth-news input,.tmth-news button{border:0;border-radius:10px;padding:13px 16px;color:#123f35;font:600 16px/1.5 system-ui}
.tmth-news input{background:white;flex:2 1 200px;min-width:0}
.tmth-news button{background:#f1c879;cursor:pointer;flex:1 1 auto}
.tmth-news button:hover{background:#ffdf9e}
</style>
<div>
<h2 id="tmth-news-title">নিয়মিত নিউজলেটার পেতে সাবস্ক্রাইব করুন</h2>
<p>টিএমটিএইচের কাজ ও নতুন উদ্যোগের খবর ইমেইলে পান। যেকোনো সময় সদস্যতা বাতিল করতে পারবেন।</p>
</div>
<form action="/newsletter.php" method="post">
<input type="email" name="email" aria-label="আপনার ইমেইল ঠিকানা" placeholder="আপনার ইমেইল ঠিকানা" autocomplete="email" maxlength="254" required>
<button type="submit" name="action" value="join">সাবস্ক্রাইব করুন →</button>
</form>
</section>

<style>
#tmth-invite{position:fixed;left:16px;bottom:calc(16px + env(safe-area-inset-bottom));z-index:1040;box-sizing:border-box;width:min(380px,100vw - 32px);max-height:78dvh;overflow:auto;overflow-wrap:anywhere;display:block;padding:20px;border-radius:18px;box-shadow:0 10px 40px #08291e42}
#tmth-invite[hidden]{display:none}
#tmth-invite h2{font-size:21px;padding-right:36px}
#tmth-invite form{margin-top:14px}
#tmth-invite input{box-sizing:border-box;width:100%}
#tmth-invite .dismiss{position:absolute;top:6px;right:6px;background:transparent;color:white;font-size:26px;padding:0;width:44px;height:44px}
#tmth-invite :focus-visible{outline:3px solid white;outline-offset:2px}
@media(prefers-reduced-motion:no-preference){
  #tmth-invite{animation:tmth-arrive .38s ease-out}
  @keyframes tmth-arrive{from{opacity:0;transform:translateY(18px)}}
}
</style>
<script>
(() => {
  const source = document.getElementById('tmth-news-title')?.closest('section');
  if (!source || !['/', '/index.php'].includes(location.pathname)) return;
  const key = 'tmth.news.next';
  function snooze(days) {
    try { localStorage.setItem(key, String(Date.now() + days * 86400000)); } catch {}
  }
  let card;
  function hide() {
    clearTimeout(timer);
    card?.remove();
    card = null;
  }
  function dismiss() {
    snooze(7);
    hide();
  }
  const timer = setTimeout(() => {
    try { if (Number(localStorage.getItem(key)) > Date.now()) return; } catch {}
    if (document.hidden || source.getBoundingClientRect().top < innerHeight ||
        document.activeElement.matches('input,textarea,select,[contenteditable]') ||
        document.querySelector('dialog[open],.modal.show,[aria-modal="true"]:not([hidden])')) return;
    card = document.createElement('aside');
    card.id = 'tmth-invite';
    card.className = 'tmth-news';
    card.lang = 'bn';
    card.setAttribute('aria-labelledby', 'tmth-invite-title');
    card.innerHTML = '<button type="button" class="dismiss" aria-label="বন্ধ করুন">×</button>' +
      '<h2 id="tmth-invite-title">আমাদের খবর ইমেইলে পান</h2>' +
      '<p>নতুন উদ্যোগের খবর পেতে সাবস্ক্রাইব করুন। যেকোনো সময় সদস্যতা বাতিল করতে পারবেন।</p>';
    card.querySelector('button').onclick = dismiss;
    const form = source.querySelector('form').cloneNode(true);
    form.reset();
    form.addEventListener('submit', () => snooze(1));
    card.append(form);
    document.body.append(card);
    snooze(1);
  }, 5000);
  source.addEventListener('submit', () => { snooze(1); hide(); });
  document.addEventListener('keydown', e => {
    if (card && e.key === 'Escape' && !e.defaultPrevented) dismiss();
  });
  window.addEventListener('pagehide', hide);
})();
</script>
