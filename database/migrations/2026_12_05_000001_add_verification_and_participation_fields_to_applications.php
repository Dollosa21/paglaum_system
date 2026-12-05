<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const TABLES = [
        'student_applications',
        'beneficiary_applications',
        'livelihood_applications',
    ];

    public function up(): void
    {
        foreach (self::TABLES as $tableName) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName): void {
                $table->string('assistance_period', 120)->nullable();
                $table->string('residency_status', 40)->nullable()->default('Pending Verification');
                $table->string('residency_checked_by', 120)->nullable();
                $table->timestamp('residency_checked_at')->nullable();
                $table->text('residency_notes')->nullable();
                $table->string('specimen_signature_status', 40)->nullable()->default('Pending Verification');
                $table->string('specimen_signature_checked_by', 120)->nullable();
                $table->timestamp('specimen_signature_checked_at')->nullable();
                $table->text('specimen_signature_notes')->nullable();
                $table->string('claiming_status', 40)->nullable()->default('Not yet released');
                $table->timestamp('claimed_at')->nullable();
                $table->string('claimed_by', 120)->nullable();

                if ($tableName === 'livelihood_applications') {
                    $table->string('participation_status', 40)->nullable()->default('Registered');
                    $table->integer('participation_progress')->nullable()->default(0);
                    $table->string('completion_status', 40)->nullable()->default('Not completed');
                    $table->date('completion_date')->nullable();
                }
            });
        }

        foreach ([
            'student' => \App\Models\StudentApplication::class,
            'beneficiary' => \App\Models\BeneficiaryApplication::class,
            'livelihood' => \App\Models\LivelihoodApplication::class,
        ] as $type => $model) {
            $model::query()->orderBy('id')->chunkById(100, function ($records) use ($type): void {
                foreach ($records as $record) {
                    $data = $record->safeData();
                    if ($data === null) continue;

                    $period = trim((string) ($data['Assistance period'] ?? ''));
                    if ($period === '' && $type === 'student') $period = trim((string) ($data['School year'] ?? ''));
                    $period = $period !== '' ? $period : 'Not specified';
                    $data['Assistance period'] = $period;
                    $record->data = $data;

                    DB::table($record->getTable())->where('id', $record->id)->update([
                        'assistance_period' => $period,
                        'data' => $record->getAttributes()['data'],
                    ]);
                }
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $tableName) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName): void {
                $columns = [
                    'assistance_period', 'residency_status', 'residency_checked_by', 'residency_checked_at',
                    'residency_notes', 'specimen_signature_status', 'specimen_signature_checked_by',
                    'specimen_signature_checked_at', 'specimen_signature_notes', 'claiming_status',
                    'claimed_at', 'claimed_by',
                ];
                if ($tableName === 'livelihood_applications') {
                    $columns = array_merge($columns, [
                        'participation_status', 'participation_progress', 'completion_status', 'completion_date',
                    ]);
                }
                $table->dropColumn($columns);
            });
        }
    }
};
