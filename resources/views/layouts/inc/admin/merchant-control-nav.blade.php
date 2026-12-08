@if(\App\Support\MerchantControlCenter::isWorkspaceRoute() && auth()->check() && !request()->routeIs('admin.settings.control'))
    @php($merchantGroups = \App\Support\MerchantControlCenter::groups(auth()->user()))
    @if($merchantGroups !== [])
        <nav class="merchant-workspace-nav mb-3 d-flex flex-wrap align-items-center gap-2" aria-label="{{ __('Merchant Control Center') }}" data-merchant-workspace-nav>
            <a class="btn btn-light border" href="{{ route('admin.settings.control') }}"><i class="mdi mdi-tune-variant" aria-hidden="true"></i> {{ __('Merchant Control Center') }}</a>
            @foreach($merchantGroups as $group)
                @foreach($group['items'] as $item)
                    @if(request()->routeIs($item['pattern']))
                        <span class="text-muted" aria-current="page">{{ __($item['title']) }}</span>
                    @endif
                @endforeach
            @endforeach
        </nav>
    @endif
@endif