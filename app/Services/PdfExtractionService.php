<?php

namespace App\Services;

use App\Models\Business;
use App\Models\BusinessFile;
use App\Models\BusinessSource;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Smalot\PdfParser\Parser;

class PdfExtractionService
{
    public function __construct(
        private readonly GeminiService $geminiService,
        private readonly BusinessFactExtractionService $factExtractionService,
        private readonly FactVerificationService $factVerificationService,
    ) {
    }

    public function handleUpload(Business $business, UploadedFile $uploadedFile, string $category = 'pdf_document'): BusinessFile
    {
        $originalName = $this->sanitizeFilename($uploadedFile->getClientOriginalName() ?: 'document.pdf');
        $storedPath = $uploadedFile->storeAs(
            "private/businesses/{$business->id}/documents",
            Str::uuid()->toString() . '.pdf',
            'local'
        );

        $source = BusinessSource::create([
            'business_id' => $business->id,
            'source_type' => BusinessSource::TYPE_UPLOADED_PDF,
            'source_url' => null,
            'source_label' => 'Uploaded PDF: ' . $originalName,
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
            'mime_type' => $uploadedFile->getMimeType() ?: 'application/pdf',
            'file_size' => (int) $uploadedFile->getSize(),
            'extraction_status' => BusinessFile::EXTRACTION_PENDING,
            'approved_for_website' => false,
        ]);

        return $this->extract($file);
    }

    public function extract(BusinessFile $file): BusinessFile
    {
        $disk = $file->storage_disk ?: 'local';
        $source = $file->source;

        if (! Storage::disk($disk)->exists($file->stored_path)) {
            return $this->markFailure($file, $source, BusinessFile::EXTRACTION_FAILED, 'Uploaded PDF file could not be found in private storage.');
        }

        $bytes = Storage::disk($disk)->get($file->stored_path);
        if ($bytes === '' || ! str_starts_with($bytes, '%PDF-')) {
            return $this->markFailure(
                $file,
                $source,
                BusinessFile::EXTRACTION_FAILED,
                'Invalid or corrupted PDF file (missing PDF signature). Please upload a valid PDF or enter details manually.'
            );
        }

        $extractedText = '';
        $parsedPdf = null;
        try {
            $parser = new Parser();
            $parsedPdf = $parser->parseContent($bytes);
            $extractedText = trim((string) $parsedPdf->getText());
        } catch (\Throwable $e) {
            Log::info('PDF parser could not parse uploaded PDF', ['file_id' => $file->id, 'error' => $e->getMessage()]);
            $extractedText = '';
        }

        $meaningfulChars = strlen(preg_replace('/[^A-Za-z0-9]/', '', $extractedText));

        if ($meaningfulChars < 30) {
            // Possibly a scanned or image-only PDF. Try Gemini vision/document extraction if file <= 4 MB and configured.
            if (strlen($bytes) <= 4 * 1024 * 1024 && $this->geminiService->isConfigured()) {
                $ocr = $this->geminiService->extractTextFromDocument($bytes, 'application/pdf', $file->original_filename);
                if ($ocr['success'] && $ocr['text']) {
                    $extractedText = $ocr['text'];
                    $meaningfulChars = strlen(preg_replace('/[^A-Za-z0-9]/', '', $extractedText));
                }
            }
        }

        if ($meaningfulChars < 30) {
            return $this->markFailure(
                $file,
                $source,
                BusinessFile::EXTRACTION_SCANNED_OR_EMPTY,
                'This PDF appears to be empty or a scanned image without selectable text. Please upload a searchable PDF, a clear photo, or enter the details manually.'
            );
        }

        $file->update([
            'extraction_status' => BusinessFile::EXTRACTION_COMPLETED,
            'extracted_text' => $extractedText,
            'error_message' => null,
        ]);

        $extractedImageIds = $this->extractEmbeddedImages($parsedPdf, $bytes, $file, $source);

        if ($source) {
            $source->update([
                'retrieval_status' => BusinessSource::STATUS_SUCCESS,
                'retrieved_content' => $extractedText,
                'retrieval_metadata' => [
                    'original_filename' => $file->original_filename,
                    'file_category' => $file->file_category,
                    'char_count' => strlen($extractedText),
                    'extracted_image_file_ids' => $extractedImageIds,
                ],
                'error_message' => null,
                'retrieved_at' => Carbon::now(),
            ]);

            $this->factExtractionService->extractFromSource($file->business, $source);
            $this->factVerificationService->reconcileConflicts($file->business);
        }

        return $file->fresh();
    }

