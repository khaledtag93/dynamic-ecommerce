<style>
/* Shared discovery shell. Existing theme tokens and Bootstrap components remain authoritative. */
.retail-header{background:var(--lc-surface);backdrop-filter:none;box-shadow:none;border-bottom:1px solid var(--lc-border)}
.retail-topbar{background:var(--lc-secondary);font-size:.78rem}
.retail-topbar__inner{min-height:32px;gap:.5rem}
.retail-navbar{background:var(--lc-surface);border:0}
.retail-navbar__grid{padding:.65rem 0;gap:.8rem;grid-template-columns:minmax(180px,270px) minmax(200px,1fr) auto}
.retail-brand{min-width:0;gap:.6rem;text-decoration:none}
.retail-brand__logo{width:44px;height:44px;border-radius:var(--lc-control-radius);background:var(--lc-soft);box-shadow:none;color:var(--lc-primary-dark)}
.retail-brand__logo img{object-fit:contain}
.retail-brand__copy{min-width:0}
.retail-brand__copy strong{font-weight:750;line-height:1.25;overflow-wrap:anywhere}
.retail-brand__copy small{font-weight:400;line-height:1.4}
.retail-search{height:46px;box-shadow:none;background:var(--lc-surface);border-radius:var(--lc-control-radius);border:1px solid var(--lc-border)}
.retail-search:focus-within{outline:2px solid var(--lc-primary);outline-offset:2px}
.retail-search button{background:var(--lc-primary-dark);color:var(--lc-btn-text);padding:.45rem .8rem;font-weight:700;min-height:36px}
.retail-actions{gap:.4rem;min-width:0}
.retail-action,.retail-menu-toggle{min-height:44px;box-shadow:none;border-color:var(--lc-border);background:var(--lc-surface);font-weight:650;padding:.5rem .65rem}
.retail-nav-row{min-height:46px;gap:.65rem}
.retail-category-button{border-radius:var(--lc-control-radius);box-shadow:none;background:var(--lc-primary-dark);color:var(--lc-btn-text);font-weight:700;padding:.6rem .8rem;min-height:44px}
.retail-links a,.retail-link-button{font-weight:650;padding:.55rem .7rem;border-radius:var(--lc-control-radius);min-height:44px;display:inline-flex;align-items:center}
.retail-mega-menu{border:1px solid var(--lc-border);border-radius:var(--lc-card-radius);box-shadow:0 12px 28px rgba(15,23,42,.10);background:var(--lc-surface)}
.retail-mega-category{min-width:0}.retail-mega-category span:last-child{min-width:0;overflow-wrap:anywhere}
.flowra-mobile-nav{display:none}
.flowra-search-shell .retail-navbar__grid{grid-template-columns:minmax(0,1fr) auto}
@media(max-width:1199.98px){
 .retail-navbar__grid{grid-template-columns:minmax(0,1fr) auto}
 .retail-search--mobile{margin:0 0 .65rem}
 .retail-nav-row{padding:.6rem 0}
 .retail-links{gap:.4rem}
}
@media(max-width:767.98px){
 .retail-topbar__inner{justify-content:space-between;flex-wrap:nowrap}
 .retail-topbar__message{min-width:0;text-align:start;font-size:.72rem}
 .retail-topbar__actions{width:auto;flex:none}
 .retail-topbar__message span{overflow-wrap:anywhere}
 .retail-brand__logo{width:36px;height:36px}
 .retail-brand__copy strong{font-size:.95rem}
 .retail-navbar__grid{gap:.45rem;padding:.5rem 0}
 .flowra-browse-shell{padding-bottom:calc(76px + env(safe-area-inset-bottom))}
 .flowra-browse-shell .retail-action--cart{display:none!important}
 .flowra-mobile-nav{position:fixed;z-index:1025;inset-inline:0;bottom:0;display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:.1rem;background:var(--lc-surface);border-top:1px solid var(--lc-border);padding:.35rem .3rem calc(.35rem + env(safe-area-inset-bottom))}
 .flowra-mobile-nav a{position:relative;min-width:0;min-height:52px;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:.18rem;padding:.18rem;color:var(--lc-text);text-decoration:none;text-align:center;font-size:.68rem;line-height:1.2;font-weight:600}
 .flowra-mobile-nav a i{font-size:1.18rem;line-height:1.15}
 .flowra-mobile-nav a span{overflow-wrap:anywhere}
 .flowra-mobile-nav a[aria-current="page"]{color:var(--lc-primary-dark);background:var(--lc-soft);border-radius:var(--lc-control-radius)}
 .flowra-mobile-nav a:focus-visible{outline:2px solid var(--lc-primary);outline-offset:-2px}
 .flowra-mobile-nav em{position:absolute;inset-block-start:0;inset-inline-start:calc(50% + .45rem);min-width:1.1rem;padding:.13rem .2rem;border-radius:999px;background:var(--lc-primary-dark);color:var(--lc-btn-text);font-style:normal;font-size:.65rem}
 .flowra-browse-shell .lc-toast-stack--live{bottom:calc(76px + env(safe-area-inset-bottom))}
 .flowra-browse-shell{scroll-padding-bottom:calc(76px + env(safe-area-inset-bottom))}
 .retail-nav-collapse.show{max-height:var(--retail-nav-available-height,calc(100dvh - 11rem))}
}
</style>
