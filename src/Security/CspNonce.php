<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Twig\Attribute\AsTwigFunction;

/** A new random value for every request. Only scripts of the page that carry it may run (SecurityHeadersListener). */
final readonly class CspNonce
{
    private const ATTRIBUTE = '_csp_nonce';

    public function __construct(private RequestStack $requests)
    {
    }

    public static function of(Request $request): string
    {
        if (!$request->attributes->has(self::ATTRIBUTE)) {
            $request->attributes->set(self::ATTRIBUTE, base64_encode(random_bytes(18)));
        }

        return $request->attributes->getString(self::ATTRIBUTE);
    }

    /** EasyAdmin uses it too, with "script" or "style". */
    #[AsTwigFunction('csp_nonce')]
    public function get(string $usage = 'script'): string
    {
        $request = $this->requests->getMainRequest();

        return $request ? self::of($request) : '';
    }
}
