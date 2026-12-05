{{-- Contact & Location Info Cards Partial --}}
<div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
    @if (!empty($contact['phone']))
        <div class="{{ $radiusClass }} {{ $cardSurfaceClass }} p-4">
            <p class="text-xs font-semibold uppercase tracking-wide" style="color: {{ $primary }};">Phone</p>
            <p class="mt-1.5 text-sm font-bold" style="color: {{ $textColor }};">{{ $contact['phone'] }}</p>
        </div>
    @endif
    @if (!empty($contact['email']))
        <div class="{{ $radiusClass }} {{ $cardSurfaceClass }} p-4">
            <p class="text-xs font-semibold uppercase tracking-wide" style="color: {{ $primary }};">Email</p>
            <p class="mt-1.5 text-sm font-bold break-all" style="color: {{ $textColor }};">{{ $contact['email'] }}</p>
        </div>
    @endif
    @if (!empty($contact['address']))
        <div class="{{ $radiusClass }} {{ $cardSurfaceClass }} p-4">
            <p class="text-xs font-semibold uppercase tracking-wide" style="color: {{ $primary }};">Address</p>
            <p class="mt-1.5 text-sm font-bold" style="color: {{ $textColor }};">{{ $contact['address'] }}</p>
        </div>
    @endif
    @if (!empty($contact['opening_hours']))
        <div class="{{ $radiusClass }} {{ $cardSurfaceClass }} p-4">
            <p class="text-xs font-semibold uppercase tracking-wide" style="color: {{ $primary }};">Opening Hours</p>
            <p class="mt-1.5 text-sm font-bold" style="color: {{ $textColor }};">{{ $contact['opening_hours'] }}</p>
        </div>
    @elseif ($section->section_type === 'contact' && $isPreview)
        <div class="{{ $radiusClass }} border border-dashed border-amber-300 bg-amber-50/70 p-4">
            <p class="text-xs font-semibold uppercase text-amber-800">Opening Hours</p>
            <p class="mt-1 text-xs text-amber-900">Not provided yet &mdash; omitted rather than assumed.</p>
        </div>
    @endif
</div>
