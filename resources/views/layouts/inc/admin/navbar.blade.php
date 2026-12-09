@php($adminBrandPath = \App\Support\AdminBranding::resolveMediaPath($storeSettings['admin_logo_path'] ?? $storeSettings['admin_logo'] ?? $storeSettings['logo_path'] ?? $storeSettings['logo'] ?? null, 'admin_logo'))
@php($adminUser = auth()->user())
@php($canAdmin = fn (string $permission): bool => $adminUser && $adminUser->hasPermission($permission))
@php($adminHomeRoute = $canAdmin('dashboard.view') ? route('admin.dashboard') : ($canAdmin('orders.view') ? route('admin.orders.index') : ($canAdmin('catalog.manage') ? route('admin.products.index') : (Route::has('frontend.home') ? route('frontend.home') : url('/')))))
<nav class="navbar col-lg-12 col-12 p-0 fixed-top d-flex flex-row admin-topbar">
    <div class="navbar-brand-wrapper d-flex justify-content-center">
        <div class="navbar-brand-inner-wrapper d-flex justify-content-between align-items-center w-100 px-3">
            <a class="navbar-brand brand-logo admin-brand" href="{{ $adminHomeRoute }}">
                @if($adminBrandPath)
                    <span class="admin-brand-mark admin-brand-mark-image">
                        <img src="{{ \App\Support\AdminBranding::mediaUrl($adminBrandPath, 'admin_logo') }}" alt="{{ $storeSettings['project_name'] ?? $storeSettings['store_name'] ?? 'Storefront' }}">
                    </span>
                @else
                    <span class="admin-brand-mark">
                        <i class="mdi mdi-storefront-outline"></i>
                    </span>
                @endif

                <span class="admin-brand-text">
                    <strong>{{ $storeSettings['project_name'] ?? $storeSettings['store_name'] ?? 'Storefront' }}</strong>
                    <small>{{ __('Merchant workspace') }}</small>
                </span>
            </a>

            <a class="navbar-brand brand-logo-mini admin-brand-mini" href="{{ $adminHomeRoute }}">
                @if($adminBrandPath)
                    <span class="admin-brand-mark admin-brand-mark-image">
                        <img src="{{ \App\Support\AdminBranding::mediaUrl($adminBrandPath, 'admin_logo') }}" alt="{{ $storeSettings['project_name'] ?? $storeSettings['store_name'] ?? 'Storefront' }}">
                    </span>
                @else
                    <span class="admin-brand-mark">
                        <i class="mdi mdi-storefront-outline"></i>
                    </span>
                @endif
            </a>

            <button class="navbar-toggler align-self-center" type="button" data-toggle="minimize">
                <span class="mdi mdi-menu"></span>
            </button>
        </div>
    </div>

    <div class="navbar-menu-wrapper admin-topbar-shell d-flex align-items-center justify-content-between px-3 px-lg-4">
        <div class="admin-topbar-start d-flex align-items-center gap-2 gap-lg-3 flex-grow-1">
            <button class="navbar-toggler d-lg-none align-self-center admin-mobile-sidebar-toggle-inline" type="button" data-toggle="offcanvas" aria-controls="sidebar" aria-expanded="false" data-close-label="{{ __('Close navigation') }}" aria-label="{{ __('Toggle sidebar') }}">
                <span class="mdi mdi-menu"></span>
            </button>

            <a class="admin-mobile-brand" href="{{ $adminHomeRoute }}" aria-label="{{ $storeSettings['project_name'] ?? $storeSettings['store_name'] ?? __('Admin Dashboard') }}">
                @if($adminBrandPath)
                    <span class="admin-mobile-brand__mark admin-brand-mark-image">
                        <img src="{{ \App\Support\AdminBranding::mediaUrl($adminBrandPath, 'admin_logo') }}" alt="">
                    </span>
                @else
                    <span class="admin-mobile-brand__mark"><i class="mdi mdi-storefront-outline"></i></span>
                @endif
            </a>

            @if($canAdmin('dashboard.view'))
            <form action="{{ route('admin.dashboard') }}" method="GET" class="admin-topbar-search d-none d-lg-flex align-items-center">
                <i class="mdi mdi-magnify"></i>
                <input type="text" name="q" class="form-control border-0 bg-transparent shadow-none" placeholder="{{ __('Search products, orders, customers, and coupons') }}" value="{{ request('q') }}" aria-label="{{ __('Search admin workspace') }}">
                @if(request()->filled('q'))
                    <a class="admin-topbar-search-clear" href="{{ route('admin.dashboard') }}" aria-label="{{ __('Clear search') }}" title="{{ __('Clear search') }}"><i class="mdi mdi-close-circle-outline"></i></a>
                @endif
                <kbd class="admin-topbar-search-shortcut" aria-hidden="true">/</kbd>
            </form>
            @endif
        </div>

        <ul class="navbar-nav navbar-nav-right align-items-center gap-2 gap-lg-3">
            <li class="nav-item d-flex align-items-center admin-language-slot">
                @include('layouts.inc.language-switcher', ['class' => 'language-switcher-admin', 'variant' => 'admin-compact'])
            </li>

            @if($canAdmin('notifications.view'))
            <li class="nav-item d-flex align-items-center admin-notification-slot">
                <a class="admin-topbar-action admin-topbar-action--icon admin-topbar-action--notifications" href="{{ route('admin.notifications.index') }}" aria-label="{{ __('Notifications') }}" title="{{ __('Notifications') }}">
                    <i class="mdi mdi-bell-outline"></i>
                    @if($authNotificationCount > 0)
                        <span class="admin-topbar-count">{{ $authNotificationCount > 99 ? '99+' : $authNotificationCount }}</span>
                        <span class="admin-topbar-dot" aria-hidden="true"></span>
                    @endif
                </a>
            </li>
            @endif

            @if($canAdmin('catalog.manage') || $canAdmin('promotions.manage') || $canAdmin('orders.view'))
            <li class="nav-item d-none d-xl-flex align-items-center position-relative admin-menu-wrap admin-quick-create-slot">
                <button type="button" class="admin-topbar-action admin-custom-menu-toggle" data-admin-menu-target="quick-create-menu" aria-expanded="false" aria-controls="quick-create-menu" aria-haspopup="menu">
                    <i class="mdi mdi-plus-circle-outline"></i>
                    <span class="d-none d-xxl-inline">{{ __('Quick create') }}</span>
                    <i class="mdi mdi-chevron-down admin-menu-chevron"></i>
                </button>

                <div class="admin-custom-menu" id="quick-create-menu" role="menu" hidden>
                    @if($canAdmin('catalog.manage'))
                        <a class="admin-custom-menu__item" role="menuitem" href="{{ route('admin.products.create') }}"><i class="mdi mdi-package-variant-closed"></i><span>{{ __('New product') }}</span></a>
                        <a class="admin-custom-menu__item" role="menuitem" href="{{ route('admin.categories.create') }}"><i class="mdi mdi-shape-outline"></i><span>{{ __('New category') }}</span></a>
                    @endif
                    @if($canAdmin('promotions.manage'))<a class="admin-custom-menu__item" role="menuitem" href="{{ route('admin.coupons.create') }}"><i class="mdi mdi-ticket-percent-outline"></i><span>{{ __('New coupon') }}</span></a>@endif
                    @if($canAdmin('orders.view'))<a class="admin-custom-menu__item" role="menuitem" href="{{ route('admin.orders.index') }}"><i class="mdi mdi-cart-outline"></i><span>{{ __('Review orders') }}</span></a>@endif
                </div>
            </li>
            @endif

            <li class="nav-item nav-profile position-relative admin-menu-wrap admin-profile-slot">
                <button type="button" class="nav-link admin-profile-trigger admin-custom-menu-toggle" data-admin-menu-target="profile-menu" aria-expanded="false" aria-controls="profile-menu" aria-haspopup="menu">
                    <span class="admin-profile-avatar">
                        {{ strtoupper(substr(Auth::user()->name ?? 'A', 0, 1)) }}
                    </span>
                    <span class="nav-profile-name d-none d-xl-inline"><span translate="no">{{ Auth::user()->name }}</span></span>
                    <i class="mdi mdi-chevron-down admin-menu-chevron"></i>
                </button>

                <div class="admin-custom-menu admin-custom-menu--profile" id="profile-menu" role="menu" hidden>
                    <div class="admin-profile-menu__header">
                        <div class="admin-profile-menu__name"><span translate="no">{{ Auth::user()->name }}</span></div>
                        <div class="admin-profile-menu__email"><span translate="no">{{ Auth::user()->email }}</span></div>
                    </div>

                    <div class="admin-custom-menu__divider"></div>

                    @if($canAdmin('dashboard.view'))
                    <a class="admin-custom-menu__item" role="menuitem" href="{{ route('admin.dashboard') }}">
                        <i class="mdi mdi-view-dashboard-outline"></i>
                        <span>{{ __('Admin dashboard') }}</span>
                    </a>
                    @endif

                    @if($canAdmin('notifications.view'))
                    <a class="admin-custom-menu__item" role="menuitem" href="{{ route('admin.notifications.index') }}">
                        <i class="mdi mdi-bell-outline"></i>
                        <span>{{ __('Notifications') }}</span>
                        @if($authNotificationCount > 0)
                            <span class="admin-custom-menu__count">{{ $authNotificationCount }}</span>
                        @endif
                    </a>
                    @endif

                    @if($canAdmin('settings.manage'))
                    <a class="admin-custom-menu__item" role="menuitem" href="{{ route('admin.settings.notifications') }}">
                        <i class="mdi mdi-bell-cog-outline"></i>
                        <span>{{ __('Notification Center') }}</span>
                    </a>
                    @endif

                    @if($canAdmin('deploy.manage'))
                    <a class="admin-custom-menu__item" role="menuitem" href="{{ route('admin.settings.deploy-center') }}">
                        <i class="mdi mdi-rocket-launch-outline"></i>
                        <span>{{ __('Deploy Center') }}</span>
                    </a>
                    @endif

                    <a class="admin-custom-menu__item" role="menuitem" href="{{ Route::has('frontend.home') ? route('frontend.home') : url('/') }}" target="_blank" rel="noopener">
                            <i class="mdi mdi-storefront-outline"></i>
                            <span>{{ __('View storefront') }}</span>
                        </a>


                    @if($canAdmin('orders.view'))
                        <a class="admin-custom-menu__item" role="menuitem" href="{{ route('admin.orders.index') }}">
                            <i class="mdi mdi-cart-outline"></i>
                            <span>{{ __('Orders') }}</span>
                        </a>
                    @endif

                    <div class="admin-custom-menu__divider"></div>

                    <a class="admin-custom-menu__item admin-custom-menu__item--danger" role="menuitem" href="{{ route('logout') }}" onclick="event.preventDefault(); document.getElementById('logout-form').submit();">
                        <i class="mdi mdi-logout"></i>
                        <span>{{ __('Sign out') }}</span>
                    </a>

                    <form id="logout-form" action="{{ route('logout') }}" method="POST" class="d-none">
                        @csrf
                    </form>
                </div>
            </li>
        </ul>
    </div>
