@extends('layouts.app')

@section('title', 'Manage Images: ' . $section->heading . ' — ' . $website->title)
@section('container_max', 'max-w-[1400px]')

@section('content')
@php
    $resolveBusinessFileUrl = fn (int $fileId, ?\App\Models\WebsiteMedia $media = null) => ($media && $media->edited_file_path)
        ? route('businesses.files.preview', [$website->business, $fileId, 'media' => $media->id, 'v' => optional($media->updated_at)->timestamp])
        : route('businesses.files.preview', [$website->business, $fileId]);
    $resolveSectionMediaUrl = function (\App\Models\WebsiteMedia $media, bool $preferOriginal = false) use ($resolveBusinessFileUrl): ?string {
        if ($media->business_file_id) {
            return $preferOriginal
                ? route('businesses.files.preview', [$media->business_id, $media->business_file_id])
                : $resolveBusinessFileUrl((int) $media->business_file_id, $media);
        }
        return $media->image_url;
    };
    $sourceBadge = function (?string $sourceType): array {
        return match ($sourceType) {
            'uploaded' => ['Owner Upload', 'bg-emerald-50 text-emerald-700 border-emerald-200'],
            'pdf_extracted' => ['PDF Extract', 'bg-amber-50 text-amber-800 border-amber-200'],
            'official_website' => ['Official Website', 'bg-sky-50 text-sky-700 border-sky-200'],
            'stock' => ['Licensed Stock', 'bg-indigo-50 text-indigo-700 border-indigo-200'],
            default => ['Placeholder', 'bg-slate-100 text-slate-600 border-slate-200'],
        };
    };

    $activeDisplayMedia = null;
    $activeDisplayTitle = $section->heading . ' Primary Image';
    if ($activeTargetType === \App\Models\WebsiteMedia::TARGET_GALLERY) {
        if ($activeTargetKey === 'new') {
            $activeDisplayTitle = 'Add New Gallery Photograph';
        } else {
            $activeDisplayMedia = collect($gallerySlots)->firstWhere('target_key', $activeTargetKey);
            $activeDisplayTitle = 'Gallery Slot: ' . $activeTargetKey;
        }
    } elseif ($activeTargetType === \App\Models\WebsiteMedia::TARGET_ITEM) {
        $slot = collect($sectionItems)->firstWhere('slug', $activeTargetKey);
        $activeDisplayMedia = $slot['media'] ?? null;
        $activeDisplayTitle = 'Card Image: ' . ($slot['title'] ?? $activeTargetKey);
    } else {
        $activeDisplayMedia = $currentSectionMedia;
    }

    $currentImgUrl = null;
    if ($activeDisplayMedia) {
        $currentImgUrl = $resolveSectionMediaUrl($activeDisplayMedia);
    } elseif ($activeTargetType === \App\Models\WebsiteMedia::TARGET_ITEM) {
        $slot = collect($sectionItems)->firstWhere('slug', $activeTargetKey);
        $currentImgUrl = $slot['preview_url'] ?? null;
    }

    $editSettings = is_array($editingMedia?->edit_settings) ? $editingMedia->edit_settings : [];
    $editAspect = (string) ($editSettings['aspect_ratio'] ?? ($defaultAspectRatio ?? '4:3'));
    $editZoom = (float) ($editSettings['zoom'] ?? 1.0);
    $editOffsetX = (float) ($editSettings['offset_x'] ?? 0.0);
    $editOffsetY = (float) ($editSettings['offset_y'] ?? 0.0);
    $editFocalX = (int) ($editSettings['focal_x'] ?? 50);
    $editFocalY = (int) ($editSettings['focal_y'] ?? 50);
    $editRotation = (int) ($editSettings['rotation'] ?? 0);
    $editTargetWidth = $editSettings['target_width'] ?? '';
    $editTargetHeight = $editSettings['target_height'] ?? '';
    $editingOriginalUrl = $editingMedia ? $resolveSectionMediaUrl($editingMedia, true) : null;
@endphp

