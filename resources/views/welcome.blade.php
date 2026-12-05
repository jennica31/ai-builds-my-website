@extends('layouts.guest')

@section('title', 'AI Builds My Website — Fact-Verified AI Website Platform')

@section('content')
<div class="min-h-screen flex flex-col">
    <header class="border-b border-slate-200 bg-white">
        <div class="mx-auto flex max-w-7xl items-center justify-between px-4 py-4 sm:px-6 lg:px-8">
            <a href="{{ route('landing') }}" class="flex items-center gap-2.5">
                <span class="inline-flex h-9 w-9 items-center justify-center rounded-xl bg-indigo-600 text-sm font-bold text-white">AI</span>
                <span class="text-base font-bold tracking-tight text-slate-900">AI Builds My Website</span>
            </a>

            <div class="flex items-center gap-3">
                @if ($isAuthenticated)
                    <a href="{{ route('dashboard') }}" class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700 transition">
                        Go to Dashboard
                    </a>
                @else
                    <a href="{{ route('login') }}" class="rounded-lg px-3.5 py-2 text-sm font-medium text-slate-700 hover:bg-slate-100 transition">
                        Sign in
                    </a>
                    <a href="{{ route('register') }}" class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-xs hover:bg-indigo-700 transition">
                        Get Started
                    </a>
                @endif
            </div>
        </div>
    </header>

    <main class="flex-1">
        <section class="mx-auto max-w-7xl px-4 py-16 sm:px-6 lg:px-8 lg:py-24">
            <div class="grid gap-12 lg:grid-cols-12 lg:items-center">
                <div class="lg:col-span-7">
                    <span class="inline-flex items-center gap-2 rounded-full border border-indigo-200 bg-indigo-50 px-3 py-1 text-xs font-semibold text-indigo-700">
                        Source-Attributed &bull; Zero Hallucinated Facts
                    </span>
                    <h1 class="mt-5 text-4xl font-bold tracking-tight text-slate-900 sm:text-5xl">
                        Turn real business documents, links, and photos into a verified, publishable website.
                    </h1>
                    <p class="mt-5 max-w-2xl text-lg text-slate-600">
                        Upload menus, brochures, price lists, and photos, research your public web presence, resolve any conflicting facts, and let Gemini generate an editable website tailored to your business category.
                    </p>
                    <div class="mt-8 flex flex-wrap gap-3">
                        <a href="{{ $isAuthenticated ? route('businesses.create') : route('register') }}"
                           class="rounded-xl bg-indigo-600 px-6 py-3 text-sm font-semibold text-white shadow-sm hover:bg-indigo-700 transition">
                            Create Your Business Website
                        </a>
                        <a href="{{ $isAuthenticated ? route('dashboard') : route('login') }}"
                           class="rounded-xl border border-slate-300 bg-white px-6 py-3 text-sm font-semibold text-slate-700 hover:bg-slate-50 transition">
                            {{ $isAuthenticated ? 'Open Dashboard' : 'Sign In to Continue' }}
                        </a>
                    </div>
                </div>

                <div class="lg:col-span-5">
                    <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm space-y-4">
                        <h2 class="text-sm font-semibold uppercase tracking-wider text-slate-500">How Verification Works</h2>
                        <div class="space-y-3 text-sm">
                            <div class="rounded-xl border border-slate-100 bg-slate-50 p-3.5">
                                <p class="font-semibold text-slate-900">1. Multi-Source Ingestion</p>
                                <p class="mt-0.5 text-slate-600">Parse PDFs, inspect uploaded photos, and run grounded web search with strict identity matching.</p>
                            </div>
                            <div class="rounded-xl border border-slate-100 bg-slate-50 p-3.5">
                                <p class="font-semibold text-slate-900">2. Conflict &amp; Gap Detection</p>
                                <p class="mt-0.5 text-slate-600">Compare phone numbers, prices, and hours across sources. Never guess when sources disagree.</p>
                            </div>
                            <div class="rounded-xl border border-slate-100 bg-slate-50 p-3.5">
                                <p class="font-semibold text-slate-900">3. Section-Level AI Builder &amp; Publishing</p>
                                <p class="mt-0.5 text-slate-600">Edit content, regenerate individual sections with version history, and publish to a clean public URL.</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </main>

    <footer class="border-t border-slate-200 bg-white py-6 text-center text-xs text-slate-500">
        AI Builds My Website &bull; Laravel 12, MySQL/MariaDB &amp; Google Gemini
    </footer>
</div>
@endsection
