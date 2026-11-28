<?php

declare(strict_types=1);

namespace App\Ai;

/**
 * The offline assistant: deterministic keyword and date rules, no I/O, no network. It is what makes smart-add work
 * in a clone without an API key, and the fallback when Claude fails. Rules: docs/architecture.md, section 7.5.
 */
final class HeuristicTaskAssistant implements TaskAssistant
{
    private const TITLE_MAX = 80;
    private const LONG_INPUT = 120;

    /** Phrase patterns (regex fragments) per priority, checked in this order: explicit urgency beats everything. */
    private const URGENT = '(?:urgent(?:ly)?|asap|immediately|critical|emergency)|!{3,}';
    private const LOW = 'low[\s-]+priority|whenever|some\s?day|nice\s+to\s+have|eventually';
    private const HIGH = 'important|high[\s-]+priority|must|deadline';

    /** Keyword families in tie-break order. Matching tolerates a plural or verb ending (bill, bills, billed). */
    private const CATEGORY_KEYWORDS = [
        'work' => ['meeting', 'report', 'client', 'deploy', 'standup', 'pull request', 'code review', 'sprint', 'email boss'],
        'finance' => ['pay', 'bill', 'rent', 'invoice', 'tax', 'budget', 'bank', 'insurance', 'emi'],
        'health' => ['doctor', 'dentist', 'gym', 'workout', 'run', 'medicine', 'yoga', 'checkup'],
        'study' => ['study', 'exam', 'homework', 'assignment', 'course', 'learn', 'read chapter', 'thesis'],
        'home' => ['clean', 'groceries', 'laundry', 'repair', 'plumber', 'garden', 'cook', 'tap'],
        'personal' => ['call', 'birthday', 'gift', 'family', 'passport', 'trip'],
    ];

    private const FILLER_PREFIX = '(?:please|kindly|remind\s+me\s+to|reminder\s+to|reminder:|i\s+(?:need|have|want|should|must)\s+to|'
        . 'create\s+a\s+task\s+to|add\s+a\s+task\s+to|add\s+task\s+to|task:|todo:|to\s?do:|(?:do\s?n.?t|do\s+not)\s+forget\s+to|need\s+to)';

    public function __construct(private readonly DatePhraseParser $dates = new DatePhraseParser())
    {
    }

    public function parseTask(ParseTaskRequest $request): array
    {
        $text = $this->collapse($request->text);

        $title = $text;
        $dueDate = null;
        $date = $this->dates->find($title, $request->today);
        if ($date !== null) {
            $dueDate = $date['date'];
            $title = $this->remove($title, $date['phrase']);
        }

        [$priority] = $this->priority($text, $dueDate !== null && $dueDate === $request->today);

        return [
            'title' => $this->title($text, $title),
            'description' => mb_strlen($text) > self::LONG_INPUT ? $text : null,
            'priority' => $priority,
            'category' => $this->category($text)[0],
            'due_date' => $dueDate,
            'status' => $this->status($text),
        ];
    }

    public function suggest(SuggestRequest $request): array
    {
        $text = $this->collapse($request->title . ' ' . ($request->description ?? ''));
        [$priority, $priorityWord] = $this->priority($text, false);
        [$category, $categoryWord] = $this->category($text);

        $parts = [];
        if ($categoryWord !== null) {
            $parts[] = "\"{$categoryWord}\" which suggests {$category}";
        }
        if ($priorityWord !== null) {
            $parts[] = "\"{$priorityWord}\" which suggests {$priority} priority";
        }

        return [
            'priority' => $priority,
            'category' => $category,
            'rationale' => $parts === []
                ? 'No strong keywords found, so medium priority and no category were suggested.'
                : 'Matched ' . implode(' and ', $parts) . '.',
        ];
    }

    public function source(): string
    {
        return 'heuristic';
    }

    public function model(): ?string
    {
        return null;
    }

    /**
     * @return array{0: string, 1: ?string} the priority and the word that decided it
     */
    private function priority(string $text, bool $dueToday): array
    {
        foreach ([['urgent', self::URGENT], ['low', self::LOW], ['high', self::HIGH]] as [$priority, $pattern]) {
            if (preg_match('~(?<![\w!])(?:' . $pattern . ')(?!\w)~iu', $text, $m) === 1) {
                return [$priority, mb_strtolower($m[0])];
            }
        }

        return $dueToday ? ['high', 'today'] : ['medium', null];
    }

    /**
     * @return array{0: ?string, 1: ?string} the category and the first keyword that matched; the family with the most
     *                                       distinct hits wins and ties keep the declaration order
     */
    private function category(string $text): array
    {
        $best = [null, null];
        $bestHits = 0;
        foreach (self::CATEGORY_KEYWORDS as $category => $keywords) {
            $first = null;
            $hits = 0;
            foreach ($keywords as $keyword) {
                $pattern = '~\b' . str_replace('\ ', '\s+', preg_quote($keyword, '~')) . '(?:s|es|ed|ing)?\b~iu';
                if (preg_match($pattern, $text) === 1) {
                    ++$hits;
                    $first ??= $keyword;
                }
            }
            if ($hits > $bestHits) {
                [$best, $bestHits] = [[$category, $first], $hits];
            }
        }

        return $best;
    }

    private function status(string $text): string
    {
        if (preg_match('~\b(?:done|finished|completed|already)\b~iu', $text) === 1) {
            return 'done';
        }

        return preg_match('~\b(?:in\s+progress|started|working\s+on)\b~iu', $text) === 1 ? 'in-progress' : 'todo';
    }

    /** Title from the text left after the date phrase was cut out; long input keeps its first sentence. */
    private function title(string $original, string $withoutDate): string
    {
        $title = $withoutDate;
        // Priority phrases, with the little words that lead into them: ", it is urgent", "(low priority)".
        $title = preg_replace(
            '~[\s,;(-]*(?:(?:it|this|that)(?:\s+is|\'s)\s+|very\s+|really\s+)?'
                . '(?:' . self::URGENT . '|' . self::LOW . '|important|high[\s-]+priority)[\s,;)!.-]*(?=$|[\s,;])~iu',
            ' ',
            $title,
        ) ?? $title;
        for ($i = 0; $i < 2; ++$i) {
            $title = preg_replace('~^[\s,;:.-]*' . self::FILLER_PREFIX . '[\s,:]+~iu', '', $title) ?? $title;
        }

        if (mb_strlen($original) > self::LONG_INPUT) {
            $title = preg_split('~(?<=[.!?])\s+|\n~u', $title, 2)[0] ?? $title;
        }
        $title = trim($this->collapse($title), " \t,;:.-");
        if ($title === '') {
            $title = $original;
        }
        if (mb_strlen($title) > self::TITLE_MAX) {
            $title = rtrim(mb_substr($title, 0, self::TITLE_MAX - 1)) . '…';
        }

        return mb_strtoupper(mb_substr($title, 0, 1)) . mb_substr($title, 1);
    }

    private function collapse(string $text): string
    {
        return trim(preg_replace('/\s+/u', ' ', $text) ?? '');
    }

    private function remove(string $text, string $phrase): string
    {
        return preg_replace('~' . preg_quote($phrase, '~') . '~u', ' ', $text, 1) ?? $text;
    }
}
