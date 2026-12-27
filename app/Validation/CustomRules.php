<?php

namespace App\Validation;

use App\Services\EmailValidationService;

class CustomRules
{
    /**
     * Validates that an email is not fake, disposable, typo-ridden,
     * and belongs to a real DNS mail domain.
     */
    public function real_email(string $value, ?string &$error = null): bool
    {
        $checkDns = ENVIRONMENT === 'production';
        $result   = (new EmailValidationService())->validate($value, $checkDns);

        if (! $result['ok']) {
            $error = (string) ($result['error'] ?? 'Please provide a real, deliverable email address.');
            return false;
        }

        return true;
    }
}
