<div class="product-admin-page">

    {{-- Header --}}
    <x-admin.page-header
        :kicker="__('Catalog management')"
        :title="__('Products')"
        :description="__('Manage products with fast search, bulk actions, inline updates, and CSV export.')"
        :breadcrumbs="[
            ['label' => __('Dashboard'), 'url' => route('admin.dashboard')],
            ['label' => __('Catalog')],
            ['label' => __('Products'), 'current' => true],
        ]"
        class="mb-4"
    >
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('admin.products.create') }}" class="btn btn-primary btn-text-icon">
                <i class="mdi mdi-plus-circle-outline"></i><span>{{ __('Add product') }}</span>
            </a>

            <button
                type="button"
                class="btn btn-outline-success btn-text-icon"
                wire:click="exportCsv"
                wire:loading.attr="disabled"
            >
                <i class="mdi mdi-file-delimited-outline"></i>
                <span wire:loading.remove wire:target="exportCsv">{{ __('Export CSV') }}</span>
                <span wire:loading wire:target="exportCsv">{{ __('Exporting...') }}</span>
            </button>

            <a href="{{ route('admin.categories.index') }}" class="btn btn-light border btn-text-icon">
                <i class="mdi mdi-shape-outline"></i><span>{{ __('Categories') }}</span>
            </a>
        </div>
    </x-admin.page-header>

    {{-- Alerts --}}
    @if (session('message'))
        <div class="alert alert-success alert-modern mb-3">
            <i class="mdi mdi-check-circle-outline me-2"></i>
            {{ session('message') }}
        </div>
    @endif

    @if (session('warning'))
        <div class="alert alert-warning alert-modern mb-3">
            <i class="mdi mdi-alert-outline me-2"></i>
            {{ session('warning') }}
        </div>
    @endif

    @if (session('error'))
        <div class="alert alert-danger alert-modern mb-3">
            <i class="mdi mdi-alert-circle-outline me-2"></i>
            {{ session('error') }}
        </div>
    @endif

    <details class="admin-task-overview" wire:key="catalog-overview" wire:ignore.self>
        <summary>
            {{ __('Catalog workspace') }} · {{ __('Filtered') }}: {{ $products->total() }}
            <span class="small text-muted ms-2">{{ __('Needs content') }}: {{ $this->catalogHealth['needs_content'] }} · {{ __('Low stock') }}: {{ $this->catalogHealth['low_stock'] }} · {{ __('Out of stock') }}: {{ $this->catalogHealth['out_of_stock'] }}</span>
        </summary>
        <div class="admin-task-overview-content">
    <div class="admin-card mb-4 product-toolbar-card">
        <div class="card-body p-3 p-lg-4">
            <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3">
                <div>
                    <h5 class="mb-1">{{ __('Catalog workspace') }}</h5>
                    <p class="text-muted mb-0 small">{{ __('Use this page for fast catalog operations, then jump into create, categories, or bulk cleanup from the same workspace.') }}</p>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <span class="admin-chip">{{ __('Filtered') }}: {{ $products->total() }}</span>
                    @if($this->selectedCount > 0)
                        <span class="admin-chip">{{ __('Selected') }}: {{ $this->selectedCount }}</span>
                    @endif
                    <a href="{{ route('admin.notifications.index') }}" class="btn btn-light border btn-sm btn-text-icon">
                        <i class="mdi mdi-bell-outline"></i><span>{{ __('Inbox') }}</span>
                    </a>
                </div>
            </div>
        </div>
    </div>

    {{-- Catalog Health --}}
    <div class="row g-3 mb-4">
        <div class="col-6 col-xl">
            <x-admin.stat-card :label="__('Catalog')" :value="$this->catalogHealth['total']" icon="mdi-package-variant-closed" :help="__('Total products')" class="h-100" />
        </div>

        <div class="col-6 col-xl">
            <x-admin.stat-card :label="__('Active')" :value="$this->catalogHealth['active']" icon="mdi-eye-outline" tone="success" :help="__('Visible products')" class="h-100" />
        </div>

        <div class="col-6 col-xl">
            <x-admin.stat-card :label="__('Hidden')" :value="$this->catalogHealth['hidden']" icon="mdi-eye-off-outline" :help="__('Draft or hidden products')" class="h-100" />
        </div>

        <div class="col-6 col-xl">
            <button type="button" class="admin-card admin-stat-card admin-stat-card--v2 admin-stat-action h-100 w-100 text-start" wire:click="$set('readinessFilter', 'needs_attention')">
                <span class="admin-stat-icon"><i class="mdi mdi-text-box-search-outline"></i></span>
                <span class="admin-stat-label">{{ __('Needs content') }}</span>
                <span class="admin-stat-value">{{ $this->catalogHealth['needs_content'] }}</span>
                <span class="admin-stat-help">{{ __('Click to review incomplete content') }}</span>
            </button>
        </div>

        <div class="col-12 col-xl">
            <button type="button" class="admin-card admin-stat-card admin-stat-card--v2 admin-stat-card--warning admin-stat-action h-100 w-100 text-start" wire:click="$set('stockFilter', 'low')">
                <span class="admin-stat-icon"><i class="mdi mdi-package-variant-closed-alert"></i></span>
                <span class="admin-stat-label">{{ __('Low stock') }}</span>
                <span class="admin-stat-value">{{ $this->catalogHealth['low_stock'] }}</span>
                <span class="admin-stat-help">{{ __('Click to review products at threshold') }}</span>
            </button>
        </div>

        <div class="col-12 col-xl">
            <button type="button" class="admin-card admin-stat-card admin-stat-card--v2 admin-stat-card--danger admin-stat-action h-100 w-100 text-start" wire:click="$set('stockFilter', 'out')">
                <span class="admin-stat-icon"><i class="mdi mdi-package-variant-remove"></i></span>
                <span class="admin-stat-label">{{ __('Out of stock') }}</span>
                <span class="admin-stat-value">{{ $this->catalogHealth['out_of_stock'] }}</span>
                <span class="admin-stat-help">{{ __('Click to review unavailable products') }}</span>
            </button>
        </div>
    </div>

    {{-- Operational Views --}}
    <div class="card admin-card mb-4 product-toolbar-card">
        <div class="card-body p-3 p-lg-4">
            <div class="d-flex flex-column flex-xl-row justify-content-between align-items-xl-center gap-3 mb-3">
                <div>
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                        <h5 class="mb-0">{{ __('Operational views') }}</h5>
                        @if($this->activeFilterCount > 0)
                            <span class="badge rounded-pill bg-primary-subtle text-primary-emphasis border">
                                {{ $this->activeFilterCount }} {{ __('active filters') }}
                            </span>
                        @endif
                    </div>
                    <p class="text-muted mb-0 small">{{ __('Jump directly into the catalog queues your team works most often.') }}</p>
                </div>

                @if($savedView)
                    <button type="button" class="btn btn-light border btn-sm" wire:click="resetFilters">
                        <i class="mdi mdi-close-circle-outline me-1"></i>{{ __('Exit operational view') }}
                    </button>
                @endif
            </div>

            <div class="row g-2">
                <div class="col-12 col-md-6 col-xl-3">
                    <button type="button" class="catalog-view-card {{ $savedView === 'attention' ? 'is-active' : '' }}" wire:click="applySavedView('attention')">
                        <span class="catalog-view-icon"><i class="mdi mdi-text-box-search-outline"></i></span>
                        <span class="catalog-view-content">
                            <strong>{{ __('Content queue') }}</strong>
                            <small>{{ __('Products needing content review') }}</small>
                        </span>
                        <span class="catalog-view-count">{{ $this->catalogOperations['attention'] }}</span>
                    </button>
                </div>
                <div class="col-12 col-md-6 col-xl-3">
                    <button type="button" class="catalog-view-card {{ $savedView === 'inventory' ? 'is-active' : '' }}" wire:click="applySavedView('inventory')">
                        <span class="catalog-view-icon"><i class="mdi mdi-package-variant-closed-alert"></i></span>
                        <span class="catalog-view-content">
                            <strong>{{ __('Inventory queue') }}</strong>
                            <small>{{ __('Low and unavailable stock') }}</small>
                        </span>
                        <span class="catalog-view-count">{{ $this->catalogOperations['inventory'] }}</span>
                    </button>
                </div>
                <div class="col-12 col-md-6 col-xl-3">
                    <button type="button" class="catalog-view-card {{ $savedView === 'storefront' ? 'is-active' : '' }}" wire:click="applySavedView('storefront')">
                        <span class="catalog-view-icon"><i class="mdi mdi-storefront-outline"></i></span>
                        <span class="catalog-view-content">
                            <strong>{{ __('Storefront') }}</strong>
                            <small>{{ __('Currently visible products') }}</small>
                        </span>
                        <span class="catalog-view-count">{{ $this->catalogOperations['storefront'] }}</span>
                    </button>
                </div>
                <div class="col-12 col-md-6 col-xl-3">
                    <button type="button" class="catalog-view-card {{ $savedView === 'featured' ? 'is-active' : '' }}" wire:click="applySavedView('featured')">
                        <span class="catalog-view-icon"><i class="mdi mdi-star-circle-outline"></i></span>
                        <span class="catalog-view-content">
                            <strong>{{ __('Featured products') }}</strong>
                            <small>{{ __('Current merchandising selection') }}</small>
                        </span>
                        <span class="catalog-view-count">{{ $this->catalogOperations['featured'] }}</span>
                    </button>
                </div>
            </div>
        </div>
    </div>

        </div>
    </details>

    {{-- Filters --}}
    <div class="card admin-card mb-3 product-toolbar-card">
        <div class="card-body p-3">
            <div class="catalog-search-grid">
                <div class="catalog-search-field">
                    <label class="form-label filter-label" for="catalogSearch">{{ __('Search') }}</label>
                    <div class="input-group modern-input-group">
                        <span class="input-group-text">
                            <i class="mdi mdi-magnify"></i>
                        </span>
                        <input
                            id="catalogSearch" maxlength="100"
                            type="text"
                            class="form-control"
                            placeholder="{{ __('Search by name, slug, SKU, or barcode...') }}"
                            wire:model.live.debounce.400ms="search"
                        >
                    </div>
                </div>

                <div class="catalog-reset-field">
                    <button
                        type="button"
                        class="btn btn-light w-100 btn-modern catalog-reset-button"
                        wire:click="resetFilters"
                        wire:loading.attr="disabled"
                    >
                        {{ __('Reset') }}
                    </button>
                </div>
            </div>
            <details class="catalog-advanced-filters" wire:key="catalog-advanced-filters" wire:ignore.self>
                <summary>{{ __('Filter workspace') }} @if($this->activeFilterCount > 0)<span class="small text-muted">· {{ $this->activeFilterCount }} {{ __('active filters') }}</span>@endif</summary>
                <div class="catalog-advanced-grid">
                <div class="catalog-advanced-field">
                    <label class="form-label filter-label" for="catalogStatusFilter">{{ __('Status') }}</label>
                    <select id="catalogStatusFilter" class="form-select" wire:model.live="statusFilter">
                        <option value="">{{ __('All') }}</option>
                        <option value="1">{{ __('Active') }}</option>
                        <option value="0">{{ __('Hidden') }}</option>
                    </select>
                </div>

                <div class="catalog-advanced-field">
                    <label class="form-label filter-label" for="catalogCategoryFilter">{{ __('Category') }}</label>
                    <select id="catalogCategoryFilter" class="form-select" wire:model.live="categoryFilter">
                        <option value="">{{ __('All Categories') }}</option>
                        @foreach ($categories as $category)
                            <option translate="no" value="{{ $category->id }}">{{ $category->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="catalog-advanced-field">
                    <label class="form-label filter-label" for="catalogBrandFilter">{{ __('Brand') }}</label>
                    <select id="catalogBrandFilter" class="form-select" wire:model.live="brandFilter">
                        <option value="">{{ __('All Brands') }}</option>
                        @foreach ($brands as $brand)
                            <option translate="no" value="{{ $brand->id }}">{{ $brand->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="catalog-advanced-field">
                    <label class="form-label filter-label" for="catalogReadinessFilter">{{ __('Content readiness') }}</label>
                    <select id="catalogReadinessFilter" class="form-select" wire:model.live="readinessFilter">
                        <option value="">{{ __('All products') }}</option>
                        <option value="ready">{{ __('Content complete') }}</option>
                        <option value="needs_attention">{{ __('Needs content') }}</option>
                    </select>
                </div>

                <div class="catalog-advanced-field">
                    <label class="form-label filter-label" for="catalogStockFilter">{{ __('Inventory') }}</label>
                    <select id="catalogStockFilter" class="form-select" wire:model.live="stockFilter">
                        <option value="">{{ __('All stock levels') }}</option>
                        <option value="in">{{ __('In stock') }}</option>
                        <option value="low">{{ __('Low stock') }}</option>
                        <option value="out">{{ __('Out of stock') }}</option>
                    </select>
                </div>

                <div class="catalog-advanced-field">
                    <label class="form-label filter-label" for="catalogFeaturedFilter">{{ __('Featured') }}</label>
                    <select id="catalogFeaturedFilter" class="form-select" wire:model.live="featuredFilter">
                        <option value="">{{ __('All products') }}</option>
                        <option value="1">{{ __('Featured only') }}</option>
                        <option value="0">{{ __('Not featured') }}</option>
                    </select>
                </div>

                <div class="catalog-advanced-field">
                    <label class="form-label filter-label" for="catalogPerPage">{{ __('Per Page') }}</label>
                    <select id="catalogPerPage" class="form-select" wire:model.live="perPage">
                        <option value="10">10</option>
                        <option value="25">25</option>
                        <option value="50">50</option>
                        <option value="100">100</option>
                    </select>
                </div>

                </div>
            </details>
        </div>
    </div>

    {{-- Bulk Bar --}}
    <div class="card admin-card mb-3 product-toolbar-card">
        <div class="card-body py-3 px-3 px-lg-4">
            <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3">
                <div class="product-selection-heading">
                    <div class="fw-semibold mb-1">{{ __('Bulk selection') }}</div>
                    <div class="text-muted small">{{ __('Select rows on this page or across filtered results, then run safe bulk actions.') }}</div>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-3 ms-lg-auto">
                    <div class="form-check m-0">
                        <input
                            class="form-check-input"
                            type="checkbox"
                            id="selectPage"
                            wire:model.live="selectPage"
                            @disabled($selectAll)
                        >
                        <label class="form-check-label fw-semibold" for="selectPage">
                            {{ __('Select this page') }}
                        </label>
                    </div>

                    @if ($selectPage && !$selectAll && $products->count())
                        <button
                            type="button"
                            class="btn btn-link p-0 text-decoration-none fw-semibold"
                            wire:click="selectAllMatching"
                        >
                            {{ __('Select all') }} {{ $this->totalFilteredCount }} {{ __('filtered products') }}
                        </button>
                    @endif

                    @if ($this->selectedCount > 0)
                        <span class="selection-badge">
                            {{ $this->selectedCount }} {{ __('Selected') }}
                            @if($selectAll)
                                <span class="ms-1">· {{ __('All filtered results') }}</span>
                            @endif
                        </span>
                    @endif
                </div>

                <div class="flex-wrap gap-2 {{ $this->selectedCount > 0 ? 'd-flex' : 'd-none' }}">
                    <button
                        type="button"
                        class="btn btn-outline-secondary btn-modern"
                        wire:click="resetSelection"
                        wire:loading.attr="disabled"
                        @disabled($this->selectedCount === 0)
                    >
                        {{ __('Clear Selection') }}
                    </button>

                    <button
                        type="button"
                        class="btn btn-outline-success btn-modern"
                        data-bs-toggle="modal"
                        data-bs-target="#productBulkActivateConfirmationModal"
                        @disabled($this->selectedCount === 0)
                    >
                        <i class="mdi mdi-eye-outline me-1"></i>{{ __('Activate') }}
                    </button>

                    <button
                        type="button"
                        class="btn btn-outline-secondary btn-modern"
                        data-bs-toggle="modal"
                        data-bs-target="#productBulkHideConfirmationModal"
                        @disabled($this->selectedCount === 0)
                    >
                        <i class="mdi mdi-eye-off-outline me-1"></i>{{ __('Hide') }}
                    </button>

                    <div class="dropdown">
                        <button
                            type="button"
                            class="btn btn-outline-primary btn-modern dropdown-toggle"
                            data-bs-toggle="dropdown"
                            aria-expanded="false"
                            @disabled($this->selectedCount === 0)
                        >
                            <i class="mdi mdi-star-outline me-1"></i>{{ __('Featured') }}
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                            <li>
                                <button type="button" class="dropdown-item" wire:click="bulkSetFeatured(true)">
                                    <i class="mdi mdi-star-outline me-2"></i>{{ __('Mark as featured') }}
                                </button>
                            </li>
                            <li>
                                <button type="button" class="dropdown-item" wire:click="bulkSetFeatured(false)">
                                    <i class="mdi mdi-star-off-outline me-2"></i>{{ __('Remove from featured') }}
                                </button>
                            </li>
                        </ul>
                    </div>

                    <button
                        type="button"
                        class="btn btn-outline-danger btn-modern"
                        wire:click="requestBulkDelete"
                        wire:loading.attr="disabled"
                        @disabled($this->selectedCount === 0 || $selectAll)
                        title="{{ $selectAll ? __('Bulk delete requires explicit row selection for safety.') : __('Bulk delete') }}"
                    >
                        <i class="mdi mdi-trash-can-outline me-1"></i>
                        <span>{{ __('Bulk delete') }}</span>
                    </button>
                </div>
            </div>
        </div>
    </div>

    {{-- Table --}}
    <div class="card admin-card overflow-hidden position-relative">
        <div class="table-loading-overlay" wire:loading.flex wire:target="search,statusFilter,categoryFilter,brandFilter,readinessFilter,stockFilter,featuredFilter,savedView,applySavedView,perPage,sortBy,resetFilters,toggleStatus,bulkSetStatus,bulkSetFeatured,saveInlineBasePrice,saveInlineSalePrice,saveInlineQty,confirmBulkDelete,confirmDelete,duplicate">
            <div class="loading-box">
                <div class="spinner-border spinner-border-sm me-2" role="status"></div>
                {{ __('Loading...') }}
            </div>
        </div>

        <div class="card-body p-0">
            <div class="table-responsive admin-table-wrap">
                <table class="table admin-table align-middle mb-0">
                    <thead>
                        <tr>
                            <th scope="col" class="product-id-column">#</th>

                            <th style="width: 72px;">{{ __('Image') }}</th>

                            <th>
                                <button type="button" class="sort-btn" wire:click="sortBy('name')">
                                    {{ __('Product') }}
                                    @if ($sortField === 'name')
                                        <i class="mdi {{ $sortDirection === 'asc' ? 'mdi-arrow-up' : 'mdi-arrow-down' }}"></i>
                                    @endif
                                </button>
                            </th>

                            <th>{{ __('Category') }}</th>
                            <th>{{ __('Brand') }}</th>

                            <th style="width: 180px;">
                                <button type="button" class="sort-btn" wire:click="sortBy('base_price')">
                                    {{ __('Base Price') }}
                                    @if ($sortField === 'base_price')
                                        <i class="mdi {{ $sortDirection === 'asc' ? 'mdi-arrow-up' : 'mdi-arrow-down' }}"></i>
                                    @endif
                                </button>
                            </th>

                            <th style="width: 180px;">
                                <button type="button" class="sort-btn" wire:click="sortBy('sale_price')">
                                    {{ __('Sale Price') }}
                                    @if ($sortField === 'sale_price')
                                        <i class="mdi {{ $sortDirection === 'asc' ? 'mdi-arrow-up' : 'mdi-arrow-down' }}"></i>
                                    @endif
                                </button>
                            </th>

                            <th style="width: 150px;">
                                <button type="button" class="sort-btn" wire:click="sortBy('quantity')">
                                    {{ __('Quantity') }}
                                    @if ($sortField === 'quantity')
                                        <i class="mdi {{ $sortDirection === 'asc' ? 'mdi-arrow-up' : 'mdi-arrow-down' }}"></i>
                                    @endif
                                </button>
                            </th>

                            <th style="width: 140px;">{{ __('Type') }}</th>

                            <th style="width: 140px;">
                                <button type="button" class="sort-btn" wire:click="sortBy('status')">
                                    {{ __('Status') }}
                                    @if ($sortField === 'status')
                                        <i class="mdi {{ $sortDirection === 'asc' ? 'mdi-arrow-up' : 'mdi-arrow-down' }}"></i>
                                    @endif
                                </button>
                            </th>

                            <th style="width: 160px;">
                                <button type="button" class="sort-btn" wire:click="sortBy('updated_at')">
                                    {{ __('Updated') }}
                                    @if ($sortField === 'updated_at')
                                        <i class="mdi {{ $sortDirection === 'asc' ? 'mdi-arrow-up' : 'mdi-arrow-down' }}"></i>
                                    @endif
                                </button>
                            </th>

                            <th style="width: 190px;" class="text-end rtl-text-start">{{ __('Actions') }}</th>
                        </tr>
                    </thead>

                    <tbody>
                        @forelse ($products as $product)
                            <tr wire:key="product-row-{{ $product->id }}">
                                <td class="product-id-column">
                                    <div class="d-flex align-items-center gap-2">
                                        <input
                                            type="checkbox"
                                            class="form-check-input row-checkbox"
                                            value="{{ $product->id }}"
                                            @checked($selectAll)
                                            @disabled($selectAll)
                                            @if(!$selectAll) wire:model.live="selectedProducts" @endif
                                            aria-label="{{ __('Select product :name', ['name' => $product->name]) }}"
                                        >
                                        <bdi dir="ltr" class="admin-table-identifier text-muted small">#{{ $product->id }}</bdi>
                                    </div>
                                </td>

                                <td>
                                    <div class="product-thumb-wrap">
                                        @if ($product->main_image_url)
                                            <img
                                                src="{{ $product->main_image_url }}"
                                                alt="{{ $product->name }}"
                                                class="product-thumb"
                                            >
                                        @else
                                            <div class="product-thumb product-thumb-placeholder">
                                                <i class="mdi mdi-image-outline"></i>
                                            </div>
                                        @endif
                                    </div>
                                </td>

                                <td>
                                    <div class="product-main-cell">
                                        <div class="product-name" translate="no">{{ $product->name }}</div>

                                        @php
                                            $hasDescription = filled($product->description);
                                            $hasIdentifier = filled($product->sku) || filled($product->barcode);
                                            $hasImage = $product->productImages->isNotEmpty();
                                            $readinessReady = $hasDescription && $hasIdentifier && $hasImage;
                                        @endphp

                                        <div class="mb-2">
                                            @if($readinessReady)
                                                <span class="badge rounded-pill bg-success-subtle text-success-emphasis border">
                                                    <i class="mdi mdi-check-circle-outline me-1"></i>{{ __('Content complete') }}
                                                </span>
                                            @else
                                                <span class="badge rounded-pill bg-warning-subtle text-warning-emphasis border">
                                                    <i class="mdi mdi-alert-outline me-1"></i>{{ __('Needs content') }}
                                                </span>
                                            @endif
                                        </div>

                                        <div class="product-meta">
                                            <span class="meta-chip">{{ __('Slug') }}: {{ $product->slug ?: '—' }}</span>
                                            <span class="meta-chip">{{ __('SKU') }}: <span translate="no">{{ $product->sku ?: '—' }}</span></span>
                                            @if ($product->barcode)
                                                <span class="meta-chip">{{ __('Barcode') }}: <span translate="no">{{ $product->barcode }}</span></span>
                                            @endif
                                        </div>
                                    </div>
                                </td>

                                <td>
                                    <span class="text-muted fw-medium">
                                        <span translate="no">{{ optional($product->category)->name ?: '—' }}</span>
                                    </span>
                                </td>

                                <td>
                                    <span class="text-muted fw-medium">
                                        <span translate="no">{{ optional($product->brand)->name ?: '—' }}</span>
                                    </span>
                                </td>

                                {{-- {{ __('Base Price') }} --}}
                                <td>
                                    @if ($editingBasePriceId === $product->id)
                                        <div class="inline-edit-box">
                                            <div class="input-group input-group-sm">
                                                <span class="input-group-text">{{ __('EGP') }}</span>
                                                <input
                                                    type="number"
                                                    step="0.01"
                                                    min="0"
                                                    class="form-control"
                                                    wire:model="inlineBasePrice.{{ $product->id }}"
                                                    wire:keydown.enter="saveInlineBasePrice({{ $product->id }})"
                                                    wire:keydown.escape="cancelEditBasePrice"
                                                >
                                            </div>

                                            @error('inlineBasePrice.' . $product->id)
                                                <div class="text-danger small mt-1">{{ $message }}</div>
                                            @enderror

                                            <div class="d-flex gap-1 mt-2">
                                                <button
                                                    type="button"
                                                    class="btn btn-success btn-xs"
                                                    wire:click="saveInlineBasePrice({{ $product->id }})"
                                                    wire:loading.attr="disabled"
                                                    wire:target="saveInlineBasePrice({{ $product->id }})"
                                                >
                                                    <span wire:loading.remove wire:target="saveInlineBasePrice({{ $product->id }})">{{ __('Save') }}</span>
                                                    <span wire:loading wire:target="saveInlineBasePrice({{ $product->id }})">{{ __('Saving...') }}</span>
                                                </button>

                                                <button
                                                    type="button"
                                                    class="btn btn-light btn-xs"
                                                    wire:click="cancelEditBasePrice"
                                                    wire:loading.attr="disabled"
                                                >
                                                    {{ __('Cancel') }}
                                                </button>
                                            </div>
                                        </div>
                                    @else
                                        <div class="inline-display">
                                            <div class="fw-bold price-text">
                                                {{ __('EGP') }} {{ number_format((float) ($product->base_price ?? 0), 2) }}
                                            </div>

                                            @if ($product->has_variants)
                                                <div class="small text-muted mt-1">{{ __('Controlled by variants') }}</div>
                                            @else
                                                <button
                                                    type="button"
                                                    class="btn btn-link btn-inline-edit"
                                                    wire:click="startEditBasePrice({{ $product->id }}, {{ (float) ($product->base_price ?? 0) }})"
                                                    aria-label="{{ __('Edit base price for :name', ['name' => $product->name]) }}"
                                                    title="{{ __('Edit base price') }}"
                                                >
                                                    <i class="mdi mdi-pencil-outline"></i>
                                                </button>
                                            @endif
                                        </div>
                                    @endif
                                </td>

                                {{-- {{ __('Sale Price') }} --}}
                                <td>
                                    @if ($editingSalePriceId === $product->id)
                                        <div class="inline-edit-box">
                                            <div class="input-group input-group-sm">
                                                <span class="input-group-text">{{ __('EGP') }}</span>
                                                <input
                                                    type="number"
                                                    step="0.01"
                                                    min="0"
                                                    class="form-control"
                                                    wire:model="inlineSalePrice.{{ $product->id }}"
                                                    wire:keydown.enter="saveInlineSalePrice({{ $product->id }})"
                                                    wire:keydown.escape="cancelEditSalePrice"
                                                >
                                            </div>

                                            @error('inlineSalePrice.' . $product->id)
                                                <div class="text-danger small mt-1">{{ $message }}</div>
                                            @enderror

                                            <div class="d-flex gap-1 mt-2">
                                                <button
                                                    type="button"
                                                    class="btn btn-success btn-xs"
                                                    wire:click="saveInlineSalePrice({{ $product->id }})"
                                                    wire:loading.attr="disabled"
                                                    wire:target="saveInlineSalePrice({{ $product->id }})"
                                                >
                                                    <span wire:loading.remove wire:target="saveInlineSalePrice({{ $product->id }})">{{ __('Save') }}</span>
                                                    <span wire:loading wire:target="saveInlineSalePrice({{ $product->id }})">{{ __('Saving...') }}</span>
                                                </button>

                                                <button
                                                    type="button"
                                                    class="btn btn-light btn-xs"
                                                    wire:click="cancelEditSalePrice"
                                                    wire:loading.attr="disabled"
                                                >
                                                    {{ __('Cancel') }}
                                                </button>
                                            </div>

                                            <div class="small text-muted mt-1">
                                                {{ __('Leave empty to remove sale price.') }}
                                            </div>
                                        </div>
                                    @else
                                        <div class="inline-display">
                                            <div class="fw-bold price-text">
                                                @if (!is_null($product->sale_price))
                                                    {{ __('EGP') }} {{ number_format((float) $product->sale_price, 2) }}
                                                @else
                                                    <span class="text-muted">—</span>
                                                @endif
                                            </div>

                                            @if ($product->has_variants)
                                                <div class="small text-muted mt-1">{{ __('Controlled by variants') }}</div>
                                            @else
                                                <button
                                                    type="button"
                                                    class="btn btn-link btn-inline-edit"
                                                    wire:click="startEditSalePrice({{ $product->id }}, {{ is_null($product->sale_price) ? 'null' : (float) $product->sale_price }})"
                                                    aria-label="{{ __('Edit sale price for :name', ['name' => $product->name]) }}"
                                                    title="{{ __('Edit sale price') }}"
                                                >
                                                    <i class="mdi mdi-pencil-outline"></i>
                                                </button>
                                            @endif
                                        </div>
                                    @endif
                                </td>

                                {{-- {{ __('Quantity') }} --}}
                                <td>
                                    @if ($editingQtyId === $product->id)
                                        <div class="inline-edit-box">
                                            <input
                                                type="number"
                                                min="0"
                                                class="form-control form-control-sm"
                                                wire:model="inlineQty.{{ $product->id }}"
                                                wire:keydown.enter="saveInlineQty({{ $product->id }})"
                                                wire:keydown.escape="cancelEditQty"
                                            >

                                            @error('inlineQty.' . $product->id)
                                                <div class="text-danger small mt-1">{{ $message }}</div>
                                            @enderror

                                            <div class="d-flex gap-1 mt-2">
                                                <button
                                                    type="button"
                                                    class="btn btn-success btn-xs"
                                                    wire:click="saveInlineQty({{ $product->id }})"
                                                    wire:loading.attr="disabled"
                                                    wire:target="saveInlineQty({{ $product->id }})"
                                                >
                                                    <span wire:loading.remove wire:target="saveInlineQty({{ $product->id }})">{{ __('Save') }}</span>
                                                    <span wire:loading wire:target="saveInlineQty({{ $product->id }})">{{ __('Saving...') }}</span>
                                                </button>

                                                <button
                                                    type="button"
                                                    class="btn btn-light btn-xs"
                                                    wire:click="cancelEditQty"
                                                    wire:loading.attr="disabled"
                                                >
                                                    {{ __('Cancel') }}
                                                </button>
                                            </div>
                                        </div>
                                    @else
                                        <div class="inline-display">
                                            <div class="fw-bold qty-text">{{ (int) ($product->quantity_value ?? 0) }}</div>
                                            @php
                                                $quantityValue = (int) ($product->quantity_value ?? 0);
                                                $threshold = (int) ($product->low_stock_threshold ?? 0);
                                            @endphp
                                            @if($quantityValue <= 0)
                                                <span class="badge rounded-pill bg-danger-subtle text-danger-emphasis border mt-1">{{ __('Out of stock') }}</span>
                                            @elseif(!$product->has_variants && $threshold > 0 && $quantityValue <= $threshold)
                                                <span class="badge rounded-pill bg-warning-subtle text-warning-emphasis border mt-1">{{ __('Low stock') }}</span>
                                            @else
                                                <span class="badge rounded-pill bg-success-subtle text-success-emphasis border mt-1">{{ __('In stock') }}</span>
                                            @endif

                                            @if ($product->has_variants)
                                                <div class="small text-muted mt-1">{{ __('Controlled by variants') }}</div>
                                            @else
                                                <button
                                                    type="button"
                                                    class="btn btn-link btn-inline-edit"
                                                    wire:click="startEditQty({{ $product->id }}, {{ (int) ($product->quantity ?? 0) }})"
                                                    aria-label="{{ __('Edit quantity for :name', ['name' => $product->name]) }}"
                                                    title="{{ __('Edit quantity') }}"
                                                >
                                                    <i class="mdi mdi-pencil-outline"></i>
                                                </button>
                                            @endif
                                        </div>
                                    @endif
                                </td>

                                {{-- {{ __('Type') }} --}}
                                <td>
                                    @if ($product->has_variants)
                                        <span class="badge rounded-pill bg-info-subtle text-info-emphasis border">
                                            {{ __('Variant Product') }}
                                        </span>
                                    @else
                                        <span class="badge rounded-pill bg-light text-dark border">
                                            {{ __('Simple Product') }}
                                        </span>
                                    @endif
                                    @if ($product->is_featured)
                                        <div class="mt-2">
                                            <span class="badge rounded-pill bg-warning-subtle text-warning-emphasis border">
                                                <i class="mdi mdi-star me-1"></i>{{ __('Featured') }}
                                            </span>
                                        </div>
                                    @endif
                                </td>

                                <td>
                                    <div class="status-cell">
                                        <button
                                            type="button"
                                            class="status-toggle {{ $product->status ? 'is-active' : 'is-inactive' }}"
                                            aria-pressed="{{ $product->status ? 'true' : 'false' }}"
                                            wire:click="toggleStatus({{ $product->id }})"
                                            wire:loading.attr="disabled"
                                            wire:target="toggleStatus({{ $product->id }})"
                                            title="{{ $product->status ? __('Click to hide product') : __('Click to activate product') }}"
                                            aria-label="{{ __('Status') }}: {{ $product->name }}"
                                        >
                                            <span class="status-toggle-track">
                                                <span class="status-toggle-thumb"></span>
                                            </span>

                                            <span class="status-toggle-text">
                                                {{ $product->status ? __('Active') : __('Hidden') }}
                                            </span>
                                        </button>
                                    </div>
                                </td>

                                <td>
                                    <div class="updated-cell">
                                        <div class="fw-semibold">
                                            {{ optional($product->updated_at)->format('d M Y') }}
                                        </div>
                                        <small class="text-muted">
                                            {{ optional($product->updated_at)->format('h:i A') }}
                                        </small>
                                    </div>
                                </td>

                                <td class="text-end rtl-text-start">
                                    <div class="action-group justify-content-end rtl-justify-start">
                                        <a
                                            href="{{ route('admin.products.edit', $product->id) }}"
                                            class="btn btn-light btn-action"
                                            title="{{ __('Edit Product') }}"
                                            aria-label="{{ __('Edit product :name', ['name' => $product->name]) }}"
                                        >
                                            <i class="mdi mdi-pencil-outline"></i>
                                        </a>

                                        <button
                                            type="button"
                                            class="btn btn-light btn-action text-primary"
                                            wire:click="duplicate({{ $product->id }})"
                                            wire:loading.attr="disabled"
                                            wire:target="duplicate({{ $product->id }})"
                                            title="{{ __('Duplicate product') }}"
                                            aria-label="{{ __('Duplicate product :name', ['name' => $product->name]) }}"
                                        >
                                            <i class="mdi mdi-content-copy"></i>
                                        </button>

                                        <button
                                            type="button"
                                            class="btn btn-light btn-action text-danger"
                                            wire:click="requestDelete({{ $product->id }})"
                                            wire:loading.attr="disabled"
                                            title="{{ __('Delete') }}"
                                            aria-label="{{ __('Delete product :name', ['name' => $product->name]) }}"
                                        >
                                            <i class="mdi mdi-trash-can-outline"></i>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="12" class="text-center py-5">
                                    <div class="empty-state">
                                        <i class="mdi mdi-package-variant-closed empty-state-icon"></i>
                                        <h5 class="mb-2">{{ __('No products found') }}</h5>
                                        <p class="text-muted mb-3">
                                            {{ __('Try changing your search or filters.') }}
                                        </p>
                                        <a href="{{ route('admin.products.create') }}" class="btn btn-primary btn-sm">
                                            <i class="mdi mdi-plus-circle-outline me-1"></i>
                                            {{ __('Add product') }}
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        @if ($products->hasPages())
            <div class="card-footer bg-white border-0 pt-3 pb-4 px-3 px-lg-4">
                {{ $products->links() }}
            </div>
        @endif
    </div>

    <div
        class="modal fade"
        id="productBulkActivateConfirmationModal"
        tabindex="-1"
        aria-labelledby="productBulkActivateConfirmationTitle"
        aria-hidden="true"
        wire:ignore.self
    >
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <div class="modal-header border-0 pb-0">
                    <h5 class="modal-title" id="productBulkActivateConfirmationTitle">{{ __('Activate selected products?') }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button>
                </div>
                <div class="modal-body pt-3">
                    <p class="mb-3">{{ __('Selected products will become visible in the storefront. Products that still need content review will remain flagged for attention.') }}</p>
                    <div class="rounded-3 border bg-light p-3 d-flex align-items-center justify-content-between">
                        <span class="text-muted">{{ __('Products selected') }}</span>
                        <strong>{{ $this->selectedCount }}</strong>
                    </div>
                </div>
                <div class="modal-footer border-0 pt-0">
                    <button type="button" class="btn btn-light border" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                    <button type="button" class="btn btn-success" data-bs-dismiss="modal" wire:click="bulkSetStatus(true)" wire:loading.attr="disabled" wire:target="bulkSetStatus">
                        {{ __('Activate selected') }}
                    </button>
                </div>
            </div>
        </div>
    </div>

    <div
        class="modal fade"
        id="productBulkHideConfirmationModal"
        tabindex="-1"
        aria-labelledby="productBulkHideConfirmationTitle"
        aria-hidden="true"
        wire:ignore.self
    >
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <div class="modal-header border-0 pb-0">
                    <h5 class="modal-title" id="productBulkHideConfirmationTitle">{{ __('Hide selected products?') }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button>
                </div>
                <div class="modal-body pt-3">
                    <p class="mb-3">{{ __('Selected products will be hidden from the storefront without deleting their catalog records.') }}</p>
                    <div class="rounded-3 border bg-light p-3 d-flex align-items-center justify-content-between">
                        <span class="text-muted">{{ __('Products selected') }}</span>
                        <strong>{{ $this->selectedCount }}</strong>
                    </div>
                </div>
                <div class="modal-footer border-0 pt-0">
                    <button type="button" class="btn btn-light border" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal" wire:click="bulkSetStatus(false)" wire:loading.attr="disabled" wire:target="bulkSetStatus">
                        {{ __('Hide selected') }}
                    </button>
                </div>
            </div>
        </div>
    </div>

    <div
        class="modal fade"
        id="productBulkDeleteConfirmationModal"
        tabindex="-1"
        aria-labelledby="productBulkDeleteConfirmationTitle"
        aria-hidden="true"
        wire:ignore.self
    >
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <div class="modal-header border-0 pb-0">
                    <div>
                        <div class="text-danger fw-semibold small text-uppercase mb-1">{{ __('Bulk destructive action') }}</div>
                        <h5 class="modal-title" id="productBulkDeleteConfirmationTitle">{{ __('Delete selected products?') }}</h5>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button>
                </div>
                <div class="modal-body pt-3">
                    <p class="mb-3">{{ __('This permanently removes the selected products and their managed product images.') }}</p>
                    <div class="rounded-3 border bg-light p-3 d-flex align-items-center justify-content-between">
                        <span class="text-muted">{{ __('Products selected') }}</span>
                        <strong id="productBulkDeleteConfirmationCount">{{ $this->selectedCount }}</strong>
                    </div>
                    <p class="text-muted small mb-0 mt-3">{{ __('Review the count carefully. This action cannot be undone.') }}</p>
                </div>
                <div class="modal-footer border-0 pt-0">
                    <button type="button" class="btn btn-light border" data-bs-dismiss="modal" wire:click="cancelBulkDelete">
                        {{ __('Cancel') }}
                    </button>
                    <button type="button" class="btn btn-danger" wire:click="confirmBulkDelete" wire:loading.attr="disabled">
                        <span wire:loading.remove wire:target="confirmBulkDelete">{{ __('Delete selected products') }}</span>
                        <span wire:loading wire:target="confirmBulkDelete">{{ __('Deleting...') }}</span>
                    </button>
                </div>
            </div>
        </div>
    </div>

    <div
        class="modal fade"
        id="productDeleteConfirmationModal"
        tabindex="-1"
        aria-labelledby="productDeleteConfirmationTitle"
        aria-hidden="true"
        wire:ignore.self
    >
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <div class="modal-header border-0 pb-0">
                    <div>
                        <div class="text-danger fw-semibold small text-uppercase mb-1">{{ __('Destructive action') }}</div>
                        <h5 class="modal-title" id="productDeleteConfirmationTitle">{{ __('Delete product?') }}</h5>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button>
                </div>
                <div class="modal-body pt-3">
                    <p class="mb-2">{{ __('This permanently removes the product and its managed product images.') }}</p>
                    <div class="rounded-3 border bg-light p-3">
                        <div class="small text-muted mb-1">{{ __('Product') }}</div>
                        <div class="fw-bold" id="productDeleteConfirmationName">—</div>
                    </div>
                    <p class="text-muted small mb-0 mt-3">{{ __('This action cannot be undone.') }}</p>
                </div>
                <div class="modal-footer border-0 pt-0">
                    <button type="button" class="btn btn-light border" data-bs-dismiss="modal" wire:click="cancelDelete">
                        {{ __('Cancel') }}
                    </button>
                    <button type="button" class="btn btn-danger" wire:click="confirmDelete" wire:loading.attr="disabled">
                        <span wire:loading.remove wire:target="confirmDelete">{{ __('Delete product') }}</span>
                        <span wire:loading wire:target="confirmDelete">{{ __('Deleting...') }}</span>
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script>
        window.addEventListener('open-product-bulk-delete-confirmation', (event) => {
            const detail = event.detail || {};
            const count = document.getElementById('productBulkDeleteConfirmationCount');
            const modalElement = document.getElementById('productBulkDeleteConfirmationModal');

            if (count) {
                count.textContent = detail.count || '0';
            }

            if (modalElement && window.bootstrap) {
                bootstrap.Modal.getOrCreateInstance(modalElement).show();
            }
        });

        window.addEventListener('open-product-delete-confirmation', (event) => {
            const detail = event.detail || {};
            const name = document.getElementById('productDeleteConfirmationName');
            const modalElement = document.getElementById('productDeleteConfirmationModal');

            if (name) {
                name.textContent = detail.name || '—';
            }

            if (modalElement && window.bootstrap) {
                bootstrap.Modal.getOrCreateInstance(modalElement).show();
            }
        });

        window.addEventListener('close-product-delete-confirmation', () => {
            const modalElement = document.getElementById('productDeleteConfirmationModal');
            if (modalElement && window.bootstrap) {
                bootstrap.Modal.getInstance(modalElement)?.hide();
            }
        });

        window.addEventListener('close-product-bulk-delete-confirmation', () => {
            const bulkModalElement = document.getElementById('productBulkDeleteConfirmationModal');
            if (bulkModalElement && window.bootstrap) {
                bootstrap.Modal.getInstance(bulkModalElement)?.hide();
            }
        });
    </script>

    <style>
        .catalog-view-card {
            width: 100%;
            min-height: 92px;
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 14px;
            border: 1px solid var(--bs-border-color);
            border-radius: 14px;
            background: var(--bs-body-bg);
            text-align: start;
            transition: border-color .2s ease, box-shadow .2s ease, transform .2s ease;
        }

        .catalog-view-card:hover {
            border-color: rgba(var(--bs-primary-rgb), .45);
            box-shadow: 0 8px 24px rgba(15, 23, 42, .07);
            transform: translateY(-1px);
        }

        .catalog-view-card.is-active {
            border-color: rgba(var(--bs-primary-rgb), .65);
            box-shadow: 0 0 0 3px rgba(var(--bs-primary-rgb), .08);
        }

        .catalog-view-icon {
            width: 42px;
            height: 42px;
            flex: 0 0 42px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 12px;
            background: rgba(var(--bs-primary-rgb), .08);
            color: var(--bs-primary);
            font-size: 1.25rem;
        }

        .catalog-view-content {
            min-width: 0;
            display: flex;
            flex: 1 1 auto;
            flex-direction: column;
            gap: 2px;
        }

        .catalog-view-content strong {
            color: var(--bs-body-color);
        }

        .catalog-view-content small {
            color: var(--bs-secondary-color);
        }

        .catalog-view-count {
            min-width: 34px;
            height: 34px;
            padding: 0 9px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 999px;
            background: var(--bs-tertiary-bg);
            color: var(--bs-body-color);
            font-weight: 700;
        }

        .catalog-search-grid { display:grid; grid-template-columns:minmax(0,1fr) minmax(5.5rem,auto); align-items:end; gap:.65rem; }
        .catalog-search-field, .catalog-reset-field, .catalog-advanced-field { min-width:0; }
        .catalog-reset-button { white-space:nowrap; word-break:normal; overflow-wrap:normal; min-height:44px; }
        .catalog-advanced-filters { margin-top:.7rem; border-top:1px solid var(--admin-border); }
        .catalog-advanced-filters > summary { padding:.65rem 0 .15rem; cursor:pointer; font-weight:700; color:var(--admin-text); }
        .catalog-advanced-filters > summary:focus-visible { outline:2px solid var(--admin-text); outline-offset:2px; }
        .catalog-advanced-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(min(100%,10rem),1fr)); gap:.65rem; padding-top:.65rem; }

        .product-admin-page {
            --primary-color: var(--admin-primary);
            --primary-soft: var(--admin-primary-soft);
            --border-soft: var(--admin-border);
            --text-main: var(--admin-text);
            --text-muted: var(--admin-muted);
            --success-soft: var(--admin-success-bg);
            --success-text: var(--admin-success-text);
            --danger-soft: var(--admin-danger-bg);
            --danger-text: var(--admin-danger-text);
        }

        .page-header-card,
        .admin-card {
            background: var(--admin-surface);
            border: 1px solid var(--admin-border);
            border-radius: 18px;
            box-shadow: 0 10px 30px rgba(15, 23, 42, 0.04);
        }

        .page-header-card {
            padding: 1.25rem 1.25rem;
        }

        .page-title {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--text-main);
        }

        .product-toolbar-card h5,
        .product-selection-heading .fw-semibold {
            color: var(--text-main);
            font-weight: 800;
        }

        .page-subtitle {
            color: var(--text-muted);
            font-size: 0.95rem;
        }

        .btn-modern {
            border-radius: 12px;
            font-weight: 600;
            padding: 0.65rem 1rem;
        }

        .alert-modern {
            border: 0;
            border-radius: 14px;
            padding: 0.95rem 1rem;
        }

        .filter-label {
            font-size: 0.82rem;
            font-weight: 700;
            color: var(--admin-muted);
            margin-bottom: 0.45rem;
        }

        .modern-input-group .input-group-text,
        .modern-input-group .form-control,
        .form-select,
        .form-control {
            border-radius: 12px;
        }

        .modern-input-group .input-group-text {
            border-top-right-radius: 0;
            border-bottom-right-radius: 0;
            background: color-mix(in srgb, var(--admin-surface-alt) 45%, white);
        }

        .modern-input-group .form-control {
            border-top-left-radius: 0;
            border-bottom-left-radius: 0;
        }

        .selection-badge {
            display: inline-flex;
            align-items: center;
            padding: 0.45rem 0.8rem;
            border-radius: 999px;
            background: var(--primary-soft);
            color: var(--primary-color);
            font-weight: 700;
            font-size: 0.85rem;
        }

        .admin-stat-action {
            appearance: none;
            cursor: pointer;
            border: 1px solid var(--admin-border);
            text-align: start;
            transition: transform .18s ease, border-color .18s ease, box-shadow .18s ease;
        }

        .admin-stat-action:hover,
        .admin-stat-action:focus-visible {
            transform: translateY(-1px);
            border-color: color-mix(in srgb, var(--admin-primary) 35%, var(--admin-border));
            box-shadow: 0 14px 34px color-mix(in srgb, var(--admin-text) 7%, transparent);
            outline: none;
        }

        .product-admin-page .product-id-column {
            min-width: 6.5rem;
            white-space: nowrap;
        }
        .product-admin-page .product-id-column .row-checkbox {
            flex-shrink: 0;
        }

        .sort-btn {
            background: transparent;
            border: 0;
            padding: 0;
            font: inherit;
            color: inherit;
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            font-weight: 800;
        }

        .product-thumb-wrap {
            width: 52px;
            height: 52px;
        }

        .product-thumb {
            width: 52px;
            height: 52px;
            object-fit: cover;
            border-radius: 14px;
            border: 1px solid color-mix(in srgb, var(--admin-border) 72%, white);
            background: var(--admin-surface);
        }

        .product-thumb-placeholder {
            display: flex;
            align-items: center;
            justify-content: center;
            color: color-mix(in srgb, var(--admin-muted) 55%, white);
            background: color-mix(in srgb, var(--admin-surface-alt) 45%, white);
            font-size: 1.25rem;
        }

        .product-main-cell {
            min-width: 220px;
        }

        .product-name {
            font-weight: 700;
            color: var(--text-main);
            margin-bottom: 0.25rem;
        }

        .product-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 0.25rem 0.5rem;
        }

        .meta-chip {
            display: inline-flex;
            align-items: center;
            padding: 0;
            color: var(--admin-muted);
            font-size: .8rem;
            font-weight: 500;
            overflow-wrap: anywhere;
        }

        .inline-display .price-text,
        .inline-display .qty-text {
            color: var(--text-main);
        }

        .btn-inline-edit {
            width: 44px;
            height: 44px;
            padding: 0;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 0.92rem;
            text-decoration: none;
            color: var(--primary-color);
            font-weight: 700;
            border-radius: 12px;
        }

        .inline-edit-box {
            max-width: 160px;
        }

        .btn-xs {
            padding: 0.28rem 0.55rem;
            font-size: 0.76rem;
            border-radius: 8px;
        }

        .status-cell {
            min-width: 120px;
        }

        .status-toggle {
            min-height: 44px;
            display: inline-flex;
            align-items: center;
            gap: 0.6rem;
            border: 0;
            background: transparent;
            padding: .35rem .15rem;
            font-weight: 700;
        }

        .status-toggle-track {
            width: 46px;
            height: 26px;
            flex: 0 0 46px;
            box-sizing: border-box;
            border-radius: 999px;
            position: relative;
            display: inline-flex;
            align-items: center;
            padding: 3px;
            transition: all 0.2s ease;
        }

        .status-toggle-thumb {
            width: 20px;
            height: 20px;
            flex: 0 0 20px;
            border-radius: 50%;
            background: var(--admin-surface);
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.15);
            transition: all 0.2s ease;
        }

        .status-toggle.is-active .status-toggle-track {
            background: color-mix(in srgb, var(--admin-primary) 78%, white);
        }

        .status-toggle.is-active .status-toggle-thumb {
            transform: translateX(20px);
        }

        html[dir="rtl"] .status-toggle.is-active .status-toggle-thumb {
            transform: translateX(-20px);
        }

        .status-toggle:focus-visible {
            outline: 2px solid var(--admin-text);
            outline-offset: 2px;
            border-radius: .5rem;
        }

        .status-toggle.is-active .status-toggle-text {
            color: var(--admin-success-text);
        }

        .status-toggle.is-inactive .status-toggle-track {
            background: color-mix(in srgb, var(--admin-muted) 32%, white);
        }

        .status-toggle.is-inactive .status-toggle-thumb {
            transform: translateX(0);
        }

        .status-toggle.is-inactive .status-toggle-text {
            color: var(--text-muted);
        }

        .updated-cell {
            line-height: 1.2;
        }

        .action-group {
            display: flex;
            flex-wrap: wrap;
            gap: 0.45rem;
        }

        .btn-action {
            width: 44px;
            height: 44px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 12px;
            border: 1px solid color-mix(in srgb, var(--admin-border) 72%, white);
        }

        .btn-action.text-primary {
            color: var(--admin-primary) !important;
        }

        .btn-action.text-primary:hover {
            background: var(--admin-primary-soft);
            border-color: var(--admin-border);
        }

        .btn-action.text-danger:hover {
            background: var(--admin-danger-bg);
            border-color: color-mix(in srgb, var(--admin-accent) 20%, white);
        }

        .empty-state {
            padding: 1rem;
        }

        .empty-state-icon {
            font-size: 3rem;
            color: color-mix(in srgb, var(--admin-muted) 35%, white);
            margin-bottom: 0.75rem;
            display: block;
        }

        .row-checkbox {
            cursor: pointer;
        }

        .table-loading-overlay {
            position: absolute;
            inset: 0;
            background: rgba(255, 255, 255, 0.65);
            z-index: 20;
            align-items: center;
            justify-content: center;
            backdrop-filter: blur(2px);
        }

        .loading-box {
            display: inline-flex;
            align-items: center;
            background: var(--admin-surface);
            border: 1px solid color-mix(in srgb, var(--admin-border) 72%, white);
            border-radius: 999px;
            padding: 0.65rem 1rem;
            box-shadow: 0 8px 24px rgba(15, 23, 42, 0.08);
            font-weight: 700;
            color: var(--admin-text);
        }
    </style>
</div>