    /**
     * Extract usable embedded photographs from an uploaded PDF without pulling in tiny icons, masks, or flat tables.
     *
     * @return list<int>
     */
    public function extractEmbeddedImages(mixed $parsedPdf, string $pdfBytes, BusinessFile $parentFile, ?BusinessSource $source = null, int $maxImages = 6): array
    {
        if (! function_exists('imagecreatefromstring')) {
            return [];
        }

        $candidateStreams = [];

        if ($parsedPdf !== null && method_exists($parsedPdf, 'getObjectsByType')) {
            try {
                $xObjects = $parsedPdf->getObjectsByType('XObject');
                foreach ($xObjects as $xObject) {
                    if (! method_exists($xObject, 'getHeader') || ! method_exists($xObject, 'getContent')) {
                        continue;
                    }

                    $header = $xObject->getHeader();
                    $subtype = (string) ($header->get('Subtype')?->getContent() ?? '');
                    if (strcasecmp($subtype, 'Image') !== 0) {
                        continue;
                    }

                    $isMask = strtolower((string) ($header->get('ImageMask')?->getContent() ?? 'false')) === 'true';
                    $hasSmaskOnly = $header->get('BitsPerComponent') !== null && (int) $header->get('BitsPerComponent')->getContent() === 1;
                    if ($isMask || $hasSmaskOnly) {
                        continue;
                    }

                    $width = (int) ($header->get('Width')?->getContent() ?? 0);
                    $height = (int) ($header->get('Height')?->getContent() ?? 0);
                    $content = (string) $xObject->getContent();
                    if ($content === '') {
                        continue;
                    }

                    $candidateStreams[] = [
                        'bytes' => $content,
                        'width' => $width,
                        'height' => $height,
                        'filter' => (string) ($header->get('Filter')?->getContent() ?? ''),
                    ];
                }
            } catch (\Throwable $e) {
                Log::info('PDF XObject image inspection skipped', ['file_id' => $parentFile->id, 'error' => $e->getMessage()]);
            }
        }

        // Also scan raw JPEG streams embedded inside PDF objects as fallback when parser leaves compressed streams undecoded.
        if ($candidateStreams === [] && preg_match_all('/\xFF\xD8\xFF[\s\S]{1000,}?\xFF\xD9/s', $pdfBytes, $jpegMatches)) {
            foreach (array_slice($jpegMatches[0], 0, 10) as $jpegBlob) {
                $candidateStreams[] = [
                    'bytes' => $jpegBlob,
                    'width' => 0,
                    'height' => 0,
                    'filter' => 'DCTDecode',
                ];
            }
        }

        if ($candidateStreams === []) {
            return [];
        }

        $savedIds = [];
        $seenHashes = [];

        foreach ($candidateStreams as $index => $candidate) {
            if (count($savedIds) >= $maxImages) {
                break;
            }

            $raw = $candidate['bytes'];
            if (strlen($raw) < 2500) {
                continue;
            }

            $gdImage = @imagecreatefromstring($raw);
            if (! $gdImage) {
                continue;
            }

            $width = imagesx($gdImage);
            $height = imagesy($gdImage);
            if ($width < 180 || $height < 180) {
                imagedestroy($gdImage);
                continue;
            }

            $ratio = $width / max(1, $height);
            if ($ratio < 0.35 || $ratio > 3.0) {
                imagedestroy($gdImage);
                continue;
            }

            if (! $this->isUsablePhotograph($gdImage, $width, $height)) {
                imagedestroy($gdImage);
                continue;
            }

            ob_start();
            imagejpeg($gdImage, null, 88);
            $encodedJpeg = (string) ob_get_clean();
            imagedestroy($gdImage);

            if ($encodedJpeg === '') {
                continue;
            }

            $hash = sha1($encodedJpeg);
            if (isset($seenHashes[$hash])) {
                continue;
            }
            $seenHashes[$hash] = true;

            $baseName = pathinfo($parentFile->original_filename, PATHINFO_FILENAME) ?: 'document';
            $filename = $this->sanitizeFilename($baseName . '-photo-' . (count($savedIds) + 1) . '.jpg');
            $storedPath = "private/businesses/{$parentFile->business_id}/pdf_images/" . Str::uuid()->toString() . '.jpg';

            Storage::disk('local')->put($storedPath, $encodedJpeg);

            $extractedFile = BusinessFile::updateOrCreate(
                [
                    'business_id' => $parentFile->business_id,
                    'source_id' => $source?->id,
                    'file_category' => 'pdf_extracted_image',
                    'original_filename' => $filename,
                ],
                [
                    'stored_path' => $storedPath,
                    'storage_disk' => 'local',
                    'mime_type' => 'image/jpeg',
                    'file_size' => strlen($encodedJpeg),
                    'extraction_status' => BusinessFile::EXTRACTION_COMPLETED,
                    'extracted_text' => "Embedded photograph extracted from {$parentFile->original_filename} ({$width}x{$height}).",
                    'error_message' => null,
                    'approved_for_website' => true,
                ]
            );

            $savedIds[] = $extractedFile->id;
        }

        return $savedIds;
    }

    /**
     * Reject mostly flat, blank, or 1-color table/graphic boxes.
     */
    private function isUsablePhotograph(mixed $gdImage, int $width, int $height): bool
    {
        $buckets = [];
        $stepX = max(1, (int) floor($width / 12));
        $stepY = max(1, (int) floor($height / 12));
        $nonWhitePixels = 0;
        $totalSampled = 0;

        for ($x = 0; $x < $width; $x += $stepX) {
            for ($y = 0; $y < $height; $y += $stepY) {
                $totalSampled++;
                $rgb = imagecolorat($gdImage, $x, $y);
                $r = ($rgb >> 16) & 0xFF;
                $g = ($rgb >> 8) & 0xFF;
                $b = $rgb & 0xFF;

                if ($r < 245 || $g < 245 || $b < 245) {
                    $nonWhitePixels++;
                }

                $bucket = (((int) ($r / 32)) << 6) | (((int) ($g / 32)) << 3) | ((int) ($b / 32));
                $buckets[$bucket] = true;
            }
        }

        return $nonWhitePixels >= (int) ($totalSampled * 0.15) && count($buckets) >= 6;
    }

    private function markFailure(BusinessFile $file, ?BusinessSource $source, string $status, string $message): BusinessFile
    {
        $file->update([
            'extraction_status' => $status,
            'error_message' => $message,
        ]);

        if ($source) {
            $source->update([
                'retrieval_status' => BusinessSource::STATUS_FAILED,
                'error_message' => $message,
                'retrieved_at' => Carbon::now(),
            ]);
        }

        return $file->fresh();
    }

    private function sanitizeFilename(string $filename): string
    {
        $base = basename($filename);
        $clean = preg_replace('/[^A-Za-z0-9._\- ]+/', '_', $base);

        return substr(trim((string) $clean) ?: 'document.pdf', 0, 200);
    }
}

