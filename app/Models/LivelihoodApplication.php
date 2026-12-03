<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\ReadsEncryptedApplicationData;

class LivelihoodApplication extends Model
{
    use ReadsEncryptedApplicationData;

    protected $fillable = ['user_id', 'reference', 'full_name', 'project_name', 'program', 'status', 'release_date', 'release_amount', 'data', 'submitted_at'];

    protected function casts(): array
    {
        return ['release_date' => 'date:Y-m-d', 'release_amount' => 'decimal:2', 'data' => 'encrypted:array', 'submitted_at' => 'datetime'];
    }
}
