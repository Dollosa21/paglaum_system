<?php

namespace Tests\Feature;

use App\Models\BeneficiaryApplication;
use App\Models\LivelihoodApplication;
use App\Models\ProgramQualificationRule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ApplicationPeriodAndReviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_walk_in_duplicates_are_scoped_to_program_and_assistance_period(): void
    {
        $admin = User::factory()->create(['role' => 'administrator', 'is_active' => true]);
        ProgramQualificationRule::query()->create(['program' => 'Food Support', 'required_documents' => []]);
        ProgramQualificationRule::query()->create(['program' => 'Medical Support', 'required_documents' => []]);

        $this->actingAs($admin, 'administrator')
            ->withHeader('X-Portal-Role', 'administrator')
            ->postJson('/records', ['type' => 'beneficiary', 'data' => $this->beneficiaryData()])
            ->assertCreated();

        $this->postJson('/records', ['type' => 'beneficiary', 'data' => $this->beneficiaryData()])
            ->assertUnprocessable();

        $otherPeriod = $this->beneficiaryData();
        $otherPeriod['Assistance period'] = '2027';
        $this->postJson('/records', ['type' => 'beneficiary', 'data' => $otherPeriod])->assertCreated();

        $otherProgram = $this->beneficiaryData();
        $otherProgram['Assistance program'] = 'Medical Support';
        $this->postJson('/records', ['type' => 'beneficiary', 'data' => $otherProgram])->assertCreated();
    }

    public function test_released_application_blocks_a_second_release_for_same_program_and_period(): void
    {
        $admin = User::factory()->create(['role' => 'administrator', 'is_active' => true]);
        ProgramQualificationRule::query()->create(['program' => 'Food Support', 'required_documents' => []]);
        $this->actingAs($admin, 'administrator')
            ->withHeader('X-Portal-Role', 'administrator')
            ->postJson('/records', ['type' => 'beneficiary', 'data' => $this->beneficiaryData()])
            ->assertCreated();

        BeneficiaryApplication::query()->firstOrFail()->update(['status' => 'Released']);

        $this->postJson('/records', ['type' => 'beneficiary', 'data' => $this->beneficiaryData()])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Assistance for this applicant, program, and period has already been released.');
    }

    public function test_review_columns_exist_and_staff_can_update_verification_and_claiming_only(): void
    {
        $admin = User::factory()->create(['role' => 'administrator', 'is_active' => true]);
        $staff = User::factory()->create(['role' => 'staff', 'is_active' => true]);
        ProgramQualificationRule::query()->create(['program' => 'Food Support', 'required_documents' => []]);
        $this->actingAs($admin, 'administrator')
            ->withHeader('X-Portal-Role', 'administrator')
            ->postJson('/records', ['type' => 'beneficiary', 'data' => $this->beneficiaryData()])
            ->assertCreated();

        $application = BeneficiaryApplication::query()->firstOrFail();
        $this->assertSame('2026', $application->assistance_period);
        $this->assertSame('2026', $application->safeData()['Assistance period']);
        $this->assertTrue(Schema::hasColumns('beneficiary_applications', [
            'assistance_period', 'residency_status', 'residency_checked_by', 'residency_checked_at',
            'residency_notes', 'specimen_signature_status', 'specimen_signature_checked_by',
            'specimen_signature_checked_at', 'specimen_signature_notes', 'claiming_status',
            'claimed_at', 'claimed_by',
        ]));
        $this->assertTrue(Schema::hasColumns('student_applications', [
            'assistance_period', 'residency_status', 'specimen_signature_status', 'claiming_status',
        ]));
        $this->assertTrue(Schema::hasColumns('livelihood_applications', [
            'assistance_period', 'residency_status', 'specimen_signature_status', 'claiming_status',
            'participation_status', 'participation_progress', 'completion_status', 'completion_date',
        ]));
        $this->assertSame('integer', (new LivelihoodApplication())->getCasts()['participation_progress']);

        $this->actingAs($staff, 'staff')
            ->withHeader('X-Portal-Role', 'staff')
            ->patchJson('/records/beneficiary-' . $application->id, [
                'residency_status' => 'Verified',
                'residency_notes' => 'Confirmed at the barangay office.',
                'specimen_signature_status' => 'Verified',
                'claiming_status' => 'Claimed',
            ])
            ->assertOk();

        $application->refresh();
        $this->assertSame('Verified', $application->residency_status);
        $this->assertSame('Verified', $application->specimen_signature_status);
        $this->assertSame('Claimed', $application->claiming_status);
        $this->assertNotNull($application->claimed_at);
        $this->assertSame($staff->name, $application->claimed_by);

        $this->patchJson('/records/beneficiary-' . $application->id, ['status' => 'Approved'])
            ->assertForbidden();

        $livelihood = LivelihoodApplication::query()->create([
            'reference' => 'LIV-REVIEW1',
            'full_name' => 'Project Owner',
            'project_name' => 'Community Garden',
            'program' => 'Livelihood Support',
            'status' => 'Pending',
            'data' => [],
            'assistance_period' => '2026',
        ]);
        $this->patchJson('/records/livelihood-' . $livelihood->id, [
            'participation_status' => 'In Training',
            'participation_progress' => 40,
            'completion_status' => 'Completed',
            'completion_date' => '2026-11-30',
        ])->assertOk();
        $livelihood->refresh();
        $this->assertSame('In Training', $livelihood->participation_status);
        $this->assertSame(40, $livelihood->participation_progress);
        $this->assertSame('Completed', $livelihood->completion_status);
        $this->assertSame('2026-11-30', $livelihood->completion_date->format('Y-m-d'));
    }

    private function beneficiaryData(): array
    {
        return [
            'First name' => 'Jamie',
            'Last name' => 'Example',
            'Birth date' => '1990-01-01',
            'Contact number' => '09123456789',
            'Complete address' => 'Barangay Paglaum',
            'Assistance program' => 'Food Support',
            'Requested assistance' => 'Food package',
            'Assistance period' => '2026',
        ];
    }
}
