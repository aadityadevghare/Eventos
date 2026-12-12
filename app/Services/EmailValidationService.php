<?php

namespace App\Services;

/**
 * Strict Real-Email Validation Service.
 * Prevents fake, disposable, typo-ridden, or non-existent email domains
 * via format checks, disposable-domain blocklists, typo hints, and live DNS MX/A checks.
 */
class EmailValidationService
{
    /** @var list<string> */
    private array $disposableDomains = [
        'mailinator.com', 'mailinator.net', 'mailinator.org', 'mailinator2.com',
        'tempmail.com', 'temp-mail.org', 'temp-mail.io', 'temp-mail.ru',
        '10minutemail.com', '10minutemail.net', '10minemail.com',
        'guerrillamail.com', 'guerrillamail.net', 'guerrillamail.org', 'guerrillamailblock.com',
        'sharklasers.com', 'grr.la', 'pokemail.net',
        'yopmail.com', 'yopmail.fr', 'yopmail.net',
        'trashmail.com', 'trashmail.net', 'trashmail.org', 'trash-mail.com',
        'throwawaymail.com', 'throwaway.email',
        'getnada.com', 'nada.email', 'dropmail.me',
        'maildrop.cc', 'dispostable.com', 'mohmal.com',
        'emailondeck.com', 'burnermail.io', 'fakeinbox.com',
        'mintemail.com', 'mytemp.email', 'mailnesia.com',
        'mailcatch.com', 'spamgourmet.com', 'spambog.com',
        'tempinbox.com', 'harakirimail.com', 'incognitomail.org',
        'mailnull.com', 'spambox.us', 'tempail.com',
        'tmail.ws', 'tmpmail.org', 'tmpmail.net',
        'crazymailing.com', '1secmail.com', '1secmail.org', '1secmail.net',
        'inboxbear.com', 'getairmail.com', 'mailtemp.net',
        'anonymbox.com', 'binkmail.com', 'bobmail.info',
        'chammy.info', 'devnullmail.com', 'dodgeit.com',
        'e4ward.com', 'filzmail.com', 'gishpuppy.com',
        'jetable.org', 'kasmail.com', 'klzlk.com',
        'kurzepost.de', 'lhsdv.com', 'lookugly.com',
        'meltmail.com', 'mt2014.com', 'mytrashmail.com',
        'nervmich.net', 'nospamfor.us', 'nowmymail.com',
        'objectmail.com', 'oneoffemail.com', 'pookmail.com',
        'proxymail.eu', 'rcpt.at', 'recode.me',
        'rtrtr.com', 'safersignup.de', 'sogetthis.com',
        'soodonims.com', 'spam4.me', 'spamavert.com',
        'spamfree24.org', 'spamhole.com', 'spaml.com',
        'superrito.com', 'suremail.info', 'teleworm.us',
        'thankyou2010.com', 'trbvm.com', 'wegwerfmail.de',
        'example.com', 'example.org', 'example.net',
        'test.com', 'test.org', 'fake.com', 'fakeemail.com',
        'dummy.com', 'dummyemail.com', 'invalid.com', 'localhost',
    ];

    /** @var array<string, string> */
    private array $typoSuggestions = [
        'gamil.com'   => 'gmail.com',
        'gmial.com'   => 'gmail.com',
        'gmal.com'    => 'gmail.com',
        'gnail.com'   => 'gmail.com',
        'gmail.co'    => 'gmail.com',
        'gmail.con'   => 'gmail.com',
        'gmail.cm'    => 'gmail.com',
        'gmail.om'    => 'gmail.com',
        'gmai.com'    => 'gmail.com',
        'yaho.com'    => 'yahoo.com',
        'yahooo.com'  => 'yahoo.com',
        'yhoo.com'    => 'yahoo.com',
        'yahoo.con'   => 'yahoo.com',
        'hotmal.com'  => 'hotmail.com',
        'hotmial.com' => 'hotmail.com',
        'hotmail.con' => 'hotmail.com',
        'outlok.com'  => 'outlook.com',
        'outllok.com' => 'outlook.com',
        'outlook.con' => 'outlook.com',
        'icoud.com'   => 'icloud.com',
        'icloud.con'  => 'icloud.com',
    ];

    /**
     * Validate that an email is syntactically valid, non-disposable, non-dummy,
     * and backed by a real mail-capable DNS domain.
     *
     * @return array{ok: bool, email: string, error?: string, suggestion?: string}
     */
    public function validate(string $rawEmail, bool $checkDns = true): array
    {
        $email = strtolower(trim($rawEmail));
        if ($email === '' || strlen($email) > 150) {
            return ['ok' => false, 'email' => $email, 'error' => 'Please enter a valid email address.'];
        }

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'email' => $email, 'error' => 'Invalid email format.'];
        }

        $parts = explode('@', $email, 2);
        if (count($parts) !== 2) {
            return ['ok' => false, 'email' => $email, 'error' => 'Invalid email format.'];
        }

        [$local, $domain] = $parts;
        if ($local === '' || strlen($local) > 64 || str_contains($local, '..') || str_starts_with($local, '.') || str_ends_with($local, '.')) {
            return ['ok' => false, 'email' => $email, 'error' => 'Invalid email username part.'];
        }

        if (! preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/', $domain) || str_contains($domain, '..')) {
            return ['ok' => false, 'email' => $email, 'error' => 'Invalid email domain format.'];
        }

        // Catch obvious placeholder local+domain combinations
        if (in_array($local, ['asdf', 'qwerty', 'fake', 'dummy', 'none', 'null', 'na', 'xyz'], true) && ! str_ends_with($domain, '.edu') && ! str_ends_with($domain, '.ac.in')) {
            return ['ok' => false, 'email' => $email, 'error' => 'Please use your genuine personal or college email address (placeholder usernames are blocked).'];
        }

        if (isset($this->typoSuggestions[$domain])) {
            $suggested = $local . '@' . $this->typoSuggestions[$domain];
            return [
                'ok'         => false,
                'email'      => $email,
                'suggestion' => $suggested,
                'error'      => "Possible typo in email domain. Did you mean {$suggested}?",
            ];
        }

        if ($this->isDisposableDomain($domain)) {
            return [
                'ok'    => false,
                'email' => $email,
                'error' => 'Temporary, disposable, or dummy email addresses are not allowed. Please enter a real email address.',
            ];
        }

        if ($checkDns) {
            $asciiDomain = function_exists('idn_to_ascii') ? (idn_to_ascii($domain) ?: $domain) : $domain;
            $hasMx       = function_exists('checkdnsrr') ? @checkdnsrr($asciiDomain, 'MX') : true;
            $hasA        = $hasMx ? true : (function_exists('checkdnsrr') ? @checkdnsrr($asciiDomain, 'A') : true);

            if (! $hasMx && ! $hasA) {
                return [
                    'ok'    => false,
                    'email' => $email,
                    'error' => "The email domain \"{$domain}\" does not exist or cannot receive mail (DNS check failed).",
                ];
            }
        }

        return ['ok' => true, 'email' => $email];
    }

    public function isDisposableDomain(string $domain): bool
    {
        $domain = strtolower(trim($domain));
        foreach ($this->disposableDomains as $blocked) {
            if ($domain === $blocked || str_ends_with($domain, '.' . $blocked)) {
                return true;
            }
        }

        return false;
    }
}
