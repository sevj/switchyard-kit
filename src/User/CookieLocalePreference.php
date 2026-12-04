<?php

declare(strict_types=1);

namespace Switchyard\Kit\User;

use Switchyard\Ui\Locale\LocalePreferenceInterface;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;

/**
 * The language chosen in the user menu when the host signs its own users in: the suite has no account to keep it
 * on, so the browser does, as it keeps the theme.
 *
 * @internal
 */
final readonly class CookieLocalePreference implements LocalePreferenceInterface
{
    public const string COOKIE = 'switchyard_locale';

    public function preferredLocale(Request $request): ?string
    {
        $locale = $request->cookies->all()[self::COOKIE] ?? null;

        return \is_string($locale) && \in_array($locale, UserManager::LOCALES, true) ? $locale : null;
    }

    public static function cookie(Request $request, ?string $locale): Cookie
    {
        return Cookie::create(self::COOKIE, $locale, null === $locale ? 1 : new \DateTimeImmutable('+1 year'), secure: $request->isSecure());
    }
}
