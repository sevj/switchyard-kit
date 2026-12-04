<?php

declare(strict_types=1);

namespace Switchyard\Kit\User;

use Switchyard\Ui\Locale\LocalePreferenceInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * The logged-in user's language, kept in the session at login and when they change it, in the user menu or in My
 * account.
 * switchyard-ui applies it to every product's pages, before the firewall runs.
 *
 * @internal
 */
final readonly class SessionLocalePreference implements LocalePreferenceInterface
{
    public function preferredLocale(Request $request): ?string
    {
        // Don't start a session for anonymous requests: only read one the browser already has.
        if (!$request->hasPreviousSession()) {
            return null;
        }

        $locale = $request->getSession()->get(LoginListener::SESSION_LOCALE);

        return \is_string($locale) && \in_array($locale, UserManager::LOCALES, true) ? $locale : null;
    }

    /**
     * @param ?string $locale null to follow the browser
     */
    public static function keep(Request $request, ?string $locale): void
    {
        if (!$request->hasSession()) {
            return;
        }

        null === $locale
            ? $request->getSession()->remove(LoginListener::SESSION_LOCALE)
            : $request->getSession()->set(LoginListener::SESSION_LOCALE, $locale);
    }
}
