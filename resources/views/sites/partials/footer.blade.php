{{-- Footer Partial --}}
<footer id="{{ $section->section_key }}"
        class="border-t py-10 text-slate-300"
        style="background-color: {{ $secondary }}; border-color: color-mix(in srgb, {{ $primary }} 20%, #1e293b);">
    <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8 space-y-4">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <p class="text-base font-bold text-white">{{ $website->business->name }}</p>
                @if (!empty($c['body']))
                    <p class="mt-1 text-xs text-slate-300/90 max-w-md">{{ $c['body'] }}</p>
                @endif
            </div>
            <p class="text-xs text-slate-300/80">
                {{ $website->business->city }} &bull; Generated from owner-verified facts
            </p>
        </div>

        @if ($stockAttributions !== [])
            <div class="border-t border-white/15 pt-4 text-[11px] text-slate-300/85 space-y-1">
                <p class="font-semibold text-white">Illustrative Stock Image Credits (not actual photos of the business):</p>
                <div class="flex flex-wrap gap-x-4 gap-y-1">
                    @foreach ($stockAttributions as $attr)
                        @if (!empty($attr['url']))
                            <a href="{{ $attr['url'] }}" target="_blank" rel="noopener noreferrer" class="hover:text-white underline decoration-white/30">
                                {{ $attr['text'] }}
                            </a>
                        @else
                            <span>{{ $attr['text'] }}</span>
                        @endif
                    @endforeach
                </div>
            </div>
        @endif
    </div>
</footer>
