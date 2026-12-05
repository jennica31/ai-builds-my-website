<?php

namespace App\Http\Controllers;

use App\Http\Requests\Business\UploadFilesRequest;
use App\Models\Business;
use App\Models\BusinessFile;
use App\Services\FactVerificationService;
use App\Services\ImageAnalysisService;
use App\Services\PdfExtractionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BusinessFileController extends Controller
{
    public function __construct(
        private readonly PdfExtractionService $pdfExtractionService,
        private readonly ImageAnalysisService $imageAnalysisService,
        private readonly FactVerificationService $factVerificationService,
    ) {
    }

    public function store(UploadFilesRequest $request, Business $business): RedirectResponse
    {
        $this->authorize('update', $business);

        $category = (string) $request->input('file_category');
        $processed = 0;
        $warnings = [];

        foreach ($request->file('files', []) as $uploadedFile) {
            $mime = (string) $uploadedFile->getMimeType();
            $ext = strtolower((string) $uploadedFile->getClientOriginalExtension());

            if ($mime === 'application/pdf' || $ext === 'pdf') {
                $record = $this->pdfExtractionService->handleUpload($business, $uploadedFile, $category);
            } else {
                $record = $this->imageAnalysisService->handleUpload($business, $uploadedFile, $category);
            }

            $processed++;
            if ($record->error_message) {
                $warnings[] = $record->original_filename . ': ' . $record->error_message;
            }
        }

        $business->update(['onboarding_step' => max($business->onboarding_step, 3)]);
        $this->factVerificationService->reconcileConflicts($business);

        $redirect = redirect()->route('businesses.edit', ['business' => $business, 'step' => 3])
            ->with('status', "{$processed} file(s) uploaded and processed.");

        if ($warnings !== []) {
            $redirect->with('warning', implode(' | ', $warnings));
        }

        return $redirect;
    }

    public function replace(Request $request, Business $business, BusinessFile $file): RedirectResponse
    {
        $this->authorize('update', $business);
        abort_unless($file->business_id === $business->id, 404);

        $request->validate([
            'file' => ['required', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png,webp'],
        ]);

        $category = $file->file_category;
        $this->deleteFileAndSource($file);

        $uploadedFile = $request->file('file');
        $mime = (string) $uploadedFile->getMimeType();
        $ext = strtolower((string) $uploadedFile->getClientOriginalExtension());

        if ($mime === 'application/pdf' || $ext === 'pdf') {
            $newRecord = $this->pdfExtractionService->handleUpload($business, $uploadedFile, $category);
        } else {
            $newRecord = $this->imageAnalysisService->handleUpload($business, $uploadedFile, $category);
        }

        return redirect()->route('businesses.edit', ['business' => $business, 'step' => 3])
            ->with('status', "Replaced with {$newRecord->original_filename}.");
    }

    public function toggleApprove(Business $business, BusinessFile $file): RedirectResponse
    {
        $this->authorize('update', $business);
        abort_unless($file->business_id === $business->id, 404);

        if (! $file->isImage()) {
            return back()->withErrors(['file' => 'Private PDF documents cannot be published on the public website.']);
        }

        $file->update(['approved_for_website' => ! $file->approved_for_website]);

        return back()->with('status', $file->approved_for_website
            ? "{$file->original_filename} approved for use on your website."
            : "{$file->original_filename} removed from website media.");
    }

    public function reanalyze(Business $business, BusinessFile $file): RedirectResponse
    {
        $this->authorize('update', $business);
        abort_unless($file->business_id === $business->id, 404);

        $updated = $file->isPdf()
            ? $this->pdfExtractionService->extract($file)
            : $this->imageAnalysisService->analyze($file);

        $this->factVerificationService->reconcileConflicts($business);

        if ($updated->error_message) {
            return back()->with('warning', "{$updated->original_filename}: {$updated->error_message}");
        }

        return back()->with('status', "Re-processed {$updated->original_filename} (status: {$updated->extraction_status}).");
    }

    public function preview(Request $request, Business $business, BusinessFile $file): StreamedResponse
    {
        $this->authorize('view', $business);
        abort_unless($file->business_id === $business->id, 404);

        $mediaId = (int) $request->query('media', 0);
        if ($mediaId > 0) {
            $wm = \App\Models\WebsiteMedia::where('id', $mediaId)
                ->where('business_id', $business->id)
                ->where('business_file_id', $file->id)
                ->first();

            if ($wm && $wm->edited_file_path && Storage::disk('local')->exists($wm->edited_file_path)) {
                return Storage::disk('local')->response($wm->edited_file_path, $file->original_filename, [
                    'Content-Type' => $wm->edited_mime_type ?: $file->mime_type,
                ]);
            }
        }

        $disk = $file->storage_disk ?: 'local';
        abort_unless(Storage::disk($disk)->exists($file->stored_path), 404);

        return Storage::disk($disk)->response($file->stored_path, $file->original_filename, [
            'Content-Type' => $file->mime_type,
        ]);
    }

    public function destroy(Business $business, BusinessFile $file): RedirectResponse
    {
        $this->authorize('update', $business);
        abort_unless($file->business_id === $business->id, 404);

        $name = $file->original_filename;
        $this->deleteFileAndSource($file);

        return back()->with('status', "Removed {$name}.");
    }

    private function deleteFileAndSource(BusinessFile $file): void
    {
        $disk = $file->storage_disk ?: 'local';
        Storage::disk($disk)->delete($file->stored_path);

        if ($file->source) {
            $file->source->facts()->delete();
            $file->source->delete();
        }

        $file->delete();
    }
}

