@extends('layouts.app')

@section('title', 'Dashboard — AI Builds My Website')

@section('content')
@php
    $createWebsiteUrl = $primaryBusiness
        ? route('businesses.generate.show', $primaryBusiness)
        : route('businesses.create');
@endphp

<div class="space-y-8">
    {{-- Top Welcome Hero --}}
    <section class="relative overflow-hidden rounded-2xl border border-indigo-100 bg-gradient-to-br from-white via-white to-indigo-50/70 p-6 sm:p-8 shadow-xs">
        <div class="flex flex-col gap-5 lg:flex-row lg:items-center lg:justify-between">
            <div class="space-y-2 max-w-2xl">
                <span class="inline-flex items-center gap-1.5 rounded-full border border-indigo-200 bg-indigo-50 px-3 py-1 text-xs font-semibold text-indigo-700">
                    Workspace Overview
                </span>
                <h1 class="text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">
                    Welcome back, {{ $user->name }}
                </h1>
                <p class="text-sm text-slate-600 leading-relaxed">
                    Collect verified business facts, inspect documents and photos, customize AI-generated sections, and publish directly to public URLs.
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-3 shrink-0">
                <a href="{{ route('businesses.create') }}"
                   class="inline-flex items-center justify-center rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-xs hover:bg-slate-50 transition">
                    + Add Business
                </a>
                <a href="{{ $createWebsiteUrl }}"
                   class="inline-flex items-center justify-center rounded-xl bg-indigo-600 px-5 py-2.5 text-sm font-semibold text-white shadow-xs hover:bg-indigo-700 transition">
                    + Create New Website
                </a>
            </div>
        </div>
    </section>

    {{-- Overview Statistics (100% Database-Derived) --}}
    <section aria-label="Workspace Statistics" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs flex items-start justify-between gap-4">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Total Businesses</p>
                <p class="mt-2 text-3xl font-bold text-slate-900">{{ $stats['total_businesses'] }}</p>
                <p class="mt-1 text-xs text-slate-500">{{ $stats['verified_facts'] }} verified facts stored</p>
            </div>
            <span class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-indigo-50 text-indigo-600">
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 21h16.5M4.5 3h15M5.25 3v18m13.5-18v18M9 6.75h1.5m-1.5 3h1.5m-1.5 3h1.5m3-6H15m-1.5 3H15m-1.5 3H15M9 21v-3.375c0-.621.504-1.125 1.125-1.125h3.75c.621 0 1.125.504 1.125 1.125V21" />
                </svg>
            </span>
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs flex items-start justify-between gap-4">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Generated Websites</p>
                <p class="mt-2 text-3xl font-bold text-slate-900">{{ $stats['total_websites'] }}</p>
                <p class="mt-1 text-xs text-slate-500">Editable AI site projects</p>
            </div>
            <span class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-violet-50 text-violet-600">
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 21a9.004 9.004 0 008.716-6.747M12 21a9.004 9.004 0 01-8.716-6.747M12 21c2.485 0 4.5-4.03 4.5-9S14.485 3 12 3m0 18c-2.485 0-4.5-4.03-4.5-9S9.515 3 12 3m0 0a8.997 8.997 0 017.843 4.582M12 3a8.997 8.997 0 00-7.843 4.582m15.686 0A11.953 11.953 0 0112 10.5c-2.998 0-5.74-1.1-7.843-2.918m15.686 0A8.959 8.959 0 0121 12c0 .778-.099 1.533-.284 2.253m0 0A17.919 17.919 0 0112 16.5c-3.162 0-6.133-.815-8.716-2.247m0 0A9.015 9.015 0 013 12c0-1.605.42-3.113 1.157-4.418" />
                </svg>
            </span>
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs flex items-start justify-between gap-4">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Published Websites</p>
                <p class="mt-2 text-3xl font-bold text-emerald-600">{{ $stats['published_websites'] }}</p>
                <p class="mt-1 text-xs text-slate-500">Live public <span class="font-mono">/sites/</span> URLs</p>
            </div>
            <span class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-emerald-50 text-emerald-600">
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
            </span>
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs flex items-start justify-between gap-4">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Draft / Unpublished</p>
                <p class="mt-2 text-3xl font-bold text-amber-600">{{ $stats['draft_websites'] }}</p>
                <p class="mt-1 text-xs text-slate-500">Private until approved</p>
            </div>
            <span class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-amber-50 text-amber-600">
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M16.862 4.487l1.687-1.688a1.875 1.875 0 112.652 2.652L10.582 16.07a4.5 4.5 0 01-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 011.13-1.897l8.932-8.931zm0 0L19.5 7.125" />
                </svg>
            </span>
        </div>
    </section>

    {{-- Quick Actions --}}
    <section aria-label="Quick Actions" class="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
        <div class="flex items-center justify-between mb-4">
            <h2 class="text-sm font-bold uppercase tracking-wider text-slate-500">Quick Actions</h2>
        </div>
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <a href="{{ $createWebsiteUrl }}"
               class="group rounded-xl border border-indigo-200 bg-indigo-50/60 p-4 hover:border-indigo-400 hover:bg-indigo-50 transition flex items-start gap-3">
                <span class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-indigo-600 text-white font-bold text-sm">+</span>
                <div>
                    <p class="text-sm font-bold text-slate-900 group-hover:text-indigo-700">Create New Website</p>
                    <p class="mt-0.5 text-xs text-slate-600">Generate a site from verified facts</p>
                </div>
            </a>

            <a href="{{ route('businesses.create') }}"
               class="group rounded-xl border border-slate-200 bg-slate-50/70 p-4 hover:border-indigo-300 hover:bg-white transition flex items-start gap-3">
                <span class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-slate-900 text-white">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                    </svg>
                </span>
                <div>
                    <p class="text-sm font-bold text-slate-900 group-hover:text-indigo-700">Add Business</p>
                    <p class="mt-0.5 text-xs text-slate-600">Start 3-step profile &amp; file upload</p>
                </div>
            </a>

            <a href="{{ route('businesses.index') }}"
               class="group rounded-xl border border-slate-200 bg-slate-50/70 p-4 hover:border-indigo-300 hover:bg-white transition flex items-start gap-3">
                <span class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-white border border-slate-200 text-slate-700">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5" />
                    </svg>
                </span>
                <div>
                    <p class="text-sm font-bold text-slate-900 group-hover:text-indigo-700">View All Businesses</p>
                    <p class="mt-0.5 text-xs text-slate-600">Edit details, sources &amp; facts</p>
                </div>
            </a>

            <a href="{{ route('websites.index') }}"
               class="group rounded-xl border border-slate-200 bg-slate-50/70 p-4 hover:border-indigo-300 hover:bg-white transition flex items-start gap-3">
                <span class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-white border border-slate-200 text-slate-700">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 7.125C2.25 6.504 2.754 6 3.375 6h6c.621 0 1.125.504 1.125 1.125v3.75c0 .621-.504 1.125-1.125 1.125h-6a1.125 1.125 0 01-1.125-1.125v-3.75zM14.25 8.625c0-.621.504-1.125 1.125-1.125h5.25c.621 0 1.125.504 1.125 1.125v8.25c0 .621-.504 1.125-1.125 1.125h-5.25a1.125 1.125 0 01-1.125-1.125v-8.25zM3.75 16.125c0-.621.504-1.125 1.125-1.125h5.25c.621 0 1.125.504 1.125 1.125v2.25c0 .621-.504 1.125-1.125 1.125h-5.25a1.125 1.125 0 01-1.125-1.125v-2.25z" />
                    </svg>
                </span>
                <div>
                    <p class="text-sm font-bold text-slate-900 group-hover:text-indigo-700">View All Websites</p>
                    <p class="mt-0.5 text-xs text-slate-600">Browse all drafts &amp; live sites</p>
                </div>
            </a>
        </div>
    </section>

    {{-- Main Two-Column SaaS Workspace --}}
    <div class="grid gap-6 lg:grid-cols-12 items-start">
        {{-- Left Column: Recent Projects --}}
        <div class="lg:col-span-8 space-y-6">
            <div class="rounded-2xl border border-slate-200 bg-white shadow-xs overflow-hidden">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 px-6 py-4">
                    <div>
                        <h2 class="text-base font-bold text-slate-900">Recent Projects</h2>
                        <p class="text-xs text-slate-500">Your generated websites and business drafts stored in MySQL.</p>
                    </div>
                    <div class="flex items-center gap-3 text-xs font-semibold">
                        <a href="{{ route('businesses.index') }}" class="text-slate-600 hover:text-indigo-600">Businesses</a>
                        <a href="{{ route('websites.index') }}" class="text-indigo-600 hover:text-indigo-700">All Websites &rarr;</a>
                    </div>
                </div>

                @if ($recentWebsites->isEmpty() && $businessesWithoutWebsite->isEmpty())
                    <div class="px-6 py-14 text-center space-y-3">
                        <div class="mx-auto inline-flex h-12 w-12 items-center justify-center rounded-2xl bg-indigo-50 text-indigo-600">
                            <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v12m6-6H6" />
                            </svg>
                        </div>
                        <h3 class="text-base font-semibold text-slate-900">No business projects yet</h3>
                        <p class="mx-auto max-w-md text-sm text-slate-500">
                            Add your first business profile, upload menus or brochures, verify extracted facts, and generate a tailored website.
                        </p>
                        <div class="pt-2 flex flex-wrap justify-center gap-3">
                            <a href="{{ route('businesses.create') }}" class="rounded-xl bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700">
                                Create Business
                            </a>
                            <a href="{{ $createWebsiteUrl }}" class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                                Create Website
                            </a>
                        </div>
                    </div>
                @else
                    <div class="p-6 space-y-6">
                        @if ($recentWebsites->isNotEmpty())
                            <div class="grid gap-4 md:grid-cols-2">
                                @foreach ($recentWebsites as $site)
                                    @php($biz = $site->business)
                                    <article class="rounded-2xl border border-slate-200 bg-slate-50/40 p-5 hover:border-indigo-200 hover:bg-white transition flex flex-col justify-between gap-4">
                                        <div class="space-y-2.5">
                                            <div class="flex items-start justify-between gap-2">
                                                <div class="min-w-0">
                                                    <a href="{{ route('businesses.show', $biz) }}" class="block truncate text-base font-bold text-slate-900 hover:text-indigo-600">
                                                        {{ $biz->name }}
                                                    </a>
                                                    <p class="mt-0.5 text-xs text-slate-500">
                                                        {{ $biz->city }}@if($biz->category) &bull; {{ $biz->category }}@endif
                                                    </p>
                                                </div>
                                                <span class="shrink-0 rounded-full px-2.5 py-0.5 text-[11px] font-semibold {{ $site->isPublished() ? 'bg-emerald-100 text-emerald-800' : ($site->status === 'unpublished' ? 'bg-slate-200 text-slate-700' : 'bg-amber-100 text-amber-800') }}">
                                                    {{ ucfirst($site->status) }}
                                                </span>
                                            </div>

                                            <p class="truncate text-xs font-medium text-slate-700">{{ $site->title }}</p>

                                            <div class="flex flex-wrap items-center gap-2 text-[11px] text-slate-500">
                                                <span class="rounded-md bg-indigo-50 px-2 py-0.5 font-semibold text-indigo-700">v{{ $site->current_version_number }}</span>
                                                <span class="rounded-md bg-white border border-slate-200 px-2 py-0.5">{{ $site->sections_count }} sections</span>
                                                <span>Updated {{ $site->updated_at?->format('M d, H:i') }}</span>
                                            </div>
                                        </div>

                                        <div class="flex flex-wrap items-center gap-2 border-t border-slate-200/80 pt-3">
                                            <a href="{{ route('websites.preview', $site) }}"
                                               class="rounded-lg border border-indigo-200 bg-indigo-50 px-2.5 py-1.5 text-xs font-semibold text-indigo-700 hover:bg-indigo-100">
                                                Preview
                                            </a>
                                            <a href="{{ route('websites.builder', $site) }}"
                                               class="rounded-lg bg-slate-900 px-2.5 py-1.5 text-xs font-semibold text-white hover:bg-slate-800">
                                                Open Builder
                                            </a>
                                            <a href="{{ route('websites.publish.show', $site) }}"
                                               class="rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50">
                                                Publish Management
                                            </a>
                                            @if ($site->isPublished())
                                                <a href="{{ route('sites.show', $site->slug) }}" target="_blank"
                                                   class="rounded-lg bg-emerald-600 px-2.5 py-1.5 text-xs font-semibold text-white hover:bg-emerald-700">
                                                    Live URL
                                                </a>
                                            @endif
                                        </div>
                                    </article>
                                @endforeach
                            </div>
                        @else
                            <div class="rounded-xl border border-dashed border-slate-300 bg-slate-50 p-6 text-center space-y-2">
                                <p class="text-sm font-semibold text-slate-800">No websites generated yet</p>
                                <p class="text-xs text-slate-500">Your business profile is saved. Verify your facts and generate your first AI website.</p>
                                <a href="{{ $createWebsiteUrl }}" class="inline-flex rounded-xl bg-indigo-600 px-4 py-2 text-xs font-semibold text-white hover:bg-indigo-700">
                                    Create Website
                                </a>
                            </div>
                        @endif

                        @if ($businessesWithoutWebsite->isNotEmpty())
                            <div class="space-y-3 border-t border-slate-100 pt-5">
                                <h3 class="text-xs font-bold uppercase tracking-wider text-slate-500">Businesses Pending Website Generation</h3>
                                <div class="grid gap-4 md:grid-cols-2">
                                    @foreach ($businessesWithoutWebsite as $pendingBiz)
                                        <article class="rounded-2xl border border-dashed border-slate-300 bg-white p-4 space-y-3">
                                            <div class="flex items-start justify-between gap-2">
                                                <div>
                                                    <a href="{{ route('businesses.show', $pendingBiz) }}" class="text-sm font-bold text-slate-900 hover:text-indigo-600">
                                                        {{ $pendingBiz->name }}
                                                    </a>
                                                    <p class="text-xs text-slate-500">{{ $pendingBiz->city }} @if($pendingBiz->category) &bull; {{ $pendingBiz->category }} @endif</p>
                                                </div>
                                                <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-medium text-slate-600">No Site Yet</span>
                                            </div>
                                            <p class="text-xs text-slate-500">{{ $pendingBiz->verified_facts_count }} verified facts &bull; {{ $pendingBiz->files->count() }} files</p>
                                            <div class="flex flex-wrap gap-2">
                                                <a href="{{ route('businesses.verification', $pendingBiz) }}" class="rounded-lg border border-slate-200 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50">
                                                    Verify Facts
                                                </a>
                                                <a href="{{ route('businesses.generate.show', $pendingBiz) }}" class="rounded-lg bg-indigo-600 px-2.5 py-1 text-xs font-semibold text-white hover:bg-indigo-700">
                                                    Generate Website
                                                </a>
                                            </div>
                                        </article>
                                    @endforeach
                                </div>
                            </div>
                        @endif
                    </div>
                @endif
            </div>
        </div>

        {{-- Right Rail: Workflow Tracker & Recent Activity --}}
        <div class="lg:col-span-4 space-y-6">
            {{-- Getting Started / Workflow --}}
            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs space-y-4">
                <div>
                    <h2 class="text-base font-bold text-slate-900">Getting Started Workflow</h2>
                    <p class="text-xs text-slate-500">Live progress across your workspace.</p>
                </div>

                <ol class="space-y-3">
                    @foreach ($workflowSteps as $wf)
                        <li class="flex items-start gap-3">
                            @if ($wf['status'] === 'completed')
                                <span class="mt-0.5 inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-emerald-100 text-xs font-bold text-emerald-700">&#10003;</span>
                            @elseif ($wf['status'] === 'in_progress')
                                <span class="mt-0.5 inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-indigo-100 text-xs font-bold text-indigo-700">{{ $wf['number'] }}</span>
                            @else
                                <span class="mt-0.5 inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-slate-100 text-xs font-semibold text-slate-500">{{ $wf['number'] }}</span>
                            @endif

                            <div class="min-w-0 flex-1">
                                <div class="flex items-center justify-between gap-2">
                                    <a href="{{ $wf['url'] }}" class="text-sm font-semibold text-slate-900 hover:text-indigo-600">
                                        {{ $wf['title'] }}
                                    </a>
                                    <span class="text-[11px] font-medium {{ $wf['status'] === 'completed' ? 'text-emerald-700' : ($wf['status'] === 'in_progress' ? 'text-indigo-700' : 'text-slate-400') }}">
                                        {{ $wf['status'] === 'completed' ? 'Done' : ($wf['status'] === 'in_progress' ? 'Active' : 'Pending') }}
                                    </span>
                                </div>
                                <p class="text-xs text-slate-500">{{ $wf['description'] }}</p>
                            </div>
                        </li>
                    @endforeach
                </ol>
            </section>

            {{-- Recent Activity --}}
            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs space-y-4">
                <div>
                    <h2 class="text-base font-bold text-slate-900">Recent Activity</h2>
                    <p class="text-xs text-slate-500">Actual version and publishing events from your account.</p>
                </div>

                @if ($recentActivity->isEmpty())
                    <div class="rounded-xl border border-dashed border-slate-200 bg-slate-50 p-5 text-center">
                        <p class="text-xs font-medium text-slate-600">No website activity recorded yet.</p>
                        <p class="mt-1 text-[11px] text-slate-500">Generation, section edits, regenerations, restores, and publishes appear here.</p>
                    </div>
                @else
                    <ul class="divide-y divide-slate-100">
                        @foreach ($recentActivity as $event)
                            <li class="py-3 first:pt-0 last:pb-0 space-y-1">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-xs font-bold text-slate-900">{{ $event['event_label'] }}</span>
                                    <span class="rounded bg-slate-100 px-1.5 py-0.5 text-[10px] font-semibold text-slate-600">
                                        v{{ $event['version_number'] }}
                                    </span>
                                </div>
                                @if ($event['website'])
                                    <p class="text-xs text-indigo-700 truncate">
                                        <a href="{{ route('websites.builder', $event['website']) }}" class="hover:underline">
                                            {{ $event['website']->title }}
                                        </a>
                                    </p>
                                @endif
                                @if ($event['summary'])
                                    <p class="text-[11px] text-slate-500">{{ $event['summary'] }}</p>
                                @endif
                                <p class="text-[10px] text-slate-400">{{ $event['occurred_at']?->diffForHumans() }}</p>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>
    </div>
</div>
@endsection
