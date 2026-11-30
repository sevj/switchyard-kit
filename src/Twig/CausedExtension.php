<?php

declare(strict_types=1);

namespace Switchyard\Kit\Twig;

use Switchyard\Kit\Correlation\CausedObject;
use Switchyard\Kit\Correlation\CausedObjects;
use Twig\Environment;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * What an object started in the other products, on its own page:
 *
 *  - `sy_caused(causes)` draws the "Started" block: the objects the installed products started because of it,
 *    grouped by product with their mark, each to its page. Nothing when nothing was started, or without
 *    switchyard-contracts;
 *  - `sy_caused_objects(causes)` gives the same objects, for a page that draws them its own way.
 *
 * `causes` is one reference ("fluxx:run:01J…") or several, such as a run and each of its steps.
 */
final class CausedExtension extends AbstractExtension
{
    public function __construct(
        private readonly ?CausedObjects $caused = null,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('sy_caused', $this->block(...), ['needs_environment' => true, 'is_safe' => ['html']]),
            new TwigFunction('sy_caused_objects', $this->objects(...)),
        ];
    }

    /**
     * @param string|list<string> $causes
     */
    public function block(Environment $twig, string|array $causes): string
    {
        $objects = $this->objects($causes);
        if ([] === $objects) {
            return '';
        }

        $groups = [];
        $count = 0;
        $more = false;
        foreach ($objects as $object) {
            $groups[$object->product()][] = $object;
            $count += $object->count;
            $more = $more || $object->more;
        }

        return $twig->render('@SwitchyardKit/suite/_caused_block.html.twig', ['groups' => $groups, 'count' => $count, 'more' => $more]);
    }

    /**
     * @param string|list<string> $causes
     *
     * @return list<CausedObject>
     */
    public function objects(string|array $causes): array
    {
        return $this->caused?->of($causes) ?? [];
    }
}
