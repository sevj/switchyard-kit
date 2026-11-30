<?php

declare(strict_types=1);

namespace Switchyard\Kit\Twig;

use Switchyard\Contracts\Link\LinkEnd;
use Switchyard\Kit\Link\LinkBlock;
use Switchyard\Kit\Link\LinkNames;
use Twig\Environment;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * The links of an object on its own page, for every product:
 *
 *  - `sy_links(reference, others = [])` draws the "Tracks" block: what arrives at the object and what leaves
 *    it, one line per link, with the other end's mark, its page and the state of the last hour. Nothing
 *    without links, or without switchyard-contracts;
 *  - `sy_link_to(end)` draws one end as a chip: "[mark] Tollbooth · green_offers", to its page;
 *  - `sy_class_links(class)` gives the ends the #[Link] attributes of a class reach.
 */
final class LinkExtension extends AbstractExtension
{
    public function __construct(
        private readonly ?LinkBlock $block = null,
        private readonly ?LinkNames $names = null,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('sy_links', $this->links(...), ['needs_environment' => true, 'is_safe' => ['html']]),
            new TwigFunction('sy_link_to', $this->linkTo(...), ['needs_environment' => true, 'is_safe' => ['html']]),
            new TwigFunction('sy_class_links', $this->classLinks(...)),
        ];
    }

    /**
     * @param list<string> $others other references of the same object (a Signalbox client and file channel of one partner)
     */
    public function links(Environment $twig, string $reference, array $others = []): string
    {
        $block = $this->block?->of([$reference, ...$others]);

        return null === $block ? '' : $twig->render('@SwitchyardKit/suite/_links_block.html.twig', ['block' => $block]);
    }

    public function linkTo(Environment $twig, string $end): string
    {
        if (null === $this->names) {
            return '';
        }
        try {
            $name = $this->names->name(LinkEnd::fromString($end));
        } catch (\InvalidArgumentException) {
            return '';
        }

        return $twig->render('@SwitchyardKit/suite/_link_chip.html.twig', ['name' => $name]);
    }

    /**
     * @return list<string>
     */
    public function classLinks(string $class): array
    {
        return $this->block?->declaredOn($class) ?? [];
    }
}
