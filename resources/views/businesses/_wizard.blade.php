@php
    $isEdit = $business->exists;
    $formAction = $isEdit ? route('businesses.update', $business) : route('businesses.store');
    $categories = ['Restaurant', 'Salon', 'IT Company', 'Coaching Centre', 'Healthcare', 'Retail Store', 'Consulting', 'Other'];
    $otherLinksText = old('other_social_links_text', is_array($business->other_social_links) ? implode("\n", $business->other_social_links) : '');
@endphp

<div class="space-y-6">
    {{-- Stepper Navigation --}}
    <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-xs">
        <div class="grid grid-cols-3 gap-3">
            @foreach ([1 => 'Basic Details', 2 => 'Online Presence', 3 => 'Files & Uploads'] as $idx => $label)
                @php
                    $isCurrent = $step === $idx;
                    $canJump = $isEdit || $idx === 1;
                @endphp
                @if ($canJump)
                    <a href="{{ $isEdit ? route('businesses.edit', ['business' => $business, 'step' => $idx]) : route('businesses.create', ['step' => 1]) }}"
                       class="flex items-center gap-3 rounded-xl border px-4 py-3 text-sm transition {{ $isCurrent ? 'border-indigo-600 bg-indigo-50 text-indigo-900 font-semibold' : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50' }}">
                        <span class="inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-xs font-bold {{ $isCurrent ? 'bg-indigo-600 text-white' : 'bg-slate-200 text-slate-700' }}">{{ $idx }}</span>
                        <span class="truncate">{{ $label }}</span>
                    </a>
                @else
                    <div class="flex items-center gap-3 rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-400">
                        <span class="inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-slate-200 text-xs font-bold text-slate-500">{{ $idx }}</span>
                        <span class="truncate">{{ $label }}</span>
                    </div>
                @endif
            @endforeach
        </div>
    </div>

    @if ($step === 1 || $step === 2)
        <form method="POST" action="{{ $formAction }}" class="rounded-2xl border border-slate-200 bg-white p-6 shadow-xs space-y-6">
            @csrf
            @if ($isEdit)
                @method('PUT')
            @endif
            <input type="hidden" name="step" value="{{ $step }}">

            @if ($step === 1)
                <div>
                    <h2 class="text-lg font-bold text-slate-900">Step 1: Basic Business Details</h2>
                    <p class="mt-1 text-sm text-slate-600">Only provide accurate information you know. You can leave unknown fields blank and save progress anytime.</p>
                </div>

                <div class="grid gap-5 sm:grid-cols-2">
                    <div>
                        <label for="name" class="block text-sm font-medium text-slate-700">Business Name <span class="text-rose-600">*</span></label>
                        <input id="name" name="name" type="text" required value="{{ old('name', $business->name) }}"
                               placeholder="e.g., Spice Garden Bistro"
                               class="mt-1 block w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20">
                    </div>

                    <div>
                        <label for="city" class="block text-sm font-medium text-slate-700">City <span class="text-rose-600">*</span></label>
                        <input id="city" name="city" type="text" required value="{{ old('city', $business->city) }}"
                               placeholder="e.g., Pune"
                               class="mt-1 block w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20">
                    </div>

                    <div>
                        <label for="category" class="block text-sm font-medium text-slate-700">Business Category</label>
                        <input id="category" name="category" list="category-suggestions" type="text" value="{{ old('category', $business->category) }}"
                               placeholder="Restaurant, Salon, IT Company, Coaching Centre..."
                               class="mt-1 block w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20">
                        <datalist id="category-suggestions">
                            @foreach ($categories as $cat)
                                <option value="{{ $cat }}">
                            @endforeach
                        </datalist>
                    </div>

                    <div>
                        <label for="phone" class="block text-sm font-medium text-slate-700">Phone Number</label>
                        <input id="phone" name="phone" type="text" value="{{ old('phone', $business->phone) }}"
                               placeholder="e.g., +91 98765 43210"
                               class="mt-1 block w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20">
                    </div>

                    <div>
                        <label for="email" class="block text-sm font-medium text-slate-700">Business Email</label>
                        <input id="email" name="email" type="email" value="{{ old('email', $business->email) }}"
                               placeholder="contact@example.com"
                               class="mt-1 block w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20">
                    </div>

                    <div>
                        <label for="website_url" class="block text-sm font-medium text-slate-700">Existing Website URL</label>
                        <input id="website_url" name="website_url" type="url" value="{{ old('website_url', $business->website_url) }}"
                               placeholder="https://yourbusiness.com"
                               class="mt-1 block w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20">
                    </div>

                    <div class="sm:col-span-2">
                        <label for="address" class="block text-sm font-medium text-slate-700">Street Address</label>
                        <input id="address" name="address" type="text" value="{{ old('address', $business->address) }}"
                               placeholder="Shop / Floor, Street, Locality, PIN"
                               class="mt-1 block w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20">
                    </div>

                    <div class="sm:col-span-2">
                        <label for="description" class="block text-sm font-medium text-slate-700">Business Description</label>
                        <textarea id="description" name="description" rows="4"
                                  placeholder="Describe what your business offers, specialties, and target customers..."
                                  class="mt-1 block w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20">{{ old('description', $business->description) }}</textarea>
                    </div>
                </div>
            @elseif ($step === 2)
                <div>
                    <h2 class="text-lg font-bold text-slate-900">Step 2: Online Presence &amp; Public Listings</h2>
                    <p class="mt-1 text-sm text-slate-600">Add public social links and Google Business listing URLs for traceable web research.</p>
                </div>

                <div class="grid gap-5 sm:grid-cols-2">
                    <div>
                        <label for="instagram_url" class="block text-sm font-medium text-slate-700">Instagram URL</label>
                        <input id="instagram_url" name="instagram_url" type="url" value="{{ old('instagram_url', $business->instagram_url) }}"
                               placeholder="https://instagram.com/yourhandle"
                               class="mt-1 block w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20">
                    </div>

                    <div>
                        <label for="facebook_url" class="block text-sm font-medium text-slate-700">Facebook URL</label>
                        <input id="facebook_url" name="facebook_url" type="url" value="{{ old('facebook_url', $business->facebook_url) }}"
                               placeholder="https://facebook.com/yourpage"
                               class="mt-1 block w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20">
                    </div>

                    <div>
                        <label for="linkedin_url" class="block text-sm font-medium text-slate-700">LinkedIn URL</label>
                        <input id="linkedin_url" name="linkedin_url" type="url" value="{{ old('linkedin_url', $business->linkedin_url) }}"
                               placeholder="https://linkedin.com/company/yourcompany"
                               class="mt-1 block w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20">
                    </div>

                    <div>
                        <label for="google_business_url" class="block text-sm font-medium text-slate-700">Google Business / Maps Listing URL</label>
                        <input id="google_business_url" name="google_business_url" type="url" value="{{ old('google_business_url', $business->google_business_url) }}"
                               placeholder="https://maps.google.com/..."
                               class="mt-1 block w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20">
                    </div>

                    <div class="sm:col-span-2">
                        <label for="other_social_links_text" class="block text-sm font-medium text-slate-700">Other Social or Directory Links (one URL per line)</label>
                        <textarea id="other_social_links_text" name="other_social_links_text" rows="3"
                                  placeholder="https://x.com/yourbusiness&#10;https://youtube.com/@yourchannel"
                                  class="mt-1 block w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20">{{ $otherLinksText }}</textarea>
                    </div>
                </div>
            @endif

            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 pt-5">
                <button type="submit" name="action" value="save_draft"
                        class="rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50 cursor-pointer">
                    Save Draft &amp; Continue Later
                </button>

                <button type="submit" name="action" value="next"
                        class="rounded-xl bg-indigo-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-indigo-700 cursor-pointer">
                    Save &amp; Continue to Step {{ $step + 1 }} &rarr;
                </button>
            </div>
        </form>
    @elseif ($step === 3 && $isEdit)
        <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-xs space-y-6">
            <div>
                <h2 class="text-lg font-bold text-slate-900">Step 3: Upload Documents &amp; Business Photos</h2>
                <p class="mt-1 text-sm text-slate-600">
                    Private PDFs, brochures, and price lists stay in private Laravel storage and are never exposed via public URLs. Approved photos can be displayed on your generated website.
                </p>
            </div>

            <form method="POST" action="{{ route('businesses.files.store', $business) }}" enctype="multipart/form-data" class="rounded-xl border border-dashed border-indigo-300 bg-indigo-50/40 p-5 space-y-4">
                @csrf
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="file_category" class="block text-sm font-medium text-slate-700">Document / Image Category</label>
                        <select id="file_category" name="file_category" class="mt-1 block w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm focus:border-indigo-500 focus:outline-none">
                            <option value="pdf_document">PDF Document</option>
                            <option value="price_list">Price List / Menu (PDF or Image)</option>
                            <option value="brochure">Business Brochure</option>
                            <option value="image">General Business Photo</option>
                            <option value="product_photo">Product Photograph</option>
                            <option value="service_photo">Service Photograph</option>
                        </select>
                    </div>
                    <div>
                        <label for="files" class="block text-sm font-medium text-slate-700">Select Files (PDF, JPG, PNG, WEBP — max 10 MB each)</label>
                        <input id="files" name="files[]" type="file" multiple required accept=".pdf,.jpg,.jpeg,.png,.webp"
                               class="mt-1 block w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm file:mr-3 file:rounded-lg file:border-0 file:bg-indigo-600 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-white hover:file:bg-indigo-700">
                    </div>
                </div>
                <div class="flex justify-end">
                    <button type="submit" class="rounded-xl bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700 cursor-pointer">
                        Upload &amp; Extract Information
                    </button>
                </div>
            </form>

            <div class="space-y-3">
                <h3 class="text-sm font-semibold text-slate-900">Uploaded Files ({{ $business->files->count() }})</h3>
                @if ($business->files->isEmpty())
                    <p class="rounded-xl border border-slate-200 bg-slate-50 px-4 py-6 text-center text-sm text-slate-500">
                        No files uploaded yet. You can upload menus, brochures, price lists, and photos above, or proceed to web research.
                    </p>
                @else
                    <div class="divide-y divide-slate-200 rounded-xl border border-slate-200">
                        @foreach ($business->files as $file)
                            <div class="p-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                                <div class="space-y-1">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="text-sm font-semibold text-slate-900">{{ $file->original_filename }}</span>
                                        <span class="rounded-md bg-slate-100 px-2 py-0.5 text-xs text-slate-600">{{ str_replace('_', ' ', $file->file_category) }}</span>
                                        <span class="rounded-md px-2 py-0.5 text-xs font-medium {{ $file->extraction_status === 'completed' ? 'bg-emerald-50 text-emerald-700' : ($file->extraction_status === 'failed' || $file->extraction_status === 'scanned_or_empty' ? 'bg-amber-50 text-amber-800' : 'bg-slate-100 text-slate-600') }}">
                                            {{ str_replace('_', ' ', $file->extraction_status) }}
                                        </span>
                                    </div>
                                    <p class="text-xs text-slate-500">{{ number_format($file->file_size / 1024, 1) }} KB &bull; {{ $file->mime_type }}</p>
                                    @if ($file->error_message)
                                        <p class="text-xs text-amber-700">{{ $file->error_message }}</p>
                                    @endif
                                </div>

                                <div class="flex flex-wrap items-center gap-2">
                                    @if ($file->isImage())
                                        <a href="{{ route('businesses.files.preview', [$business, $file]) }}" target="_blank" class="rounded-lg border border-slate-200 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50">
                                            View
                                        </a>
                                        <form method="POST" action="{{ route('businesses.files.approve', [$business, $file]) }}">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit" class="rounded-lg px-2.5 py-1 text-xs font-medium cursor-pointer {{ $file->approved_for_website ? 'bg-emerald-600 text-white' : 'border border-slate-200 text-slate-700 hover:bg-slate-50' }}">
                                                {{ $file->approved_for_website ? 'Approved for Site' : 'Approve for Site' }}
                                            </button>
                                        </form>
                                    @endif

                                    <form method="POST" action="{{ route('businesses.files.replace', [$business, $file]) }}" enctype="multipart/form-data" class="inline-flex items-center gap-1">
                                        @csrf
                                        <label class="cursor-pointer rounded-lg border border-slate-200 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50">
                                            Replace
                                            <input type="file" name="file" accept=".pdf,.jpg,.jpeg,.png,.webp" class="hidden" onchange="this.form.submit()">
                                        </label>
                                    </form>

                                    <form method="POST" action="{{ route('businesses.files.destroy', [$business, $file]) }}" onsubmit="return confirm('Remove this file and its extracted source?');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="rounded-lg border border-rose-200 bg-rose-50 px-2.5 py-1 text-xs font-medium text-rose-700 hover:bg-rose-100 cursor-pointer">
                                            Remove
                                        </button>
                                    </form>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 pt-5">
                <a href="{{ route('businesses.edit', ['business' => $business, 'step' => 2]) }}" class="rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                    &larr; Back to Online Presence
                </a>

                <a href="{{ route('businesses.verification', $business) }}" class="rounded-xl bg-indigo-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-indigo-700">
                    Continue to Web Research &amp; Verification &rarr;
                </a>
            </div>
        </div>
    @endif
</div>

