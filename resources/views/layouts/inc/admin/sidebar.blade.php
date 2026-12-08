<nav class="sidebar sidebar-offcanvas custom-sidebar" id="sidebar">
  @php
    $adminUser = auth()->user();

    $can = function (string $permission) use ($adminUser) {
        return $adminUser && method_exists($adminUser, 'hasPermission') && $adminUser->hasPermission($permission);
    };

    $isRoute = function (...$patterns) {
        return request()->routeIs(...$patterns);
    };

    $overviewOpen = $isRoute('admin.dashboard', 'admin.analytics.*', 'admin.growth.*');
    $catalogOpen = $isRoute('admin.categories.*', 'admin.products.*', 'admin.attributes.*', 'admin.brands.*', 'admin.reviews.*');
    $operationsOpen = $isRoute('admin.pos.*', 'admin.orders.*', 'admin.returns.*', 'admin.customers.*', 'admin.support.*', 'admin.deliveries.*', 'admin.payments.*');
    $inventoryOpen = $isRoute('admin.purchases.*', 'admin.inventory.*', 'admin.suppliers.*', 'admin.cost-calculator.*');
    $marketingOpen = $isRoute('admin.coupons.*', 'admin.promotions.*');
    $channelsOpen = $isRoute('admin.settings.control', 'admin.settings.shipping.*', 'admin.settings.branding', 'admin.settings.content*', 'admin.settings.whatsapp*', 'admin.settings.notifications*', 'admin.settings.payments*', 'admin.settings.deploy-center*', 'admin.imports.*');
    $teamOpen = $isRoute('admin.workforce.*', 'admin.notifications.*', 'admin.permissions.*');

  @endphp

    <div class="sidebar-header px-3 py-3">
        <div class="sidebar-store-card">
            <span class="sidebar-store-icon"><i class="mdi mdi-storefront-outline"></i></span>
            <div class="sidebar-store-text">
                <div class="sidebar-store-title">{{ $storeSettings['project_name'] ?? $storeSettings['store_name'] ?? 'Storefront' }}</div>
                <small>{{ $storeSettings['store_name'] ?? __('Store overview') }}</small>
            </div>
        </div>
    </div>

    @if($can('dashboard.view'))
        <div class="sidebar-quick-access px-3 pt-3 pb-2">
            <a href="{{ route('admin.dashboard') }}" class="sidebar-quick-chip w-100 {{ $isRoute('admin.dashboard') ? 'active' : '' }}" aria-current="{{ $isRoute('admin.dashboard') ? 'page' : 'false' }}">
                <i class="mdi mdi-view-dashboard-outline"></i><span>{{ __('Admin home') }}</span>
            </a>
        </div>
    @endif

    @if($can('dashboard.view') || $can('analytics.revenue.view') || $can('analytics.growth.view') || $can('growth.view'))
    <details class="sidebar-group" data-admin-sidebar-group {{ $overviewOpen ? 'open' : '' }}>
        <summary class="sidebar-group-summary" aria-expanded="{{ $overviewOpen ? 'true' : 'false' }}" aria-label="{{ __('Overview') }}" title="{{ __('Overview') }}">
            <span class="sidebar-group-title-wrap">
                <span class="sidebar-group-icon"><i class="mdi mdi-monitor-dashboard"></i></span>
                <span>
                    <span class="sidebar-group-title">{{ __('Overview') }}</span>
                </span>
            </span>
            <i class="mdi mdi-chevron-down sidebar-group-arrow"></i>
        </summary>
        <div class="sidebar-group-body">
            <ul class="nav flex-column">
                @if($can('dashboard.view'))
                <li class="nav-item {{ $isRoute('admin.dashboard') ? 'sidebar-current active' : '' }}">
                    <a class="nav-link" aria-current="{{ $isRoute('admin.dashboard') ? 'page' : 'false' }}" href="{{ route('admin.dashboard') }}"><i class="mdi mdi-view-dashboard-outline menu-icon"></i><span class="menu-title">{{ __('Dashboard') }}</span></a>
                </li>
                @endif
                @if($can('analytics.revenue.view') || $can('analytics.growth.view'))
                <li class="nav-item {{ $isRoute('admin.analytics.*') ? 'sidebar-current active' : '' }}">
                    <a class="nav-link" aria-current="{{ $isRoute('admin.analytics.*') ? 'page' : 'false' }}" href="{{ route($can('analytics.revenue.view') ? 'admin.analytics.index' : 'admin.analytics.growth') }}"><i class="mdi mdi-chart-areaspline menu-icon"></i><span class="menu-title">{{ __('Analytics & Insights') }}</span></a>
                </li>
                @endif
                @if($can('growth.view'))
                <li class="nav-item {{ $isRoute('admin.growth.*') ? 'sidebar-current active' : '' }}">
                    <a class="nav-link" aria-current="{{ $isRoute('admin.growth.*') ? 'page' : 'false' }}" href="{{ route('admin.growth.index') }}"><i class="mdi mdi-rocket-launch-outline menu-icon"></i><span class="menu-title">{{ __('Growth Engine') }}</span></a>
                </li>
                @endif
            </ul>
        </div>
    </details>
    @endif

    @if($can('catalog.manage') || $can('reviews.manage'))
    <details class="sidebar-group" data-admin-sidebar-group {{ $catalogOpen ? 'open' : '' }}>
        <summary class="sidebar-group-summary" aria-expanded="{{ $catalogOpen ? 'true' : 'false' }}" aria-label="{{ __('Catalog') }}" title="{{ __('Catalog') }}">
            <span class="sidebar-group-title-wrap">
                <span class="sidebar-group-icon"><i class="mdi mdi-package-variant"></i></span>
                <span>
                    <span class="sidebar-group-title">{{ __('Catalog') }}</span>
                </span>
            </span>
            <i class="mdi mdi-chevron-down sidebar-group-arrow"></i>
        </summary>
        <div class="sidebar-group-body">
            <ul class="nav flex-column">
                @if($can('catalog.manage'))
                <li class="nav-item {{ $isRoute('admin.categories.*') ? 'sidebar-current active' : '' }}">
                    <a class="nav-link" aria-current="{{ $isRoute('admin.categories.*') ? 'page' : 'false' }}" href="{{ route('admin.categories.index') }}"><i class="mdi mdi-shape-outline menu-icon"></i><span class="menu-title">{{ __('Categories') }}</span></a>
                </li>
                <li class="nav-item {{ $isRoute('admin.products.*') ? 'sidebar-current active' : '' }}">
                    <a class="nav-link" aria-current="{{ $isRoute('admin.products.*') ? 'page' : 'false' }}" href="{{ route('admin.products.index') }}"><i class="mdi mdi-package-variant-closed menu-icon"></i><span class="menu-title">{{ __('Products') }}</span></a>
                </li>
                <li class="nav-item {{ $isRoute('admin.attributes.*') ? 'sidebar-current active' : '' }}">
                    <a class="nav-link" aria-current="{{ $isRoute('admin.attributes.*') ? 'page' : 'false' }}" href="{{ route('admin.attributes.index') }}"><i class="mdi mdi-tune-variant menu-icon"></i><span class="menu-title">{{ __('Attributes') }}</span></a>
                </li>
                <li class="nav-item {{ $isRoute('admin.brands.*') ? 'sidebar-current active' : '' }}">
                    <a class="nav-link" aria-current="{{ $isRoute('admin.brands.*') ? 'page' : 'false' }}" href="{{ route('admin.brands.index') }}"><i class="mdi mdi-tag-outline menu-icon"></i><span class="menu-title">{{ __('Brands') }}</span></a>
                </li>
                @endif
                @if($can('reviews.manage'))
                <li class="nav-item {{ $isRoute('admin.reviews.*') ? 'sidebar-current active' : '' }}">
                    <a class="nav-link" aria-current="{{ $isRoute('admin.reviews.*') ? 'page' : 'false' }}" href="{{ route('admin.reviews.index') }}"><i class="mdi mdi-message-star-outline menu-icon"></i><span class="menu-title">{{ __('Product Reviews') }}</span></a>
                </li>
                @endif
            </ul>
        </div>
    </details>
    @endif

    @if($can('pos.manage') || $can('pos.shifts.review') || $can('orders.view') || $can('customers.manage') || $can('support.view') || $can('payments.view') || $can('delivery.view'))
    <details class="sidebar-group" data-admin-sidebar-group {{ $operationsOpen ? 'open' : '' }}>
        <summary class="sidebar-group-summary" aria-expanded="{{ $operationsOpen ? 'true' : 'false' }}" aria-label="{{ __('Operations') }}" title="{{ __('Operations') }}">
            <span class="sidebar-group-title-wrap">
                <span class="sidebar-group-icon"><i class="mdi mdi-clipboard-text-clock-outline"></i></span>
                <span>
                    <span class="sidebar-group-title">{{ __('Operations') }}</span>
                </span>
            </span>
            <i class="mdi mdi-chevron-down sidebar-group-arrow"></i>
        </summary>
        <div class="sidebar-group-body">
            <ul class="nav flex-column">
                @if($can('pos.manage'))
                <li class="nav-item {{ $isRoute('admin.pos.index', 'admin.pos.sales.*') ? 'sidebar-current active' : '' }}">
                    <a class="nav-link" aria-current="{{ $isRoute('admin.pos.index', 'admin.pos.sales.*') ? 'page' : 'false' }}" href="{{ route('admin.pos.index') }}"><i class="mdi mdi-cash-register menu-icon"></i><span class="menu-title">{{ __('Point of Sale') }}</span></a>
                </li>
                @endif
                @if($can('pos.shifts.review'))
                <li class="nav-item {{ $isRoute('admin.pos.shifts.index') ? 'sidebar-current active' : '' }}">
                    <a class="nav-link" aria-current="{{ $isRoute('admin.pos.shifts.index') ? 'page' : 'false' }}" href="{{ route('admin.pos.shifts.index') }}"><i class="mdi mdi-cash-sync menu-icon"></i><span class="menu-title">{{ __('Cash Shift Review') }}</span></a>
                </li>
                @endif
                @if($can('orders.view'))
                <li class="nav-item {{ $isRoute('admin.orders.*') ? 'sidebar-current active' : '' }}">
                    <a class="nav-link" aria-current="{{ $isRoute('admin.orders.*') ? 'page' : 'false' }}" href="{{ route('admin.orders.index') }}"><i class="mdi mdi-cart-outline menu-icon"></i><span class="menu-title">{{ __('Orders') }}</span></a>
                </li>
                <li class="nav-item {{ $isRoute('admin.returns.*') ? 'sidebar-current active' : '' }}">
                    <a class="nav-link" aria-current="{{ $isRoute('admin.returns.*') ? 'page' : 'false' }}" href="{{ route('admin.returns.index') }}"><i class="mdi mdi-package-variant-closed-remove menu-icon"></i><span class="menu-title">{{ __('Returns & RMA') }}</span></a>
                </li>
                @endif
                @if($can('customers.manage'))
                <li class="nav-item {{ $isRoute('admin.customers.*') ? 'sidebar-current active' : '' }}">
                    <a class="nav-link" aria-current="{{ $isRoute('admin.customers.*') ? 'page' : 'false' }}" href="{{ route('admin.customers.index') }}"><i class="mdi mdi-account-group-outline menu-icon"></i><span class="menu-title">{{ __('Customers') }}</span></a>
                </li>
                @endif
                @if($can('support.view'))
                <li class="nav-item {{ $isRoute('admin.support.*') ? 'sidebar-current active' : '' }}">
                    <a class="nav-link" aria-current="{{ $isRoute('admin.support.*') ? 'page' : 'false' }}" href="{{ route('admin.support.index') }}"><i class="mdi mdi-headset menu-icon"></i><span class="menu-title">{{ __('Customer Support') }}</span></a>
                </li>
                @endif
                @if($can('payments.view'))
                <li class="nav-item {{ $isRoute('admin.payments.*') ? 'sidebar-current active' : '' }}">
                    <a class="nav-link" aria-current="{{ $isRoute('admin.payments.*') ? 'page' : 'false' }}" href="{{ route('admin.payments.index') }}"><i class="mdi mdi-credit-card-outline menu-icon"></i><span class="menu-title">{{ __('Payments') }}</span></a>
                </li>
                @endif
                @if($can('delivery.view'))
                <li class="nav-item {{ $isRoute('admin.deliveries.*') ? 'sidebar-current active' : '' }}">
                    <a class="nav-link" aria-current="{{ $isRoute('admin.deliveries.*') ? 'page' : 'false' }}" href="{{ route('admin.deliveries.index') }}"><i class="mdi mdi-truck-fast-outline menu-icon"></i><span class="menu-title">{{ __('Deliveries') }}</span></a>
                </li>
                @endif
            </ul>
        </div>
    </details>
    @endif

    @if($can('inventory.manage') || $can('purchasing.settlements.manage'))
    <details class="sidebar-group" data-admin-sidebar-group {{ $inventoryOpen ? 'open' : '' }}>
        <summary class="sidebar-group-summary" aria-expanded="{{ $inventoryOpen ? 'true' : 'false' }}" aria-label="{{ __('Inventory & sourcing') }}" title="{{ __('Inventory & sourcing') }}">
            <span class="sidebar-group-title-wrap">
                <span class="sidebar-group-icon"><i class="mdi mdi-warehouse"></i></span>
                <span>
                    <span class="sidebar-group-title">{{ __('Inventory & sourcing') }}</span>
                </span>
            </span>
            <i class="mdi mdi-chevron-down sidebar-group-arrow"></i>
        </summary>
        <div class="sidebar-group-body">
            <ul class="nav flex-column">
                @if($can('inventory.manage'))
                <li class="nav-item {{ $isRoute('admin.inventory.*') ? 'sidebar-current active' : '' }}">
                    <a class="nav-link" aria-current="{{ $isRoute('admin.inventory.*') ? 'page' : 'false' }}" href="{{ route('admin.inventory.index') }}"><i class="mdi mdi-warehouse menu-icon"></i><span class="menu-title">{{ __('Inventory') }}</span></a>
                </li>
                <li class="nav-item {{ $isRoute('admin.cost-calculator.*') ? 'sidebar-current active' : '' }}">
                    <a class="nav-link" aria-current="{{ $isRoute('admin.cost-calculator.*') ? 'page' : 'false' }}" href="{{ route('admin.cost-calculator.index') }}"><i class="mdi mdi-calculator-variant-outline menu-icon"></i><span class="menu-title">{{ __('Cost Calculator') }}</span></a>
                </li>
                @endif
                @if($can('inventory.manage') || $can('purchasing.settlements.manage'))
                <li class="nav-item {{ $isRoute('admin.purchases.*') ? 'sidebar-current active' : '' }}">
                    <a class="nav-link" aria-current="{{ $isRoute('admin.purchases.*') ? 'page' : 'false' }}" href="{{ route('admin.purchases.index') }}"><i class="mdi mdi-package-variant-plus menu-icon"></i><span class="menu-title">{{ __('Purchases') }}</span></a>
                </li>
                @endif
                @if($can('inventory.manage'))
                <li class="nav-item {{ $isRoute('admin.suppliers.*') ? 'sidebar-current active' : '' }}">
                    <a class="nav-link" aria-current="{{ $isRoute('admin.suppliers.*') ? 'page' : 'false' }}" href="{{ route('admin.suppliers.index') }}"><i class="mdi mdi-truck-delivery-outline menu-icon"></i><span class="menu-title">{{ __('Suppliers') }}</span></a>
                </li>
                @endif
            </ul>
        </div>
    </details>
    @endif

    @if($can('promotions.manage'))
    <details class="sidebar-group" data-admin-sidebar-group {{ $marketingOpen ? 'open' : '' }}>
        <summary class="sidebar-group-summary" aria-expanded="{{ $marketingOpen ? 'true' : 'false' }}" aria-label="{{ __('Marketing') }}" title="{{ __('Marketing') }}">
            <span class="sidebar-group-title-wrap">
                <span class="sidebar-group-icon"><i class="mdi mdi-bullhorn-outline"></i></span>
                <span>
                    <span class="sidebar-group-title">{{ __('Marketing') }}</span>
                </span>
            </span>
            <i class="mdi mdi-chevron-down sidebar-group-arrow"></i>
        </summary>
        <div class="sidebar-group-body">
            <ul class="nav flex-column">
                <li class="nav-item {{ $isRoute('admin.promotions.*') ? 'sidebar-current active' : '' }}">
                    <a class="nav-link" aria-current="{{ $isRoute('admin.promotions.*') ? 'page' : 'false' }}" href="{{ route('admin.promotions.index') }}"><i class="mdi mdi-sale menu-icon"></i><span class="menu-title">{{ __('Promotions') }}</span></a>
                </li>
                <li class="nav-item {{ $isRoute('admin.coupons.*') ? 'sidebar-current active' : '' }}">
                    <a class="nav-link" aria-current="{{ $isRoute('admin.coupons.*') ? 'page' : 'false' }}" href="{{ route('admin.coupons.index') }}"><i class="mdi mdi-ticket-percent-outline menu-icon"></i><span class="menu-title">{{ __('Coupons') }}</span></a>
                </li>
            </ul>
        </div>
    </details>
    @endif

    @if($can('settings.manage') || $can('deploy.manage') || $can('payments.settings') || $can('imports.manage') || $can('permissions.manage'))
    <details class="sidebar-group" data-admin-sidebar-group {{ $channelsOpen ? 'open' : '' }}>
        <summary class="sidebar-group-summary" aria-expanded="{{ $channelsOpen ? 'true' : 'false' }}" aria-label="{{ __('Channels & setup') }}" title="{{ __('Channels & setup') }}">
            <span class="sidebar-group-title-wrap">
                <span class="sidebar-group-icon"><i class="mdi mdi-cog-outline"></i></span>
                <span>
                    <span class="sidebar-group-title">{{ __('Channels & setup') }}</span>
                </span>
            </span>
            <i class="mdi mdi-chevron-down sidebar-group-arrow"></i>
        </summary>
        <div class="sidebar-group-body">
            <ul class="nav flex-column">
                <li class="nav-item {{ $isRoute('admin.settings.control') ? 'sidebar-current active' : '' }}">
                    <a class="nav-link" aria-current="{{ $isRoute('admin.settings.control') ? 'page' : 'false' }}" href="{{ route('admin.settings.control') }}"><i class="mdi mdi-tune-variant menu-icon"></i><span class="menu-title">{{ __('Merchant Control Center') }}</span></a>
                </li>
                @if($can('settings.manage'))
                <li class="nav-item {{ $isRoute('admin.settings.branding') ? 'sidebar-current active' : '' }}">
                    <a class="nav-link" aria-current="{{ $isRoute('admin.settings.branding') ? 'page' : 'false' }}" href="{{ route('admin.settings.branding') }}"><i class="mdi mdi-palette-outline menu-icon"></i><span class="menu-title">{{ __('Brand & Identity') }}</span></a>
                </li>
                <li class="nav-item {{ $isRoute('admin.settings.content*') ? 'sidebar-current active' : '' }}">
                    <a class="nav-link" aria-current="{{ $isRoute('admin.settings.content*') ? 'page' : 'false' }}" href="{{ route('admin.settings.content') }}"><i class="mdi mdi-file-document-edit-outline menu-icon"></i><span class="menu-title">{{ __('Store content') }}</span></a>
                </li>
                <li class="nav-item {{ $isRoute('admin.settings.shipping.*') ? 'sidebar-current active' : '' }}">
                    <a class="nav-link" aria-current="{{ $isRoute('admin.settings.shipping.*') ? 'page' : 'false' }}" href="{{ route('admin.settings.shipping.methods') }}"><i class="mdi mdi-truck-cargo-container menu-icon"></i><span class="menu-title">{{ __('Shipping setup') }}</span></a>
                </li>
                <li class="nav-item {{ $isRoute('admin.settings.whatsapp*') ? 'sidebar-current active' : '' }}">
                    <a class="nav-link" aria-current="{{ $isRoute('admin.settings.whatsapp*') ? 'page' : 'false' }}" href="{{ route('admin.settings.whatsapp') }}"><i class="mdi mdi-whatsapp menu-icon"></i><span class="menu-title">{{ __('WhatsApp Channel') }}</span></a>
                </li>
                <li class="nav-item {{ $isRoute('admin.settings.notifications*') ? 'sidebar-current active' : '' }}">
                    <a class="nav-link" aria-current="{{ $isRoute('admin.settings.notifications*') ? 'page' : 'false' }}" href="{{ route('admin.settings.notifications') }}"><i class="mdi mdi-bell-cog-outline menu-icon"></i><span class="menu-title">{{ __('Notification Center') }}</span></a>
                </li>
                @endif
                @if($can('deploy.manage'))
                <li class="nav-item {{ $isRoute('admin.settings.deploy-center*') ? 'sidebar-current active' : '' }}">
                    <a class="nav-link" aria-current="{{ $isRoute('admin.settings.deploy-center*') ? 'page' : 'false' }}" href="{{ route('admin.settings.deploy-center') }}"><i class="mdi mdi-rocket-launch-outline menu-icon"></i><span class="menu-title">{{ __('Deploy Center') }}</span></a>
                </li>
                @endif
                @if($can('payments.settings'))
                <li class="nav-item {{ $isRoute('admin.settings.payments*') ? 'sidebar-current active' : '' }}">
                    <a class="nav-link" aria-current="{{ $isRoute('admin.settings.payments*') ? 'page' : 'false' }}" href="{{ route('admin.settings.payments') }}"><i class="mdi mdi-credit-card-settings-outline menu-icon"></i><span class="menu-title">{{ __('Payment methods') }}</span></a>
                </li>
                @endif
                @if($can('imports.manage'))
                <li class="nav-item {{ $isRoute('admin.imports.*') ? 'sidebar-current active' : '' }}">
                    <a class="nav-link" aria-current="{{ $isRoute('admin.imports.*') ? 'page' : 'false' }}" href="{{ route('admin.imports.index') }}"><i class="mdi mdi-database-import-outline menu-icon"></i><span class="menu-title">{{ __('Data Imports') }}</span></a>
                </li>
                @endif
            </ul>
        </div>
    </details>
    @endif

    @if($can('workforce.view') || $can('workforce.clock') || $can('workforce.payroll.self') || $can('workforce.payroll.view') || $can('notifications.view') || $can('permissions.manage'))
    <details class="sidebar-group sidebar-group-last" data-admin-sidebar-group {{ $teamOpen ? 'open' : '' }}>
        <summary class="sidebar-group-summary" aria-expanded="{{ $teamOpen ? 'true' : 'false' }}" aria-label="{{ __('Team & workforce') }}" title="{{ __('Team & workforce') }}">
            <span class="sidebar-group-title-wrap">
                <span class="sidebar-group-icon"><i class="mdi mdi-account-supervisor-circle-outline"></i></span>
                <span>
                    <span class="sidebar-group-title">{{ __('Team & workforce') }}</span>
                </span>
            </span>
            <i class="mdi mdi-chevron-down sidebar-group-arrow"></i>
        </summary>
        <div class="sidebar-group-body">
            <ul class="nav flex-column mb-3">
                @if($can('workforce.view'))
                <li class="nav-item {{ $isRoute('admin.workforce.employees.*') ? 'sidebar-current active' : '' }}">
                    <a class="nav-link" aria-current="{{ $isRoute('admin.workforce.employees.*') ? 'page' : 'false' }}" href="{{ route('admin.workforce.employees.index') }}"><i class="mdi mdi-account-group-outline menu-icon"></i><span class="menu-title">{{ __('Employees') }}</span></a>
                </li>
                <li class="nav-item {{ $isRoute('admin.workforce.schedule.*') ? 'sidebar-current active' : '' }}">
                    <a class="nav-link" aria-current="{{ $isRoute('admin.workforce.schedule.*') ? 'page' : 'false' }}" href="{{ route('admin.workforce.schedule.index') }}"><i class="mdi mdi-calendar-multiselect-outline menu-icon"></i><span class="menu-title">{{ __('Work schedule') }}</span></a>
                </li>
                <li class="nav-item {{ $isRoute('admin.workforce.attendance.*') ? 'sidebar-current active' : '' }}">
                    <a class="nav-link" aria-current="{{ $isRoute('admin.workforce.attendance.*') ? 'page' : 'false' }}" href="{{ route('admin.workforce.attendance.index') }}"><i class="mdi mdi-calendar-clock-outline menu-icon"></i><span class="menu-title">{{ __('Attendance') }}</span></a>
                </li>
                <li class="nav-item {{ $isRoute('admin.workforce.corrections.*') ? 'sidebar-current active' : '' }}">
                    <a class="nav-link" aria-current="{{ $isRoute('admin.workforce.corrections.*') ? 'page' : 'false' }}" href="{{ route('admin.workforce.corrections.index') }}"><i class="mdi mdi-file-document-edit-outline menu-icon"></i><span class="menu-title">{{ __('Attendance corrections') }}</span></a>
                </li>
                <li class="nav-item {{ $isRoute('admin.workforce.leave.index', 'admin.workforce.leave-types.*', 'admin.workforce.leave.adjustment') ? 'sidebar-current active' : '' }}">
                    <a class="nav-link" aria-current="{{ $isRoute('admin.workforce.leave.index', 'admin.workforce.leave-types.*', 'admin.workforce.leave.adjustment') ? 'page' : 'false' }}" href="{{ route('admin.workforce.leave.index') }}"><i class="mdi mdi-calendar-check-outline menu-icon"></i><span class="menu-title">{{ __('Leave review') }}</span></a>
                </li>
                @endif
                @if($can('workforce.payroll.view'))
                <li class="nav-item {{ $isRoute('admin.workforce.payroll.index', 'admin.workforce.payroll.runs.*', 'admin.workforce.payroll.entries.*') ? 'sidebar-current active' : '' }}">
                    <a class="nav-link" aria-current="{{ $isRoute('admin.workforce.payroll.index', 'admin.workforce.payroll.runs.*', 'admin.workforce.payroll.entries.*') ? 'page' : 'false' }}" href="{{ route('admin.workforce.payroll.index') }}"><i class="mdi mdi-cash-multiple menu-icon"></i><span class="menu-title">{{ __('Payroll') }}</span></a>
                </li>
                <li class="nav-item {{ $isRoute('admin.workforce.payroll.compensation.*') ? 'sidebar-current active' : '' }}">
                    <a class="nav-link" aria-current="{{ $isRoute('admin.workforce.payroll.compensation.*') ? 'page' : 'false' }}" href="{{ route('admin.workforce.payroll.compensation.index') }}"><i class="mdi mdi-account-cash-outline menu-icon"></i><span class="menu-title">{{ __('Compensation') }}</span></a>
                </li>
                @endif
                @if($can('workforce.clock'))
                <li class="nav-item {{ $isRoute('admin.workforce.my-schedule') ? 'sidebar-current active' : '' }}">
                    <a class="nav-link" aria-current="{{ $isRoute('admin.workforce.my-schedule') ? 'page' : 'false' }}" href="{{ route('admin.workforce.my-schedule') }}"><i class="mdi mdi-calendar-account-outline menu-icon"></i><span class="menu-title">{{ __('My schedule') }}</span></a>
                </li>
                <li class="nav-item {{ $isRoute('admin.workforce.my-leave') ? 'sidebar-current active' : '' }}">
                    <a class="nav-link" aria-current="{{ $isRoute('admin.workforce.my-leave') ? 'page' : 'false' }}" href="{{ route('admin.workforce.my-leave') }}"><i class="mdi mdi-beach menu-icon"></i><span class="menu-title">{{ __('My leave') }}</span></a>
                </li>
                <li class="nav-item {{ $isRoute('admin.workforce.time-clock', 'admin.workforce.clock-*') ? 'sidebar-current active' : '' }}">
                    <a class="nav-link" aria-current="{{ $isRoute('admin.workforce.time-clock', 'admin.workforce.clock-*') ? 'page' : 'false' }}" href="{{ route('admin.workforce.time-clock') }}"><i class="mdi mdi-clock-check-outline menu-icon"></i><span class="menu-title">{{ __('My time clock') }}</span></a>
                </li>
                @endif
                @if($can('workforce.payroll.self'))
                <li class="nav-item {{ $isRoute('admin.workforce.payroll.my-payslip*') ? 'sidebar-current active' : '' }}">
                    <a class="nav-link" aria-current="{{ $isRoute('admin.workforce.payroll.my-payslip*') ? 'page' : 'false' }}" href="{{ route('admin.workforce.payroll.my-payslips') }}"><i class="mdi mdi-receipt-text-outline menu-icon"></i><span class="menu-title">{{ __('My payslips') }}</span></a>
                </li>
                @endif
                @if($can('notifications.view'))
                <li class="nav-item {{ $isRoute('admin.notifications.*') ? 'sidebar-current active' : '' }}">
                    <a class="nav-link" aria-current="{{ $isRoute('admin.notifications.*') ? 'page' : 'false' }}" href="{{ route('admin.notifications.index') }}"><i class="mdi mdi-bell-outline menu-icon"></i><span class="menu-title">{{ __('Admin Inbox') }}</span>@if($authNotificationCount > 0)<span class="sidebar-inline-badge sidebar-inline-badge-warn">{{ $authNotificationCount }}</span>@endif</a>
                </li>
                @endif
                @if($can('permissions.manage'))
                <li class="nav-item {{ $isRoute('admin.permissions.*') ? 'sidebar-current active' : '' }}">
                    <a class="nav-link" aria-current="{{ $isRoute('admin.permissions.*') ? 'page' : 'false' }}" href="{{ route('admin.permissions.index') }}"><i class="mdi mdi-shield-account-outline menu-icon"></i><span class="menu-title">{{ __('Roles & Permissions') }}</span></a>
                </li>
                @endif
            </ul>
        </div>
    </details>
    @endif

    <div class="sidebar-utility-links px-3 pb-4">
        <a class="sidebar-utility-link" href="{{ Route::has('frontend.home') ? route('frontend.home') : url('/') }}" target="_blank" rel="noopener" aria-label="{{ __('Open storefront') }}" title="{{ __('Open storefront') }}">
            <i class="mdi mdi-storefront-outline"></i>
            <span>{{ __('Open storefront') }}</span>
        </a>
        <a class="sidebar-utility-link" href="{{ route('logout') }}" aria-label="{{ __('Sign out') }}" title="{{ __('Sign out') }}" onclick="event.preventDefault(); document.getElementById('sidebar-logout-form').submit();">
            <i class="mdi mdi-logout"></i>
            <span>{{ __('Sign out') }}</span>
        </a>
        <form id="sidebar-logout-form" action="{{ route('logout') }}" method="POST" class="d-none">@csrf</form>
    </div>
