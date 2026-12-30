<div class="page-count">
    <span>共 {{ $paginator->total() }} 条记录@if($paginator->total()>0)，当前 {{ $paginator->firstItem() }}–{{ $paginator->lastItem() }} 条@endif</span>
    @if($paginator->hasPages())
        <div class="pager" aria-label="分页">
            @if($paginator->onFirstPage())<span class="disabled">上一页</span>@else<a href="{{ $paginator->previousPageUrl() }}">上一页</a>@endif
            <span class="current">{{ $paginator->currentPage() }} / {{ $paginator->lastPage() }}</span>
            @if($paginator->hasMorePages())<a href="{{ $paginator->nextPageUrl() }}">下一页</a>@else<span class="disabled">下一页</span>@endif
        </div>
    @endif
</div>
