<?php

declare(strict_types=1);

namespace Switchyard\Kit\Mcp;

/**
 * Writes the text of an answer: tables an agent reads well, cells kept on one line and short, links that stay
 * links. Everything a partner or a user wrote goes through cell(), so it cannot break the table or the text around.
 */
final class Markdown
{
    /** The longest cell, in characters: an error message beyond it is cut. */
    public const int CELL = 160;

    /**
     * @param list<string>       $headers
     * @param list<list<string>> $rows    each with one cell per header, already written with cell() or link()
     */
    public static function table(array $headers, array $rows): string
    {
        if ([] === $rows) {
            return '';
        }
        $lines = ['| '.implode(' | ', array_map(self::cell(...), $headers)).' |', '|'.str_repeat(' --- |', \count($headers))];
        foreach ($rows as $row) {
            $lines[] = '| '.implode(' | ', $row).' |';
        }

        return implode("\n", $lines);
    }

    /**
     * One line, at most CELL characters, with the characters that would end a cell or start markup escaped.
     */
    public static function cell(?string $text, int $max = self::CELL): string
    {
        if (null === $text) {
            return '';
        }
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));
        if (mb_strlen($text) > $max) {
            $text = rtrim(mb_substr($text, 0, $max - 1)).'…';
        }

        return str_replace(['\\', '|', '[', ']', '`', '<', '>'], ['\\\\', '\\|', '\\[', '\\]', '\\`', '&lt;', '&gt;'], $text);
    }

    /**
     * "[label](url)", or the label alone without a URL.
     */
    public static function link(?string $label, ?string $url): string
    {
        $label = self::cell($label);
        if (null === $url || '' === $url) {
            return $label;
        }

        return '['.('' === $label ? 'open' : $label).']('.str_replace([' ', ')', '('], ['%20', '%29', '%28'], $url).')';
    }

    /**
     * A reference written as code, so the agent copies it as it is into the next call.
     */
    public static function reference(\Stringable|string $reference): string
    {
        return '`'.str_replace('`', '', (string) $reference).'`';
    }
}
