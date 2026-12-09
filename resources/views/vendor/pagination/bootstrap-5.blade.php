@if ($paginator->hasPages())
    <nav role="navigation" aria-label="{{ __('Pagination navigation') }}" class="d-flex flex-wrap align-items-center justify-content-between gap-2">
        <p class="small text-muted mb-0 flowra-pagination-summary">
            {{ __('Showing :first to :last of :total results', [
                'first' => "\u{2068}".$paginator->firstItem()."\u{2069}",
                'last' => "\u{2068}".$paginator->lastItem()."\u{2069}",
                'total' => "\u{2068}".$paginator->total()."\u{2069}",
            ]) }}
        </p>
        <ul class="pagination mb-0 flex-wrap">
            @if ($paginator->onFirstPage())
                <li class="page-item disabled" aria-disabled="true"><span class="page-link">{{ __('Previous page') }}</span></li>
            @else
                <li class="page-item"><a class="page-link" href="{{ $paginator->previousPageUrl() }}" rel="prev">{{ __('Previous page') }}</a></li>
            @endif

            @foreach ($elements as $element)
                @if (is_string($element))
                    <li class="page-item disabled" aria-disabled="true"><span class="page-link">{{ $element }}</span></li>
                @endif
                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        @if ($page == $paginator->currentPage())
                            <li class="page-item active" aria-current="page"><span class="page-link"><bdi>{{ $page }}</bdi></span></li>
                        @else
                            <li class="page-item"><a class="page-link" href="{{ $url }}" aria-label="{{ __('Go to page :page', ['page' => $page]) }}"><bdi>{{ $page }}</bdi></a></li>
                        @endif
                    @endforeach
                @endif
            @endforeach

            @if ($paginator->hasMorePages())
                <li class="page-item"><a class="page-link" href="{{ $paginator->nextPageUrl() }}" rel="next">{{ __('Next page') }}</a></li>
            @else
                <li class="page-item disabled" aria-disabled="true"><span class="page-link">{{ __('Next page') }}</span></li>
            @endif
        </ul>
    </nav>
@endif
