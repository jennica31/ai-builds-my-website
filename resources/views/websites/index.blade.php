@extends('layouts.app')

@section('title', 'My Websites — AI Builds My Website')

@section('content')
<div class="space-y-6">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-2xl font-bold text-slate-900">Generated Websites</h1>
            <p class="text-sm text-slate-600">Preview, edit sections, manage versions, and publish your websites.</p>
        </div>
        <a href="{{ route('businesses.create') }}" class="inline-flex items-center justify-center rounded-xl bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-indigo-700 transition">
            + Create New Website
        </a>
    </div>

    @if ($websites->isEmpty())
        <div class="rounded-2xl border border-slate-200 bg-white p-12 text-center shadow-xs">
            <h2 class="text-base font-semibold text-slate-900">No websites generated yet</h2>
            <p class="mt-1 text-sm text-slate-600">Create a business profile, verify its facts, and generate your first website with AI.</p>
            <a href="{{ route('businesses.create') }}" class="mt-4 inline-flex rounded-xl bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700">
                Get Started
            </a>
        </div>
    @else
        <div class="grid gap-5 md:grid-cols-2 lg:grid-cols-3">
            @foreach ($websites as $site)
                <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs flex flex-col justify-between gap-4">
                    <div class="space-y-2">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <h2 class="truncate text-base font-bold text-slate-900">{{ $site->title }}</h2>
                                <p class="text-xs text-slate-500">
                                    {{ $site->business->name }} &bull; {{ $site->business->city }}
                                </p>
                            </div>
                            <span class="shrink-0 rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $site->isPublished() ? 'bg-emerald-100 text-emerald-800' : ($site->status === 'unpublished' ? 'bg-slate-100 text-slate-700' : 'bg-amber-100 text-amber-800') }}">
                                {{ ucfirst($site->status) }}
                            </span>
                        </div>

                        <div class="flex flex-wrap gap-2 text-xs text-slate-600">
                            <span class="rounded-md bg-indigo-50 px-2 py-0.5 font-medium text-indigo-700">v{{ $site->current_version_number }}</span>
                            <span class="rounded-md bg-slate-100 px-2 py-0.5">{{ $site->sections_count }} sections</span>
                            <span class="rounded-md bg-slate-100 px-2 py-0.5 font-mono truncate max-w-[180px]">/sites/{{ $site->slug }}</span>
                        </div>
                        <p class="text-[11px] text-slate-400">Updated {{ $site->updated_at?->diffForHumans() }}</p>
                    </div>

                    <div class="flex flex-wrap items-center gap-2 border-t border-slate-100 pt-3">
                        <a href="{{ route('websites.preview', $site) }}" class="rounded-lg border border-indigo-200 bg-indigo-50 px-3 py-1.5 text-xs font-semibold text-indigo-700 hover:bg-indigo-100">
                            Preview
                        </a>
                        <a href="{{ route('websites.builder', $site) }}" class="rounded-lg bg-slate-900 px-3 py-1.5 text-xs font-semibold text-white hover:bg-slate-800">
                            Open Builder
                        </a>
                        <a href="{{ route('websites.publish.show', $site) }}" class="rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50">
                            Publish
                        </a>
                    </div>
                </div>
            @endforeach
        </div>

        <div>
            {{ $websites->links() }}
        </div>
    @endif
</div>
@endsection

