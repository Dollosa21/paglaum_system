<?php

namespace Tests\Feature;

use App\Models\ApplicantAccount;
use App\Models\BeneficiaryApplication;
use App\Models\ProgramQualificationRule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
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

    public function test_applicant_can_replace_a_document_whose_stored_file_is_missing(): void
    {
        Storage::fake('local');
        $applicant = ApplicantAccount::create([
            'name' => 'Test Applicant',
            'email' => 'applicant@example.com',
            'password' => 'test-password',
            'is_active' => true,
        ]);
        $admin = User::factory()->create(['role' => 'administrator', 'is_active' => true]);
        ProgramQualificationRule::query()->create([
            'program' => 'Food Support',
            'required_documents' => ['Valid barangay ID'],
        ]);
        $record = BeneficiaryApplication::query()->create([
            'user_id' => $applicant->id,
            'reference' => 'BEN-RECOVERY1',
            'full_name' => 'Test Applicant',
            'program' => 'Food Support',
            'status' => 'Pending',
            'data' => [
                'Uploaded documents' => [[
                    'id' => 'stale-document-id',
                    'type' => 'Valid barangay ID',
                    'name' => 'old-id.jpg',
                    'mime' => 'image/jpeg',
                    'size' => 100,
                    'path' => 'application-documents/BEN-RECOVERY1/old-id.jpg',
                ]],
            ],
        ]);

        $this->actingAs($applicant, 'applicant')
            ->getJson('/applicant/applications')
            ->assertOk()
            ->assertJsonPath('data.0.missing_documents', ['Valid barangay ID'])
            ->assertJsonPath('data.0.data.Uploaded documents', []);

        $this->post('/applicant/applications/BEN-RECOVERY1/documents', [
            'documents' => [[
                'type' => 'Valid barangay ID',
                'file' => UploadedFile::fake()->createWithContent('replacement-id.pdf', "%PDF-1.4\n%%EOF"),
            ]],
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('message', 'Missing documents uploaded.');

        $documents = $record->fresh()->safeData()['Uploaded documents'];
        $this->assertCount(1, $documents);
        $this->assertNotSame('stale-document-id', $documents[0]['id']);
        $this->assertTrue(Storage::disk('local')->exists($documents[0]['path']));

        $adminResponse = $this->actingAs($admin, 'administrator')
            ->withHeader('X-Portal-Role', 'administrator')
            ->getJson('/records?type=beneficiary')
            ->assertOk();
        $listedDocuments = $adminResponse->json('data.0.data.Uploaded documents');
        $this->assertCount(1, $listedDocuments);
        $this->assertSame($documents[0]['id'], $listedDocuments[0]['id']);

        $this->get('/records/beneficiary-'.$record->id.'/documents/'.$documents[0]['id'].'?portal=administrator')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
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
