<?php

namespace App\Support\Seo;

/**
 * A brand's or a section's buying guide, as the shop types it.
 *
 * The format is the one a person writes without being told one: blocks
 * separated by a blank line. A block whose first line ends in a question mark
 * is a question, and the rest of the block is its answer; anything else is a
 * paragraph. Nothing else — no markup is accepted, because the text is typed
 * into a panel box and printed on a public page, and escaping it whole is the
 * only rule that cannot be got wrong.
 */
final class Guide
{
    /**
     * @return list<array{question: ?string, text: string}>
     */
    public static function blocks(?string $body): array
    {
        $body = str_replace(["\r\n", "\r"], "\n", trim((string) $body));

        if ($body === '') {
            return [];
        }

        $blocks = [];

        foreach (preg_split('/\n\s*\n/u', $body) as $chunk) {
            $lines = array_values(array_filter(array_map('trim', explode("\n", $chunk)), fn ($line) => $line !== ''));

            if ($lines === []) {
                continue;
            }

            $first = $lines[0];
            $asks = (bool) preg_match('/[؟?]$/u', $first);

            if ($asks && count($lines) > 1) {
                $blocks[] = ['question' => $first, 'text' => implode(' ', array_slice($lines, 1))];
            } else {
                $blocks[] = ['question' => null, 'text' => implode(' ', $lines)];
            }
        }

        return $blocks;
    }

    /**
     * The questions as FAQPage structured data, or null when there are none.
     *
     * @param  list<array{question: ?string, text: string}>  $blocks
     */
    public static function faq(array $blocks): ?array
    {
        $questions = [];

        foreach ($blocks as $block) {
            if ($block['question'] !== null) {
                $questions[] = [
                    '@type' => 'Question',
                    'name' => $block['question'],
                    'acceptedAnswer' => ['@type' => 'Answer', 'text' => $block['text']],
                ];
            }
        }

        return $questions === [] ? null : [
            '@context' => 'https://schema.org',
            '@type' => 'FAQPage',
            'mainEntity' => $questions,
        ];
    }
}
