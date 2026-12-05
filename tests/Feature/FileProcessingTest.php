<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\BusinessFile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FileProcessingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Keep automated file tests deterministic without relying on external Gemini network latency.
        config()->set('services.gemini.api_key', '');
    }

    private function buildMinimalTextPdf(string $text): string
    {
        $escaped = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);
        $stream = "BT /F1 12 Tf 72 720 Td ({$escaped}) Tj ET";
        $len = strlen($stream);

        $objects = [
            "1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n",
            "2 0 obj\n<< /Type /Pages /Kids [3 0 R] /Count 1 >>\nendobj\n",
            "3 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>\nendobj\n",
            "4 0 obj\n<< /Length {$len} >>\nstream\n{$stream}\nendstream\nendobj\n",
            "5 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>\nendobj\n",
        ];

        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $obj) {
            $offsets[] = strlen($pdf);
            $pdf .= $obj;
        }
        $xrefOffset = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";
        for ($i = 1; $i <= count($objects); $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }
        $pdf .= "trailer\n<< /Size " . (count($objects) + 1) . " /Root 1 0 R >>\nstartxref\n{$xrefOffset}\n%%EOF";

        return $pdf;
    }

    public function test_valid_pdf_is_stored_privately_and_text_and_facts_are_extracted(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $business = Business::create(['user_id' => $user->id, 'name' => 'Aura Salon', 'city' => 'Bengaluru']);

        $pdfBytes = $this->buildMinimalTextPdf('Aura Salon Bengaluru Haircut Rs 499 Contact +91 9811122233 Email care@aurasalon.in');
        $file = UploadedFile::fake()->createWithContent('aura-menu.pdf', $pdfBytes);

        $this->actingAs($user)->post("/businesses/{$business->id}/files", [
            'file_category' => 'price_list',
            'files' => [$file],
        ])->assertRedirect();

        $record = BusinessFile::firstOrFail();
        $this->assertSame('aura-menu.pdf', $record->original_filename);
        $this->assertSame(BusinessFile::EXTRACTION_COMPLETED, $record->extraction_status);
        $this->assertStringContainsString('Haircut Rs 499', (string) $record->extracted_text);
        $this->assertFalse($record->approved_for_website);

        $this->assertDatabaseHas('extracted_facts', [
            'business_id' => $business->id,
            'fact_key' => 'email',
            'fact_value' => 'care@aurasalon.in',
        ]);
    }

    public function test_invalid_or_empty_pdf_and_unsupported_files_are_handled_gracefully(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $business = Business::create(['user_id' => $user->id, 'name' => 'Test Biz', 'city' => 'Delhi']);

        // Unsupported executable rejected by validation
        $badExt = UploadedFile::fake()->create('payload.exe', 20, 'application/octet-stream');
        $this->actingAs($user)->post("/businesses/{$business->id}/files", [
            'file_category' => 'pdf_document',
            'files' => [$badExt],
        ])->assertSessionHasErrors('files.0');

        // Corrupted PDF missing %PDF- header marked failed without fabricating text
        $corruptPdf = UploadedFile::fake()->createWithContent('corrupt.pdf', 'not really a pdf');
        $this->actingAs($user)->post("/businesses/{$business->id}/files", [
            'file_category' => 'pdf_document',
            'files' => [$corruptPdf],
        ])->assertRedirect();

        $corruptRecord = BusinessFile::where('original_filename', 'corrupt.pdf')->firstOrFail();
        $this->assertSame(BusinessFile::EXTRACTION_FAILED, $corruptRecord->extraction_status);

        // Empty/scanned PDF with no selectable text marked scanned_or_empty
        $emptyPdf = UploadedFile::fake()->createWithContent('scan.pdf', $this->buildMinimalTextPdf(' '));
        $this->actingAs($user)->post("/businesses/{$business->id}/files", [
            'file_category' => 'pdf_document',
            'files' => [$emptyPdf],
        ])->assertRedirect();

        $scanRecord = BusinessFile::where('original_filename', 'scan.pdf')->firstOrFail();
        $this->assertSame(BusinessFile::EXTRACTION_SCANNED_OR_EMPTY, $scanRecord->extraction_status);
    }

    public function test_image_upload_preserves_original_filename(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $business = Business::create(['user_id' => $user->id, 'name' => 'Spice Cafe', 'city' => 'Pune']);

        $image = UploadedFile::fake()->image('signature-latte.jpg', 800, 600);

        $this->actingAs($user)->post("/businesses/{$business->id}/files", [
            'file_category' => 'product_photo',
            'files' => [$image],
        ])->assertRedirect();

        $record = BusinessFile::firstOrFail();
        $this->assertSame('signature-latte.jpg', $record->original_filename);
        $this->assertTrue($record->approved_for_website);
        Storage::disk('local')->assertExists($record->stored_path);
    }

    public function test_image_upload_gracefully_records_partial_when_vision_api_errors(): void
    {
        Storage::fake('local');
        config()->set('services.gemini.api_key', 'test-key');

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response(['error' => ['message' => 'Unavailable']], 503),
        ]);

        $user = User::factory()->create();
        $business = Business::create(['user_id' => $user->id, 'name' => 'Spice Cafe', 'city' => 'Pune']);
        $image = UploadedFile::fake()->image('dish.jpg', 640, 480);

        $this->actingAs($user)->post("/businesses/{$business->id}/files", [
            'file_category' => 'product_photo',
            'files' => [$image],
        ])->assertRedirect();

        $record = BusinessFile::firstOrFail();
        $this->assertSame(BusinessFile::EXTRACTION_PARTIAL, $record->extraction_status);
        $this->assertTrue($record->approved_for_website);
    }
}

