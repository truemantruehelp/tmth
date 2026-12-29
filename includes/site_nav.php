<?php
// Public navigation uses same-origin root paths, independent of SITE_URL config.
$tmthNavBase = '';
$tmthNavUrl = static function (string $path) use ($tmthNavBase): string {
    return htmlspecialchars($tmthNavBase . '/' . ltrim($path, '/'), ENT_QUOTES, 'UTF-8');
};
$tmthCurrentPage = basename(parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) ?: 'index.php');
$tmthNavActive = static function (string $page) use ($tmthCurrentPage): string {
    return $tmthCurrentPage === $page ? ' aria-current="page"' : '';
};
?>
<style>
.tmth-site-header .tmth-mobile-gift {display:none}
@media screen and (max-width:960px) {
    .tmth-site-header .tmth-nav-wrap {gap:.45rem}
    .tmth-site-header .tmth-mobile-gift {
        display:inline-flex;
        margin-left:auto;
        padding:0 .75rem;
        min-height:44px;
        box-sizing:border-box;
    }
    .tmth-nav-menu .tmth-donate-link {display:none}
}
@media screen and (max-width:460px) {
    .tmth-site-header .tmth-nav-toggle span:last-child {display:none}
    .tmth-site-header .tmth-brand-name small {display:none}
}
@media screen and (max-width:365px) {
    .tmth-site-header .tmth-brand-name {display:none}
}
</style>
<header class="tmth-site-header"><div class="tmth-nav-wrap">
<a class="tmth-brand" href="<?= $tmthNavUrl('index.php') ?>" aria-label="True Man True Help home"><img src="<?= $tmthNavUrl('assets/images/tmth-mark.png') ?>" width="46" height="46" alt="" style="display:block; flex:none"><span class="tmth-brand-name">TRUE MAN TRUE HELP<small>SUPPORT · DIGNITY · OPPORTUNITY</small></span></a>
<a class="tmth-donate-link tmth-mobile-gift" href="<?= $tmthNavUrl('donate/') ?>">Donate</a>
<button class="tmth-nav-toggle" aria-label="Menu" type="button" aria-expanded="false" aria-controls="tmth-main-menu"><span class="tmth-menu-icon" aria-hidden="true"><i></i><i></i><i></i></span><span>Menu</span></button>
<div class="tmth-nav-menu" id="tmth-main-menu"><ul class="tmth-nav-links">
<li><a class="tmth-nav-link" href="<?= $tmthNavUrl('index.php') ?>"<?= $tmthNavActive('index.php') ?>>Home</a></li>
<li><details class="tmth-nav-group"><summary>Explore <span aria-hidden="true">⌄</span></summary><div class="tmth-nav-dropdown">
<?php if (!empty($_SESSION['password_authenticated']) && empty($_SESSION['guest_user']) && isset($pdo) && tmthRoleIs($pdo,'employee')): ?><a href="<?= $tmthNavUrl('employee.php') ?>">Employee portal</a><?php endif; ?>
<a href="<?= $tmthNavUrl('join.php') ?>">Careers, volunteering &amp; membership</a>
<a href="<?= $tmthNavUrl('accountability.php') ?>">Transparency &amp; impact</a><a href="<?= $tmthNavUrl('accountability.php?view=partners') ?>">Partner with us</a><a href="<?= $tmthNavUrl('accountability.php?view=concerns') ?>">Report a concern</a>
<a href="<?= $tmthNavUrl('campaigns.php') ?>"<?= $tmthNavActive('campaigns.php') ?>>Campaigns</a><a href="<?= $tmthNavUrl('new_applicants.php') ?>"<?= $tmthNavActive('new_applicants.php') ?>>New Applicants</a><a href="<?= $tmthNavUrl('gallery.php') ?>"<?= $tmthNavActive('gallery.php') ?>>Photo gallery</a><a href="<?= $tmthNavUrl('index.php#our-story') ?>">Our story</a><a href="<?= $tmthNavUrl('international_research.php') ?>"<?= $tmthNavActive('international_research.php') ?>>Research directory</a><a href="<?= $tmthNavUrl('research_publications.php') ?>"<?= $tmthNavActive('research_publications.php') ?>>Publications</a><a href="<?= $tmthNavUrl('community_comments.php') ?>"<?= $tmthNavActive('community_comments.php') ?>>Community comments</a>
</div></details></li>
<li><details class="tmth-nav-group"><summary>Services <span aria-hidden="true">⌄</span></summary><div class="tmth-nav-dropdown">
<a href="<?= $tmthNavUrl('how-to-use.php') ?>"<?= $tmthNavActive('how-to-use.php') ?>>How to use TMTH</a><a href="<?= $tmthNavUrl('programs.php') ?>"<?= $tmthNavActive('programs.php') ?>>GP care &amp; skills training</a><a href="<?= $tmthNavUrl('gp-prescription-access.php') ?>"<?= $tmthNavActive('gp-prescription-access.php') ?>>Find my prescription</a><a href="<?= $tmthNavUrl('application.php') ?>"<?= $tmthNavActive('application.php') ?>>Applications</a><a href="<?= $tmthNavUrl('track_application.php') ?>"<?= $tmthNavActive('track_application.php') ?>>Track application</a><a href="<?= $tmthNavUrl('services_guide.php') ?>"<?= $tmthNavActive('services_guide.php') ?>>Get the services guide</a><a href="<?= $tmthNavUrl('gp-world-guide.php') ?>"<?= $tmthNavActive('gp-world-guide.php') ?>>GP guide (Bangla)</a><a href="<?= $tmthNavUrl('verify_doctor_service.php') ?>"<?= $tmthNavActive('verify_doctor_service.php') ?>>Verify doctor service</a><a href="<?= $tmthNavUrl('verify_certificate.php') ?>"<?= $tmthNavActive('verify_certificate.php') ?>>Verify training certificate</a>
</div></details></li>
<li><a class="tmth-nav-link" href="<?= $tmthNavUrl('tmth_chat.php') ?>"<?= $tmthNavActive('tmth_chat.php') ?>>TMTH Chat</a></li><li><a class="tmth-nav-link" href="<?= $tmthNavUrl('index.php#footer-contact') ?>">Contact</a></li>
</ul><div class="tmth-nav-actions">
<?php if (isset($_SESSION['user_id'])): ?>
<?php $navRole=isset($pdo) && !empty($_SESSION['password_authenticated']) && empty($_SESSION['guest_user']) ? tmthActiveRole($pdo) : null; ?>
<?php if (!empty($_SESSION['password_authenticated']) && empty($_SESSION['guest_user'])): ?>
<a class="tmth-account-link" href="<?= $tmthNavUrl('roles.php') ?>">Switch role</a>
<a class="tmth-account-link" href="<?= $tmthNavUrl(tmthRoleDestination($navRole)) ?>">Dashboard<?= $navRole ? ' · '.htmlspecialchars(tmthRoleLabels()[$navRole],ENT_QUOTES,'UTF-8') : '' ?></a>
<?php else: ?><a class="tmth-account-link" href="<?= $tmthNavUrl('dashboard.php') ?>">Dashboard</a><?php endif; ?>
<?php if ($navRole==='donor' || !empty($_SESSION['guest_user'])): ?><a class="tmth-account-link" href="<?= $tmthNavUrl('donation_history.php') ?>">My Donations</a><?php endif; ?>
<?php if ($navRole==='donor'): ?><a class="tmth-account-link" href="<?= $tmthNavUrl('donation_history.php#statement') ?>">Email Statement</a><?php endif; ?>
<a class="tmth-account-link" href="<?= $tmthNavUrl('logout.php') ?>">Log out</a>
<?php else: ?><a class="tmth-account-link" href="<?= $tmthNavUrl('login.php') ?>"<?= $tmthNavActive('login.php') ?>>Log in</a><a class="tmth-account-link" href="<?= $tmthNavUrl('register.php') ?>"<?= $tmthNavActive('register.php') ?>>Join</a><?php endif; ?>
<a class="tmth-donate-link" href="<?= $tmthNavUrl('donate/') ?>">Donate <span aria-hidden="true">↗</span></a></div></div></div></header>
<script>(()=>{const h=document.querySelector('.tmth-site-header');if(!h)return;const b=h.querySelector('.tmth-nav-toggle'),m=h.querySelector('.tmth-nav-menu');const close=()=>{m.classList.remove('is-open');b.setAttribute('aria-expanded','false')};b.addEventListener('click',()=>{const open=m.classList.toggle('is-open');b.setAttribute('aria-expanded',String(open))});m.querySelectorAll('a').forEach(a=>a.addEventListener('click',close));document.addEventListener('keydown',e=>{if(e.key==='Escape'){close();m.querySelectorAll('details[open]').forEach(d=>d.removeAttribute('open'));b.focus()}});document.addEventListener('click',e=>{if(!h.contains(e.target)){close();m.querySelectorAll('details[open]').forEach(d=>d.removeAttribute('open'))}})})();</script>
