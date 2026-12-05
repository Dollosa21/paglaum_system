<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\ReadsEncryptedApplicationData;

class LivelihoodApplication extends Model
{
    use ReadsEncryptedApplicationData;

    protected $fillable = ['user_id', 'reference', 'full_name', 'project_name', 'program', 'status', 'release_date', 'release_amount', 'data', 'submitted_at', 'assistance_period', 'residency_status', 'residency_checked_by', 'residency_checked_at', 'residency_notes', 'specimen_signature_status', 'specimen_signature_checked_by', 'specimen_signature_checked_at', 'specimen_signature_notes', 'claiming_status', 'claimed_at', 'claimed_by', 'participation_status', 'participation_progress', 'completion_status', 'completion_date'];

    protected function casts(): array
    {
        return ['release_date' => 'date:Y-m-d', 'completion_date' => 'date:Y-m-d', 'residency_checked_at' => 'datetime', 'specimen_signature_checked_at' => 'datetime', 'claimed_at' => 'datetime', 'participation_progress' => 'integer', 'data' => 'encrypted:array', 'submitted_at' => 'datetime'];
    }
}
