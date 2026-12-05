<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="scroll-smooth">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $website->title }}</title>
    @if ($website->meta_description)
        <meta name="description" content="{{ $website->meta_description }}">
    @endif
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
@php
    $t = $theme ?? ($website->theme_config ?? []);
    $primary = $t['primary_color'] ?? '#4F46E5';
    $secondary = $t['secondary_color'] ?? '#1E1B4B';
    $accent = $t['accent_color'] ?? '#0EA5E9';
    $bgColor = $t['background_color'] ?? match ($t['surface_style'] ?? 'light') {
        'warm' => '#FAF7F2',
        'slate' => '#F1F5F9',
        default => '#F8FAFC',
    };
    $surfaceColor = $t['surface_color'] ?? '#FFFFFF';
    $textColor = $t['text_color'] ?? '#0F172A';
    $mutedColor = $t['muted_text_color'] ?? '#475569';
    $radiusClass = $t['border_radius'] ?? 'rounded-2xl';
    $btnRadiusClass = ($t['button_style'] ?? 'rounded') === 'pill' ? 'rounded-full' : 'rounded-xl';
    $cardSurfaceClass = match ($t['card_style'] ?? 'elevated') {
        'outlined' => 'bg-white border-2 border-slate-200 shadow-none hover:border-slate-300',
        'soft' => 'bg-white/95 border border-stone-200/70 shadow-xs',
        default => 'bg-white border border-stone-200/90 shadow-xs',
    };
    $fontClass = ($t['font_family'] ?? 'sans') === 'serif' ? 'font-serif' : 'font-sans';

    $navSections = $sections->where('section_type', '!=', 'footer');
    $ownerUploads = $approvedImages->filter(fn ($f) => ($f->file_category ?? '') !== 'pdf_extracted_image');
    $hasOwnerUploads = $ownerUploads->isNotEmpty();

    $resolveImgUrl = function (int $fileId, ?\App\Models\WebsiteMedia $media = null) use ($website, $isPreview): string {
        $params = [];
        if ($media && $media->edited_file_path) {
            $params['media'] = $media->id;
            $params['v'] = optional($media->updated_at)->timestamp ?? time();
        }
        return $isPreview
            ? route('businesses.files.preview', array_merge([$website->business, $fileId], $params))
            : route('sites.media', array_merge([$website->slug, $fileId], $params));
    };

    $resolveMediaSrc = function ($media) use ($resolveImgUrl): ?string {
        if (! $media) {
            return null;
        }
        if (! empty($media->business_file_id)) {
            return $resolveImgUrl((int) $media->business_file_id, $media);
        }
        return ! empty($media->image_url) ? (string) $media->image_url : null;
    };

    $resolveMediaAspectClass = function (?\App\Models\WebsiteMedia $media, string $sectionType): string {
        $ratio = data_get($media?->edit_settings, 'aspect_ratio')
            ?: match ($sectionType) {
                'hero' => '16:9',
                'about', 'services', 'gallery' => '4:3',
                'menu', 'products', 'team' => '1:1',
                default => '4:3',
            };

        return match ($ratio) {
            '16:9' => 'aspect-video',
            '1:1' => 'aspect-square',
            '3:2' => 'aspect-[3/2]',
            default => 'aspect-[4/3]',
        };
    };

    $resolveMediaImageStyle = function (?\App\Models\WebsiteMedia $media): string {
        $settings = is_array($media?->edit_settings) ? $media->edit_settings : [];
        $fx = max(0, min(100, (int) ($settings['focal_x'] ?? 50)));
        $fy = max(0, min(100, (int) ($settings['focal_y'] ?? 50)));
        $style = "object-position: {$fx}% {$fy}%;";

        // For external stock/official URLs without a server-side GD file, apply subtle zoom/rotation safely
        if ($media && empty($media->edited_file_path) && empty($media->business_file_id) && $settings !== []) {
            $zoom = max(1.0, min(3.0, (float) ($settings['zoom'] ?? 1.0)));
            $rot = (int) ($settings['rotation'] ?? 0);
            if ($zoom > 1.0 || $rot !== 0) {
                $style .= " transform: scale({$zoom}) rotate({$rot}deg);";
            }
        }

        return $style;
    };

    $isMenuOrTextGraphic = fn ($file) => $file
        && (
            $file->file_category === 'price_list'
            || data_get($file->ai_observations, 'suggested_usage') === 'menu'
            || ! empty(data_get($file->ai_observations, 'visible_text'))
        );

    $resolveMenuDishImage = function (string $title): ?string {
        $slug = \Illuminate\Support\Str::slug($title);
        if ($slug === '') {
            return null;
        }
        foreach (['jpg', 'jpeg', 'png', 'webp'] as $ext) {
            $relative = "images/menu/{$slug}.{$ext}";
            if (is_file(public_path($relative))) {
                return asset($relative);
            }
        }
        return null;
    };

    $stockSections = $stockMedia['sections'] ?? [];
    $stockGallery = $stockMedia['gallery'] ?? [];
    $stockItems = $stockMedia['items'] ?? [];
    $removedSections = $stockMedia['removed_sections'] ?? [];
    $removedGallery = (bool) ($stockMedia['removed_gallery'] ?? false);
    $removedItems = $stockMedia['removed_items'] ?? [];
    $stockAttributions = $stockMedia['attributions'] ?? [];
