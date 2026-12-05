@extends('layouts.app')

@section('title', $business->name . ' — Project Workspace')

@section('content')
<div class="space-y-6">
    <div class="flex flex-col gap-4 rounded-2xl border border-slate-200 bg-white p-6 shadow-xs sm:flex-row sm:items-center sm:justify-between">
        <div>
            <div class="flex flex-wrap items-center gap-2">
                <h1 class="text-2xl font-bold text-slate-900">{{ $business->name }}</h1>
                <span class="rounded-full bg-slate-100 px-3 py-0.5 text-xs font-semibold text-slate-700">{{ $business->city }}</span>
                @if ($business->category)
                    <span class="rounded-full bg-indigo-50 px-3 py-0.5 text-xs font-semibold text-indigo-700">{{ $business->category }}</span>
                @endif
            </div>
            <p class="mt-1 text-sm text-slate-600">{{ $business->description ?: 'No description provided yet.' }}</p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('businesses.edit', $business) }}" class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                Edit Details &amp; Files
            </a>
            <a href="{{ route('businesses.verification', $business) }}" class="rounded-xl border border-indigo-200 bg-indigo-50 px-4 py-2 text-sm font-semibold text-indigo-700 hover:bg-indigo-100">
                Research &amp; Verify
            </a>
            <a href="{{ route('businesses.generate.show', $business) }}" class="rounded-xl bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700">
                Generate Website
            </a>
        </div>
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs space-y-3">
            <h2 class="text-sm font-semibold uppercase tracking-wider text-slate-500">Submitted Profile</h2>
            <dl class="space-y-2 text-sm">
                <div><dt class="text-xs text-slate-500">Phone</dt><dd class="font-medium text-slate-900">{{ $business->phone ?: 'Not provided' }}</dd></div>
                <div><dt class="text-xs text-slate-500">Email</dt><dd class="font-medium text-slate-900">{{ $business->email ?: 'Not provided' }}</dd></div>
                <div><dt class="text-xs text-slate-500">Address</dt><dd class="font-medium text-slate-900">{{ $business->address ?: 'Not provided' }}</dd></div>
                <div><dt class="text-xs text-slate-500">Existing Website</dt><dd class="font-medium text-indigo-600 break-all">{{ $business->website_url ?: 'None' }}</dd></div>
                <div><dt class="text-xs text-slate-500">Google Business</dt><dd class="font-medium text-indigo-600 break-all">{{ $business->google_business_url ?: 'None' }}</dd></div>
            </dl>
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs space-y-3">
            <h2 class="text-sm font-semibold uppercase tracking-wider text-slate-500">Verification Snapshot</h2>
            <div class="grid grid-cols-2 gap-3 text-sm">
                <div class="rounded-xl bg-emerald-50 p-3">
                    <p class="text-xs text-emerald-700">Verified Facts</p>
                    <p class="text-2xl font-bold text-emerald-800">{{ $business->facts->where('verification_status', 'verified_by_owner')->count() }}</p>
                </div>
                <div class="rounded-xl bg-amber-50 p-3">
                    <p class="text-xs text-amber-700">Needs Review</p>
                    <p class="text-2xl font-bold text-amber-800">{{ $business->facts->whereIn('verification_status', ['extracted', 'needs_confirmation'])->count() }}</p>
                </div>
                <div class="rounded-xl bg-rose-50 p-3">
                    <p class="text-xs text-rose-700">Conflicts</p>
                    <p class="text-2xl font-bold text-rose-800">{{ $business->conflicts->where('resolution_status', 'unresolved')->count() }}</p>
                </div>
                <div class="rounded-xl bg-slate-100 p-3">
                    <p class="text-xs text-slate-600">Files Uploaded</p>
                    <p class="text-2xl font-bold text-slate-800">{{ $business->files->count() }}</p>
                </div>
            </div>
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs space-y-3">
            <h2 class="text-sm font-semibold uppercase tracking-wider text-slate-500">Generated Websites</h2>
            @if ($business->websites->isEmpty())
                <p class="text-sm text-slate-500">No website generated yet. Verify your business facts, then generate a website.</p>
                <a href="{{ route('businesses.generate.show', $business) }}" class="inline-flex rounded-xl bg-indigo-600 px-3.5 py-2 text-xs font-semibold text-white hover:bg-indigo-700">
                    Open Website Generator
                </a>
            @else
                <div class="space-y-3">
                    @foreach ($business->websites as $site)
                        <div class="rounded-xl border border-slate-200 p-3 space-y-2">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-sm font-semibold text-slate-900">{{ $site->title }}</span>
                                <span class="rounded-full px-2 py-0.5 text-[11px] font-semibold {{ $site->isPublished() ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">
                                    {{ ucfirst($site->status) }}
                                </span>
                            </div>
                            <div class="flex flex-wrap gap-2">
                                <a href="{{ route('websites.builder', $site) }}" class="rounded-lg bg-slate-900 px-2.5 py-1 text-xs font-medium text-white">Builder</a>
                                <a href="{{ route('websites.preview', $site) }}" class="rounded-lg border border-slate-200 px-2.5 py-1 text-xs font-medium text-slate-700">Preview</a>
                                <a href="{{ route('websites.publish.show', $site) }}" class="rounded-lg border border-indigo-200 bg-indigo-50 px-2.5 py-1 text-xs font-medium text-indigo-700">Publish</a>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</div>
@endsection

