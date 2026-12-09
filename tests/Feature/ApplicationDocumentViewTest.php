<?php

namespace Tests\Feature;

use App\Models\BeneficiaryApplication;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ApplicationDocumentViewTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_can_view_a_valid_uploaded_document_even_when_stored_mime_is_unreliable(): void
    {
        Storage::fake('local');
        $staff = User::factory()->create(['role' => 'staff', 'is_active' => true]);
        $record = $this->applicationWithDocument('valid-id.jpg', 'application/octet-stream');
        Storage::disk('local')->put('application-documents/BEN-DOC1234/valid-id.jpg', 'test image bytes');

        $response = $this->actingAs($staff, 'staff')
            ->get('/records/beneficiary-'.$record->id.'/documents/document-id?portal=staff')
            ->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
    }

    public function test_administrator_can_view_a_pdf_document(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => 'administrator', 'is_active' => true]);
        $record = $this->applicationWithDocument('proof.pdf', 'application/octet-stream');
        Storage::disk('local')->put('application-documents/BEN-DOC1234/proof.pdf', 'test pdf bytes');

        $this->actingAs($admin, 'administrator')
            ->get('/records/beneficiary-'.$record->id.'/documents/document-id?portal=administrator')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_missing_uploaded_document_still_returns_not_found(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => 'administrator', 'is_active' => true]);
        $record = $this->applicationWithDocument('valid-id.pdf', 'application/pdf');

        $this->actingAs($admin, 'administrator')
            ->get('/records/beneficiary-'.$record->id.'/documents/document-id?portal=administrator')
            ->assertNotFound();
    }

    private function applicationWithDocument(string $filename, string $mime): BeneficiaryApplication
    {
        return BeneficiaryApplication::query()->create([
            'user_id' => null,
            'reference' => 'BEN-DOC1234',
            'full_name' => 'Test Applicant',
            'program' => 'Food Support',
            'status' => 'Pending',
            'data' => [
                'Uploaded documents' => [[
                    'id' => 'document-id',
                    'name' => $filename,
                    'mime' => $mime,
                    'path' => 'application-documents/BEN-DOC1234/'.$filename,
                ]],
            ],
        ]);
    }
}
