@extends('layouts.app')

@section('title', 'Generate Website — ' . $business->name)

@section('content')
<div class="space-y-6">
    <div class="flex flex-col gap-4 rounded-2xl border border-slate-200 bg-white p-6 shadow-xs sm:flex-row sm:items-center sm:justify-between">
        <div>
            <p class="text-xs font-semibold uppercase tracking-wider text-indigo-600">AI Website Generation</p>
            <h1 class="mt-1 text-2xl font-bold text-slate-900">{{ $business->name }} ({{ $business->city }})</h1>
            <p class="mt-1 text-sm text-slate-600">Generate a responsive website strictly from your verified facts and approved images.</p>
        </div>
        <a href="{{ route('businesses.verification', $business) }}" class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">
            &larr; Back to Verification
        </a>
    </div>

    @if (! $geminiConfigured)
        <div class="rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
            <strong>Gemini API Key Required:</strong> Set <code class="rounded bg-amber-100 px-1.5 py-0.5 text-xs">GEMINI_API_KEY</code> in <code class="rounded bg-amber-100 px-1.5 py-0.5 text-xs">.env</code> to run live AI website generation.
        </div>
    @endif

    @if (! $readiness['ready'])
        <div class="rounded-2xl border border-rose-200 bg-rose-50 p-5 space-y-2">
            <h2 class="text-base font-bold text-rose-900">Action Required Before Generation</h2>
            <ul class="list-disc pl-5 text-sm text-rose-800 space-y-1">
                @foreach ($readiness['blockers'] as $blocker)
                    <li>{{ $blocker }}</li>
                @endforeach
            </ul>
            <a href="{{ route('businesses.verification', $business) }}" class="mt-2 inline-flex rounded-xl bg-rose-600 px-4 py-2 text-sm font-semibold text-white hover:bg-rose-700">
                Resolve in Verification Center
            </a>
        </div>
    @endif

    @if ($readiness['warnings'] !== [])
        <div class="rounded-2xl border border-amber-200 bg-amber-50 p-5 space-y-1.5">
            <h2 class="text-sm font-bold text-amber-900">Missing Optional Details (Omitted Until Verified)</h2>
            <ul class="list-disc pl-5 text-xs text-amber-800 space-y-1">
                @foreach ($readiness['warnings'] as $warning)
                    <li>{{ $warning }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="lg:col-span-2 rounded-2xl border border-slate-200 bg-white p-6 shadow-xs space-y-5">
            <h2 class="text-lg font-bold text-slate-900">Category Blueprint &amp; Generation Settings</h2>

            <form method="POST" action="{{ route('businesses.generate.store', $business) }}" id="generate-form" class="space-y-5">
                @csrf
                <div>
                    <label for="category_template" class="block text-sm font-medium text-slate-700">Website Structure Template</label>
                    <select id="category_template" name="category_template" class="mt-1 block w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm focus:border-indigo-500 focus:outline-none">
                        @foreach ([
                            'restaurant' => 'Restaurant / Cafe (Home, About, Menu, Gallery, Contact)',
                            'salon' => 'Salon / Spa (Home, About, Services, Pricing, Gallery, Contact)',
                            'it_company' => 'IT Company / Agency (Home, About, Services, Portfolio, Technologies, Contact)',
                            'coaching_centre' => 'Coaching Centre / Academy (Home, About, Courses, Admissions, Contact)',
                            'general' => 'General Business (Home, About, Services, Highlights, Gallery, Contact)',
                        ] as $key => $label)
                            <option value="{{ $key }}" @selected($recommendedTemplate === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="rounded-xl border border-slate-200 bg-slate-50 p-4">
                    <p class="text-xs font-semibold uppercase tracking-wider text-slate-500 mb-2">Recommended Sections for {{ ucwords(str_replace('_', ' ', $recommendedTemplate)) }}</p>
                    <div class="flex flex-wrap gap-2">
                        @foreach ($blueprint as $sec)
                            <span class="rounded-lg border border-slate-200 bg-white px-3 py-1 text-xs font-medium text-slate-700">{{ $sec['heading'] }}</span>
                        @endforeach
                    </div>
                </div>

                <button type="submit" id="generate-btn" @disabled(! $readiness['ready'])
                        class="w-full rounded-xl bg-indigo-600 px-5 py-3 text-sm font-semibold text-white hover:bg-indigo-700 disabled:cursor-not-allowed disabled:opacity-50 transition cursor-pointer">
                    Generate Website with Gemini AI
                </button>
            </form>
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-xs space-y-4">
            <h2 class="text-sm font-semibold uppercase tracking-wider text-slate-500">Verified Input Summary</h2>
            <p class="text-xs text-slate-600">Only these verified facts and approved images will be sent to AI:</p>
            <div class="space-y-2 max-h-72 overflow-y-auto pr-1 text-xs">
                @foreach ($verifiedPayload['verified_facts'] as $key => $entries)
                    @foreach ($entries as $entry)
                        <div class="rounded-lg border border-slate-200 bg-slate-50 p-2.5">
                            <span class="font-semibold text-slate-800">{{ $entry['label'] }}:</span>
                            <span class="text-slate-700">{{ \Illuminate\Support\Str::limit($entry['value'], 120) }}</span>
                        </div>
                    @endforeach
                @endforeach
            </div>
            <p class="text-xs text-slate-500">Approved photos: <strong>{{ count($verifiedPayload['approved_images']) }}</strong></p>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    const genForm = document.getElementById('generate-form');
    const genBtn = document.getElementById('generate-btn');
    if (genForm && genBtn) {
        genForm.addEventListener('submit', () => {
            genBtn.disabled = true;
            genBtn.textContent = 'Generating structured website from verified facts...';
        });
    }
</script>
@endpush

