<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use App\Notifications\ApplicantPasswordResetNotification;

class ApplicantAccount extends Authenticatable
{
    use Notifiable;

    protected $table = 'applicant_accounts';

    protected $fillable = ['name', 'email', 'password', 'is_active'];

    protected $hidden = ['password', 'remember_token', 'google_id'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_active' => 'boolean',
            'email_verified_at' => 'datetime',
        ];
    }

    public function getRoleAttribute(): string
    {
        return 'applicant';
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new ApplicantPasswordResetNotification($token));
    }
}
