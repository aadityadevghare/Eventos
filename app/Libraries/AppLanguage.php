<?php

namespace App\Libraries;

use CodeIgniter\Language\Language;

/**
 * AppLanguage
 * Extends CodeIgniter's Language service so placeholder interpolation
 * ({field}, {param}, {value}, {0}) works cleanly even when PHP's ext-intl
 * MessageFormatter extension is not enabled in local XAMPP PHP builds.
 */
class AppLanguage extends Language
{
    // =========================================================================
    // SECTION 1: PLACEHOLDER MESSAGE FORMATTING FALLBACK
    // =========================================================================
    protected function formatMessage($message, array $args = [])
    {
        if ($args === []) {
            return $message;
        }

        if ($this->intlSupport) {
            return parent::formatMessage($message, $args);
        }

        if (is_array($message)) {
            foreach ($message as $index => $value) {
                $message[$index] = $this->formatMessage($value, $args);
            }

            return $message;
        }

        $replacements = [];
        foreach ($args as $key => $value) {
            if (is_scalar($value) || $value === null) {
                $replacements['{' . $key . '}'] = (string) $value;
            }
        }

        return strtr((string) $message, $replacements);
    }
}
