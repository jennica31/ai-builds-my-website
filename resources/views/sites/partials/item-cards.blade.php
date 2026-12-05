{{-- Reusable Consistent Item / Menu / Service / Course Card Grid Partial --}}
@php
    $hasCategories = $section->section_type === 'menu' && collect($items)->pluck('tag')->filter()->isNotEmpty();
@endphp

@if ($hasCategories)
    @php
        $groupedMenu = collect($items)->groupBy(fn ($item) => trim((string) ($item['tag'] ?? '')) ?: 'Specialties');
    @endphp
    <div class="space-y-10">
        @foreach ($groupedMenu as $categoryName => $categoryItems)
            <div class="space-y-4">
                <div class="flex items-center justify-between border-b pb-2.5" style="border-color: color-mix(in srgb, {{ $primary }} 18%, #e2e8f0);">
                    <h3 class="text-xl font-bold tracking-tight" style="color: {{ $primary }};">
                        {{ $categoryName }}
                    </h3>
                    <span class="rounded-full px-3 py-0.5 text-xs font-semibold"
                          style="background-color: color-mix(in srgb, {{ $primary }} 10%, #ffffff); color: {{ $primary }};">
                        {{ $categoryItems->count() }} {{ \Illuminate\Support\Str::plural('item', $categoryItems->count()) }}
                    </span>
                </div>
                <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($categoryItems as $item)
                        @php
                            $itemTitle = (string) ($item['title'] ?? '');
                            $itemSlug = \Illuminate\Support\Str::slug($itemTitle);
                            $itemRemoved = ! empty($removedItems[$itemSlug]);
                            $fallbackItem = ! $itemRemoved ? ($stockItems[$itemSlug] ?? null) : null;
                            $fallbackSrc = $fallbackItem !== null ? $resolveMediaSrc($fallbackItem) : null;
                            $dishImageUrl = (! $itemRemoved && $fallbackSrc === null) ? $resolveMenuDishImage($itemTitle) : null;
                            $itemAspectClass = $resolveMediaAspectClass($fallbackItem, $section->section_type);
                            $itemImgStyle = $resolveMediaImageStyle($fallbackItem);
                        @endphp
                        <article class="group overflow-hidden {{ $radiusClass }} {{ $cardSurfaceClass }} transition duration-200 hover:-translate-y-0.5 hover:shadow-md flex flex-col">
                            @if ($fallbackSrc)
                                <div class="relative {{ $itemAspectClass }} w-full overflow-hidden bg-stone-100">
                                    <img src="{{ $fallbackSrc }}"
                                         alt="{{ $fallbackItem->alt_text ?: $item['title'] }}"
                                         style="{{ $itemImgStyle }}"
                                         loading="lazy"
                                         class="h-full w-full object-cover transition-transform duration-300 group-hover:scale-105">
                                    @if ($fallbackItem->is_illustrative_stock)
                                        <span class="absolute bottom-2 left-2 rounded bg-slate-900/75 px-2 py-0.5 text-[10px] font-medium text-white">
                                            Illustrative
                                        </span>
                                    @endif
                                </div>
                            @elseif ($dishImageUrl)
                                <div class="{{ $itemAspectClass }} w-full overflow-hidden bg-stone-100">
                                    <img src="{{ $dishImageUrl }}"
                                         alt="{{ $item['title'] }}"
                                         loading="lazy"
                                         class="h-full w-full object-cover object-center transition-transform duration-300 group-hover:scale-105">
                                </div>
                            @else
                                <div class="{{ $itemAspectClass }} w-full flex flex-col items-center justify-center border-b px-4 text-center"
                                     style="background: linear-gradient(135deg, {{ $bgColor }}, {{ $surfaceColor }}); border-color: color-mix(in srgb, {{ $primary }} 12%, #e2e8f0);">
                                    <span class="inline-flex h-12 w-12 items-center justify-center rounded-2xl text-base font-bold text-white shadow-xs"
                                          style="background-color: {{ $accent }};">
                                        {{ strtoupper(substr((string) ($item['title'] ?? 'D'), 0, 1)) }}
                                    </span>
                                    <p class="mt-2.5 text-xs font-semibold uppercase tracking-wider" style="color: {{ $mutedColor }};">{{ $categoryName }}</p>
                                    <p class="mt-0.5 text-[11px]" style="color: {{ $mutedColor }};">{{ $section->section_type === 'menu' ? 'Dish photo not uploaded' : 'Image not uploaded' }}</p>
                                </div>
                            @endif

                            <div class="p-5 flex-1 flex flex-col justify-between gap-2">
                                <div class="flex items-start justify-between gap-3">
                                    <h4 class="text-base font-bold leading-snug" style="color: {{ $textColor }};">{{ $item['title'] }}</h4>
                                    @if (!empty($item['price']))
                                        <span class="shrink-0 {{ $btnRadiusClass }} px-2.5 py-1 text-xs font-bold text-white shadow-xs"
                                              style="background-color: {{ $primary }};">
                                            {{ $item['price'] }}
                                        </span>
                                    @endif
                                </div>
                                @if (!empty($item['description']))
                                    <p class="text-sm leading-relaxed" style="color: {{ $mutedColor }};">{{ $item['description'] }}</p>
                                @endif
                            </div>
                        </article>
                    @endforeach
                </div>
            </div>
        @endforeach
    </div>
