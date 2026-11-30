<div id="officeTimePagination" class="card-footer d-flex flex-wrap align-items-center justify-content-between gap-2">
    <div class="small text-muted">
        {{ __('index.showing') }} {{ $officeTimes->firstItem() ?? 0 }}
        {{ __('index.to') }} {{ $officeTimes->lastItem() ?? 0 }}
        {{ __('index.of') }} {{ number_format($officeTimes->total()) }} {{ __('index.entries') }}
    </div>
    {{ $officeTimes->links() }}
</div>
