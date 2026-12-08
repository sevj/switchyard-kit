<?php

declare(strict_types=1);

namespace Switchyard\Kit\Mcp\Tool;

use Switchyard\Contracts\Partner\PartnerSection;
use Switchyard\Kit\Mcp\AgentTool;
use Switchyard\Kit\Mcp\AgentToolArguments;
use Switchyard\Kit\Mcp\AgentToolContext;
use Switchyard\Kit\Mcp\AgentToolFailure;
use Switchyard\Kit\Mcp\AgentToolInterface;
use Switchyard\Kit\Mcp\AgentToolResult;
use Switchyard\Kit\Mcp\InputSchema;
use Switchyard\Kit\Mcp\Markdown;
use Switchyard\Kit\Partner\PartnerDirectory;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * switchyard_get_partner: one partner across the products, or the list of partners.
 *
 * @internal
 */
final readonly class PartnerTool implements AgentToolInterface
{
    public function __construct(
        private PartnerDirectory $partners,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function definition(): AgentTool
    {
        return new AgentTool(
            'switchyard_get_partner',
            'Partner across the suite',
            'One partner (a company the application exchanges with) across the products the user can open: what it sends in and calls, what is sent to it, its open issues (failing calls, expiring keys, a missed file) and who looks after it. Without a partner key, lists the partners with their state.',
            (new InputSchema())->string('partner', 'The partner key, a lower-case slug ("parcelway"). Leave it out to list the partners.'),
        );
    }

    public function call(AgentToolArguments $arguments, AgentToolContext $context): AgentToolResult
    {
        $key = $arguments->string('partner');
        if (null === $key) {
            return $this->list($context);
        }
        if (!$this->partners->has($key)) {
            throw new AgentToolFailure(\sprintf('No partner "%s": call switchyard_get_partner without a key for the list.', $key));
        }

        $identity = $this->partners->identity($key);
        $url = $context->absolute($this->urls->generate('switchyard_partner', ['key' => $key]));
        $sections = $this->sections($key, $context);
        $lines = [\sprintf('# %s (`%s`) · %s', Markdown::link($identity->name, $url), $key, PartnerDirectory::tone($sections))];
        if (null !== $identity->owner) {
            $lines[] = 'Owner on our side: '.Markdown::cell($identity->owner).'.';
        }
        if (null !== $identity->notes) {
            $lines[] = 'Notes: '.Markdown::cell($identity->notes, 400);
        }
        foreach ($identity->contacts as $contact) {
            $reach = implode(' · ', array_filter([$contact['email'], $contact['phone']], static fn (string $value): bool => '' !== $value));
            $lines[] = \sprintf('- Contact: %s%s%s', Markdown::cell($contact['name']), '' === $contact['role'] ? '' : ' ('.Markdown::cell($contact['role']).')', '' === $reach ? '' : ', '.Markdown::cell($reach));
        }
        foreach ($identity->links as $label => $link) {
            $lines[] = '- '.Markdown::link($label, $link);
        }

        $data = ['key' => $key, 'name' => $identity->name, 'owner' => $identity->owner, 'contacts' => $identity->contacts, 'tone' => PartnerDirectory::tone($sections), 'url' => $url, 'sections' => []];
        foreach ($sections as $product => $section) {
            $lines[] = \sprintf("\n## %s (%s) · %s", Markdown::cell($section->title), $product, $section->tone->value);
            foreach ($section->facts as $fact) {
                $lines[] = '- '.Markdown::cell($fact->label).': '.Markdown::link($fact->value, $context->absolute($fact->url));
            }
            foreach ($section->issues as $issue) {
                $lines[] = \sprintf('- **%s**: %s%s', $issue->tone->value, Markdown::link($issue->message, $context->absolute($issue->url)), null === $issue->since ? '' : ' (since '.$issue->since->format('Y-m-d H:i').' UTC)');
            }
            $data['sections'][] = [
                'product' => $product,
                'title' => $section->title,
                'tone' => $section->tone->value,
                'facts' => array_map(static fn ($fact): array => ['label' => $fact->label, 'value' => $fact->value], $section->facts),
                'issues' => array_map(static fn ($issue): array => ['message' => $issue->message, 'tone' => $issue->tone->value, 'since' => $issue->since?->format(\DATE_ATOM)], $section->issues),
                'url' => $context->absolute($section->url),
            ];
        }

        return new AgentToolResult(implode("\n", $lines), $data);
    }

    private function list(AgentToolContext $context): AgentToolResult
    {
        $rows = [];
        $data = [];
        foreach ($this->partners->keys() as $key) {
            if ($context->expired()) {
                break;
            }
            $identity = $this->partners->identity($key);
            $sections = $this->sections($key, $context);
            $tone = PartnerDirectory::tone($sections);
            $url = $context->absolute($this->urls->generate('switchyard_partner', ['key' => $key]));
            $rows[] = [Markdown::reference($key), Markdown::link($identity->name, $url), $tone, Markdown::cell(implode(', ', array_keys($sections)))];
            $data[] = ['key' => $key, 'name' => $identity->name, 'tone' => $tone, 'products' => array_keys($sections), 'url' => $url];
        }

        return new AgentToolResult([] === $rows ? 'No partner is known.' : \sprintf("%d partners.\n\n%s", \count($rows), Markdown::table(['Key', 'Partner', 'State', 'Products'], $rows)), ['partners' => $data]);
    }

    /**
     * @return array<string, PartnerSection>
     */
    private function sections(string $key, AgentToolContext $context): array
    {
        return array_filter($this->partners->sections($key), static fn (string $product): bool => $context->canOpen($product), \ARRAY_FILTER_USE_KEY);
    }
}
