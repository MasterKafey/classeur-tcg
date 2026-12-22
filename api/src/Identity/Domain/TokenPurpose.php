<?php

declare(strict_types=1);

namespace App\Identity\Domain;

enum TokenPurpose: string
{
    case EmailConfirmation = 'email_confirmation';
    case PasswordReset = 'password_reset';
}
