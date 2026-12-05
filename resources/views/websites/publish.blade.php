@extends('layouts.app')

@section('title', 'Publish Management — ' . $website->title)

@section('content')
<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white p-6 shadow-xs">
        <div>
            <a href="{{ route('websites.builder', $website) }}" class="text-xs font-semibold text-indigo-600 hover:underline">&larr; Back to Builder</a>
            <h1 class="mt-1 text-2xl font-bold text-slate-900">Publish Management: {{ $website->title }}</h1>
            <p class="text-sm text-slate-600">
                Status: <strong class="{{ $website->isPublished() ? 'text-emerald-700' : 'text-amber-700' }}">{{ ucfirst($website->status) }}</strong>
                @if ($website->isPublished())
                    &bull; Public URL:
                    <a href="{{ route('sites.show', $website->slug) }}" target="_blank" class="font-mono text-indigo-600 hover:underline">
                        {{ url('/sites/' . $website->slug) }}
                    </a>
                @endif
            </p>
        </div>

        <a href="{{ route('websites.versions.index', $website) }}" class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">
            Version History
        </a>
    </div>

    @if (! $validation['can_publish'])
        <div class="rounded-2xl border border-rose-200 bg-rose-50 p-5 space-y-2">
            <h2 class="text-base font-bold text-rose-900">Cannot Publish Yet</h2>
            <ul class="list-disc pl-5 text-sm text-rose-800 space-y-1">
                @foreach ($validation['blockers'] as $blocker)
                    <li>{{ $blocker }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if ($validation['warnings'] !== [])
        <div class="rounded-2xl border border-amber-200 bg-amber-50 p-5 space-y-2">
            <h2 class="text-sm font-bold text-amber-900">Optional Details Missing (Non-blocking)</h2>
            <ul class="list-disc pl-5 text-xs text-amber-800 space-y-1">
                @foreach ($validation['warnings'] as $warning)
                    <li>{{ $warning }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="grid gap-6 lg:grid-cols-2">
        <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-xs space-y-4">
            <h2 class="text-lg font-bold text-slate-900">Public URL &amp; Publishing</h2>

            <form method="POST" action="{{ route('websites.publish', $website) }}" class="space-y-4">
                @csrf
                <div>
                    <label for="slug" class="block text-sm font-medium text-slate-700">Unique Public URL Slug</label>
                    <div class="mt-1 flex rounded-xl border border-slate-300 overflow-hidden">
                        <span class="bg-slate-100 px-3 py-2.5 text-sm text-slate-500">/sites/</span>
                        <input id="slug" name="slug" type="text" value="{{ old('slug', $website->slug) }}" required
                               class="flex-1 px-3 py-2.5 text-sm font-mono focus:outline-none">
                    </div>
                </div>

                <button type="submit" @disabled(! $validation['can_publish'])
                        class="w-full rounded-xl bg-emerald-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-emerald-700 disabled:opacity-50 cursor-pointer">
                    {{ $website->isPublished() ? 'Update & Republish Public Site' : 'Publish Website Now' }}
                </button>
            </form>

            @if ($website->isPublished())
                <form method="POST" action="{{ route('websites.unpublish', $website) }}" class="pt-2">
                    @csrf
                    <button type="submit" class="w-full rounded-xl border border-amber-300 bg-amber-50 px-5 py-2.5 text-sm font-semibold text-amber-800 hover:bg-amber-100 cursor-pointer">
                        Unpublish Website
                    </button>
                </form>
            @endif
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-xs space-y-4">
            <h2 class="text-lg font-bold text-slate-900">Publication Log</h2>
            @if ($website->publications->isEmpty())
                <p class="text-sm text-slate-500">This website has not been published yet.</p>
            @else
                <div class="divide-y divide-slate-100 text-sm">
                    @foreach ($website->publications as $pub)
                        <div class="py-3 flex items-center justify-between gap-2">
                            <div>
                                <span class="font-semibold capitalize {{ $pub->action === 'published' ? 'text-emerald-700' : 'text-amber-700' }}">{{ $pub->action }}</span>
                                <span class="text-slate-600">at /sites/{{ $pub->slug }} (v{{ $pub->version_number }})</span>
                            </div>
                            <span class="text-xs text-slate-400">{{ $pub->acted_at?->diffForHumans() }}</span>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</div>
@endsection

