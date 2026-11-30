<?php

declare(strict_types=1);

namespace Switchyard\Kit\Link;

use Switchyard\Contracts\Link\Attribute\Link as LinkAttribute;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Reads the #[Link] attributes of every service class once, when the container is built, and hands them to
 * the link registry: nothing is read at run time.
 */
final class CollectLinkAttributesPass implements CompilerPassInterface
{
    public const string REGISTRY = 'switchyard_kit.links';

    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition(self::REGISTRY)) {
            return;
        }

        $declarations = [];
        foreach ($container->getDefinitions() as $definition) {
            if ($definition->isAbstract() || $definition->isSynthetic() || null === $definition->getClass()) {
                continue;
            }

            $class = $container->getParameterBag()->resolveValue($definition->getClass());
            if (!\is_string($class) || isset($declarations[$class])) {
                continue;
            }

            try {
                $reflection = $container->getReflectionClass($class, false);
            } catch (\Throwable) {
                continue;
            }

            foreach ($reflection?->getAttributes(LinkAttribute::class) ?? [] as $attribute) {
                $link = $attribute->newInstance();
                $declarations[$reflection->getName()][] = ['to' => $link->to, 'kind' => $link->kind->value, 'from' => $link->from, 'label' => $link->label];
            }
        }

        ksort($declarations);
        $container->getDefinition(self::REGISTRY)->setArgument('$attributes', $declarations);
    }
}
