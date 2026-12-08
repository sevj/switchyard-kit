<?php

declare(strict_types=1);

namespace Switchyard\Kit\Mcp\Tool;

use Psr\Log\LoggerInterface;
use Switchyard\Contracts\Correlation\CausedFactsProviderInterface;
use Switchyard\Contracts\Correlation\ObjectSection;
use Switchyard\Contracts\Correlation\ObjectSectionProviderInterface;
use Switchyard\Kit\Correlation\CausedObjects;
use Switchyard\Kit\Correlation\ObjectLinks;
use Switchyard\Kit\Mcp\AgentTool;
use Switchyard\Kit\Mcp\AgentToolArguments;
use Switchyard\Kit\Mcp\AgentToolContext;
use Switchyard\Kit\Mcp\AgentToolFailure;
use Switchyard\Kit\Mcp\AgentToolInterface;
use Switchyard\Kit\Mcp\AgentToolResult;
use Switchyard\Kit\Mcp\InputSchema;
use Switchyard\Kit\Mcp\Markdown;

/**
 * switchyard_get_object: one object of the suite from its reference, and what the other products know of it. The
 * object sections a product gives for another product's page are written out as Markdown, so every product that
 * already draws a section is readable by agents with nothing more to code.
 *
 * @internal
 */
final readonly class ObjectTool implements AgentToolInterface
{
    /**
     * @param iterable<object> $sections services tagged switchyard.object_section_provider
     * @param iterable<object> $facts    services tagged switchyard.caused_facts_provider
     */
    public function __construct(
        private ObjectLinks $links,
        private CausedObjects $caused,
        private iterable $sections = [],
        private iterable $facts = [],
        private ?LoggerInterface $logger = null,
    ) {
    }

    public function definition(): AgentTool
    {
        return new AgentTool(
            'switchyard_get_object',
            'Object across the suite',
            'One object of the suite from its reference "product:type:id" (a run, an API call, a job execution, a send…), as any other tool gives it: its label, state and screen, what the other products know of it (the partner calls a run made, the alerts it raised…) and the objects it started in other products, with their references to follow. For the object\'s own detail (a run\'s steps), use its product\'s tools.',
            (new InputSchema())->reference(),
        );
    }

    public function call(AgentToolArguments $arguments, AgentToolContext $context): AgentToolResult
    {
        $reference = $arguments->reference();
        if (!$context->canOpen($reference->product)) {
            throw new AgentToolFailure(\sprintf('The user cannot open %s, or it is not installed: %s cannot be read.', $reference->product, $reference));
        }
        $resolved = $this->links->resolve($reference);
        if (null === $resolved || null === $resolved['url']) {
            throw new AgentToolFailure(\sprintf('No product knows %s: the id may be wrong, or the object purged.', $reference));
        }

        $url = $context->absolute($resolved['url']);
        $state = $resolved['state'];
        $lines = [\sprintf('%s %s%s', Markdown::reference($reference), Markdown::link($resolved['label'], $url), null === $state ? '' : ' · '.Markdown::cell($state['label']).' ('.$state['tone'].')')];
        $data = ['reference' => (string) $reference, 'label' => $resolved['label'], 'state' => $state, 'url' => $url, 'facts' => [], 'sections' => [], 'started' => []];

        foreach ($this->facts as $provider) {
            if (!$provider instanceof CausedFactsProviderInterface || !$context->canOpen($provider->product()) || $context->expired()) {
                continue;
            }
            try {
                foreach ($provider->factsFor($reference) as $fact) {
                    $data['facts'][] = ['product' => $provider->product(), 'text' => $fact->text, 'tone' => $fact->tone->value, 'url' => $context->absolute($fact->url)];
                }
            } catch (\Throwable $exception) {
                $this->failed($provider->product(), $exception);
            }
        }
        if ([] !== $data['facts']) {
            $lines[] = "\nWhat it caused: ".implode(' · ', array_map(static fn (array $fact): string => Markdown::cell($fact['product'].' '.$fact['text']), $data['facts'])).'.';
        }

        foreach ($this->sections as $provider) {
            if (!$provider instanceof ObjectSectionProviderInterface || !$context->canOpen($provider->product())) {
                continue;
            }
            if ($context->expired()) {
                $lines[] = "\n(Partial answer: the time budget ran out before every product was asked.)";
                break;
            }
            try {
                $section = $provider->section($reference);
            } catch (\Throwable $exception) {
                $this->failed($provider->product(), $exception);
                continue;
            }
            if (null !== $section) {
                $lines[] = "\n".$this->section($provider->product(), $section, $context);
                $data['sections'][] = ['product' => $provider->product(), 'title' => $section->title, 'tone' => $section->tone->value, 'count' => $section->count, 'url' => $context->absolute($section->url)];
            }
        }

        $started = [];
        foreach ($this->caused->of($reference) as $object) {
            if (!$context->canOpen($object->product())) {
                continue;
            }
            $objectUrl = $context->absolute($object->url);
            $started[] = [Markdown::reference($object->reference), Markdown::link($object->label, $objectUrl), $object->count > 1 ? (string) $object->count.($object->more ? '+' : '') : '1'];
            $data['started'][] = ['reference' => (string) $object->reference, 'label' => $object->label, 'count' => $object->count, 'url' => $objectUrl];
        }
        if ([] !== $started) {
            $lines[] = "\n## Started in other products\n\n".Markdown::table(['Reference', 'Object', 'Count'], $started);
        }

        return new AgentToolResult(implode("\n", $lines), $data);
    }

    private function section(string $product, ObjectSection $section, AgentToolContext $context): string
    {
        $out = [\sprintf('## %s (%s)%s', Markdown::cell($section->title), $product, null === $section->count ? '' : ' · '.$section->count)];
        foreach ($section->cards as $card) {
            $facts = array_map(static fn ($fact): string => Markdown::cell($fact->label.' '.$fact->value), $card->facts);
            $out[] = '- **'.Markdown::cell($card->title).'**'.(null === $card->subtitle ? '' : ' ('.Markdown::cell($card->subtitle).')').([] === $facts ? '' : ': '.implode(' · ', $facts));
        }
        if (null !== $section->table) {
            $rows = [];
            foreach (\array_slice($section->table->rows, 0, 20) as $row) {
                $rows[] = array_map(static fn ($cell): string => Markdown::link($cell->text, $context->absolute($cell->url)), $row->cells);
            }
            $out[] = "\n".Markdown::table(array_map(static fn ($column): string => $column->label, $section->table->columns), $rows);
            if (\count($section->table->rows) > 20) {
                $out[] = \sprintf('(%d more rows on the screen.)', \count($section->table->rows) - 20);
            }
        }
        if (null !== $section->url) {
            $out[] = Markdown::link($section->urlLabel ?? 'Everything in '.$product, $context->absolute($section->url));
        }

        return implode("\n", $out);
    }

    private function failed(string $product, \Throwable $exception): void
    {
        $this->logger?->error('{product} failed to describe an object for an agent: {message}', ['product' => $product, 'message' => $exception->getMessage(), 'exception' => $exception]);
    }
}
