<?php

namespace App\Support;

use App\Models\ProgramQualificationRule;

class ApplicationRequirements
{
    public static function for(string $type, ?string $program = null): array
    {
        $rule = null;

        if ($type === 'student') {
            $rule = ProgramQualificationRule::query()->where('program', 'Educational assistance')->first();
        }

        if (! $rule && $program) {
            $rule = ProgramQualificationRule::query()->where('program', trim($program))->first();
        }

        $requiredDocuments = $rule?->required_documents ?? match ($type) {
            'student' => ['Valid barangay ID', 'School enrollment document'],
            'beneficiary' => ['Valid barangay ID', 'Proof of residency'],
            default => ['Valid barangay ID', 'Project proposal'],
        };

        return [
            'program' => $rule?->program,
            'required_documents' => array_values($requiredDocuments),
            'required_activity' => $rule?->required_activity,
        ];
    }
}
