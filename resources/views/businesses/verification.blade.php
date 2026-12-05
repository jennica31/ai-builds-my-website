@extends('layouts.app')

@section('title', 'Research & Verification — ' . $business->name)

@section('content')
<div class="space-y-8">
    <div class="flex flex-col gap-4 rounded-2xl border border-slate-200 bg-white p-6 shadow-xs sm:flex-row sm:items-center sm:justify-between">
        <div>
            <p class="text-xs font-semibold uppercase tracking-wider text-indigo-600">Fact Verification &amp; Source Traceability</p>
            <h1 class="mt-1 text-2xl font-bold text-slate-900">{{ $business->name }} ({{ $business->city }})</h1>
            <p class="mt-1 text-sm text-slate-600">Only verified facts are used on your generated website. Unverified, conflicting, or missing details require your confirmation.</p>
        </div>

        <div class="flex flex-wrap items-center gap-3">
            <form method="POST" action="{{ route('businesses.research', $business) }}" id="research-form">
                @csrf
                <button type="submit" id="research-submit"
                        class="inline-flex items-center gap-2 rounded-xl bg-slate-900 px-4 py-2.5 text-sm font-semibold text-white hover:bg-slate-800 cursor-pointer">
                    Run Web Research &amp; Link Check
                </button>
            </form>
            <a href="{{ route('businesses.generate.show', $business) }}"
               class="inline-flex items-center rounded-xl bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-indigo-700">
                Proceed to Website Generation &rarr;
            </a>
        </div>
    </div>

    {{-- Section 1: Conflicting Facts Requiring Immediate Clarification --}}
    @if ($unresolvedConflicts->isNotEmpty())
        <div class="rounded-2xl border border-rose-200 bg-rose-50/60 p-6 space-y-4">
            <div>
                <h2 class="text-lg font-bold text-rose-900">Conflicting Information Detected ({{ $unresolvedConflicts->count() }})</h2>
                <p class="text-sm text-rose-800">Different sources reported different values. Choose the accurate source or enter the correct value manually.</p>
            </div>

            <div class="space-y-4">
                @foreach ($unresolvedConflicts as $conflict)
                    <form method="POST" action="{{ route('businesses.conflicts.resolve', [$business, $conflict]) }}"
                          class="rounded-xl border border-rose-200 bg-white p-5 shadow-xs space-y-4">
                        @csrf
                        <div class="flex items-center justify-between">
                            <h3 class="text-base font-bold text-slate-900">Conflict on: {{ $conflict->fact_label }}</h3>
                            <span class="rounded-full bg-rose-100 px-2.5 py-0.5 text-xs font-semibold text-rose-700">Unresolved</span>
                        </div>

                        <div class="grid gap-3 sm:grid-cols-2">
                            @foreach ($conflict->candidate_facts as $option)
                                <label class="flex items-start gap-3 rounded-xl border border-slate-200 p-3.5 hover:border-indigo-400 cursor-pointer">
                                    <input type="radio" name="chosen_fact_id" value="{{ $option['fact_id'] }}" class="mt-1 text-indigo-600">
                                    <div class="text-sm">
                                        <p class="font-semibold text-slate-900">{{ $option['value'] }}</p>
                                        <p class="mt-0.5 text-xs text-slate-500">
                                            Source: {{ $option['source_label'] }}
                                            @if (!empty($option['source_url']))
                                                ({{ $option['source_url'] }})
                                            @endif
                                        </p>
                                    </div>
                                </label>
                            @endforeach
                        </div>

                        <div>
                            <label class="block text-xs font-medium text-slate-600">Or enter the authoritative verified value manually</label>
                            <input type="text" name="custom_value" placeholder="Enter exact verified {{ strtolower($conflict->fact_label) }}"
                                   class="mt-1 block w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm focus:border-indigo-500 focus:outline-none">
                        </div>

                        <div class="flex justify-end">
                            <button type="submit" class="rounded-xl bg-rose-600 px-4 py-2 text-sm font-semibold text-white hover:bg-rose-700 cursor-pointer">
                                Resolve &amp; Save Verified Value
                            </button>
                        </div>
                    </form>
                @endforeach
            </div>
        </div>
    @endif

    {{-- Section 2: Information Completeness Matrix (Available / Missing / Uncertain / Conflicting) --}}
    <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-xs space-y-4">
        <div>
            <h2 class="text-lg font-bold text-slate-900">Business Facts Readiness &amp; Missing Details</h2>
            <p class="text-sm text-slate-600">Supply any missing details below so the AI has accurate information without guessing.</p>
        </div>

        <div class="grid gap-4 md:grid-cols-2">
            @foreach ($statusReport as $item)
                @php
                    $badge = match ($item['status']) {
                        'available' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                        'uncertain' => 'bg-amber-50 text-amber-800 border-amber-200',
                        'conflicting' => 'bg-rose-50 text-rose-700 border-rose-200',
                        default => 'bg-slate-100 text-slate-700 border-slate-200',
                    };
                @endphp
                <div class="rounded-xl border border-slate-200 p-4 space-y-2.5">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-sm font-semibold text-slate-900">
                            {{ $item['label'] }}
                            @if ($item['required']) <span class="text-rose-600">*</span> @endif
                        </span>
                        <span class="rounded-full border px-2.5 py-0.5 text-xs font-semibold capitalize {{ $badge }}">
                            {{ $item['status'] === 'available' ? 'Verified' : $item['status'] }}
                        </span>
                    </div>

                    @if ($item['value'])
                        <p class="text-sm text-slate-700 whitespace-pre-line">{{ $item['value'] }}</p>
                    @else
                        <p class="text-xs text-slate-500">No verified value yet.</p>
                    @endif

                    @if (in_array($item['status'], ['missing', 'uncertain'], true))
                        <form method="POST" action="{{ route('businesses.facts.add', $business) }}" class="flex gap-2 pt-1">
                            @csrf
                            <input type="hidden" name="fact_key" value="{{ $item['key'] }}">
                            <input type="text" name="fact_value" required placeholder="Provide verified {{ strtolower($item['label']) }}..."
                                   class="flex-1 rounded-lg border border-slate-300 px-3 py-1.5 text-xs focus:border-indigo-500 focus:outline-none">
                            <button type="submit" class="rounded-lg bg-indigo-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-indigo-700 cursor-pointer">
                                Save
                            </button>
                        </form>
                    @endif
                </div>
            @endforeach
        </div>
    </div>

    {{-- Section 3: Extracted Facts Review Queue --}}
    <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-xs space-y-4">
        <div class="flex items-center justify-between">
            <div>
                <h2 class="text-lg font-bold text-slate-900">Extracted Facts &amp; Source Attribution ({{ $business->facts->count() }})</h2>
                <p class="text-sm text-slate-600">Review, edit, confirm, or reject facts extracted from PDFs, images, and web search.</p>
            </div>
        </div>

        @if ($business->facts->isEmpty())
            <p class="rounded-xl border border-slate-200 bg-slate-50 p-6 text-center text-sm text-slate-500">
                No extracted facts yet. Upload files or run web research above.
            </p>
        @else
            <div class="divide-y divide-slate-200 rounded-xl border border-slate-200">
                @foreach ($business->facts as $fact)
                    <div class="p-4 flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                        <div class="space-y-1 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="text-sm font-bold text-slate-900">{{ $fact->fact_label }}</span>
                                <span class="rounded-md bg-slate-100 px-2 py-0.5 text-[11px] font-medium text-slate-600">
                                    Confidence: {{ $fact->confidence_level }}
                                </span>
                                <span class="rounded-full px-2.5 py-0.5 text-[11px] font-semibold {{ $fact->verification_status === 'verified_by_owner' ? 'bg-emerald-100 text-emerald-800' : ($fact->verification_status === 'conflicting' ? 'bg-rose-100 text-rose-800' : ($fact->verification_status === 'rejected' ? 'bg-slate-200 text-slate-600' : 'bg-amber-100 text-amber-800')) }}">
                                    {{ str_replace('_', ' ', $fact->verification_status) }}
                                </span>
                            </div>
                            <p class="text-sm text-slate-700 whitespace-pre-line">{{ $fact->fact_value }}</p>
                            <p class="text-xs text-slate-500">
                                Source: {{ $fact->source?->source_label ?? 'Owner' }}
                                @if ($fact->source?->source_url)
                                    &bull; <a href="{{ $fact->source->source_url }}" target="_blank" rel="noopener" class="text-indigo-600 hover:underline">{{ $fact->source->source_url }}</a>
                                @endif
                            </p>
                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            @if ($fact->verification_status !== 'verified_by_owner')
                                <form method="POST" action="{{ route('businesses.facts.update', [$business, $fact]) }}" class="flex flex-wrap items-center gap-2">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="decision" value="confirm">
                                    <input type="text" name="fact_value" value="{{ $fact->fact_value }}"
                                           class="w-48 rounded-lg border border-slate-300 px-2.5 py-1 text-xs">
                                    <button type="submit" class="rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-emerald-700 cursor-pointer">
                                        Confirm
                                    </button>
                                </form>
                            @endif

                            @if ($fact->verification_status !== 'rejected')
                                <form method="POST" action="{{ route('businesses.facts.update', [$business, $fact]) }}">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="decision" value="reject">
                                    <button type="submit" class="rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50 cursor-pointer">
                                        Reject
                                    </button>
                                </form>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    {{-- Section 4: Traceable Sources Log --}}
    <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-xs space-y-4">
        <h2 class="text-lg font-bold text-slate-900">Source Retrieval Log ({{ $business->sources->count() }})</h2>
        <div class="space-y-3">
            @foreach ($business->sources as $source)
                <div class="rounded-xl border border-slate-200 p-4 text-sm space-y-1.5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex items-center gap-2">
                            <span class="font-semibold text-slate-900">{{ $source->source_label }}</span>
                            <span class="rounded bg-slate-100 px-2 py-0.5 text-xs text-slate-600">{{ str_replace('_', ' ', $source->source_type) }}</span>
                        </div>
                        <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $source->retrieval_status === 'success' ? 'bg-emerald-100 text-emerald-800' : ($source->retrieval_status === 'blocked' ? 'bg-amber-100 text-amber-800' : 'bg-rose-100 text-rose-800') }}">
                            {{ ucfirst($source->retrieval_status) }}
                        </span>
                    </div>
                    @if ($source->source_url)
                        <p class="text-xs text-indigo-600 break-all">{{ $source->source_url }}</p>
                    @endif
                    @if ($source->error_message)
                        <p class="text-xs text-amber-800">{{ $source->error_message }}</p>
                    @endif
                    @if (!empty($source->retrieval_metadata['grounding_chunks']))
                        <div class="pt-1 space-y-1">
                            <p class="text-[11px] font-semibold uppercase text-slate-500">Retrieved Citations &amp; Source URLs</p>
                            <ul class="list-disc pl-4 space-y-0.5 text-xs">
                                @foreach ($source->retrieval_metadata['grounding_chunks'] as $chunk)
                                    <li>
                                        <a href="{{ $chunk['url'] }}" target="_blank" rel="noopener" class="text-indigo-600 hover:underline">
                                            {{ $chunk['title'] ?? $chunk['url'] }}
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                    @if ($source->retrieval_status === 'blocked')
                        @php
                            $socialOptions = [
                                'opening_hours' => ['label' => 'Opening Hours', 'placeholder' => 'e.g., Tue–Sun 11:30 AM – 11:00 PM'],
                                'description' => ['label' => 'Business Bio / Description', 'placeholder' => 'Paste verified bio or specialty summary...'],
                                'phone' => ['label' => 'Phone Number', 'placeholder' => 'e.g., +91 98765 43210'],
                                'services' => ['label' => 'Services / Offerings', 'placeholder' => 'e.g., Dine-in, Takeaway, Catering'],
                                'other' => ['label' => 'Other Social Detail', 'placeholder' => 'Paste any verified detail from your profile...'],
                            ];
                            $selectedFactKey = old('fact_key', 'opening_hours');
                            if (! array_key_exists($selectedFactKey, $socialOptions)) {
                                $selectedFactKey = 'opening_hours';
                            }
                        @endphp
                        <div class="mt-3 rounded-xl border border-amber-200 bg-amber-50/70 p-4 sm:p-5 space-y-4">
                            <div class="space-y-1">
                                <p class="text-xs font-semibold text-amber-950">Manual Alternative</p>
                                <p class="text-xs leading-relaxed text-amber-900">
                                    Platform login walls are never bypassed. Add verified details from your {{ $source->source_label }} profile below, or upload a PDF/screenshot in Step 3.
                                </p>
                            </div>

                            @if (session('status') === 'Verified information saved.')
                                <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-xs font-medium text-emerald-800">
                                    Saved! Your verified detail has been recorded and synced to the Business Facts table.
                                </div>
                            @endif

                            <form method="POST" action="{{ route('businesses.facts.add', $business) }}" class="space-y-3" data-manual-social-form>
                                @csrf
                                <div class="grid grid-cols-1 gap-3 md:grid-cols-12 md:items-end">
                                    <div class="md:col-span-4 space-y-1.5">
                                        <label id="manual-type-label-{{ $source->id }}" class="block text-xs font-semibold text-slate-700">
                                            Information Type
                                        </label>
                                        <input type="hidden" name="fact_key" value="{{ $selectedFactKey }}" data-manual-hidden-input>
                                        <button type="button"
                                                id="manual-type-trigger-{{ $source->id }}"
                                                aria-haspopup="listbox"
                                                aria-expanded="false"
                                                aria-labelledby="manual-type-label-{{ $source->id }} manual-type-trigger-{{ $source->id }}"
                                                aria-controls="manual-type-listbox-{{ $source->id }}"
                                                data-manual-dropdown-trigger
                                                class="flex w-full items-center justify-between gap-2 rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-left text-sm font-medium text-slate-900 shadow-xs hover:border-slate-400 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 cursor-pointer">
                                            <span data-manual-selected-label>{{ $socialOptions[$selectedFactKey]['label'] }}</span>
                                            <svg class="h-4 w-4 shrink-0 text-slate-500 transition-transform duration-150" data-manual-chevron viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                                <path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.168l3.71-3.938a.75.75 0 111.08 1.04l-4.25 4.5a.75.75 0 01-1.08 0l-4.25-4.5a.75.75 0 01.02-1.06z" clip-rule="evenodd" />
                                            </svg>
                                        </button>
                                    </div>

                                    <div class="md:col-span-5 space-y-1.5">
                                        <label for="manual-fact-value-{{ $source->id }}" class="block text-xs font-semibold text-slate-700">
                                            Verified Detail
                                        </label>
                                        <input id="manual-fact-value-{{ $source->id }}"
                                               type="text"
                                               name="fact_value"
                                               value="{{ old('fact_value') }}"
                                               required
                                               data-manual-value-input
                                               placeholder="{{ $socialOptions[$selectedFactKey]['placeholder'] }}"
                                               class="block w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-900 shadow-xs placeholder:text-slate-400 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20">
                                    </div>

                                    <div class="md:col-span-3">
                                        <button type="submit"
                                                class="w-full rounded-xl bg-slate-900 px-4 py-2.5 text-sm font-semibold text-white shadow-xs hover:bg-slate-800 focus:outline-none focus:ring-2 focus:ring-slate-900/20 transition cursor-pointer">
                                            Save Verified Info
                                        </button>
                                    </div>
                                </div>

                                {{-- In-flow accessible listbox expands cleanly inside this card so it never overlaps adjacent source cards --}}
                                <ul id="manual-type-listbox-{{ $source->id }}"
                                    role="listbox"
                                    tabindex="-1"
                                    aria-labelledby="manual-type-label-{{ $source->id }}"
                                    data-manual-listbox
                                    class="hidden rounded-xl border border-slate-200 bg-white py-1 shadow-sm divide-y divide-slate-100">
                                    @foreach ($socialOptions as $optKey => $optMeta)
                                        <li role="option"
                                            id="manual-option-{{ $source->id }}-{{ $optKey }}"
                                            tabindex="0"
                                            data-value="{{ $optKey }}"
                                            data-label="{{ $optMeta['label'] }}"
                                            data-placeholder="{{ $optMeta['placeholder'] }}"
                                            aria-selected="{{ $selectedFactKey === $optKey ? 'true' : 'false' }}"
                                            class="flex items-center justify-between px-3.5 py-2 text-sm cursor-pointer transition {{ $selectedFactKey === $optKey ? 'bg-indigo-50 font-semibold text-indigo-700' : 'text-slate-700 hover:bg-slate-50' }}">
                                            <span>{{ $optMeta['label'] }}</span>
                                            <span class="text-xs text-indigo-600 {{ $selectedFactKey === $optKey ? '' : 'hidden' }}" data-option-check>Selected</span>
                                        </li>
                                    @endforeach
                                </ul>

                                @error('fact_key')
                                    <p class="text-xs font-medium text-rose-700">{{ $message }}</p>
                                @enderror
                                @error('fact_value')
                                    <p class="text-xs font-medium text-rose-700">{{ $message }}</p>
                                @enderror
                            </form>
                        </div>
                    @elseif ($source->retrieval_status === 'failed' && $source->source_type === 'web_search')
                        <p class="text-xs text-slate-600">
                            Safe alternative: Check your search provider API key/quota in <code class="rounded bg-slate-100 px-1">.env</code>, or supply missing details manually above / via PDF upload.
                        </p>
                    @elseif ($source->retrieval_status === 'partial' && $source->files->isNotEmpty())
                        <div class="pt-1">
                            @foreach ($source->files as $srcFile)
                                <form method="POST" action="{{ route('businesses.files.reanalyze', [$business, $srcFile]) }}" class="inline">
                                    @csrf
                                    <button type="submit" class="rounded-lg border border-indigo-200 bg-indigo-50 px-2.5 py-1 text-xs font-semibold text-indigo-700 hover:bg-indigo-100 cursor-pointer">
                                        Re-analyze {{ $srcFile->original_filename }}
                                    </button>
                                </form>
                            @endforeach
                        </div>
                    @endif
                    @if (!empty($source->retrieval_metadata['identity_match']) && !($source->retrieval_metadata['identity_match']['matched'] ?? true))
                        <p class="text-xs font-medium text-rose-700">Identity match rejected: {{ $source->retrieval_metadata['identity_match']['reason'] ?? '' }}</p>
                    @endif
                    <p class="text-[11px] text-slate-400">Retrieved: {{ $source->retrieved_at?->diffForHumans() ?? 'N/A' }}</p>
                </div>
            @endforeach
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    const researchForm = document.getElementById('research-form');
    const researchBtn = document.getElementById('research-submit');
    if (researchForm && researchBtn) {
        researchForm.addEventListener('submit', () => {
            researchBtn.disabled = true;
            researchBtn.textContent = 'Running real web search & link checks...';
        });
    }

    document.querySelectorAll('[data-manual-social-form]').forEach((form) => {
        const trigger = form.querySelector('[data-manual-dropdown-trigger]');
        const listbox = form.querySelector('[data-manual-listbox]');
        const hiddenInput = form.querySelector('[data-manual-hidden-input]');
        const selectedLabel = form.querySelector('[data-manual-selected-label]');
        const valueInput = form.querySelector('[data-manual-value-input]');
        const chevron = form.querySelector('[data-manual-chevron]');
        const options = Array.from(form.querySelectorAll('[role="option"]'));

        if (!trigger || !listbox || !hiddenInput || !selectedLabel || !valueInput) return;

        const setOpen = (open) => {
            listbox.classList.toggle('hidden', !open);
            trigger.setAttribute('aria-expanded', open ? 'true' : 'false');
            if (chevron) {
                chevron.classList.toggle('rotate-180', open);
            }
        };

        const selectOption = (opt) => {
            const val = opt.dataset.value || 'opening_hours';
            const label = opt.dataset.label || opt.textContent.trim();
            const placeholder = opt.dataset.placeholder || '';

            hiddenInput.value = val;
            selectedLabel.textContent = label;
            if (placeholder) {
                valueInput.placeholder = placeholder;
            }

            options.forEach((item) => {
                const isSelected = item === opt;
                item.setAttribute('aria-selected', isSelected ? 'true' : 'false');
                item.className = isSelected
                    ? 'flex items-center justify-between px-3.5 py-2 text-sm cursor-pointer transition bg-indigo-50 font-semibold text-indigo-700'
                    : 'flex items-center justify-between px-3.5 py-2 text-sm cursor-pointer transition text-slate-700 hover:bg-slate-50';
                const check = item.querySelector('[data-option-check]');
                if (check) {
                    check.classList.toggle('hidden', !isSelected);
                }
            });

            setOpen(false);
        };

        trigger.addEventListener('click', () => {
            const isOpen = trigger.getAttribute('aria-expanded') === 'true';
            setOpen(!isOpen);
            if (!isOpen) {
                const active = options.find((o) => o.getAttribute('aria-selected') === 'true') || options[0];
                if (active) active.focus();
            }
        });

        trigger.addEventListener('keydown', (e) => {
            if (e.key === 'ArrowDown' || e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                setOpen(true);
                const active = options.find((o) => o.getAttribute('aria-selected') === 'true') || options[0];
                if (active) active.focus();
            }
        });

        options.forEach((opt, idx) => {
            opt.addEventListener('click', () => {
                selectOption(opt);
                valueInput.focus();
            });
            opt.addEventListener('keydown', (e) => {
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    selectOption(opt);
                    valueInput.focus();
                } else if (e.key === 'ArrowDown') {
                    e.preventDefault();
                    options[(idx + 1) % options.length].focus();
                } else if (e.key === 'ArrowUp') {
                    e.preventDefault();
                    options[(idx - 1 + options.length) % options.length].focus();
                } else if (e.key === 'Escape') {
                    e.preventDefault();
                    setOpen(false);
                    trigger.focus();
                }
            });
        });

        document.addEventListener('click', (e) => {
            if (!form.contains(e.target)) {
                setOpen(false);
            }
        });
    });
</script>
@endpush

