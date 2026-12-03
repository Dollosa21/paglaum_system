<?php

namespace App\Models\Concerns;

use Illuminate\Contracts\Encryption\DecryptException;

trait ReadsEncryptedApplicationData
{
    public function safeData(): ?array
    {
        if ($this->getRawOriginal('data') === null || $this->getRawOriginal('data') === '') {
            return [];
        }

        try {
            $data = $this->getAttribute('data');
            return is_array($data) ? $data : [];
        } catch (DecryptException) {
            return null;
        }
    }
}
