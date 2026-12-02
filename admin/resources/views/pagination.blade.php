@if($items->hasPages())
<nav class="pagination" aria-label="Pagination">
    <span>Page {{ $items->currentPage() }} of {{ $items->lastPage() }}</span>
    @if($items->previousPageUrl())<a class="button compact secondary" href="{{ $items->previousPageUrl() }}">Previous</a>@endif
    @if($items->nextPageUrl())<a class="button compact secondary" href="{{ $items->nextPageUrl() }}">Next</a>@endif
</nav>
@endif
