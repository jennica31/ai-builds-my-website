<?php

namespace App\Services;

use App\Models\Business;
use App\Models\BusinessFile;
use App\Models\BusinessSource;
use App\Models\ExtractedFact;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ImageAnalysisService
{
    public function __construct(
        private readonly GeminiService $geminiService,
    ) {
    }

    /**
     * Store and validate an uploaded section image directly from the Website Builder without calling external AI Vision.
     *
     * @throws \InvalidArgumentException
     */
    public function handleDirectBuilderUpload(Business $business, UploadedFile $uploadedFile, string $category = 'image'): BusinessFile
    {
        $originalName = $this->sanitizeFilename($uploadedFile->getClientOriginalName() ?: 'image.jpg');
        $ext = strtolower($uploadedFile->getClientOriginalExtension() ?: 'jpg');
        if (! in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            $ext = 'jpg';
        }

        $storedPath = $uploadedFile->storeAs(
            "private/businesses/{$business->id}/images",
            Str::uuid()->toString() . '.' . $ext,
            'local'
        );

        $fullPath = Storage::disk('local')->path($storedPath);
        $imgInfo = @getimagesize($fullPath);
        $allowedMimes = ['image/jpeg', 'image/png', 'image/webp'];

        if ($imgInfo === false || ! in_array((string) ($imgInfo['mime'] ?? ''), $allowedMimes, true)) {
            Storage::disk('local')->delete($storedPath);
            throw new \InvalidArgumentException('Uploaded file must be a valid JPG, JPEG, PNG, or WebP image.');
        }

        $source = BusinessSource::create([
            'business_id' => $business->id,
            'source_type' => BusinessSource::TYPE_UPLOADED_IMAGE,
            'source_url' => null,
            'source_label' => 'Builder Uploaded Image: ' . $originalName,
            'retrieval_status' => BusinessSource::STATUS_SUCCESS,
            'retrieved_content' => 'Direct builder section image upload: ' . $originalName,
            'retrieved_at' => Carbon::now(),
        ]);

        return BusinessFile::create([
            'business_id' => $business->id,
            'source_id' => $source->id,
            'file_category' => $category,
            'original_filename' => $originalName,
            'stored_path' => $storedPath,
            'storage_disk' => 'local',
            'mime_type' => (string) $imgInfo['mime'],
            'file_size' => (int) $uploadedFile->getSize(),
            'extraction_status' => BusinessFile::EXTRACTION_COMPLETED,
            'ai_observations' => [
                'visual_summary' => "Owner uploaded photo ({$imgInfo[0]}x{$imgInfo[1]} px)",
                'width' => (int) $imgInfo[0],
                'height' => (int) $imgInfo[1],
            ],
            'approved_for_website' => true,
        ]);
    }

    public function handleUpload(Business $business, UploadedFile $uploadedFile, string $category = 'image'): BusinessFile
    {
        $originalName = $this->sanitizeFilename($uploadedFile->getClientOriginalName() ?: 'image.jpg');
        $ext = strtolower($uploadedFile->getClientOriginalExtension() ?: 'jpg');
        if (! in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            $ext = 'jpg';
        }

        $storedPath = $uploadedFile->storeAs(
            "private/businesses/{$business->id}/images",
            Str::uuid()->toString() . '.' . $ext,
            'local'
        );

        $source = BusinessSource::create([
            'business_id' => $business->id,
            'source_type' => BusinessSource::TYPE_UPLOADED_IMAGE,
            'source_url' => null,
            'source_label' => 'Uploaded Image: ' . $originalName,
            'retrieval_status' => BusinessSource::STATUS_PENDING,
            'retrieved_at' => Carbon::now(),
        ]);

        $file = BusinessFile::create([
            'business_id' => $business->id,
            'source_id' => $source->id,
            'file_category' => $category,
            'original_filename' => $originalName,
            'stored_path' => $storedPath,
            'storage_disk' => 'local',
            'mime_type' => $uploadedFile->getMimeType() ?: 'image/jpeg',
            'file_size' => (int) $uploadedFile->getSize(),
            'extraction_status' => BusinessFile::EXTRACTION_PENDING,
            'approved_for_website' => true,
        ]);

        return $this->analyze($file);
    }

    public function analyze(BusinessFile $file): BusinessFile
    {
        $disk = $file->storage_disk ?: 'local';
        $source = $file->source;

        if (! Storage::disk($disk)->exists($file->stored_path)) {
            $file->update([
                'extraction_status' => BusinessFile::EXTRACTION_FAILED,
                'error_message' => 'Uploaded image could not be found in private storage.',
            ]);

            return $file->fresh();
        }

        $fullPath = Storage::disk($disk)->path($file->stored_path);
        if (@getimagesize($fullPath) === false) {
            $file->update([
                'extraction_status' => BusinessFile::EXTRACTION_FAILED,
                'error_message' => 'Uploaded file is not a valid readable image.',
            ]);
            if ($source) {
                $source->update([
                    'retrieval_status' => BusinessSource::STATUS_FAILED,
                    'error_message' => 'Invalid image content.',
                ]);
            }

            return $file->fresh();
        }

        if (! $this->geminiService->isConfigured()) {
            $file->update([
                'extraction_status' => BusinessFile::EXTRACTION_COMPLETED,
                'ai_observations' => [
                    'visual_summary' => 'Image stored securely. Configure GEMINI_API_KEY for automatic visual inspection.',
                    'needs_confirmation' => true,
                ],
                'error_message' => null,
            ]);
            if ($source) {
                $source->update([
                    'retrieval_status' => BusinessSource::STATUS_PARTIAL,
                    'retrieved_content' => 'Image stored: ' . $file->original_filename,
                    'retrieved_at' => Carbon::now(),
                ]);
            }

            return $file->fresh();
        }

        $bytes = Storage::disk($disk)->get($file->stored_path);
        $analysis = $this->geminiService->analyzeImage($bytes, $file->mime_type, $file->original_filename, $file->business);

        if (! $analysis['success']) {
            $file->update([
                'extraction_status' => BusinessFile::EXTRACTION_PARTIAL,
                'error_message' => $analysis['error'] ?? 'Image stored, but visual AI inspection was unavailable.',
            ]);
            if ($source) {
                $source->update([
                    'retrieval_status' => BusinessSource::STATUS_PARTIAL,
                    'error_message' => $analysis['error'],
                    'retrieved_at' => Carbon::now(),
                ]);
            }

            return $file->fresh();
        }

        $data = $analysis['data'] ?? [];
        $summary = trim((string) ($data['visual_summary'] ?? ''));
        $visibleText = trim((string) ($data['visible_text'] ?? ''));

        $file->update([
            'extraction_status' => BusinessFile::EXTRACTION_COMPLETED,
            'extracted_text' => $visibleText !== '' ? $visibleText : $summary,
            'ai_observations' => $data,
            'error_message' => null,
        ]);

        if ($source) {
            $content = implode("\n", array_filter([
                $summary !== '' ? 'Visual Observation (unverified): ' . $summary : null,
                $visibleText !== '' ? 'Visible Text: ' . $visibleText : null,
            ]));

            $source->update([
                'retrieval_status' => BusinessSource::STATUS_SUCCESS,
                'retrieved_content' => $content,
                'retrieval_metadata' => $data,
                'error_message' => null,
                'retrieved_at' => Carbon::now(),
            ]);

            if ($visibleText !== '') {
                ExtractedFact::updateOrCreate(
                    [
                        'business_id' => $file->business_id,
                        'source_id' => $source->id,
                        'fact_key' => 'other',
                    ],
                    [
                        'fact_label' => 'Image Observation (' . $file->original_filename . ')',
                        'fact_value' => $visibleText,
                        'structured_value' => $data,
                        'confidence_level' => 'low',
                        'verification_status' => ExtractedFact::STATUS_NEEDS_CONFIRMATION,
                    ]
                );
            }
        }

        return $file->fresh();
    }

    private function sanitizeFilename(string $filename): string
    {
        $base = basename($filename);
        $clean = preg_replace('/[^A-Za-z0-9._\- ]+/', '_', $base);

        return substr(trim((string) $clean) ?: 'image.jpg', 0, 200);
    }
}

