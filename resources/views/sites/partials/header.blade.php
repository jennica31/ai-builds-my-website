{{-- Navigation Header Partial --}}
<header id="site-header"
        class="sticky top-0 z-30 border-b backdrop-blur"
        style="background-color: color-mix(in srgb, {{ $surfaceColor }} 94%, transparent); border-color: color-mix(in srgb, {{ $primary }} 15%, #e2e8f0);">
    <div id="site-header-inner" class="mx-auto flex max-w-6xl items-center justify-between gap-4 px-4 py-3.5 sm:px-6 lg:px-8">
        <a href="#top" id="site-brand" class="flex items-center gap-2.5 shrink-0 min-w-0">
            <span class="inline-flex h-9 w-9 shrink-0 items-center justify-center {{ $btnRadiusClass }} text-xs font-bold text-white shadow-xs"
                  style="background-color: {{ $primary }};">
                {{ strtoupper(substr($website->business->name, 0, 2)) }}
            </span>
            <span class="text-base font-bold tracking-tight whitespace-nowrap" style="color: {{ $textColor }};">
                {{ $website->business->name }}
            </span>
        </a>

        <nav id="site-desktop-nav" class="hidden lg:flex items-center gap-5 xl:gap-6 min-w-0">
            @foreach ($navSections as $navSec)
                <a href="#{{ $navSec->section_key }}"
                   class="text-sm font-medium whitespace-nowrap shrink-0 transition-colors hover:opacity-100"
                   style="color: {{ $mutedColor }};">
                    {{ $navSec->heading }}
                </a>
            @endforeach
        </nav>

        <button type="button"
                id="site-mobile-toggle"
                onclick="toggleMobileSiteNav()"
                aria-expanded="false"
                aria-controls="mobile-site-nav"
                aria-label="Toggle Menu"
                class="lg:hidden inline-flex items-center gap-1.5 shrink-0 {{ $btnRadiusClass }} border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50 cursor-pointer">
            <span>Menu</span>
            <svg class="h-4 w-4 text-slate-500" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                <path fill-rule="evenodd" d="M3 5.75A.75.75 0 013.75 5h12.5a.75.75 0 010 1.5H3.75A.75.75 0 013 5.75zm0 4.25a.75.75 0 01.75-.75h12.5a.75.75 0 010 1.5H3.75A.75.75 0 013 10zm0 4.25a.75.75 0 01.75-.75h12.5a.75.75 0 010 1.5H3.75a.75.75 0 01-.75-.75z" clip-rule="evenodd" />
            </svg>
        </button>
    </div>

    <div id="mobile-site-nav" class="hidden border-t border-slate-200 px-4 py-3 space-y-1" style="background-color: {{ $surfaceColor }};">
        @foreach ($navSections as $navSec)
            <a href="#{{ $navSec->section_key }}"
               onclick="closeMobileSiteNav()"
               class="block rounded-lg px-3 py-2 text-sm font-medium transition hover:bg-black/5"
               style="color: {{ $textColor }};">
                {{ $navSec->heading }}
            </a>
        @endforeach
    </div>
</header>