</nav>


<style>

.admin-topbar-search { position: relative; }
.admin-topbar-search-clear {
    width: 2rem;
    height: 2rem;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex: 0 0 auto;
    border-radius: 999px;
    color: var(--admin-muted);
    text-decoration: none;
}
.admin-topbar-search-clear:hover,
.admin-topbar-search-clear:focus-visible {
    color: var(--admin-primary-dark);
    background: color-mix(in srgb, var(--admin-primary) 9%, transparent);
    outline: none;
}
.admin-topbar-search-shortcut {
    min-width: 1.7rem;
    height: 1.7rem;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex: 0 0 auto;
    border: 1px solid var(--admin-border);
    border-bottom-width: 2px;
    border-radius: .45rem;
    background: var(--admin-surface);
    color: var(--admin-muted);
    font: inherit;
    font-size: .75rem;
    font-weight: 800;
}
.admin-mobile-sidebar-toggle-inline {
    width: 2.85rem;
    height: 2.85rem;
    padding: 0;
    border-radius: 999px;
    display: none;
    align-items: center;
    justify-content: center;
    flex: 0 0 auto;
    border: 1px solid var(--admin-border);
    background: color-mix(in srgb, var(--admin-surface) 92%, white);
    color: var(--admin-text);
    box-shadow: 0 14px 32px color-mix(in srgb, var(--admin-sidebar) 18%, transparent);
}
.admin-mobile-sidebar-toggle-inline i,
.admin-mobile-sidebar-toggle-inline .mdi {
    font-size: 1.3rem;
}

