<?php

namespace App\Domains\Identity;

use Illuminate\Mail\Mailable;

final class ResetMail extends Mailable
{
    public function __construct(private string $token) {}

    public function build(): self
    {
        return $this->subject('Pemulihan akun NARA')->html('<p>Token pemulihan sekali pakai berlaku 15 menit.</p><p>'.e($this->token).'</p><p>Abaikan jika Anda tidak memintanya.</p>');
    }
}
