@extends('layouts.app')

@section('title', 'Preview — ' . $website->title)

@section('content')
<div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-xs">
        <div>
            <a href="{{ route('websites.builder', $website) }}" class="text-xs font-semibold text-indigo-600 hover:underline">&larr; Back to Builder</a>
            <h1 class="text-lg font-bold text-slate-900">Responsive Preview: {{ $website->title }}</h1>
        </div>

        <div class="flex items-center gap-2">
            <button type="button" onclick="setViewport('100%')" class="vp-btn rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50 cursor-pointer">Desktop</button>
            <button type="button" onclick="setViewport('768px')" class="vp-btn rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50 cursor-pointer">Tablet</button>
            <button type="button" onclick="setViewport('390px')" class="vp-btn rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50 cursor-pointer">Mobile</button>
            <a href="{{ route('websites.publish.show', $website) }}" class="rounded-lg bg-indigo-600 px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-indigo-700">Publish</a>
        </div>
    </div>

    <div class="flex justify-center rounded-2xl border border-slate-200 bg-slate-200/70 p-4">
        <iframe id="preview-iframe" src="{{ route('websites.preview.frame', $website) }}" title="Responsive Preview"
                style="width: 100%;" class="h-[78vh] rounded-xl border border-slate-300 bg-white shadow-md transition-all duration-200"></iframe>
    </div>
</div>
@endsection

@push('scripts')
<script>
    function setViewport(width) {
        const frame = document.getElementById('preview-iframe');
        if (frame) {
            frame.style.width = width;
        }
    }
</script>
@endpush