.admin-mobile-sidebar-toggle-inline:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 4px color-mix(in srgb, var(--admin-primary) 22%, transparent),
                0 14px 32px color-mix(in srgb, var(--admin-sidebar) 18%, transparent);
}

.admin-custom-menu-toggle {
    border: 0;
    background: transparent;
}
.admin-menu-wrap { position: relative; }
.admin-menu-chevron {
    font-size: 1rem;
    opacity: .8;
    transition: transform .2s ease;
}
.admin-custom-menu-toggle.is-open .admin-menu-chevron {
    transform: rotate(180deg);
}
.admin-custom-menu {
    position: absolute;
    top: calc(100% + 10px);
    inset-inline-end: 0;
    min-width: 280px;
    background: var(--admin-surface);
    border: 1px solid var(--admin-border);
    border-radius: 18px;
    box-shadow: var(--admin-shadow);
    padding: .6rem;
    z-index: 1080;
}
.admin-custom-menu--profile { min-width: 290px; }
.admin-custom-menu__item {
    display: flex;
    align-items: center;
    gap: .7rem;
    width: 100%;
    padding: .8rem .9rem;
    border-radius: 14px;
    color: var(--admin-text);
    text-decoration: none;
    font-weight: 700;
}
.admin-custom-menu__item i {
    font-size: 1.1rem;
    color: var(--admin-primary-dark);
    flex: 0 0 auto;
}
.admin-custom-menu__item:hover {
    background: color-mix(in srgb, var(--admin-primary-soft) 55%, white);
    color: var(--admin-text);
    text-decoration: none;
}
.admin-custom-menu__divider {
    height: 1px;
    background: var(--admin-border);
    margin: .45rem 0;
}
.admin-custom-menu__count {
    margin-inline-start: auto;
    min-width: 24px;
    height: 24px;
    padding: 0 .4rem;
    border-radius: 999px;
    background: #ff5a4f;
    color: #fff;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: .72rem;
    font-weight: 800;
}
.admin-custom-menu__item--danger,
.admin-custom-menu__item--danger i { color: #8f1d1d; }
html[dir='rtl'] .admin-custom-menu { inset-inline-end: 0; inset-inline-start: auto; text-align: right; }
html[dir='ltr'] .admin-custom-menu { inset-inline-start: auto; inset-inline-end: 0; text-align: left; }
.admin-mobile-brand {
    display: none;
    align-items: center;
    justify-content: center;
    flex: 0 0 auto;
    text-decoration: none;
}
.admin-mobile-brand__mark {
    width: 2.55rem;
    height: 2.55rem;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: .85rem;
    background: linear-gradient(135deg, var(--admin-primary), var(--admin-accent));
    color: #fff;
    overflow: hidden;
}
.admin-mobile-brand__mark img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

@media (max-width: 1199.98px), (pointer: coarse) and (max-width: 1366px) {
    .admin-topbar {
        min-height: 64px !important;
        height: 64px !important;
        flex-wrap: nowrap !important;
        overflow: visible !important;
    }

    .admin-topbar .navbar-brand-wrapper {
        display: none !important;
    }

    .admin-topbar .navbar-menu-wrapper {
        width: 100% !important;
        height: 64px !important;
        min-width: 0 !important;
        padding-inline: .7rem !important;
    }

    .admin-topbar-shell {
        min-height: 64px !important;
        gap: .5rem !important;
    }

    .admin-topbar-start {
        flex: 0 0 auto !important;
        min-width: 0;
        gap: .45rem !important;
    }

    .admin-mobile-sidebar-toggle-inline,
    .admin-mobile-brand {
        display: inline-flex !important;
    }

    .admin-topbar .navbar-nav-right {
        margin: 0 !important;
        margin-inline-start: auto !important;
        flex: 0 0 auto !important;
        min-width: 0;
        flex-direction: row !important;
        flex-wrap: nowrap !important;
        align-items: center !important;
        gap: .35rem !important;
    }

    .admin-topbar .navbar-menu-wrapper .navbar-nav .nav-item {
        margin: 0 !important;
    }

    .admin-language-slot .language-switcher__label,
    .admin-language-slot .language-switcher__name {
        display: none !important;
    }

    .admin-language-slot .language-switcher__group {
        gap: .12rem !important;
        padding: .18rem !important;
        box-shadow: none !important;
    }

    .admin-language-slot .language-switcher__link {
        gap: 0 !important;
        padding: .22rem !important;
    }

    .admin-language-slot .language-switcher__code {
        width: 2rem !important;
        height: 2rem !important;
    }

    .admin-topbar-action--icon,
    .admin-profile-trigger {
        width: 2.85rem !important;
        height: 2.85rem !important;
        min-height: 2.85rem !important;
        padding: 0 !important;
        justify-content: center !important;
    }

    .admin-profile-trigger .nav-profile-name,
    .admin-profile-trigger .admin-menu-chevron {
        display: none !important;
    }

    .admin-profile-avatar {
        width: 34px;
        height: 34px;
    }

    .admin-custom-menu {
        position: fixed;
        top: 72px;
        inset-inline-end: 12px;
        min-width: min(320px, calc(100vw - 24px));
        max-width: calc(100vw - 24px);
        max-height: calc(100dvh - 84px);
        overflow-y: auto;
        overscroll-behavior: contain;
        -webkit-overflow-scrolling: touch;
    }
}

@media (max-width: 575.98px) {
    .admin-mobile-brand,
    .admin-quick-create-slot {
        display: none !important;
    }

    .admin-topbar .navbar-menu-wrapper {
        padding-inline: .5rem !important;
    }

    .admin-topbar-start {
        flex: 0 0 auto !important;
    }

    .admin-topbar .navbar-nav-right {
        flex: 0 1 auto !important;
        max-width: calc(100vw - 4.9rem);
        justify-content: flex-end;
        overflow: visible !important;
        gap: .25rem !important;
    }

    html[dir='rtl'] .admin-topbar .navbar-nav-right {
        justify-content: flex-start;
    }

    .admin-profile-slot,
    .admin-notification-slot,
    .admin-language-slot {
        flex: 0 0 auto !important;
    }

    .admin-profile-trigger {
        margin: 0 !important;
    }
}

@media (max-width: 359.98px) {
    .admin-language-slot .language-switcher__link {
        padding: .12rem !important;
    }

    .admin-language-slot .language-switcher__code {
        width: 1.75rem !important;
        height: 1.75rem !important;
    }

    .admin-topbar-action--icon,
    .admin-profile-trigger,
    .admin-mobile-sidebar-toggle-inline {
        width: 2.65rem !important;
        height: 2.65rem !important;
        min-height: 2.65rem !important;
    }
}
</style>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const toggles = Array.from(document.querySelectorAll('.admin-custom-menu-toggle'));

    function focusableMenuItems(menu) {
        return Array.from(menu.querySelectorAll('a[href], button:not([disabled])')).filter((item) => item.offsetParent !== null);
    }

    function closeMenus(exceptMenuId = null, restoreFocus = false) {
        toggles.forEach((toggle) => {
            const menuId = toggle.getAttribute('data-admin-menu-target');
            const menu = menuId ? document.getElementById(menuId) : null;
            const isKeepOpen = exceptMenuId && menuId === exceptMenuId;
            if (!menu || isKeepOpen) return;
            menu.hidden = true;
            toggle.classList.remove('is-open');
            toggle.setAttribute('aria-expanded', 'false');
            if (restoreFocus && document.activeElement && menu.contains(document.activeElement)) toggle.focus();
        });
    }

    toggles.forEach((toggle) => {
        toggle.addEventListener('click', function (event) {
            event.preventDefault();
            event.stopPropagation();
            const menuId = this.getAttribute('data-admin-menu-target');
            const menu = menuId ? document.getElementById(menuId) : null;
            if (!menu) return;
            const willOpen = menu.hidden;
            closeMenus(willOpen ? menuId : null);
            menu.hidden = !willOpen;
            this.classList.toggle('is-open', willOpen);
            this.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
            if (willOpen) {
                const firstItem = focusableMenuItems(menu)[0];
                if (firstItem) window.requestAnimationFrame(() => firstItem.focus());
            }
        });
    });

    document.addEventListener('click', function (event) {
        if (event.target.closest('.admin-menu-wrap')) return;
        closeMenus();
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') closeMenus(null, true);

        const openToggle = toggles.find((toggle) => toggle.getAttribute('aria-expanded') === 'true');
        const openMenu = openToggle ? document.getElementById(openToggle.getAttribute('data-admin-menu-target')) : null;
        if (openMenu && ['ArrowDown', 'ArrowUp'].includes(event.key)) {
            const items = focusableMenuItems(openMenu);
            if (items.length) {
                event.preventDefault();
                const currentIndex = items.indexOf(document.activeElement);
                const direction = event.key === 'ArrowDown' ? 1 : -1;
                const nextIndex = currentIndex < 0 ? 0 : (currentIndex + direction + items.length) % items.length;
                items[nextIndex].focus();
            }
        }

        if (event.key === '/' && !event.ctrlKey && !event.metaKey && !event.altKey) {
            const activeTag = document.activeElement?.tagName?.toLowerCase();
            if (['input', 'textarea', 'select'].includes(activeTag) || document.activeElement?.isContentEditable) return;

            const searchInput = document.querySelector('.admin-topbar-search input[name="q"]');
            if (!searchInput || searchInput.offsetParent === null) return;

            event.preventDefault();
            searchInput.focus();
            searchInput.select();
        }
    });
});
</script>
