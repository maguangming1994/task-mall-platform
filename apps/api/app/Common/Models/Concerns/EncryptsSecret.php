<?php

namespace App\Common\Models\Concerns;

use Illuminate\Support\Facades\Crypt;

trait EncryptsSecret
{
    public function secret(): ?string
    {
        if ($this->secret_encrypted === null || $this->secret_encrypted === '') {
            return null;
        }
        try {
            return Crypt::decryptString($this->secret_encrypted);
        } catch (\Throwable) {
            return null;
        }
    }

    public function setSecret(?string $plain): void
    {
        $this->secret_encrypted = ($plain === null || $plain === '')
            ? null
            : Crypt::encryptString($plain);
    }
}
