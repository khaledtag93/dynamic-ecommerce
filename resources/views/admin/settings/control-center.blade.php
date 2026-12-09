@extends('layouts.admin')

@section('title', __('Merchant Control Center') . ' | ' . __('Admin'))

@section('content')
<div class="merchant-control" data-merchant-control>
    <x-admin.page-header :kicker="__('Settings')" :title="__('Merchant Control Center')" :description="__('Manage your store from one workspace. Current settings are shown below; changes use the existing editors.')">
        <a href="{{ route('frontend.home') }}" class="btn btn-outline-primary" target="_blank" rel="noopener">{{ __('Open storefront') }}</a>
    </x-admin.page-header>
    @if($saleReview)
        @include('admin.settings._sale-review', ['review'=>$saleReview])
    @endif
    @if($operationalTasks)
        <section class="merchant-card" aria-labelledby="merchant-operation-heading">
            <h3 id="merchant-operation-heading">{{ __('Continue daily operations') }}</h3>
            <div class="merchant-actions">
                @foreach($operationalTasks as $task)
                    <a class="btn btn-light border" data-onboarding-operation="{{ $task['id'] }}" href="{{ $task['url'] }}">{{ $task['label'] }} · {{ $task['count'] }}</a>
                @endforeach
            </div>
        </section>
    @endif
    <details class="merchant-contract" data-control-boundaries><summary>{{ __('Feature & module management') }}</summary><div class="merchant-contract-grid">
        <div><strong>{{ __('Presentation visibility') }}</strong><span>{{ __('Controls what customers see, not module access.') }}</span></div>
        <div><strong>{{ __('Configured activation') }}</strong><span>{{ __('Enabled settings do not prove provider readiness.') }}</span></div>
        <div><strong>{{ __('Commercial entitlement') }}</strong><span>{{ __('Packages and entitlements are not managed here yet.') }}</span></div>
        <div><strong>{{ __('Role access') }}</strong><span>{{ __('Access is controlled by existing roles and permissions.') }}</span></div>
    </div></details>
    <details class="merchant-contract" data-module-access>
        <summary>{{ __('Operational module access') }}</summary>
        <p class="merchant-note">{{ __('These are existing entry points allowed by your role. Access does not establish commercial entitlement, activation or provider readiness.') }}</p>
        <div class="merchant-actions">
            @foreach(\App\Support\MerchantWorkspace::tasks(auth()->user()) as $entry)
                <a class="btn btn-light border" data-module-entry="{{ $entry['id'] }}" href="{{ route($entry['route']) }}">{{ __($entry['title']) }}</a>
            @endforeach
        </div>
        @if(auth()->user()->hasPermission('permissions.manage'))
            <a class="btn btn-outline-primary mt-2" href="{{ route('admin.permissions.index') }}">{{ __('Roles & Permissions') }}</a>
        @endif
    </details>
    @foreach($groups as $key => $group)
        <section class="merchant-group" aria-labelledby="merchant-group-{{ $key }}">
            <h2 id="merchant-group-{{ $key }}">{{ __($group['title']) }}</h2>
            <div class="merchant-grid">
                @foreach($group['items'] as $item)
                    @php($card = $cards[$item['id']])
                    <article class="merchant-card" data-control-card="{{ $item['id'] }}">
                        <div class="merchant-card-heading">
                            <span class="merchant-card-icon"><i class="mdi {{ $item['icon'] }}" aria-hidden="true"></i></span>
                            <div><h3>{{ __($item['title']) }}</h3><small>{{ __($card['kind']) }}</small></div>
                        </div>
                        @if(isset($card['flags']))
                            <p class="merchant-count">{{ __(':enabled of :total settings enabled', ['enabled'=>count(array_filter($card['flags'], fn ($flag) => $flag['enabled'])), 'total'=>count($card['flags'])]) }}</p>
                            <details class="merchant-flags" @if(count($card['flags']) <= 4) open @endif>
                                <summary>{{ __('View current settings') }}</summary>
                                <dl>
                                @foreach($card['flags'] as $flag)
                                    <div><dt>{{ __($flag['label']) }}</dt><dd class="{{ $flag['enabled'] ? 'merchant-on' : 'merchant-off' }}">{{ $flag['enabled'] ? __('Enabled') : __('Disabled') }}</dd></div>
                                @endforeach
                                </dl>
                            </details>
                        @endif
                        @if(isset($card['summary']))<p class="merchant-summary">{{ $card['summary'] }}</p>@endif
                        @if(isset($card['note']))<p class="merchant-note">{{ __($card['note']) }}</p>@endif
                        <div class="merchant-actions">
                            <a class="btn btn-outline-primary" href="{{ route($item['route'], isset($card['section']) ? ['section'=>$card['section']] : []) }}" data-control-edit="{{ $item['id'] }}">{{ __('Open editor') }} <i class="mdi mdi-arrow-right" aria-hidden="true"></i></a>
                            @if($item['id']==='branding')
                                <a href="{{ route($item['route'], ['section'=>'identity']) }}" class="btn btn-light">{{ __('Brand & Identity') }}</a>
                            @elseif($item['id']==='payments')
                                <a href="{{ route($item['route'], ['section'=>'paymob']) }}" class="btn btn-light">{{ __('Paymob setup') }}</a>
                            @elseif($item['id']==='content')
                                <a href="{{ route($item['route'], ['section'=>'contact']) }}" class="btn btn-light">{{ __('Contact page') }}</a>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>
        </section>
    @endforeach
