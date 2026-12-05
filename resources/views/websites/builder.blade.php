@extends('layouts.app')

@section('title', 'Website Builder — ' . $website->title)
@section('container_max', 'max-w-[1536px]')

@section('content')
@php
    $theme = $website->theme_config ?? [];
@endphp
<div class="space-y-6">
    <div class="flex flex-col gap-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-xs lg:flex-row lg:items-center lg:justify-between">
        <div>
            <div class="flex flex-wrap items-center gap-2">
                <h1 class="text-xl font-bold text-slate-900">{{ $website->title }}</h1>
                <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $website->isPublished() ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">
                    {{ ucfirst($website->status) }} (v{{ $website->current_version_number }})
                </span>
            </div>
            <p class="mt-0.5 text-xs text-slate-500">
                Public slug: <span class="font-mono text-slate-700">/sites/{{ $website->slug }}</span>
                &bull; Business: <a href="{{ route('businesses.show', $website->business) }}" class="text-indigo-600 hover:underline">{{ $website->business->name }}</a>
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('websites.versions.index', $website) }}" class="rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">
                Version History ({{ $website->versions->count() }})
            </a>
            <a href="{{ route('websites.preview', $website) }}" class="rounded-xl border border-indigo-200 bg-indigo-50 px-3.5 py-2 text-xs font-semibold text-indigo-700 hover:bg-indigo-100">
                Responsive Preview
            </a>
            <a href="{{ route('websites.publish.show', $website) }}" class="rounded-xl bg-indigo-600 px-4 py-2 text-xs font-semibold text-white hover:bg-indigo-700">
                Publish Management
            </a>
        </div>
    </div>

    @if (!empty($conflictingFields) || !empty($missingFields))
        <div class="rounded-2xl border border-amber-200 bg-amber-50 px-5 py-3.5 text-xs text-amber-900 flex flex-wrap items-center justify-between gap-2">
            <div class="space-y-0.5">
                @if (!empty($conflictingFields))
                    <p><strong>Unresolved conflicts:</strong> {{ implode(', ', $conflictingFields) }} (must be resolved before publishing).</p>
                @endif
                @if (!empty($missingFields))
                    <p><strong>Missing details (not invented, omitted from site):</strong> {{ implode(', ', $missingFields) }}</p>
                @endif
            </div>
            <a href="{{ route('businesses.verification', $website->business) }}" class="rounded-lg bg-amber-700 px-3 py-1.5 font-semibold text-white hover:bg-amber-800">
                Update in Verification Center
            </a>
        </div>
    @endif

    <div class="grid gap-6 lg:grid-cols-12 items-start">
        {{-- Left Sidebar: Sections & Theme --}}
        <div class="lg:col-span-4 xl:col-span-3 space-y-6">
            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs space-y-3">
                <h2 class="text-sm font-bold uppercase tracking-wider text-slate-500">Website Sections</h2>
                <div class="space-y-2">
                    @foreach ($website->sections as $section)
                        @php
                            $secMediaCount = $section->section_type === 'gallery'
                                ? $website->media->where('target_type', 'gallery')->where('retrieval_status', 'success')->count()
                                : ($section->section_type === 'footer'
                                    ? 0
                                    : $website->media->where('website_section_id', $section->id)->where('retrieval_status', 'success')->count());
                        @endphp
                        <div class="rounded-xl border border-slate-200 p-3 space-y-2 {{ $section->pending_regeneration_json ? 'border-amber-300 bg-amber-50/40' : '' }}">
                            <div class="flex items-center justify-between gap-2">
                                <div class="min-w-0">
                                    <p class="truncate text-sm font-semibold text-slate-900">{{ $section->heading }}</p>
                                    <p class="text-[11px] text-slate-500">
                                        {{ str_replace('_', ' ', $section->section_type) }}
                                        @if ($section->section_type !== 'footer')
                                            &bull; {{ $secMediaCount }} {{ \Illuminate\Support\Str::plural('image', $secMediaCount) }}
                                        @endif
                                        @if ($section->pending_regeneration_json)
                                            &bull; <span class="font-semibold text-amber-700">AI draft pending</span>
                                        @endif
                                    </p>
                                </div>
                                <form method="POST" action="{{ route('websites.sections.visibility', [$website, $section]) }}" class="shrink-0">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="rounded-lg border px-2 py-1 text-[11px] font-medium cursor-pointer {{ $section->is_visible ? 'border-emerald-200 bg-emerald-50 text-emerald-700' : 'border-slate-200 bg-slate-100 text-slate-500' }}">
                                        {{ $section->is_visible ? 'Visible' : 'Hidden' }}
                                    </button>
                                </form>
                            </div>
                            <div class="flex flex-wrap items-center gap-1.5">
                                @if ($section->section_type !== 'footer')
                                    <a href="{{ route('websites.sections.images', [$website, $section]) }}"
                                       class="rounded-lg border border-indigo-200 bg-indigo-50 px-2.5 py-1 text-[11px] font-semibold text-indigo-700 hover:bg-indigo-100">
                                        Manage Images
                                    </a>
                                @endif
                                <a href="{{ route('websites.sections.edit', [$website, $section]) }}"
                                   class="rounded-lg bg-slate-900 px-2.5 py-1 text-[11px] font-semibold text-white hover:bg-slate-800">
                                    Edit / AI
                                </a>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>

            <form method="POST" action="{{ route('websites.theme.update', $website) }}" class="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs space-y-4">
                @csrf
                @method('PATCH')
                <h2 class="text-sm font-bold uppercase tracking-wider text-slate-500">Theme &amp; Metadata</h2>

                <div>
                    <label class="block text-xs font-medium text-slate-700">Website Title</label>
                    <input type="text" name="title" value="{{ old('title', $website->title) }}" required
                           class="mt-1 block w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                </div>

                <div>
                    <label class="block text-xs font-medium text-slate-700">Meta Description</label>
                    <textarea name="meta_description" rows="2" class="mt-1 block w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">{{ old('meta_description', $website->meta_description) }}</textarea>
                </div>

                @php
                    $activeTheme = $normalizedTheme ?? ($theme ?? []);
                @endphp
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-medium text-slate-700">Primary Color</label>
                        <input type="color" name="primary_color" value="{{ old('primary_color', $activeTheme['primary_color'] ?? '#4F46E5') }}"
                               class="mt-1 h-10 w-full rounded-lg border border-slate-300 p-1 cursor-pointer">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700">Accent Color</label>
                        <input type="color" name="accent_color" value="{{ old('accent_color', $activeTheme['accent_color'] ?? '#0EA5E9') }}"
                               class="mt-1 h-10 w-full rounded-lg border border-slate-300 p-1 cursor-pointer">
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-medium text-slate-700">Secondary</label>
                        <input type="color" name="secondary_color" value="{{ old('secondary_color', $activeTheme['secondary_color'] ?? '#1E1B4B') }}"
                               class="mt-1 h-9 w-full rounded-lg border border-slate-300 p-1 cursor-pointer">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700">Page Background</label>
                        <input type="color" name="background_color" value="{{ old('background_color', $activeTheme['background_color'] ?? '#F8FAFC') }}"
                               class="mt-1 h-9 w-full rounded-lg border border-slate-300 p-1 cursor-pointer">
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-medium text-slate-700">Surface</label>
                        <select name="surface_style" class="mt-1 block w-full rounded-xl border border-slate-300 bg-white px-2.5 py-2 text-xs">
                            <option value="light" @selected(($activeTheme['surface_style'] ?? 'light') === 'light')>Crisp White</option>
                            <option value="warm" @selected(($activeTheme['surface_style'] ?? '') === 'warm')>Warm Cream</option>
                            <option value="slate" @selected(($activeTheme['surface_style'] ?? '') === 'slate')>Cool Slate</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700">Typography</label>
                        <select name="font_family" class="mt-1 block w-full rounded-xl border border-slate-300 bg-white px-2.5 py-2 text-xs">
                            <option value="sans" @selected(($activeTheme['font_family'] ?? 'sans') === 'sans')>Modern Sans</option>
                            <option value="serif" @selected(($activeTheme['font_family'] ?? '') === 'serif')>Editorial Serif</option>
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-medium text-slate-700">Card Style</label>
                        <select name="card_style" class="mt-1 block w-full rounded-xl border border-slate-300 bg-white px-2.5 py-2 text-xs">
                            <option value="elevated" @selected(($activeTheme['card_style'] ?? 'elevated') === 'elevated')>Elevated Shadow</option>
                            <option value="outlined" @selected(($activeTheme['card_style'] ?? '') === 'outlined')>Crisp Outlined</option>
                            <option value="soft" @selected(($activeTheme['card_style'] ?? '') === 'soft')>Soft Tinted</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700">Button &amp; Radius</label>
                        <select name="border_radius" class="mt-1 block w-full rounded-xl border border-slate-300 bg-white px-2.5 py-2 text-xs">
                            <option value="rounded-lg" @selected(($activeTheme['border_radius'] ?? '') === 'rounded-lg')>Clean Subtle</option>
                            <option value="rounded-xl" @selected(($activeTheme['border_radius'] ?? '') === 'rounded-xl')>Balanced Rounded</option>
                            <option value="rounded-2xl" @selected(($activeTheme['border_radius'] ?? 'rounded-2xl') === 'rounded-2xl')>Soft Modern</option>
                            <option value="rounded-3xl" @selected(($activeTheme['border_radius'] ?? '') === 'rounded-3xl')>Friendly Pill-Card</option>
                        </select>
                    </div>
                </div>

                <button type="submit" class="w-full rounded-xl bg-indigo-600 px-4 py-2 text-xs font-semibold text-white hover:bg-indigo-700 cursor-pointer">
                    Save Theme &amp; Title
                </button>
            </form>

            <form method="POST" action="{{ route('websites.media.refresh', $website) }}" class="rounded-2xl border border-slate-200 bg-white p-4 shadow-xs flex items-center justify-between gap-3">
                @csrf
                <div class="min-w-0">
                    <p class="text-xs font-bold text-slate-800">Automatic Section Images</p>
                    <p class="text-[11px] text-slate-500">Refresh PDF, website, or category images without overwriting your uploads.</p>
                </div>
                <button type="submit" class="shrink-0 rounded-xl border border-slate-300 bg-slate-50 px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-100 cursor-pointer">
                    Refresh Media
                </button>
            </form>
        </div>

        {{-- Right Pane: Live Interactive Preview --}}
        <div class="lg:col-span-8 xl:col-span-9 rounded-2xl border border-slate-200 bg-white shadow-xs overflow-hidden flex flex-col">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 bg-slate-50 px-4 py-2.5 text-xs text-slate-600">
                <span class="font-semibold">Live Website Preview</span>
                <div class="flex flex-wrap items-center gap-1.5">
                    <button type="button" onclick="setBuilderViewport('100%')" data-builder-vp="100%" class="builder-vp-btn rounded-lg border border-indigo-300 bg-indigo-50 px-2.5 py-1 font-semibold text-indigo-700 cursor-pointer">Fit</button>
                    <button type="button" onclick="setBuilderViewport('1280px')" data-builder-vp="1280px" class="builder-vp-btn rounded-lg border border-slate-200 bg-white px-2.5 py-1 font-medium text-slate-700 hover:bg-slate-100 cursor-pointer">Desktop</button>
                    <button type="button" onclick="setBuilderViewport('768px')" data-builder-vp="768px" class="builder-vp-btn rounded-lg border border-slate-200 bg-white px-2.5 py-1 font-medium text-slate-700 hover:bg-slate-100 cursor-pointer">Tablet</button>
                    <button type="button" onclick="setBuilderViewport('390px')" data-builder-vp="390px" class="builder-vp-btn rounded-lg border border-slate-200 bg-white px-2.5 py-1 font-medium text-slate-700 hover:bg-slate-100 cursor-pointer">Mobile</button>
                    <a href="{{ route('websites.preview.frame', $website) }}" target="_blank" class="ml-2 font-semibold text-indigo-600 hover:underline">Open full tab &rarr;</a>
                </div>
            </div>
            <div class="w-full overflow-x-auto bg-slate-100/80 p-2 sm:p-3 flex justify-center">
                <iframe id="builder-preview-iframe"
                        src="{{ route('websites.preview.frame', $website) }}"
                        title="Live Website Preview"
                        style="width: 100%;"
                        class="min-h-[760px] rounded-xl border border-slate-200 bg-white shadow-xs transition-all duration-200 shrink-0"></iframe>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    function setBuilderViewport(width) {
        const frame = document.getElementById('builder-preview-iframe');
        if (frame) {
            frame.style.width = width;
        }
        document.querySelectorAll('.builder-vp-btn').forEach((btn) => {
            const active = btn.dataset.builderVp === width;
            btn.className = active
                ? 'builder-vp-btn rounded-lg border border-indigo-300 bg-indigo-50 px-2.5 py-1 font-semibold text-indigo-700 cursor-pointer'
                : 'builder-vp-btn rounded-lg border border-slate-200 bg-white px-2.5 py-1 font-medium text-slate-700 hover:bg-slate-100 cursor-pointer';
        });
    }
</script>
@endpush

