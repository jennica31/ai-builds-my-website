@extends('layouts.app')

@section('title', 'Edit Section: ' . $section->heading . ' — ' . $website->title)

@section('content')
@php
    $content = $section->content_json ?? [];
    $items = $content['items'] ?? [];
    $contact = $content['contact'] ?? [];
    $selectedImageIds = $content['image_ids'] ?? [];
    $pending = $section->pending_regeneration_json;
@endphp

<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <a href="{{ route('websites.builder', $website) }}" class="text-xs font-semibold text-indigo-600 hover:text-indigo-700">&larr; Back to Website Builder</a>
            <h1 class="mt-1 text-2xl font-bold text-slate-900">Edit Section: {{ $section->heading }}</h1>
            <p class="text-xs text-slate-500">Section type: {{ str_replace('_', ' ', $section->section_type) }} &bull; Changes save directly to MySQL.</p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @if ($section->section_type !== 'footer')
                <a href="{{ route('websites.sections.images', [$website, $section]) }}"
                   class="rounded-lg border border-indigo-200 bg-indigo-50 px-3 py-1 text-xs font-semibold text-indigo-700 hover:bg-indigo-100">
                    Manage Images
                </a>
            @endif
            @foreach ($website->sections as $navSec)
                <a href="{{ route('websites.sections.edit', [$website, $navSec]) }}"
                   class="rounded-lg px-2.5 py-1 text-xs font-medium {{ $navSec->id === $section->id ? 'bg-indigo-600 text-white' : 'border border-slate-200 bg-white text-slate-700 hover:bg-slate-50' }}">
                    {{ $navSec->heading }}
                </a>
            @endforeach
        </div>
    </div>

    {{-- Individual AI Section Regeneration Panel --}}
    <div class="rounded-2xl border border-indigo-200 bg-indigo-50/50 p-6 space-y-4">
        <div>
            <h2 class="text-base font-bold text-slate-900">AI Section Regeneration (This Section Only)</h2>
            <p class="text-xs text-slate-600">Regenerates only <strong>{{ $section->heading }}</strong> using verified facts. All other sections remain untouched, and previous content is archived on acceptance.</p>
        </div>

        <form method="POST" action="{{ route('websites.sections.regenerate', [$website, $section]) }}" id="regen-form" class="flex flex-col gap-3 sm:flex-row">
            @csrf
            <input type="text" name="instruction" value="{{ old('instruction', $section->pending_instruction) }}"
                   placeholder="Optional instruction (e.g., Make tone warmer and concise, highlight verified lunch combos)..."
                   class="flex-1 rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm focus:border-indigo-500 focus:outline-none">
            <button type="submit" id="regen-btn"
                    class="rounded-xl bg-indigo-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-indigo-700 cursor-pointer shrink-0">
                Regenerate Section
            </button>
        </form>

        @if (is_array($pending))
            <div class="rounded-xl border border-amber-300 bg-white p-5 shadow-xs space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="rounded-full bg-amber-100 px-3 py-1 text-xs font-bold text-amber-800">AI Candidate Ready for Review</span>
                    <div class="flex flex-wrap gap-2">
                        <form method="POST" action="{{ route('websites.sections.accept', [$website, $section]) }}">
                            @csrf
                            <button type="submit" class="rounded-lg bg-emerald-600 px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-emerald-700 cursor-pointer">
                                Accept &amp; Save Version
                            </button>
                        </form>
                        <form method="POST" action="{{ route('websites.sections.reject', [$website, $section]) }}">
                            @csrf
                            <button type="submit" class="rounded-lg border border-slate-300 bg-white px-3.5 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50 cursor-pointer">
                                Reject
                            </button>
                        </form>
                    </div>
                </div>

                <div class="grid gap-4 md:grid-cols-2 text-sm">
                    <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 space-y-2">
                        <p class="text-xs font-bold uppercase text-slate-500">Current Published/Saved Content</p>
                        <p class="font-semibold text-slate-900">{{ $section->heading }}</p>
                        @if (!empty($content['subheading']))<p class="text-slate-700">{{ $content['subheading'] }}</p>@endif
                        @if (!empty($content['body']))<p class="text-slate-600 whitespace-pre-line">{{ $content['body'] }}</p>@endif
                    </div>
                    <div class="rounded-xl border border-indigo-200 bg-indigo-50/40 p-4 space-y-2">
                        <p class="text-xs font-bold uppercase text-indigo-700">New AI Preview</p>
                        <p class="font-semibold text-slate-900">{{ $pending['heading'] ?? $section->heading }}</p>
                        @if (!empty($pending['content']['subheading']))<p class="text-slate-700">{{ $pending['content']['subheading'] }}</p>@endif
                        @if (!empty($pending['content']['body']))<p class="text-slate-600 whitespace-pre-line">{{ $pending['content']['body'] }}</p>@endif
                        @if (!empty($pending['content']['items']))
                            <ul class="list-disc pl-4 text-xs text-slate-700 space-y-1">
                                @foreach ($pending['content']['items'] as $pItem)
                                    <li><strong>{{ $pItem['title'] }}</strong> @if(!empty($pItem['price'])) ({{ $pItem['price'] }}) @endif</li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                </div>
            </div>
        @endif
    </div>

    {{-- Manual Section Content Editor --}}
    <form method="POST" action="{{ route('websites.sections.update', [$website, $section]) }}" class="rounded-2xl border border-slate-200 bg-white p-6 shadow-xs space-y-6">
        @csrf
        @method('PATCH')

        <div class="grid gap-5 sm:grid-cols-2">
            <div>
                <label class="block text-sm font-medium text-slate-700">Section Heading</label>
                <input type="text" name="heading" value="{{ old('heading', $section->heading) }}" required
                       class="mt-1 block w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm">
            </div>

            <div class="flex items-end pb-2">
                <label class="inline-flex items-center gap-2 text-sm font-medium text-slate-700">
                    <input type="checkbox" name="is_visible" value="1" @checked(old('is_visible', $section->is_visible)) class="rounded border-slate-300 text-indigo-600">
                    Show this section on the website
                </label>
            </div>

            <div>
                <label class="block text-sm font-medium text-slate-700">Eyebrow / Kicker Label</label>
                <input type="text" name="eyebrow" value="{{ old('eyebrow', $content['eyebrow'] ?? '') }}"
                       class="mt-1 block w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm">
            </div>

            <div>
                <label class="block text-sm font-medium text-slate-700">Subheading</label>
                <input type="text" name="subheading" value="{{ old('subheading', $content['subheading'] ?? '') }}"
                       class="mt-1 block w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm">
            </div>

            <div class="sm:col-span-2">
                <label class="block text-sm font-medium text-slate-700">Body Copy</label>
                <textarea name="body" rows="4" class="mt-1 block w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm">{{ old('body', $content['body'] ?? '') }}</textarea>
            </div>

            <div>
                <label class="block text-sm font-medium text-slate-700">CTA Button Text</label>
                <input type="text" name="cta_text" value="{{ old('cta_text', $content['cta_text'] ?? '') }}"
                       class="mt-1 block w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm">
            </div>

            <div>
                <label class="block text-sm font-medium text-slate-700">CTA Target Section</label>
                <select name="cta_anchor" class="mt-1 block w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm">
                    @foreach ($website->sections as $targetSec)
                        <option value="{{ $targetSec->section_key }}" @selected(($content['cta_anchor'] ?? 'contact') === $targetSec->section_key)>
                            #{{ $targetSec->section_key }} ({{ $targetSec->heading }})
                        </option>
                    @endforeach
                </select>
            </div>
        </div>

        {{-- Dynamic Items (Services, Menu Items, Courses, Pricing) --}}
        <div class="space-y-3 border-t border-slate-100 pt-5">
            <div class="flex items-center justify-between">
                <h3 class="text-sm font-bold text-slate-900">Items / Services / Prices</h3>
                <button type="button" id="add-item-btn" class="rounded-lg border border-indigo-200 bg-indigo-50 px-3 py-1 text-xs font-semibold text-indigo-700 hover:bg-indigo-100 cursor-pointer">
                    + Add Item
                </button>
            </div>

            <div id="items-container" class="space-y-3">
                @foreach ($items as $idx => $item)
                    <div class="item-row grid gap-3 rounded-xl border border-slate-200 bg-slate-50 p-3 sm:grid-cols-12">
                        <div class="sm:col-span-4">
                            <input type="text" name="items[{{ $idx }}][title]" value="{{ $item['title'] ?? '' }}" placeholder="Title" class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs">
                        </div>
                        <div class="sm:col-span-2">
                            <input type="text" name="items[{{ $idx }}][price]" value="{{ $item['price'] ?? '' }}" placeholder="Verified price" class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs">
                        </div>
                        <div class="sm:col-span-2">
                            <input type="text" name="items[{{ $idx }}][tag]" value="{{ $item['tag'] ?? '' }}" placeholder="Tag" class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs">
                        </div>
                        <div class="sm:col-span-3">
                            <input type="text" name="items[{{ $idx }}][description]" value="{{ $item['description'] ?? '' }}" placeholder="Description" class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs">
                        </div>
                        <div class="sm:col-span-1 flex items-center justify-end">
                            <button type="button" onclick="this.closest('.item-row').remove()" class="text-xs font-semibold text-rose-600 hover:underline cursor-pointer">Remove</button>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>

        {{-- Contact Info --}}
        <div class="space-y-3 border-t border-slate-100 pt-5">
            <h3 class="text-sm font-bold text-slate-900">Contact Details (when applicable)</h3>
            <div class="grid gap-4 sm:grid-cols-2">
                <input type="text" name="contact_phone" value="{{ old('contact_phone', $contact['phone'] ?? '') }}" placeholder="Phone number" class="rounded-xl border border-slate-300 px-3 py-2 text-sm">
                <input type="text" name="contact_email" value="{{ old('contact_email', $contact['email'] ?? '') }}" placeholder="Email address" class="rounded-xl border border-slate-300 px-3 py-2 text-sm">
                <input type="text" name="contact_address" value="{{ old('contact_address', $contact['address'] ?? '') }}" placeholder="Street address" class="rounded-xl border border-slate-300 px-3 py-2 text-sm">
                <input type="text" name="contact_opening_hours" value="{{ old('contact_opening_hours', $contact['opening_hours'] ?? '') }}" placeholder="Opening hours" class="rounded-xl border border-slate-300 px-3 py-2 text-sm">
            </div>
        </div>

        {{-- Image Replacement / Selection --}}
        <div class="space-y-3 border-t border-slate-100 pt-5">
            <h3 class="text-sm font-bold text-slate-900">Approved Business Images for This Section</h3>
            @if ($approvedImages->isEmpty())
                <p class="text-xs text-slate-500">No approved photos yet. Upload &amp; approve photos in Step 3 of the business form.</p>
            @else
                <div class="grid gap-3 sm:grid-cols-3 md:grid-cols-4">
                    @foreach ($approvedImages as $img)
                        <label class="rounded-xl border border-slate-200 p-2 flex flex-col gap-2 cursor-pointer hover:border-indigo-400">
                            <img src="{{ route('businesses.files.preview', [$website->business, $img]) }}" alt="{{ $img->original_filename }}" class="h-24 w-full rounded-lg object-cover">
                            <span class="flex items-center gap-1.5 text-xs text-slate-700 truncate">
                                <input type="checkbox" name="image_ids[]" value="{{ $img->id }}" @checked(in_array($img->id, $selectedImageIds, true)) class="rounded text-indigo-600">
                                {{ $img->original_filename }}
                            </span>
                        </label>
                    @endforeach
                </div>
            @endif
        </div>

        <div class="flex justify-end border-t border-slate-100 pt-5">
            <button type="submit" class="rounded-xl bg-indigo-600 px-6 py-2.5 text-sm font-semibold text-white hover:bg-indigo-700 cursor-pointer">
                Save Section Changes
            </button>
        </div>
    </form>
