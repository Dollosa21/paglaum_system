<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\ReadsEncryptedApplicationData;

class BeneficiaryApplication extends Model
{
    use ReadsEncryptedApplicationData;

    protected $fillable = ['user_id', 'reference', 'full_name', 'birth_date', 'program', 'status', 'release_date', 'release_amount', 'data', 'submitted_at', 'assistance_period', 'residency_status', 'residency_checked_by', 'residency_checked_at', 'residency_notes', 'specimen_signature_status', 'specimen_signature_checked_by', 'specimen_signature_checked_at', 'specimen_signature_notes', 'claiming_status', 'claimed_at', 'claimed_by'];

    protected function casts(): array
    {
        return ['birth_date' => 'date:Y-m-d', 'release_date' => 'date:Y-m-d', 'release_amount' => 'decimal:2', 'residency_checked_at' => 'datetime', 'specimen_signature_checked_at' => 'datetime', 'claimed_at' => 'datetime', 'data' => 'encrypted:array', 'submitted_at' => 'datetime'];
    }
}