@endphp
<body class="min-h-screen {{ $fontClass }} antialiased"
      style="background-color: {{ $bgColor }}; color: {{ $textColor }}; --site-primary: {{ $primary }}; --site-secondary: {{ $secondary }}; --site-accent: {{ $accent }}; --site-bg: {{ $bgColor }}; --site-surface: {{ $surfaceColor }};">
    @if ($isPreview)
        <div class="bg-slate-900 text-white text-center text-xs py-1.5 px-4">
            Draft Preview Mode &mdash; Not publicly visible until published
        </div>
    @endif

    @include('sites.partials.header')

    <main id="top">
        @foreach ($sections as $section)
            @php
                $c = $section->content_json ?? [];
                $items = $c['items'] ?? [];
                $contact = $c['contact'] ?? [];
                $imageIds = $c['image_ids'] ?? [];
                $sectionImages = collect($imageIds)->map(fn ($id) => $approvedImages->get($id))->filter()->values();
            @endphp

            @if ($section->section_type === 'hero')
                @include('sites.partials.hero')
            @elseif ($section->section_type === 'footer')
                @include('sites.partials.footer')
            @else
                <section id="{{ $section->section_key }}"
                         class="py-14 sm:py-16 border-b"
                         style="border-color: color-mix(in srgb, {{ $primary }} 10%, #e2e8f0);">
                    <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8 space-y-8">
                        @if ($section->section_type === 'about')
                            @include('sites.partials.about')
                        @else
                            @php
                                $customSecRemoved = ! empty($removedSections[$section->section_key]);
                                $customSecMedia = ! $customSecRemoved ? ($stockSections[$section->section_key] ?? null) : null;
                                $customSecImg = $sectionImages->first() ?? ($customSecMedia && $customSecMedia->business_file_id ? $approvedImages->get($customSecMedia->business_file_id) : null);
                                $customSecUrl = $customSecImg ? $resolveImgUrl($customSecImg->id, $customSecMedia) : ($customSecMedia ? $resolveMediaSrc($customSecMedia) : null);
                            @endphp
                            @if ($section->section_type !== 'gallery' && $customSecUrl && ! $customSecRemoved)
                                <div class="grid gap-8 lg:grid-cols-12 lg:items-center">
                                    <div class="lg:col-span-7 space-y-2">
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
                                        <figure class="overflow-hidden {{ $radiusClass }} {{ $cardSurfaceClass }}">
                                            <div class="overflow-hidden {{ $resolveMediaAspectClass($customSecMedia, $section->section_type) }} w-full">
                                                <img src="{{ $customSecUrl }}"
                                                     alt="{{ $customSecMedia?->alt_text ?: $section->heading }}"
                                                     style="{{ $resolveMediaImageStyle($customSecMedia) }}"
                                                     loading="lazy"
                                                     class="h-full w-full object-cover">
                                            </div>
                                            @if ($customSecMedia && $customSecMedia->is_illustrative_stock)
                                                <figcaption class="border-t border-stone-100 bg-stone-50 px-3 py-1.5 text-[11px] text-stone-500">
                                                    Illustrative image ({{ $customSecMedia->license ?: 'Stock' }})
                                                </figcaption>
                                            @endif
                                        </figure>
                                    </div>
                                </div>
                            @else
                                <div class="max-w-3xl space-y-2">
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
                        @endif

                        @if (!empty($items))
                            @include('sites.partials.item-cards')
                        @endif

                        @if ($section->section_type === 'gallery' || ($section->section_type !== 'about' && $sectionImages->count() > 1))
                            @include('sites.partials.gallery')
                        @endif

                        @if ($section->section_type === 'contact' || collect($contact)->filter()->isNotEmpty())
                            @include('sites.partials.contact')
                        @endif
                    </div>
                </section>
            @endif
        @endforeach
    </main>

    <script>
        function toggleMobileSiteNav() {
            const drawer = document.getElementById('mobile-site-nav');
            const btn = document.getElementById('site-mobile-toggle');
            if (!drawer || !btn) return;
            const willOpen = drawer.classList.contains('hidden');
            drawer.classList.toggle('hidden', !willOpen);
            btn.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
        }

        function closeMobileSiteNav() {
            const drawer = document.getElementById('mobile-site-nav');
            const btn = document.getElementById('site-mobile-toggle');
            if (drawer) drawer.classList.add('hidden');
            if (btn) btn.setAttribute('aria-expanded', 'false');
        }

        (function () {
            const headerInner = document.getElementById('site-header-inner');
            const brand = document.getElementById('site-brand');
            const desktopNav = document.getElementById('site-desktop-nav');
            const toggleBtn = document.getElementById('site-mobile-toggle');
            if (!headerInner || !brand || !desktopNav || !toggleBtn) return;

            const syncNavLayout = () => {
                desktopNav.classList.remove('hidden', 'lg:flex');
                desktopNav.classList.add('flex');
                toggleBtn.classList.add('hidden');
                toggleBtn.classList.remove('inline-flex', 'lg:hidden');

                const available = headerInner.clientWidth - brand.offsetWidth - 64;
                const needed = desktopNav.scrollWidth;
                const fits = headerInner.clientWidth >= 960 && needed <= available;

                if (fits) {
                    desktopNav.classList.remove('hidden');
                    desktopNav.classList.add('flex');
                    toggleBtn.classList.add('hidden');
                    toggleBtn.classList.remove('inline-flex');
                    closeMobileSiteNav();
                } else {
                    desktopNav.classList.add('hidden');
                    desktopNav.classList.remove('flex');
                    toggleBtn.classList.remove('hidden');
                    toggleBtn.classList.add('inline-flex');
                }
            };

            syncNavLayout();
            if (typeof ResizeObserver !== 'undefined') {
                new ResizeObserver(syncNavLayout).observe(headerInner);
            }
            window.addEventListener('resize', syncNavLayout);
        })();
    </script>
</body>
</html>
