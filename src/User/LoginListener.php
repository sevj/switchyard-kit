<?php

declare(strict_types=1);

namespace Switchyard\Kit\User;

use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

/**
 * On login: records when, and keeps the user's language in the session, where switchyard-ui's
 * locale listener reads it before the firewall runs.
 *
 * @internal
 */
final readonly class LoginListener
{
    public const string SESSION_LOCALE = '_switchyard.locale';

    public function __construct(private UserStore $store)
    {
    }

    public function __invoke(LoginSuccessEvent $event): void
    {
        $user = $event->getUser();

        if (!$user instanceof User || null === $user->id) {
            return;
        }

        $this->store->touchLogin($user->id, new \DateTimeImmutable());
        $request = $event->getRequest();

        if ($request->hasSession()) {
            if (null === $user->locale) {
                $request->getSession()->remove(self::SESSION_LOCALE);
            } else {
                $request->getSession()->set(self::SESSION_LOCALE, $user->locale);
            }
        }
    }
}