</div>
@endsection

@push('styles')
<style>
.merchant-contract{border:1px solid var(--admin-border);border-radius:10px;background:var(--admin-surface);padding:.65rem .85rem}.merchant-contract summary{cursor:pointer;font-weight:700;min-height:32px}.merchant-contract-grid{margin-top:.5rem}
.merchant-control{display:grid;gap:1.35rem;min-width:0;color:var(--admin-text)}
.merchant-contract-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,190px),1fr));gap:.65rem;background:var(--admin-surface);border:1px solid var(--admin-border);border-radius:14px;padding:1rem}
.merchant-contract-grid>div{display:grid;gap:.3rem;min-width:0;padding:.5rem;overflow-wrap:anywhere}
.merchant-contract strong{font-size:.88rem}.merchant-contract span{color:var(--admin-muted);font-size:.8rem;line-height:1.55}
.merchant-group h2{font-size:1.15rem;font-weight:750;margin:0 0 .7rem}
.merchant-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,280px),1fr));gap:.8rem}
.merchant-card{display:flex;flex-direction:column;gap:.65rem;min-width:0;padding:1rem;background:var(--admin-surface);border:1px solid var(--admin-border);border-radius:14px;overflow-wrap:anywhere}
.merchant-card-heading{display:flex;align-items:center;gap:.7rem}.merchant-card-heading h3{font-size:1.04rem;font-weight:750;margin:0}.merchant-card-heading small{color:var(--admin-muted)}
.merchant-card-icon{display:grid;place-items:center;flex:none;width:42px;height:42px;font-size:1.35rem;background:var(--admin-primary-soft);color:var(--admin-primary-dark);border-radius:10px}
.merchant-count,.merchant-summary{font-weight:700;margin:0}.merchant-note{font-size:.84rem;color:var(--admin-muted);margin:0;line-height:1.6}
.merchant-flags{border-top:1px solid var(--admin-border);border-bottom:1px solid var(--admin-border);padding:.35rem 0}
.merchant-flags summary{cursor:pointer;font-weight:650;min-height:36px;padding:.45rem 0}
.merchant-flags dl{margin:0}.merchant-flags dl>div{display:flex;justify-content:space-between;gap:.5rem;padding:.4rem 0;border-top:1px solid var(--admin-border);font-size:.83rem}.merchant-flags dt{font-weight:500;min-width:0}.merchant-flags dd{margin:0;flex:none;font-weight:700}
.merchant-on{color:var(--admin-text)}.merchant-off{color:var(--admin-muted)}
.merchant-actions{display:flex;flex-wrap:wrap;gap:.5rem;margin-top:auto}.merchant-actions .btn{min-height:44px;display:inline-flex;align-items:center;gap:.4rem;white-space:normal;text-align:start}
[dir=rtl] .merchant-actions .mdi-arrow-right{transform:scaleX(-1)}
.merchant-control :is(a,summary):focus-visible{outline:2px solid var(--admin-primary);outline-offset:2px}
@media(max-width:575.98px){.merchant-control{gap:1rem}.merchant-contract-grid{grid-template-columns:1fr 1fr;padding:.5rem;gap:.25rem}.merchant-grid{grid-template-columns:1fr}.merchant-card{padding:.85rem}}
</style>
@endpush
