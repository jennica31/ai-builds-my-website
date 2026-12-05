{{-- Hero Section Partial --}}
@php
    $heroRemoved = ! empty($removedSections[$section->section_key] ?? $removedSections['hero'] ?? false);
    $heroMedia = ! $heroRemoved ? ($stockSections[$section->section_key] ?? $stockSections['hero'] ?? null) : null;
    $heroUploaded = ! $heroRemoved
        ? ($sectionImages->first()
            ?? ($heroMedia && $heroMedia->business_file_id ? $approvedImages->get($heroMedia->business_file_id) : null)
            ?? ($heroMedia === null ? $ownerUploads->first() : null))
        : null;
    $heroFallbackMedia = (! $heroRemoved && $heroUploaded === null) ? $heroMedia : null;
    $heroFallbackSrc = $heroFallbackMedia ? $resolveMediaSrc($heroFallbackMedia) : null;
@endphp
<section id="{{ $section->section_key }}"
         class="border-b py-12 sm:py-20"
         style="background: linear-gradient(135deg, {{ $surfaceColor }} 0%, {{ $bgColor }} 100%); border-color: color-mix(in srgb, {{ $primary }} 12%, #e2e8f0);">
    <div class="mx-auto grid max-w-6xl gap-10 px-4 sm:px-6 lg:grid-cols-12 lg:items-center lg:px-8">
        <div class="lg:col-span-6 space-y-5">
            @if (!empty($c['eyebrow']))
                <span class="inline-block rounded-full px-3.5 py-1 text-xs font-semibold text-white shadow-xs"
                      style="background-color: {{ $primary }};">
                    {{ $c['eyebrow'] }}
                </span>
            @endif
            <h1 class="text-4xl font-bold tracking-tight sm:text-5xl" style="color: {{ $textColor }};">
                {{ $section->heading }}
            </h1>
            @if (!empty($c['subheading']))
                <p class="text-lg leading-relaxed" style="color: {{ $mutedColor }};">{{ $c['subheading'] }}</p>
            @endif
            @if (!empty($c['body']))
                <p class="text-base leading-relaxed whitespace-pre-line" style="color: {{ $mutedColor }};">{{ $c['body'] }}</p>
            @endif
            @if (!empty($c['cta_text']))
                <div class="pt-2 flex flex-wrap items-center gap-3">
                    <a href="#{{ $c['cta_anchor'] ?: 'contact' }}"
                       class="inline-flex items-center {{ $btnRadiusClass }} px-6 py-3 text-sm font-semibold text-white shadow-sm transition hover:opacity-90"
                       style="background-color: {{ $primary }};">
                        {{ $c['cta_text'] }}
                    </a>
                </div>
            @endif
        </div>

        <div class="lg:col-span-6">
            @php
                $heroAspectClass = $resolveMediaAspectClass($heroMedia, 'hero');
                $heroImgStyle = $resolveMediaImageStyle($heroMedia);
                $heroHasServerEdit = ! empty($heroMedia?->edited_file_path) || ! empty($heroMedia?->edit_settings);
            @endphp
            @if ($heroUploaded)
                @if (! $heroHasServerEdit && $isMenuOrTextGraphic($heroUploaded))
                    <div class="{{ $radiusClass }} border p-2 sm:p-3 shadow-md"
                         style="background-color: {{ $bgColor }}; border-color: color-mix(in srgb, {{ $primary }} 18%, #e2e8f0);">
                        <img src="{{ $resolveImgUrl($heroUploaded->id, $heroMedia) }}"
                             alt="{{ $website->business->name }}"
                             class="mx-auto block w-full h-auto max-h-[460px] object-contain rounded-xl">
                    </div>
                @else
                    <div class="overflow-hidden {{ $radiusClass }} border bg-white shadow-md {{ $heroAspectClass }}"
                         style="border-color: color-mix(in srgb, {{ $primary }} 18%, #e2e8f0);">
                        <img src="{{ $resolveImgUrl($heroUploaded->id, $heroMedia) }}"
                             alt="{{ $heroMedia?->alt_text ?: $website->business->name }}"
                             style="{{ $heroImgStyle }}"
                             class="h-full w-full object-cover">
                    </div>
                @endif
            @elseif ($heroFallbackMedia && $heroFallbackSrc)
                <figure class="overflow-hidden {{ $radiusClass }} border bg-white shadow-md"
                        style="border-color: color-mix(in srgb, {{ $primary }} 18%, #e2e8f0);">
                    <div class="overflow-hidden {{ $heroAspectClass }} w-full">
                        <img src="{{ $heroFallbackSrc }}"
                             alt="{{ $heroFallbackMedia->alt_text ?: $website->business->name }}"
                             style="{{ $heroImgStyle }}"
                             class="h-full w-full object-cover">
                    </div>
                    @if ($heroFallbackMedia->is_illustrative_stock)
                        <figcaption class="border-t border-stone-100 bg-stone-50 px-3 py-1.5 text-[11px] text-stone-500">
                            Illustrative image ({{ $heroFallbackMedia->license ?: 'Stock' }}) &mdash; not an actual photo of {{ $website->business->name }}
                        </figcaption>
                    @elseif ($heroFallbackMedia->description)
                        <figcaption class="border-t border-stone-100 bg-stone-50 px-3 py-1.5 text-[11px] text-stone-600">
                            {{ $heroFallbackMedia->attribution_text ?: 'Verified business asset' }}
                        </figcaption>
                    @endif
                </figure>
            @else
                <div class="flex h-72 w-full flex-col items-center justify-center {{ $radiusClass }} border border-slate-200 p-6 text-center"
                     style="background-color: {{ $surfaceColor }};">
                    <span class="inline-flex h-14 w-14 items-center justify-center rounded-2xl text-xl font-bold text-white shadow-xs"
                          style="background-color: {{ $accent }};">
                        {{ strtoupper(substr($website->business->name, 0, 1)) }}
                    </span>
                    <p class="mt-4 text-sm font-semibold" style="color: {{ $textColor }};">{{ $website->business->name }}</p>
                    <p class="mt-1 text-xs" style="color: {{ $mutedColor }};">{{ $website->business->city }}</p>
                </div>
            @endif
        </div>
    </div>
</section>
