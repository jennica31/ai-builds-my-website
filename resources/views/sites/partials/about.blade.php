{{-- About / Story Split Layout Partial --}}
@php
    $aboutRemoved = ! empty($removedSections[$section->section_key] ?? $removedSections['about'] ?? false);
    $aboutMedia = ! $aboutRemoved ? ($stockSections[$section->section_key] ?? $stockSections['about'] ?? null) : null;
    $aboutUploaded = ! $aboutRemoved
        ? ($sectionImages->first()
            ?? ($aboutMedia && $aboutMedia->business_file_id ? $approvedImages->get($aboutMedia->business_file_id) : null)
            ?? ($aboutMedia === null && $ownerUploads->count() >= 2 ? $ownerUploads->values()->get(1) : null))
        : null;
    $aboutFallback = (! $aboutRemoved && $aboutUploaded === null) ? $aboutMedia : null;
    $aboutFallbackSrc = $aboutFallback ? $resolveMediaSrc($aboutFallback) : null;
@endphp

@if ($aboutUploaded || ($aboutFallback && $aboutFallbackSrc))
    <div class="grid gap-8 lg:grid-cols-12 lg:items-center">
        <div class="lg:col-span-7 space-y-2.5">
            @if (!empty($c['eyebrow']))
                <p class="text-xs font-bold uppercase tracking-wider" style="color: {{ $primary }};">{{ $c['eyebrow'] }}</p>
            @endif
            <h2 class="text-3xl font-bold tracking-tight" style="color: {{ $textColor }};">{{ $section->heading }}</h2>
            @if (!empty($c['subheading']))
                <p class="text-base" style="color: {{ $mutedColor }};">{{ $c['subheading'] }}</p>
            @endif
            @if (!empty($c['body']))
                <p class="pt-2 text-base leading-relaxed whitespace-pre-line" style="color: {{ $textColor }};">{{ $c['body'] }}</p>
            @endif
        </div>
        <div class="lg:col-span-5">
            @php
                $aboutAspectClass = $resolveMediaAspectClass($aboutMedia, 'about');
                $aboutImgStyle = $resolveMediaImageStyle($aboutMedia);
            @endphp
            @if ($aboutUploaded)
                <div class="overflow-hidden {{ $radiusClass }} border border-stone-200 bg-white shadow-sm {{ $aboutAspectClass }}">
                    <img src="{{ $resolveImgUrl($aboutUploaded->id, $aboutMedia) }}"
                         alt="{{ $aboutMedia?->alt_text ?: $aboutUploaded->original_filename }}"
                         style="{{ $aboutImgStyle }}"
                         class="h-full w-full object-cover">
                </div>
            @elseif ($aboutFallback && $aboutFallbackSrc)
                <figure class="overflow-hidden {{ $radiusClass }} border border-stone-200 bg-white shadow-sm">
                    <div class="overflow-hidden {{ $aboutAspectClass }} w-full">
                        <img src="{{ $aboutFallbackSrc }}"
                             alt="{{ $aboutFallback->alt_text ?: $section->heading }}"
                             style="{{ $aboutImgStyle }}"
                             loading="lazy"
                             class="h-full w-full object-cover">
                    </div>
                    @if ($aboutFallback->is_illustrative_stock)
                        <figcaption class="border-t border-stone-100 bg-stone-50 px-3 py-1.5 text-[11px] text-stone-500">
                            Illustrative image ({{ $aboutFallback->license ?: 'Stock' }})
                        </figcaption>
                    @endif
                </figure>
            @endif
        </div>
    </div>
@else
    <div class="max-w-3xl space-y-2.5">
        @if (!empty($c['eyebrow']))
            <p class="text-xs font-bold uppercase tracking-wider" style="color: {{ $primary }};">{{ $c['eyebrow'] }}</p>
        @endif
        <h2 class="text-3xl font-bold tracking-tight" style="color: {{ $textColor }};">{{ $section->heading }}</h2>
        @if (!empty($c['subheading']))
            <p class="text-base" style="color: {{ $mutedColor }};">{{ $c['subheading'] }}</p>
        @endif
        @if (!empty($c['body']))
            <p class="pt-2 text-base leading-relaxed whitespace-pre-line" style="color: {{ $textColor }};">{{ $c['body'] }}</p>
        @endif
    </div>
@endif
