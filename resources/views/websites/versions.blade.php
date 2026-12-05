@extends('layouts.app')

@section('title', 'Version History — ' . $website->title)

@section('content')
<div class="space-y-6">
    <div class="flex items-center justify-between">
        <div>
            <a href="{{ route('websites.builder', $website) }}" class="text-xs font-semibold text-indigo-600 hover:underline">&larr; Back to Website Builder</a>
            <h1 class="mt-1 text-2xl font-bold text-slate-900">Version History: {{ $website->title }}</h1>
            <p class="text-sm text-slate-600">Current active version: v{{ $website->current_version_number }}</p>
        </div>
    </div>

    <div class="rounded-2xl border border-slate-200 bg-white divide-y divide-slate-200 shadow-xs">
        @foreach ($website->versions as $version)
            <div class="p-5 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <div class="flex items-center gap-2">
                        <span class="rounded-lg bg-slate-900 px-2.5 py-0.5 text-xs font-bold text-white">v{{ $version->version_number }}</span>
                        <span class="rounded-full bg-indigo-50 px-2.5 py-0.5 text-xs font-semibold text-indigo-700">{{ str_replace('_', ' ', $version->change_type) }}</span>
                        <span class="text-xs text-slate-500">{{ $version->created_at?->format('M d, Y H:i') }}</span>
                    </div>
                    <p class="mt-1 text-sm text-slate-700">{{ $version->change_summary }}</p>
                    <p class="mt-0.5 text-xs text-slate-400">Sections captured: {{ count($version->sections_snapshot ?? []) }}</p>
                </div>

                <form method="POST" action="{{ route('websites.versions.restore', [$website, $version]) }}"
                      onsubmit="return confirm('Restore website content to version #{{ $version->version_number }}?');">
                    @csrf
                    <button type="submit" class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50 cursor-pointer">
                        Restore Version
                    </button>
                </form>
            </div>
        @endforeach
    </div>
</div>
@endsection

