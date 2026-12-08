@if(\App\Support\MerchantControlCenter::isWorkspaceRoute() && auth()->check())
    @php($merchantGroups = \App\Support\MerchantControlCenter::groups(auth()->user()))
    @if($merchantGroups !== [])
        <nav class="merchant-workspace-nav" aria-label="{{ __('Merchant Control Center') }}" data-merchant-workspace-nav>
            <a href="{{ route('admin.settings.control') }}" @if(request()->routeIs('admin.settings.control')) aria-current="page" @endif>{{ __('Merchant Control Center') }}</a>
            @foreach($merchantGroups as $group)
                @foreach($group['items'] as $item)
                    <a href="{{ route($item['route']) }}" @if(request()->routeIs($item['pattern'])) aria-current="page" @endif>{{ __($item['title']) }}</a>
                @endforeach
            @endforeach
        </nav>
        <style>
        .merchant-workspace-nav{display:flex;gap:.35rem;flex-wrap:wrap;padding:.5rem;border:1px solid var(--admin-border);border-radius:12px;background:var(--admin-surface);margin-bottom:1rem;min-width:0}
        .merchant-workspace-nav a{display:inline-flex;align-items:center;min-height:40px;padding:.35rem .65rem;border-radius:7px;color:var(--admin-text);font-size:.84rem;text-decoration:none;overflow-wrap:anywhere}
        .merchant-workspace-nav a[aria-current="page"]{background:var(--admin-primary-soft);font-weight:750}
        .merchant-workspace-nav a:focus-visible{outline:2px solid var(--admin-primary);outline-offset:2px}
        @media(max-width:767.98px){.merchant-workspace-nav{flex-wrap:nowrap;overflow-x:auto;overscroll-behavior-inline:contain}.merchant-workspace-nav a{flex:none}}
        </style>
    @endif
@endif