@else
    @php
        $ungroupedCards = [];
        $anyUngroupedMedia = false;
        foreach ($items as $item) {
            $itemTitle = (string) ($item['title'] ?? '');
            $itemSlug = \Illuminate\Support\Str::slug($itemTitle);
            $itemRemoved = ! empty($removedItems[$itemSlug]);
            $fallbackItem = ! $itemRemoved ? ($stockItems[$itemSlug] ?? null) : null;
            $fallbackSrc = $fallbackItem !== null ? $resolveMediaSrc($fallbackItem) : null;
            $dishImageUrl = (! $itemRemoved && $fallbackSrc === null && $section->section_type === 'menu')
                ? $resolveMenuDishImage($itemTitle)
                : null;
            if ($dishImageUrl || $fallbackSrc) {
                $anyUngroupedMedia = true;
            }
            $allowFallback = $fallbackSrc !== null;
            $itemAspectClass = $resolveMediaAspectClass($fallbackItem, $section->section_type);
            $itemImgStyle = $resolveMediaImageStyle($fallbackItem);
            $ungroupedCards[] = compact('item', 'itemTitle', 'dishImageUrl', 'fallbackItem', 'allowFallback', 'fallbackSrc', 'itemAspectClass', 'itemImgStyle');
        }
    @endphp
    <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
        @foreach ($ungroupedCards as $card)
            @php
                $item = $card['item'];
                $itemTitle = $card['itemTitle'];
                $dishImageUrl = $card['dishImageUrl'];
                $fallbackItem = $card['fallbackItem'];
                $allowFallback = $card['allowFallback'];
                $fallbackSrc = $card['fallbackSrc'];
                $itemAspectClass = $card['itemAspectClass'];
                $itemImgStyle = $card['itemImgStyle'];
            @endphp
            <article class="group overflow-hidden {{ $radiusClass }} {{ $cardSurfaceClass }} transition duration-200 hover:-translate-y-0.5 hover:shadow-md flex flex-col h-full">
                @if ($dishImageUrl)
                    <div class="{{ $itemAspectClass }} w-full overflow-hidden bg-slate-100">
                        <img src="{{ $dishImageUrl }}"
                             alt="{{ $item['title'] }}"
                             loading="lazy"
                             class="h-full w-full object-cover object-center transition-transform duration-300 group-hover:scale-105">
                    </div>
                @elseif ($allowFallback && $fallbackSrc)
                    <div class="relative {{ $itemAspectClass }} w-full overflow-hidden bg-slate-100">
                        <img src="{{ $fallbackSrc }}"
                             alt="{{ $fallbackItem->alt_text ?: $item['title'] }}"
                             style="{{ $itemImgStyle }}"
                             loading="lazy"
                             class="h-full w-full object-cover transition-transform duration-300 group-hover:scale-105">
                        @if ($fallbackItem->is_illustrative_stock)
                            <span class="absolute bottom-2 left-2 rounded bg-slate-900/75 px-2 py-0.5 text-[10px] font-medium text-white">
                                Illustrative
                            </span>
                        @endif
                    </div>
                @elseif ($anyUngroupedMedia)
                    <div class="{{ $itemAspectClass }} w-full flex flex-col items-center justify-center border-b px-4 text-center"
                         style="background: linear-gradient(135deg, {{ $bgColor }}, {{ $surfaceColor }}); border-color: color-mix(in srgb, {{ $primary }} 12%, #e2e8f0);">
                        <span class="inline-flex h-12 w-12 items-center justify-center rounded-2xl text-base font-bold text-white shadow-xs"
                              style="background-color: {{ $accent }};">
                            {{ strtoupper(substr((string) ($item['title'] ?? 'S'), 0, 1)) }}
                        </span>
                        <p class="mt-2.5 text-xs font-semibold uppercase tracking-wider" style="color: {{ $mutedColor }};">{{ $item['tag'] ?? $section->heading }}</p>
                        <p class="mt-0.5 text-[11px]" style="color: {{ $mutedColor }};">Image not uploaded</p>
                    </div>
                @endif
                <div class="p-5 flex-1 flex flex-col justify-between gap-3">
                    <div>
                        <div class="flex items-start justify-between gap-2">
                            <h3 class="text-base font-bold leading-snug" style="color: {{ $textColor }};">{{ $item['title'] }}</h3>
                            @if (!empty($item['price']))
                                <span class="shrink-0 {{ $btnRadiusClass }} px-2.5 py-0.5 text-xs font-bold text-white"
                                      style="background-color: {{ $primary }};">
                                    {{ $item['price'] }}
                                </span>
                            @endif
                        </div>
                        @if (!empty($item['tag']))
                            <span class="mt-1.5 inline-block rounded px-2 py-0.5 text-[11px] font-medium"
                                  style="background-color: color-mix(in srgb, {{ $accent }} 12%, #ffffff); color: {{ $primary }};">
                                {{ $item['tag'] }}
                            </span>
                        @endif
                        @if (!empty($item['description']))
                            <p class="mt-2 text-sm leading-relaxed" style="color: {{ $mutedColor }};">{{ $item['description'] }}</p>
                        @endif
                    </div>
                </div>
            </article>
        @endforeach
    </div>
@endif
