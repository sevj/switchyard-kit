<?php

declare(strict_types=1);

namespace Switchyard\Kit\Shell;

use Twig\Environment;

/**
 * A product's mark as markup: inline SVG as given, or the product's template rendered. Used by the
 * pages (`sy_product`) and by the search JSON, where the Ctrl K dialog shows it.
 *
 * @internal
 */
final readonly class MarkRenderer
{
    public function __construct(
        private ShellBuilder $builder,
        private Environment $twig,
    ) {
    }

    public function render(string $productId): ?string
    {
        $mark = $this->builder->mark($productId);

        if (null === $mark) {
            return null;
        }

        return trim(str_starts_with(ltrim($mark), '<') ? $mark : $this->twig->render($mark));
    }
}
