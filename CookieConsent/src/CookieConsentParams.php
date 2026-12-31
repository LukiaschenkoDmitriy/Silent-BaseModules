<?php declare(strict_types=1);

namespace Modules\CookieConsent;

use Silent\Core\Module\Params\Param;

/** The params of CookieConsent (bin/silent module:params CookieConsent) */
final class CookieConsentParams
{
    /**
     * @param list<string> $selectors
     * @param list<string> $phrases
     * @param list<string> $domains
     */
    public function __construct(
        #[Param('Mode', 'Accept all or reject all; with reject a banner without a reject button stays')]
        public ConsentMode $mode = ConsentMode::Accept,

        #[Param('Selectors', 'More CSS selectors of buttons to click', example: '#accept-cookies', items: 'string')]
        public array $selectors = [],

        #[Param('Phrases', 'More button texts (case and spaces ignored)', example: 'Alle akzeptieren', items: 'string')]
        public array $phrases = [],

        #[Param('Domains', 'Only on these sites and their subdomains; none: every site', example: 'example.com', items: 'string')]
        public array $domains = [],
    ) {}
}