</nav>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const sidebar = document.getElementById('sidebar');
    if (!sidebar) return;

    const groups = Array.from(sidebar.querySelectorAll('[data-admin-sidebar-group]'));
    const mobileQuery = window.matchMedia('(max-width: 991.98px)');

    groups.forEach((group) => {
        group.addEventListener('toggle', function () {
            const summary = this.querySelector(':scope > .sidebar-group-summary');
            if (summary) summary.setAttribute('aria-expanded', this.open ? 'true' : 'false');
            if (!this.open || !mobileQuery.matches) return;
            groups.forEach((other) => {
                if (other !== this) other.open = false;
            });
        });
    });

    const current = sidebar.querySelector('.sidebar-current .nav-link, .sidebar-quick-chip.active');
    if (current) {
        window.requestAnimationFrame(() => {
            if (sidebar.scrollHeight <= sidebar.clientHeight) return;
            const sidebarBounds = sidebar.getBoundingClientRect();
            const currentBounds = current.getBoundingClientRect();
            if (currentBounds.top < sidebarBounds.top) {
                sidebar.scrollTop += currentBounds.top - sidebarBounds.top;
            } else if (currentBounds.bottom > sidebarBounds.bottom) {
                sidebar.scrollTop += currentBounds.bottom - sidebarBounds.bottom;
            }
        });
    }
});
</script>