<div class="space-y-6">
    {{-- Header & Navigation --}}
    <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
        <div>
            <a href="{{ route('websites.builder', $website) }}" class="text-xs font-semibold text-indigo-600 hover:text-indigo-700">
                &larr; Back to Website Builder
            </a>
            <h1 class="mt-1 text-xl font-bold text-slate-900">
                Manage Images &mdash; {{ $section->heading }}
            </h1>
            <p class="mt-0.5 text-xs text-slate-500">
                {{ $website->title }} &bull; {{ str_replace('_', ' ', ucfirst($section->section_type)) }} Section
                &bull; Changes apply only to this section on this website and preserve your theme and original files.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-1.5">
            @foreach ($website->sections->where('section_type', '!=', 'footer') as $navSec)
                <a href="{{ route('websites.sections.images', [$website, $navSec]) }}"
                   class="rounded-lg px-2.5 py-1.5 text-xs font-semibold transition {{ $navSec->id === $section->id ? 'bg-indigo-600 text-white shadow-xs' : 'border border-slate-200 bg-white text-slate-700 hover:bg-slate-50' }}">
                    {{ $navSec->heading }}
                </a>
            @endforeach
        </div>
    </div>

    {{-- Validation Errors --}}
    @if ($errors->any())
        <div class="rounded-2xl border border-rose-200 bg-rose-50 px-5 py-3.5 text-xs text-rose-800 space-y-1">
            @foreach ($errors->all() as $err)
                <p>{{ $err }}</p>
            @endforeach
        </div>
    @endif

    {{-- Interactive Image Crop, Zoom, Focal Point & Adjustment Studio (appears after upload or clicking Adjust / Crop) --}}
    @if ($editingMedia && $editingOriginalUrl)
        <div id="image-adjust-editor" class="rounded-2xl border-2 border-indigo-400 bg-white p-5 sm:p-6 shadow-sm space-y-5">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 pb-4">
                <div>
                    <span class="inline-block rounded-full bg-indigo-50 px-2.5 py-0.5 text-[11px] font-semibold text-indigo-700">Non-Destructive Image Studio</span>
                    <h2 class="mt-1 text-base font-bold text-slate-900">
                        Adjust &amp; Crop Image &mdash; {{ $editingMedia->alt_text ?: $section->heading }}
                    </h2>
                    <p class="text-xs text-slate-500">
                        Drag inside the viewport to reposition, zoom in/out, pick focal point, rotate, or adjust dimensions. Original upload stays untouched.
                    </p>
                </div>

                <div class="flex items-center gap-1.5">
                    <button type="button" onclick="setEditorPreviewMode('desktop')" id="editor-mode-desktop"
                            class="rounded-lg border border-indigo-300 bg-indigo-50 px-3 py-1.5 text-xs font-semibold text-indigo-700 cursor-pointer">
                        Desktop Preview
                    </button>
                    <button type="button" onclick="setEditorPreviewMode('mobile')" id="editor-mode-mobile"
                            class="rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50 cursor-pointer">
                        Mobile Preview
                    </button>
                </div>
            </div>

            <div class="grid gap-6 lg:grid-cols-12 items-start">
                {{-- Visual Interactive Crop / Drag Stage --}}
                <div class="lg:col-span-7 flex flex-col items-center justify-center rounded-2xl border border-slate-200 bg-slate-100 p-4 sm:p-6">
                    <div id="crop-stage-shell" class="w-full max-w-2xl transition-all duration-200">
                        <div id="crop-stage-viewport"
                             class="relative w-full overflow-hidden rounded-xl border-2 border-indigo-500 bg-slate-900 shadow-md select-none cursor-grab active:cursor-grabbing"
                             style="aspect-ratio: {{ $editAspect === '16:9' ? '16/9' : ($editAspect === '1:1' ? '1/1' : ($editAspect === '3:2' ? '3/2' : '4/3')) }};">
                            <img id="crop-stage-img"
                                 src="{{ $editingOriginalUrl }}"
                                 alt="Image crop preview"
                                 draggable="false"
                                 class="h-full w-full object-cover pointer-events-none transition-transform duration-75"
                                 style="object-position: {{ $editFocalX }}% {{ $editFocalY }}%; transform: scale({{ $editZoom }}) translate({{ $editOffsetX * 35 }}%, {{ $editOffsetY * 35 }}%) rotate({{ $editRotation }}deg);">
                            <div id="crop-focal-marker"
                                 title="Focal point"
                                 class="pointer-events-none absolute h-5 w-5 -translate-x-1/2 -translate-y-1/2 rounded-full border-2 border-white bg-indigo-600/80 shadow-md ring-2 ring-indigo-300"
                                 style="left: {{ $editFocalX }}%; top: {{ $editFocalY }}%;"></div>
                        </div>
                    </div>
                    <p class="mt-3 text-[11px] text-slate-500 text-center">
                        Drag image to pan crop &bull; Shift+Click (or click "Pick Focal Point") to set subject focal center (<span id="focal-readout">{{ $editFocalX }}%, {{ $editFocalY }}%</span>)
                    </p>
                </div>

                {{-- Adjustment Form Controls --}}
                <form method="POST"
                      action="{{ route('websites.sections.images.adjust', [$website, $section, $editingMedia]) }}"
                      class="lg:col-span-5 space-y-4">
                    @csrf
                    @method('PATCH')

                    <input type="hidden" id="edit-offset-x" name="offset_x" value="{{ $editOffsetX }}">
                    <input type="hidden" id="edit-offset-y" name="offset_y" value="{{ $editOffsetY }}">
                    <input type="hidden" id="edit-focal-x" name="focal_x" value="{{ $editFocalX }}">
                    <input type="hidden" id="edit-focal-y" name="focal_y" value="{{ $editFocalY }}">
                    <input type="hidden" id="edit-rotation" name="rotation" value="{{ $editRotation }}">

                    <div>
                        <label class="block text-xs font-semibold text-slate-700">Aspect Ratio (Section default: {{ $defaultAspectRatio }})</label>
                        <div class="mt-1.5 grid grid-cols-5 gap-1.5">
                            @foreach (['16:9', '4:3', '1:1', '3:2', 'custom'] as $ratioOpt)
                                <label class="cursor-pointer">
                                    <input type="radio" name="aspect_ratio" value="{{ $ratioOpt }}" @checked($editAspect === $ratioOpt)
                                           onchange="updateEditorAspect(this.value)" class="peer sr-only">
                                    <span class="block rounded-lg border border-slate-200 px-2 py-1.5 text-center text-[11px] font-semibold text-slate-700 peer-checked:border-indigo-600 peer-checked:bg-indigo-50 peer-checked:text-indigo-700">
                                        {{ $ratioOpt === 'custom' ? 'Custom' : $ratioOpt }}
                                    </span>
                                </label>
                            @endforeach
                        </div>
                    </div>

                    <div>
                        <div class="flex items-center justify-between text-xs font-semibold text-slate-700">
                            <label for="edit-zoom-range">Zoom</label>
                            <span id="zoom-readout">{{ number_format($editZoom, 2) }}x</span>
                        </div>
                        <input id="edit-zoom-range" type="range" name="zoom" min="1.0" max="3.0" step="0.05" value="{{ $editZoom }}"
                               oninput="syncCropPreview()"
                               class="mt-1.5 w-full accent-indigo-600 cursor-pointer">
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700">Resize Width (px, optional)</label>
                            <input type="number" name="target_width" min="200" max="2400" step="10"
                                   value="{{ $editTargetWidth }}" placeholder="Auto"
                                   class="mt-1 block w-full rounded-xl border border-slate-300 px-3 py-1.5 text-xs">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700">Resize Height (px, optional)</label>
                            <input type="number" name="target_height" min="200" max="2400" step="10"
                                   value="{{ $editTargetHeight }}" placeholder="Auto"
                                   class="mt-1 block w-full rounded-xl border border-slate-300 px-3 py-1.5 text-xs">
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-2 pt-1">
                        <button type="button" onclick="rotateEditorImage(-90)"
                                class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50 cursor-pointer">
                            Rotate -90&deg;
                        </button>
                        <button type="button" onclick="rotateEditorImage(90)"
                                class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50 cursor-pointer">
                            Rotate +90&deg;
                        </button>
                        <button type="button" id="focal-pick-toggle" onclick="toggleFocalPickMode()"
                                class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50 cursor-pointer">
                            Pick Focal Point
                        </button>
                    </div>

                    <div class="flex flex-wrap items-center gap-2 border-t border-slate-200 pt-4">
                        <button type="submit"
                                class="flex-1 rounded-xl bg-indigo-600 px-4 py-2.5 text-xs font-semibold text-white hover:bg-indigo-700 cursor-pointer">
                            Apply Adjustments
                        </button>
                        <a href="{{ route('websites.sections.images', [$website, $section, 'target_type' => $editingMedia->target_type, 'target_key' => $editingMedia->target_key]) }}"
                           class="rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">
                            Cancel
                        </a>
                    </div>
                </form>
            </div>

            <div class="flex justify-end border-t border-slate-100 pt-3">
                <form method="POST" action="{{ route('websites.sections.images.adjust.reset', [$website, $section, $editingMedia]) }}">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="text-xs font-semibold text-slate-500 hover:text-rose-700 cursor-pointer">
                        Reset to Original Uploaded Image
                    </button>
                </form>
            </div>
        </div>
    @endif

    {{-- Multi-image Gallery Grid OR Section Item Card Selector --}}
    @if ($section->section_type === 'gallery')
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="text-sm font-bold text-slate-900">Gallery Images ({{ count($gallerySlots) }})</h2>
                    <p class="text-xs text-slate-500">Gallery supports multiple images. Replace or remove individual photos below, or add a new photo.</p>
                </div>
                <a href="{{ route('websites.sections.images', [$website, $section, 'target_type' => 'gallery', 'target_key' => 'new']) }}"
                   class="rounded-xl px-3.5 py-2 text-xs font-semibold {{ $activeTargetKey === 'new' ? 'bg-indigo-600 text-white' : 'border border-indigo-200 bg-indigo-50 text-indigo-700 hover:bg-indigo-100' }}">
                    + Add New Gallery Image
                </a>
            </div>

            @if ($gallerySlots === [])
                <div class="rounded-xl border border-dashed border-slate-300 bg-slate-50 p-6 text-center text-xs text-slate-500">
                    No gallery images are currently active. Upload, choose an existing business image, or search stock photographs below to add one.
                </div>
            @else
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    @foreach ($gallerySlots as $gMedia)
                        @php
                            $gUrl = $resolveSectionMediaUrl($gMedia);
                            [$gLabel, $gClass] = $sourceBadge($gMedia->source_type);
                            $isSelectedSlot = $activeTargetKey === $gMedia->target_key;
                        @endphp
                        <div class="overflow-hidden rounded-xl border bg-white shadow-xs flex flex-col {{ $isSelectedSlot ? 'border-indigo-500 ring-2 ring-indigo-200' : 'border-slate-200' }}">
                            <div class="aspect-[4/3] w-full bg-slate-100 overflow-hidden">
                                @if ($gUrl)
                                    <img src="{{ $gUrl }}" alt="{{ $gMedia->alt_text ?: 'Gallery photo' }}" class="h-full w-full object-cover object-center">
                                @endif
                            </div>
                            <div class="p-3 space-y-2 flex-1 flex flex-col justify-between">
                                <div class="space-y-1">
                                    <span class="inline-block rounded-full border px-2 py-0.5 text-[10px] font-semibold {{ $gClass }}">{{ $gLabel }}</span>
                                    <p class="truncate text-xs font-semibold text-slate-800">{{ $gMedia->alt_text ?: $gMedia->target_key }}</p>
                                    @if ($gMedia->attribution_text)
                                        <p class="line-clamp-2 text-[10px] text-slate-500">{{ $gMedia->attribution_text }}</p>
                                    @endif
                                </div>
                                <div class="flex flex-wrap items-center gap-1.5 pt-1">
                                    <a href="{{ route('websites.sections.images', [$website, $section, 'target_type' => 'gallery', 'target_key' => $gMedia->target_key, 'edit_media' => $gMedia->id]) }}"
                                       class="rounded-lg border border-indigo-200 bg-indigo-50 px-2 py-1 text-center text-[11px] font-semibold text-indigo-700 hover:bg-indigo-100">
                                        Adjust
                                    </a>
                                    <a href="{{ route('websites.sections.images', [$website, $section, 'target_type' => 'gallery', 'target_key' => $gMedia->target_key]) }}"
                                       class="flex-1 rounded-lg border border-slate-300 bg-white px-2 py-1 text-center text-[11px] font-semibold text-slate-700 hover:bg-slate-50">
                                        Replace
                                    </a>
                                    <form method="POST" action="{{ route('websites.sections.images.remove', [$website, $section]) }}">
                                        @csrf
                                        @method('DELETE')
                                        <input type="hidden" name="target_type" value="gallery">
                                        <input type="hidden" name="target_key" value="{{ $gMedia->target_key }}">
                                        <button type="submit" class="rounded-lg border border-rose-200 bg-rose-50 px-2 py-1 text-[11px] font-semibold text-rose-700 hover:bg-rose-100 cursor-pointer">
                                            Remove
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    @elseif ($sectionItems !== [])
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="text-sm font-bold text-slate-900">Section &amp; Card Image Slots</h2>
                    <p class="text-xs text-slate-500">Select any item card below (or the section header banner) to upload, replace, or remove its image individually.</p>
                </div>
                <a href="{{ route('websites.sections.images', [$website, $section, 'target_type' => 'section', 'target_key' => $section->section_key]) }}"
                   class="rounded-xl px-3 py-1.5 text-xs font-semibold {{ $activeTargetType === 'section' ? 'bg-indigo-600 text-white' : 'border border-slate-300 bg-white text-slate-700 hover:bg-slate-50' }}">
                    Section Header Banner
                </a>
            </div>

            <div class="grid gap-4 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4">
                @foreach ($sectionItems as $slot)
                    @php
                        $isSelectedCard = $activeTargetType === \App\Models\WebsiteMedia::TARGET_ITEM && $activeTargetKey === $slot['slug'];
                    @endphp
                    <div class="overflow-hidden rounded-xl border bg-white shadow-xs flex flex-col {{ $isSelectedCard ? 'border-indigo-500 ring-2 ring-indigo-200' : 'border-slate-200' }}">
                        <div class="aspect-[4/3] w-full bg-slate-100 overflow-hidden flex items-center justify-center">
                            @if ($slot['preview_url'])
                                <img src="{{ $slot['preview_url'] }}" alt="{{ $slot['title'] }}" class="h-full w-full object-cover object-center">
                            @else
                                <span class="text-xs font-medium text-slate-400">Placeholder</span>
                            @endif
                        </div>
                        <div class="p-3 space-y-2 flex-1 flex flex-col justify-between">
                            <div>
                                <p class="text-xs font-bold text-slate-900 truncate">{{ $slot['title'] }}</p>
                                <p class="text-[10px] font-medium text-slate-500">{{ $slot['source_label'] }}</p>
                            </div>
                            <div class="flex flex-wrap items-center gap-1.5">
                                @if (!empty($slot['media']))
                                    <a href="{{ route('websites.sections.images', [$website, $section, 'target_type' => 'menu_item', 'target_key' => $slot['slug'], 'edit_media' => $slot['media']->id]) }}"
                                       class="rounded-lg border border-indigo-200 bg-indigo-50 px-2 py-1 text-center text-[11px] font-semibold text-indigo-700 hover:bg-indigo-100">
                                        Adjust
                                    </a>
                                @endif
                                <a href="{{ route('websites.sections.images', [$website, $section, 'target_type' => 'menu_item', 'target_key' => $slot['slug']]) }}"
                                   class="flex-1 rounded-lg bg-slate-900 px-2 py-1 text-center text-[11px] font-semibold text-white hover:bg-slate-800">
                                    {{ $slot['preview_url'] ? 'Replace' : 'Add Image' }}
                                </a>
                                @if ($slot['preview_url'])
                                    <form method="POST" action="{{ route('websites.sections.images.remove', [$website, $section]) }}">
                                        @csrf
                                        @method('DELETE')
                                        <input type="hidden" name="target_type" value="menu_item">
                                        <input type="hidden" name="target_key" value="{{ $slot['slug'] }}">
                                        <button type="submit" class="rounded-lg border border-rose-200 bg-rose-50 px-2 py-1 text-[11px] font-semibold text-rose-700 hover:bg-rose-100 cursor-pointer">
                                            Remove
                                        </button>
                                    </form>
                                @endif
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    {{-- Main Two-Column Image Management Workspace --}}
    <div class="grid gap-6 lg:grid-cols-12 items-start">
        {{-- Left Column: Current Selected Image + Preview Before Saving --}}
        <div class="lg:col-span-5 space-y-5">
            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs space-y-4">
                <div class="flex items-center justify-between gap-2">
                    <h2 class="text-sm font-bold text-slate-900">{{ $activeDisplayTitle }}</h2>
                    @if ($activeDisplayMedia)
                        @php
                            [$badgeLabel, $badgeClass] = $sourceBadge($activeDisplayMedia->source_type);
                        @endphp
                        <span class="rounded-full border px-2.5 py-0.5 text-[11px] font-semibold {{ $badgeClass }}">
                            {{ $badgeLabel }}
                        </span>
                    @elseif ($currentImgUrl)
                        <span class="rounded-full border border-indigo-200 bg-indigo-50 px-2.5 py-0.5 text-[11px] font-semibold text-indigo-700">
                            Curated Asset
                        </span>
                    @else
                        <span class="rounded-full border border-slate-200 bg-slate-100 px-2.5 py-0.5 text-[11px] font-semibold text-slate-600">
                            Placeholder
                        </span>
                    @endif
                </div>

                @if ($currentImgUrl)
                    <div class="overflow-hidden rounded-xl border border-slate-200 bg-slate-50">
                        <img src="{{ $currentImgUrl }}"
                             alt="{{ $activeDisplayMedia?->alt_text ?: $activeDisplayTitle }}"
                             class="aspect-[4/3] w-full object-cover object-center">
                    </div>
                    <div class="space-y-1 text-xs text-slate-600">
                        <p><strong>Alt / Label:</strong> {{ $activeDisplayMedia?->alt_text ?: $activeDisplayTitle }}</p>
                        @if ($activeDisplayMedia?->license)
                            <p><strong>License / Origin:</strong> {{ $activeDisplayMedia->license }}</p>
                        @endif
                        @if ($activeDisplayMedia?->attribution_text)
                            <p class="text-[11px] text-slate-500"><strong>Attribution:</strong> {{ $activeDisplayMedia->attribution_text }}</p>
                        @endif
                    </div>

                    @if ($activeDisplayMedia)
                        <a href="{{ route('websites.sections.images', [$website, $section, 'target_type' => $activeTargetType, 'target_key' => $activeTargetKey, 'edit_media' => $activeDisplayMedia->id]) }}"
                           class="block w-full rounded-xl border border-indigo-200 bg-indigo-50 px-4 py-2 text-center text-xs font-semibold text-indigo-700 hover:bg-indigo-100">
                            Crop, Zoom &amp; Adjust Image
                        </a>
                    @endif

                    @if ($activeTargetKey !== 'new')
                        <form method="POST" action="{{ route('websites.sections.images.remove', [$website, $section]) }}">
                            @csrf
                            @method('DELETE')
                            <input type="hidden" name="target_type" value="{{ $activeTargetType }}">
                            <input type="hidden" name="target_key" value="{{ $activeTargetKey }}">
                            <button type="submit"
                                    class="w-full rounded-xl border border-rose-200 bg-rose-50 px-4 py-2 text-xs font-semibold text-rose-700 hover:bg-rose-100 cursor-pointer">
                                Remove Image from This Section
                            </button>
                        </form>
                    @endif
                @else
                    <div class="flex aspect-[4/3] w-full flex-col items-center justify-center rounded-xl border border-dashed border-slate-300 bg-slate-50 p-6 text-center">
                        <p class="text-xs font-semibold text-slate-700">No image assigned to this slot</p>
                        <p class="mt-1 text-[11px] text-slate-500">
                            {{ $isSectionRemoved ? 'You removed the previous image; a clean placeholder will render unless you select a new photo.' : 'Upload a photo, pick from your business library, or search relevant stock photographs on the right.' }}
                        </p>
                    </div>
                @endif
            </div>

            {{-- Live Staged Preview Before Saving --}}
            <div id="staged-preview-panel" class="hidden rounded-2xl border-2 border-indigo-400 bg-indigo-50/40 p-5 shadow-xs space-y-4">
                <div class="flex items-center justify-between gap-2">
                    <h3 class="text-sm font-bold text-indigo-950">Preview Before Saving</h3>
                    <span id="staged-source-badge" class="rounded-full bg-indigo-600 px-2.5 py-0.5 text-[10px] font-semibold text-white">Ready to Save</span>
                </div>

                <div class="overflow-hidden rounded-xl border border-indigo-200 bg-white">
                    <img id="staged-preview-img" src="" alt="Preview" class="aspect-[4/3] w-full object-cover object-center">
                </div>

                <div class="text-xs text-slate-700 space-y-1">
                    <p id="staged-preview-caption" class="font-semibold"></p>
                    <p id="staged-preview-attr" class="text-[11px] text-slate-500"></p>
                </div>

                <form id="staged-external-form" method="POST" action="{{ route('websites.sections.images.stock', [$website, $section]) }}" class="hidden space-y-3">
                    @csrf
                    <input type="hidden" name="target_type" value="{{ $activeTargetType }}">
                    <input type="hidden" name="target_key" value="{{ $activeTargetKey }}">
                    <input type="hidden" id="staged-image-url" name="image_url">
                    <input type="hidden" id="staged-thumb-url" name="thumbnail_url">
                    <input type="hidden" id="staged-alt-text" name="alt_text">
                    <input type="hidden" id="staged-provider" name="provider">
                    <input type="hidden" id="staged-license" name="license">
                    <input type="hidden" id="staged-attribution" name="attribution_text">
                    <input type="hidden" id="staged-page-url" name="source_page_url">
                    <input type="hidden" id="staged-query-used" name="query_used">
                </form>

                <div class="flex items-center gap-2">
                    <button type="button" onclick="confirmStagedSelection()"
                            class="flex-1 rounded-xl bg-indigo-600 px-4 py-2.5 text-xs font-semibold text-white hover:bg-indigo-700 cursor-pointer">
                        Save Changes
                    </button>
                    <button type="button" onclick="cancelStagedSelection()"
                            class="rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-50 cursor-pointer">
                        Cancel
                    </button>
                </div>
            </div>
        </div>

        {{-- Right Column: Upload / Choose Existing / Search Relevant Images --}}
        <div class="lg:col-span-7 space-y-6">
            {{-- 1. Upload New / Replacement Image --}}
            <form id="section-upload-form"
                  method="POST"
                  enctype="multipart/form-data"
                  action="{{ route('websites.sections.images.upload', [$website, $section]) }}"
                  class="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs space-y-4">
                @csrf
                <input type="hidden" name="target_type" value="{{ $activeTargetType }}">
                <input type="hidden" name="target_key" value="{{ $activeTargetKey }}">

                <div>
                    <h3 class="text-sm font-bold text-slate-900">1. Upload Image from Computer</h3>
                    <p class="text-xs text-slate-500">Supported formats: JPG, JPEG, PNG, WebP (up to 10 MB). Stored securely in your private business library.</p>
                </div>

                <div class="grid gap-3 sm:grid-cols-2">
                    <div>
                        <label class="block text-xs font-medium text-slate-700">Choose Image File</label>
                        <input id="section-file-input"
                               type="file"
                               name="file"
                               accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                               required
                               onchange="stageUploadedPreview(this)"
                               class="mt-1 block w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs text-slate-700">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700">Optional Description / Alt Text</label>
                        <input type="text"
                               name="alt_text"
                               maxlength="250"
                               placeholder="e.g., Cozy cafe seating interior"
                               class="mt-1 block w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                    </div>
                </div>

                <div class="flex items-center gap-2">
                    <button type="submit" class="rounded-xl bg-slate-900 px-4 py-2 text-xs font-semibold text-white hover:bg-slate-800 cursor-pointer">
                        Upload &amp; Save Image
                    </button>
                </div>
            </form>

            {{-- 2. Choose from Existing Business Library --}}
            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs space-y-4">
                <div>
                    <h3 class="text-sm font-bold text-slate-900">2. Choose Existing Business Image</h3>
                    <p class="text-xs text-slate-500">Reuse photographs previously uploaded, extracted from PDFs, or retrieved from your official website.</p>
                </div>

                @if ($existingFiles->isEmpty() && $existingOfficialUrls === [])
                    <p class="rounded-xl border border-dashed border-slate-200 bg-slate-50 p-4 text-xs text-slate-500">
                        No previously uploaded or extracted images exist for this business yet.
                    </p>
                @else
                    <div class="grid gap-3 sm:grid-cols-3 md:grid-cols-4">
                        @foreach ($existingFiles as $libFile)
                            @php
                                $libSrc = $resolveBusinessFileUrl($libFile->id);
                                $libBadge = $libFile->file_category === 'pdf_extracted_image' ? 'PDF Extract' : 'Owner Upload';
                            @endphp
                            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white flex flex-col">
                                <img src="{{ $libSrc }}" alt="{{ $libFile->original_filename }}" class="aspect-[4/3] w-full object-cover object-center bg-slate-100">
                                <div class="p-2.5 space-y-1.5 flex-1 flex flex-col justify-between">
                                    <div>
                                        <span class="inline-block rounded bg-slate-100 px-1.5 py-0.5 text-[10px] font-semibold text-slate-600">{{ $libBadge }}</span>
                                        <p class="mt-0.5 truncate text-[11px] font-medium text-slate-800">{{ $libFile->original_filename }}</p>
                                    </div>
                                    <form method="POST" action="{{ route('websites.sections.images.existing', [$website, $section]) }}">
                                        @csrf
                                        <input type="hidden" name="target_type" value="{{ $activeTargetType }}">
                                        <input type="hidden" name="target_key" value="{{ $activeTargetKey }}">
                                        <input type="hidden" name="business_file_id" value="{{ $libFile->id }}">
                                        <button type="submit" class="w-full rounded-lg border border-indigo-200 bg-indigo-50 px-2 py-1 text-[11px] font-semibold text-indigo-700 hover:bg-indigo-100 cursor-pointer">
                                            Use This Image
                                        </button>
                                    </form>
                                </div>
                            </div>
                        @endforeach

                        @foreach ($existingOfficialUrls as $offImg)
                            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white flex flex-col">
                                <img src="{{ $offImg['image_url'] }}" alt="{{ $offImg['alt_text'] }}" class="aspect-[4/3] w-full object-cover object-center bg-slate-100">
                                <div class="p-2.5 space-y-1.5 flex-1 flex flex-col justify-between">
                                    <div>
                                        <span class="inline-block rounded bg-sky-50 px-1.5 py-0.5 text-[10px] font-semibold text-sky-700">Official Website</span>
                                        <p class="mt-0.5 truncate text-[11px] font-medium text-slate-800">{{ $offImg['alt_text'] }}</p>
                                    </div>
                                    <form method="POST" action="{{ route('websites.sections.images.existing', [$website, $section]) }}">
                                        @csrf
                                        <input type="hidden" name="target_type" value="{{ $activeTargetType }}">
                                        <input type="hidden" name="target_key" value="{{ $activeTargetKey }}">
                                        <input type="hidden" name="official_image_url" value="{{ $offImg['image_url'] }}">
                                        <button type="submit" class="w-full rounded-lg border border-sky-200 bg-sky-50 px-2 py-1 text-[11px] font-semibold text-sky-700 hover:bg-sky-100 cursor-pointer">
                                            Use Website Image
                                        </button>
                                    </form>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>

            {{-- 3. Search Relevant Licensed Stock Images --}}
            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs space-y-4">
                <div>
                    <h3 class="text-sm font-bold text-slate-900">3. Search Relevant Licensed Stock Images</h3>
                    <p class="text-xs text-slate-500">
                        Automatically uses your {{ $website->business->category ?: 'business' }} and section context. Illustrative stock photos include attribution credits and are never presented as photos of your own premises.
                    </p>
                </div>

                <div class="flex flex-col gap-2 sm:flex-row">
                    <input id="stock-search-input"
                           type="text"
                           value="{{ $defaultSearchQuery }}"
                           placeholder="Search relevant photos (e.g., {{ $defaultSearchQuery }})"
                           class="flex-1 rounded-xl border border-slate-300 px-3.5 py-2 text-xs focus:border-indigo-500 focus:outline-none">
                    <button type="button"
                            id="stock-search-btn"
                            onclick="runSectionStockSearch()"
                            class="rounded-xl bg-indigo-600 px-4 py-2 text-xs font-semibold text-white hover:bg-indigo-700 cursor-pointer shrink-0">
                        Search Relevant Photos
                    </button>
                </div>

                <div id="stock-search-status" class="hidden rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-xs text-slate-600"></div>
                <div id="stock-search-results" class="grid gap-3 sm:grid-cols-2 md:grid-cols-3"></div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    let stagedMode = null;

    function stageUploadedPreview(input) {
        const file = input.files && input.files[0];
        if (!file) return;

        const reader = new FileReader();
        reader.onload = function (e) {
            stagedMode = 'upload';
            document.getElementById('staged-preview-img').src = e.target.result;
            document.getElementById('staged-source-badge').textContent = 'Owner Upload';
            document.getElementById('staged-preview-caption').textContent = file.name + ' (' + Math.round(file.size / 1024) + ' KB)';
            document.getElementById('staged-preview-attr').textContent = 'Stored privately as an Owner Uploaded Asset.';
            document.getElementById('staged-preview-panel').classList.remove('hidden');
        };
        reader.readAsDataURL(file);
    }

    function stageStockResult(item, queryUsed) {
        stagedMode = 'stock';
        document.getElementById('staged-preview-img').src = item.image_url;
        document.getElementById('staged-source-badge').textContent = 'Licensed Stock (' + (item.license || 'Stock') + ')';
        document.getElementById('staged-preview-caption').textContent = item.alt_text || 'Selected stock image';
        document.getElementById('staged-preview-attr').textContent = item.attribution_text || '';

        document.getElementById('staged-image-url').value = item.image_url || '';
        document.getElementById('staged-thumb-url').value = item.thumbnail_url || item.image_url || '';
        document.getElementById('staged-alt-text').value = item.alt_text || '';
        document.getElementById('staged-provider').value = item.provider || '';
        document.getElementById('staged-license').value = item.license || '';
        document.getElementById('staged-attribution').value = item.attribution_text || '';
        document.getElementById('staged-page-url').value = item.source_page_url || '';
        document.getElementById('staged-query-used').value = queryUsed || '';

        document.getElementById('staged-preview-panel').classList.remove('hidden');
        document.getElementById('staged-preview-panel').scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }

    function confirmStagedSelection() {
        if (stagedMode === 'upload') {
            document.getElementById('section-upload-form').submit();
        } else if (stagedMode === 'stock') {
            document.getElementById('staged-external-form').submit();
        }
    }

    function cancelStagedSelection() {
        stagedMode = null;
        document.getElementById('staged-preview-panel').classList.add('hidden');
        const fileInput = document.getElementById('section-file-input');
        if (fileInput) fileInput.value = '';
    }

    async function runSectionStockSearch() {
        const input = document.getElementById('stock-search-input');
        const btn = document.getElementById('stock-search-btn');
        const statusEl = document.getElementById('stock-search-status');
        const gridEl = document.getElementById('stock-search-results');

        const query = (input.value || '').trim();
        btn.disabled = true;
        btn.textContent = 'Searching...';
        statusEl.textContent = 'Searching for relevant licensed photographs...';
        statusEl.classList.remove('hidden');
        gridEl.innerHTML = '';

        try {
            const url = new URL(@json(route('websites.sections.images.search', [$website, $section])));
            if (query) url.searchParams.set('query', query);
            url.searchParams.set('target_key', @json($activeTargetKey));

            const resp = await fetch(url.toString(), {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
            });
            const data = await resp.json();

            if (!data.success || !Array.isArray(data.images) || data.images.length === 0) {
                statusEl.textContent = (data.error || 'No suitably relevant licensed photographs matched.') + ' Upload your own image above instead.';
                return;
            }

            statusEl.textContent = 'Showing ' + data.images.length + ' relevant result(s) for "' + data.query + '". Click Preview & Select to review before saving.';

            data.images.forEach((item) => {
                const card = document.createElement('div');
                card.className = 'overflow-hidden rounded-xl border border-slate-200 bg-white flex flex-col';

                const img = document.createElement('img');
                img.src = item.thumbnail_url || item.image_url;
                img.alt = item.alt_text || '';
                img.className = 'aspect-[4/3] w-full object-cover object-center bg-slate-100';
                card.appendChild(img);

                const body = document.createElement('div');
                body.className = 'p-2.5 space-y-1.5 flex-1 flex flex-col justify-between';

                const meta = document.createElement('div');
                const lic = document.createElement('span');
                lic.className = 'inline-block rounded bg-indigo-50 px-1.5 py-0.5 text-[10px] font-semibold text-indigo-700';
                lic.textContent = item.license || 'Stock';
                meta.appendChild(lic);

                const txt = document.createElement('p');
                txt.className = 'mt-1 line-clamp-2 text-[11px] text-slate-700';
                txt.textContent = item.alt_text || item.attribution_text || '';
                meta.appendChild(txt);
                body.appendChild(meta);

                const selectBtn = document.createElement('button');
                selectBtn.type = 'button';
                selectBtn.className = 'w-full rounded-lg bg-indigo-600 px-2.5 py-1.5 text-[11px] font-semibold text-white hover:bg-indigo-700 cursor-pointer';
                selectBtn.textContent = 'Preview & Select';
                selectBtn.addEventListener('click', () => stageStockResult(item, data.query));
                body.appendChild(selectBtn);

                card.appendChild(body);
                gridEl.appendChild(card);
            });
        } catch (err) {
            statusEl.textContent = 'Unable to search stock images right now. You can upload your own photograph above.';
        } finally {
            btn.disabled = false;
            btn.textContent = 'Search Relevant Photos';
        }
    }

    // Interactive Crop / Drag / Focal-Point Editor State
    let editorFocalMode = false;
    let isDraggingCrop = false;
    let dragStartX = 0;
    let dragStartY = 0;
    let startOffsetX = 0;
    let startOffsetY = 0;

    function syncCropPreview() {
        const img = document.getElementById('crop-stage-img');
        const zoomEl = document.getElementById('edit-zoom-range');
        const offXEl = document.getElementById('edit-offset-x');
        const offYEl = document.getElementById('edit-offset-y');
        const focXEl = document.getElementById('edit-focal-x');
        const focYEl = document.getElementById('edit-focal-y');
        const rotEl = document.getElementById('edit-rotation');
        const marker = document.getElementById('crop-focal-marker');
        if (!img || !zoomEl || !offXEl || !offYEl || !focXEl || !focYEl || !rotEl) return;

        const zoom = parseFloat(zoomEl.value || '1');
        const offX = parseFloat(offXEl.value || '0');
        const offY = parseFloat(offYEl.value || '0');
        const focX = parseFloat(focXEl.value || '50');
        const focY = parseFloat(focYEl.value || '50');
        const rot = parseInt(rotEl.value || '0', 10);

        document.getElementById('zoom-readout').textContent = zoom.toFixed(2) + 'x';
        document.getElementById('focal-readout').textContent = Math.round(focX) + '%, ' + Math.round(focY) + '%';

        img.style.objectPosition = focX + '% ' + focY + '%';
        img.style.transform = `scale(${zoom}) translate(${offX * 35}%, ${offY * 35}%) rotate(${rot}deg)`;

        if (marker) {
            marker.style.left = focX + '%';
            marker.style.top = focY + '%';
        }
    }

    function updateEditorAspect(ratio) {
        const viewport = document.getElementById('crop-stage-viewport');
        if (!viewport) return;
        const map = { '16:9': '16/9', '4:3': '4/3', '1:1': '1/1', '3:2': '3/2', 'custom': '4/3' };
        viewport.style.aspectRatio = map[ratio] || '4/3';
    }

    function rotateEditorImage(delta) {
        const rotEl = document.getElementById('edit-rotation');
        if (!rotEl) return;
        let next = (parseInt(rotEl.value || '0', 10) + delta) % 360;
        if (next < 0) next += 360;
        rotEl.value = next;
        syncCropPreview();
    }

    function toggleFocalPickMode() {
        editorFocalMode = !editorFocalMode;
        const btn = document.getElementById('focal-pick-toggle');
        const viewport = document.getElementById('crop-stage-viewport');
        if (btn) {
            btn.className = editorFocalMode
                ? 'rounded-lg border border-indigo-500 bg-indigo-600 px-3 py-1.5 text-xs font-semibold text-white cursor-pointer'
                : 'rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50 cursor-pointer';
            btn.textContent = editorFocalMode ? 'Click Image to Set Focal Point' : 'Pick Focal Point';
        }
        if (viewport) {
            viewport.classList.toggle('cursor-crosshair', editorFocalMode);
            viewport.classList.toggle('cursor-grab', !editorFocalMode);
        }
    }

    function setEditorPreviewMode(mode) {
        const shell = document.getElementById('crop-stage-shell');
        const desktopBtn = document.getElementById('editor-mode-desktop');
        const mobileBtn = document.getElementById('editor-mode-mobile');
        if (!shell || !desktopBtn || !mobileBtn) return;

        if (mode === 'mobile') {
            shell.className = 'w-[340px] max-w-full transition-all duration-200';
            mobileBtn.className = 'rounded-lg border border-indigo-300 bg-indigo-50 px-3 py-1.5 text-xs font-semibold text-indigo-700 cursor-pointer';
            desktopBtn.className = 'rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50 cursor-pointer';
        } else {
            shell.className = 'w-full max-w-2xl transition-all duration-200';
            desktopBtn.className = 'rounded-lg border border-indigo-300 bg-indigo-50 px-3 py-1.5 text-xs font-semibold text-indigo-700 cursor-pointer';
            mobileBtn.className = 'rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50 cursor-pointer';
        }
    }

    (function initCropStage() {
        const viewport = document.getElementById('crop-stage-viewport');
        if (!viewport) return;

        const updateFocalFromEvent = (clientX, clientY) => {
            const rect = viewport.getBoundingClientRect();
            const fx = Math.max(0, Math.min(100, ((clientX - rect.left) / Math.max(1, rect.width)) * 100));
            const fy = Math.max(0, Math.min(100, ((clientY - rect.top) / Math.max(1, rect.height)) * 100));
            document.getElementById('edit-focal-x').value = Math.round(fx);
            document.getElementById('edit-focal-y').value = Math.round(fy);
            syncCropPreview();
        };

        viewport.addEventListener('pointerdown', (e) => {
            if (editorFocalMode || e.shiftKey) {
                updateFocalFromEvent(e.clientX, e.clientY);
                if (editorFocalMode) toggleFocalPickMode();
                return;
            }
            isDraggingCrop = true;
            dragStartX = e.clientX;
            dragStartY = e.clientY;
            startOffsetX = parseFloat(document.getElementById('edit-offset-x').value || '0');
            startOffsetY = parseFloat(document.getElementById('edit-offset-y').value || '0');
            viewport.setPointerCapture(e.pointerId);
        });

        viewport.addEventListener('pointermove', (e) => {
            if (!isDraggingCrop) return;
            const rect = viewport.getBoundingClientRect();
            const dx = (e.clientX - dragStartX) / Math.max(1, rect.width);
            const dy = (e.clientY - dragStartY) / Math.max(1, rect.height);
            document.getElementById('edit-offset-x').value = Math.max(-1, Math.min(1, startOffsetX + dx * 1.5)).toFixed(4);
            document.getElementById('edit-offset-y').value = Math.max(-1, Math.min(1, startOffsetY + dy * 1.5)).toFixed(4);
            syncCropPreview();
        });

        const stopDrag = () => { isDraggingCrop = false; };
        viewport.addEventListener('pointerup', stopDrag);
        viewport.addEventListener('pointercancel', stopDrag);
    })();
</script>
@endpush
