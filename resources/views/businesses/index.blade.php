@extends('layouts.app')

@section('title', 'My Businesses — AI Builds My Website')

@section('content')
<div class="space-y-6">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-2xl font-bold text-slate-900">Your Businesses</h1>
            <p class="text-sm text-slate-600">Select a business to continue onboarding, run research, verify facts, or edit its website.</p>
        </div>
        <a href="{{ route('businesses.create') }}" class="inline-flex items-center justify-center rounded-xl bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-indigo-700 transition">
            + Add Business
        </a>
    </div>

    @if ($businesses->isEmpty())
        <div class="rounded-2xl border border-slate-200 bg-white p-12 text-center shadow-xs">
            <h2 class="text-base font-semibold text-slate-900">No businesses yet</h2>
            <p class="mt-1 text-sm text-slate-600">Create your first business profile to upload files, verify details, and generate a website.</p>
            <a href="{{ route('businesses.create') }}" class="mt-4 inline-flex rounded-xl bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700">
                Start Multi-Step Setup
            </a>
        </div>
    @else
        <div class="grid gap-4 md:grid-cols-2">
            @foreach ($businesses as $business)
                @php
                    $site = $business->latestWebsite;
                @endphp
                <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-xs flex flex-col justify-between gap-4">
                    <div>
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <h2 class="text-lg font-bold text-slate-900">{{ $business->name }}</h2>
                                <p class="text-sm text-slate-500">{{ $business->city }} @if($business->category) &bull; {{ $business->category }} @endif</p>
                            </div>
                            <span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-medium text-slate-700">
                                Step {{ $business->onboarding_step }}/3
                            </span>
                        </div>

                        <div class="mt-4 flex flex-wrap gap-2 text-xs">
                            <span class="rounded-lg bg-slate-50 border border-slate-200 px-2.5 py-1 text-slate-700">
                                {{ $business->files_count }} files
                            </span>
                            <span class="rounded-lg bg-slate-50 border border-slate-200 px-2.5 py-1 text-slate-700">
                                {{ $business->sources_count }} sources
                            </span>
                            <span class="rounded-lg bg-emerald-50 border border-emerald-200 px-2.5 py-1 text-emerald-700">
                                {{ $business->verified_facts_count }} verified facts
                            </span>
                            @if ($business->unresolved_conflicts_count > 0)
                                <span class="rounded-lg bg-rose-50 border border-rose-200 px-2.5 py-1 font-semibold text-rose-700">
                                    {{ $business->unresolved_conflicts_count }} unresolved conflicts
                                </span>
                            @endif
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-2 border-t border-slate-100 pt-4">
                        <a href="{{ route('businesses.show', $business) }}" class="rounded-lg bg-slate-900 px-3 py-1.5 text-xs font-semibold text-white hover:bg-slate-800">
                            Open Workspace
                        </a>
                        <a href="{{ route('businesses.edit', $business) }}" class="rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50">
                            Edit Form
                        </a>
                        <a href="{{ route('businesses.verification', $business) }}" class="rounded-lg border border-indigo-200 bg-indigo-50 px-3 py-1.5 text-xs font-medium text-indigo-700 hover:bg-indigo-100">
                            Verify Facts
                        </a>
                        @if ($site)
                            <a href="{{ route('websites.builder', $site) }}" class="rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50">
                                Website Builder
                            </a>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>

        <div>
            {{ $businesses->links() }}
        </div>
    @endif
</div>
@endsection

