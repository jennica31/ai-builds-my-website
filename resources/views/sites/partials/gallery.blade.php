{{-- Gallery Section Partial --}}
@php
    $gallerySet = $sectionImages->isNotEmpty()
        ? $sectionImages
        : ($stockGallery === [] && ! $removedGallery ? $ownerUploads->values() : collect());
@endphp

@if ($removedGallery && $sectionImages->isEmpty())
    <div class="{{ $radiusClass }} border border-dashed border-slate-300 bg-white/70 p-8 text-center text-sm" style="color: {{ $mutedColor }};">
        Business photos can be uploaded or managed from the Website Builder.
    </div>
@elseif ($stockGallery !== [] && $section->section_type === 'gallery')
    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        @foreach ($stockGallery as $gMedia)
            @php
                $gFile = $gMedia->business_file_id ? $approvedImages->get($gMedia->business_file_id) : null;
                $gSrc = $resolveMediaSrc($gMedia);
            @endphp
            @if ($gSrc)
                <figure class="overflow-hidden {{ $radiusClass }} {{ $cardSurfaceClass }}">
                    @if ($gFile && empty($gMedia->edited_file_path) && empty($gMedia->edit_settings) && $isMenuOrTextGraphic($gFile))
                        <div class="p-2" style="background-color: {{ $bgColor }};">
                            <img src="{{ $gSrc }}"
                                 alt="{{ $gMedia->alt_text ?: $gFile->original_filename }}"
                                 class="w-full h-auto max-h-72 object-contain mx-auto rounded-xl">
                        </div>
                    @else
                        <div class="overflow-hidden {{ $resolveMediaAspectClass($gMedia, 'gallery') }} w-full">
                            <img src="{{ $gSrc }}"
                                 alt="{{ $gMedia->alt_text ?: $website->business->name }}"
                                 style="{{ $resolveMediaImageStyle($gMedia) }}"
                                 loading="lazy"
                                 class="h-full w-full object-cover">
                        </div>
                    @endif
                    @if ($gMedia->is_illustrative_stock)
                        <figcaption class="border-t border-stone-100 bg-stone-50 px-3 py-1.5 text-[11px] text-stone-500">
                            Illustrative image ({{ $gMedia->license ?: 'Stock' }})
                        </figcaption>
                    @endif
                </figure>
            @endif
        @endforeach
    </div>
@elseif ($gallerySet->isNotEmpty())
    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        @foreach ($gallerySet as $img)
            <div class="overflow-hidden {{ $radiusClass }} {{ $cardSurfaceClass }}">
                @if ($isMenuOrTextGraphic($img))
                    <div class="p-2" style="background-color: {{ $bgColor }};">
                        <img src="{{ $resolveImgUrl($img->id) }}"
                             alt="{{ $img->original_filename }}"
                             class="w-full h-auto max-h-72 object-contain mx-auto rounded-xl">
                    </div>
                @else
                    <img src="{{ $resolveImgUrl($img->id) }}"
                         alt="{{ $img->original_filename }}"
                         class="aspect-[4/3] w-full object-cover object-center">
                @endif
            </div>
        @endforeach
    </div>
@elseif ($section->section_type === 'gallery')
    <div class="{{ $radiusClass }} border border-dashed border-slate-300 bg-white/70 p-8 text-center text-sm" style="color: {{ $mutedColor }};">
        Business photos can be uploaded and approved from the owner dashboard.
    </div>
@endif
