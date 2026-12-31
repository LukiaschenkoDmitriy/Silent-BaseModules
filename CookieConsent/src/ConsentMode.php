<?php declare(strict_types=1);

namespace Modules\CookieConsent;

/** What CookieConsent answers a banner */
enum ConsentMode: string
{
    case Accept = 'accept';
    /** A banner without a reject button stays */
    case Reject = 'reject';
}
