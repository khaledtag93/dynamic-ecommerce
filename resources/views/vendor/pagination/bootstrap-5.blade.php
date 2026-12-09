@if ($paginator->hasPages())
    <nav role="navigation" aria-label="{{ __('Pagination') }}" class="flowra-pagination d-flex flex-wrap align-items-center justify-content-between gap-2">
        <p class="small text-muted mb-0 flowra-pagination-summary">
            @if ($paginator->firstItem() !== null)
                {{ __('Showing :first to :last of :total results', ['first' => $paginator->firstItem(), 'last' => $paginator->lastItem(), 'total' => $paginator->total()]) }}
            @else
                {{ __('No results on this page') }}
            @endif
        </p>
        <ul class="pagination flex-wrap align-items-center mb-0 flowra-pagination-links">
            @if ($paginator->onFirstPage())
                <li class="page-item disabled flex-shrink-0" aria-disabled="true">
                    <span class="page-link text-nowrap" aria-hidden="true">{{ __('Previous') }}</span>
                </li>
            @else
                <li class="page-item flex-shrink-0">
                    <a class="page-link text-nowrap" href="{{ $paginator->previousPageUrl() }}" rel="prev">{{ __('Previous') }}</a>
                </li>
            @endif

            @foreach ($elements as $element)
                @if (is_string($element))
                    <li class="page-item disabled flex-shrink-0" aria-disabled="true"><span class="page-link text-nowrap">{{ $element }}</span></li>
                @endif

                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        @if ($page == $paginator->currentPage())
                            <li class="page-item active flex-shrink-0" aria-current="page"><span class="page-link text-nowrap">{{ $page }}</span></li>
                        @else
                            <li class="page-item flex-shrink-0"><a class="page-link text-nowrap" href="{{ $url }}" aria-label="{{ __('Go to page :page', ['page' => $page]) }}">{{ $page }}</a></li>
                        @endif
                    @endforeach
                @endif
            @endforeach

            @if ($paginator->hasMorePages())
                <li class="page-item flex-shrink-0">
                    <a class="page-link text-nowrap" href="{{ $paginator->nextPageUrl() }}" rel="next">{{ __('Next') }}</a>
                </li>
            @else
                <li class="page-item disabled flex-shrink-0" aria-disabled="true">
                    <span class="page-link text-nowrap" aria-hidden="true">{{ __('Next') }}</span>
                </li>
            @endif
        </ul>
    </nav>
@endif
