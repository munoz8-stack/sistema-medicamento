@if ($paginator->hasPages())
<nav class="paginacion" aria-label="Paginación">
    @if ($paginator->onFirstPage())<span class="inactivo">‹</span>@else<a href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="Anterior">‹</a>@endif
    <span class="actual">{{ $paginator->currentPage() }} / {{ $paginator->lastPage() }}</span>
    @if ($paginator->hasMorePages())<a href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="Siguiente">›</a>@else<span class="inactivo">›</span>@endif
</nav>
@endif
