<?php

namespace Config;

use App\Libraries\AppLanguage;
use CodeIgniter\Config\BaseService;
use CodeIgniter\HTTP\IncomingRequest;
use Config\Services as AppServices;
use Locale;

/**
 * Services Configuration file.
 *
 * Services are simply other classes/libraries that the system uses
 * to do its job. This is used by CodeIgniter to allow the core of the
 * framework to be swapped out easily without affecting the usage within
 * the rest of your application.
 *
 * This file holds any application-specific services, or service overrides
 * that you might need. An example has been included with the general
 * method format you should use for your service methods. For more examples,
 * see the core Services file at system/Config/Services.php.
 */
class Services extends BaseService
{
    // =========================================================================
    // SECTION 1: LANGUAGE SERVICE WITH XAMPP NON-INTL PLACEHOLDER SUPPORT
    // =========================================================================
    public static function language(?string $locale = null, bool $getShared = true)
    {
        if ($getShared) {
            return static::getSharedInstance('language', $locale)->setLocale($locale);
        }

        if (AppServices::get('request') instanceof IncomingRequest) {
            $requestLocale = AppServices::get('request')->getLocale();
        } else {
            $requestLocale = class_exists(Locale::class) ? Locale::getDefault() : 'en';
        }

        $locale = in_array($locale, [null, '', '0'], true) ? $requestLocale : $locale;

        return new AppLanguage($locale);
    }
}