</div>
@endsection

@push('scripts')
<script>
    const regenForm = document.getElementById('regen-form');
    const regenBtn = document.getElementById('regen-btn');
    if (regenForm && regenBtn) {
        regenForm.addEventListener('submit', () => {
            regenBtn.disabled = true;
            regenBtn.textContent = 'Regenerating section...';
        });
    }

    const addItemBtn = document.getElementById('add-item-btn');
    const itemsContainer = document.getElementById('items-container');
    let itemIndex = {{ count($items) }};
    if (addItemBtn && itemsContainer) {
        addItemBtn.addEventListener('click', () => {
            const idx = itemIndex++;
            const row = document.createElement('div');
            row.className = 'item-row grid gap-3 rounded-xl border border-slate-200 bg-slate-50 p-3 sm:grid-cols-12';
            row.innerHTML = `
                <div class="sm:col-span-4"><input type="text" name="items[${idx}][title]" placeholder="Title" class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs"></div>
                <div class="sm:col-span-2"><input type="text" name="items[${idx}][price]" placeholder="Verified price" class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs"></div>
                <div class="sm:col-span-2"><input type="text" name="items[${idx}][tag]" placeholder="Tag" class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs"></div>
                <div class="sm:col-span-3"><input type="text" name="items[${idx}][description]" placeholder="Description" class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs"></div>
                <div class="sm:col-span-1 flex items-center justify-end"><button type="button" onclick="this.closest('.item-row').remove()" class="text-xs font-semibold text-rose-600 hover:underline cursor-pointer">Remove</button></div>
            `;
            itemsContainer.appendChild(row);
        });
    }
</script>
@endpush

