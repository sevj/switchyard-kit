<?php

declare(strict_types=1);

namespace Switchyard\Kit\User;

use Switchyard\Kit\Navigation\Tone;
use Switchyard\Kit\Search\SearchProviderInterface;
use Switchyard\Kit\Search\SearchQuery;
use Switchyard\Kit\Search\SearchResult;
use Switchyard\Kit\Suite\SuiteProducts;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The suite's users in the suite search, for suite admins only (suite.md 2.8).
 *
 * @internal
 */
final readonly class UserSearch implements SearchProviderInterface
{
    public function __construct(
        private UserStore $users,
        private AuthorizationCheckerInterface $authorization,
        private UrlGeneratorInterface $urls,
        private ?TranslatorInterface $translator = null,
    ) {
    }

    public function product(): string
    {
        return SuiteProducts::KIT;
    }

    public function search(SearchQuery $query): iterable
    {
        if (!$this->authorization->isGranted(User::SUITE_ADMIN)) {
            return;
        }

        $type = $this->translator?->trans('shell.nav.users', [], 'switchyard') ?? 'Users';

        foreach ($this->users->search($query->text, $query->limit, 0) as $user) {
            yield new SearchResult(
                $type,
                $user->email,
                $this->urls->generate('switchyard_user', ['id' => $user->id]),
                $user->displayName,
                $user->enabled ? null : Tone::Off,
            );
        }
    }
}
