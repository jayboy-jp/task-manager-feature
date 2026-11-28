<?php

declare(strict_types=1);

namespace Tests\Unit\Ai;

use App\Ai\HeuristicTaskAssistant;
use App\Ai\ParseTaskRequest;
use App\Ai\SuggestRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** "Today" is Tuesday 2026-11-24 in every case, so weekday arithmetic is easy to check against a calendar. */
final class HeuristicTaskAssistantTest extends TestCase
{
    private const TODAY = '2026-11-24';

    /** @return iterable<string, array{string, string, string, ?string, ?string, string}> */
    public static function phrases(): iterable
    {
        $rows = [
            // The reference fixtures of docs/architecture.md, section 7.5.
            ['Pay the electricity bill by Friday, it is urgent', 'Pay the electricity bill', 'urgent', 'finance', '2026-11-27', 'todo'],
            ['remind me to call mom tomorrow', 'Call mom', 'medium', 'personal', '2026-11-25', 'todo'],
            ['Book dentist appointment next monday, low priority', 'Book dentist appointment', 'low', 'health', '2026-11-30', 'todo'],
            ['finish thesis literature review in 2 weeks, important', 'Finish thesis literature review', 'high', 'study', '2026-12-08', 'todo'],
            ['buy groceries', 'Buy groceries', 'medium', 'home', null, 'todo'],
            ['Prepare slides for the client meeting on 3 Dec', 'Prepare slides for the client meeting', 'medium', 'work', '2026-12-03', 'todo'],
            // Relative dates.
            ['Call the plumber tomorrow', 'Call the plumber', 'medium', 'home', '2026-11-25', 'todo'],
            ['buy milk day after tomorrow', 'Buy milk', 'medium', null, '2026-11-26', 'todo'],
            ['TOMORROW call mom', 'Call mom', 'medium', 'personal', '2026-11-25', 'todo'],
            ['Buy groceries 🛒 tmrw', 'Buy groceries 🛒', 'medium', 'home', '2026-11-25', 'todo'],
            ['submit report today', 'Submit report', 'high', 'work', '2026-11-24', 'todo'],
            ['Submit report tonight', 'Submit report', 'high', 'work', '2026-11-24', 'todo'],
            ['gym on friday', 'Gym', 'medium', 'health', '2026-11-27', 'todo'],
            ['gym on tuesday', 'Gym', 'medium', 'health', '2026-12-01', 'todo'],
            ['gym this tuesday', 'Gym', 'high', 'health', '2026-11-24', 'todo'],
            ['gym this weekend', 'Gym', 'medium', 'health', '2026-11-28', 'todo'],
            ['gym next friday', 'Gym', 'medium', 'health', '2026-12-04', 'todo'],
            ['Call Tuesday', 'Call', 'medium', 'personal', '2026-12-01', 'todo'],
            ['Meeting with client in 3 days', 'Meeting with client', 'medium', 'work', '2026-11-27', 'todo'],
            ['renew insurance in 1 month', 'Renew insurance', 'medium', 'finance', '2026-12-24', 'todo'],
            ['renew insurance in a week', 'Renew insurance', 'medium', 'finance', '2026-12-01', 'todo'],
            ['water the garden in 2 weeks', 'Water the garden', 'medium', 'home', '2026-12-08', 'todo'],
            ['Pay rent end of month', 'Pay rent', 'medium', 'finance', '2026-11-30', 'todo'],
            ['send report by end of week', 'Send report', 'medium', 'work', '2026-11-27', 'todo'],
            ['email boss about report next week', 'Email boss about report', 'medium', 'work', '2026-12-01', 'todo'],
            ['tomorrow', 'Tomorrow', 'medium', null, '2026-11-25', 'todo'],
            // Absolute dates.
            ['file taxes on Dec 5', 'File taxes', 'medium', 'finance', '2026-12-05', 'todo'],
            ['file taxes 5th Dec', 'File taxes', 'medium', 'finance', '2026-12-05', 'todo'],
            ['File tax December 5, 2027', 'File tax', 'medium', 'finance', '2027-12-05', 'todo'],
            ['dentist 2026-12-24', 'Dentist', 'medium', 'health', '2026-12-24', 'todo'],
            ['buy tickets on 2026-12-31', 'Buy tickets', 'medium', null, '2026-12-31', 'todo'],
            ['call mom on 20 nov', 'Call mom', 'medium', 'personal', '2027-11-20', 'todo'],
            ['Dentist may 5', 'Dentist', 'medium', 'health', '2027-05-05', 'todo'],
            ['Feb 30 doctor', 'Feb 30 doctor', 'medium', 'health', null, 'todo'],
            ['dentist on 29 feb', 'Dentist on 29 feb', 'medium', 'health', null, 'todo'],
            ['Meet Mark at the cafe', 'Meet Mark at the cafe', 'medium', null, null, 'todo'],
            ['Read chapter 5 of the thesis', 'Read chapter 5 of the thesis', 'medium', 'study', null, 'todo'],
            // Priority.
            ['ship it asap', 'Ship it', 'urgent', null, null, 'todo'],
            ['ASAP deploy the fix', 'Deploy the fix', 'urgent', 'work', null, 'todo'],
            ['urgent!!! call the bank', 'Call the bank', 'urgent', 'finance', null, 'todo'],
            ['server down emergency', 'Server down', 'urgent', null, null, 'todo'],
            ['call dad day after tomorrow, urgent', 'Call dad', 'urgent', 'personal', '2026-11-26', 'todo'],
            ['workout asap tomorrow', 'Workout', 'urgent', 'health', '2026-11-25', 'todo'],
            ['fix the tap whenever', 'Fix the tap', 'low', 'home', null, 'todo'],
            ['someday learn piano', 'Learn piano', 'low', 'study', null, 'todo'],
            ['SOMEDAY clean garage', 'Clean garage', 'low', 'home', null, 'todo'],
            ['clean the garage, low priority', 'Clean the garage', 'low', 'home', null, 'todo'],
            ['Do laundry nice to have', 'Do laundry', 'low', 'home', null, 'todo'],
            ['submit assignment friday, important', 'Submit assignment', 'high', 'study', '2026-11-27', 'todo'],
            ['Must finish the budget deadline', 'Must finish the budget deadline', 'high', 'finance', null, 'todo'],
            // Status.
            ['Already paid the rent', 'Already paid the rent', 'medium', 'finance', null, 'done'],
            ['working on the sprint report', 'Working on the sprint report', 'medium', 'work', null, 'in-progress'],
            ['complete thesis chapter, in progress', 'Complete thesis chapter, in progress', 'medium', 'study', null, 'in-progress'],
            // Filler and unicode.
            ['I need to study for the exam on 3 Dec', 'Study for the exam', 'medium', 'study', '2026-12-03', 'todo'],
            ['Please remind me to call the doctor tomorrow', 'Call the doctor', 'medium', 'health', '2026-11-25', 'todo'],
            ['create a task to book gym slot', 'Book gym slot', 'medium', 'health', null, 'todo'],
            ["don't forget to buy a gift for mom's birthday", "Buy a gift for mom's birthday", 'medium', 'personal', null, 'todo'],
            ['🎉 plan birthday party tomorrow', '🎉 plan birthday party', 'medium', 'personal', '2026-11-25', 'todo'],
            ['Ünïcode tâsk tomorrow', 'Ünïcode tâsk', 'medium', null, '2026-11-25', 'todo'],
            ['   spaced   out   text  ', 'Spaced out text', 'medium', null, null, 'todo'],
        ];

        foreach ($rows as $row) {
            yield $row[0] => $row;
        }
    }

    #[DataProvider('phrases')]
    public function testParsesPhrase(string $text, string $title, string $priority, ?string $category, ?string $dueDate, string $status): void
    {
        $result = (new HeuristicTaskAssistant())->parseTask(new ParseTaskRequest($text, self::TODAY, 'Asia/Kolkata'));

        self::assertSame(
            ['title' => $title, 'description' => null, 'priority' => $priority, 'category' => $category, 'due_date' => $dueDate, 'status' => $status],
            $result,
        );
    }

    public function testLongInputKeepsItsFirstSentenceAsTitleAndTheFullTextAsDescription(): void
    {
        $text = 'Prepare the quarterly report for the client meeting. ' . str_repeat('Lots of detail follows here. ', 10);

        $result = (new HeuristicTaskAssistant())->parseTask(new ParseTaskRequest($text, self::TODAY, 'UTC'));

        self::assertSame('Prepare the quarterly report for the client meeting', $result['title']);
        self::assertSame(trim($text), $result['description']);
        self::assertSame('work', $result['category']);
    }

    public function testVeryLongSentenceIsTruncatedToEightyCharacters(): void
    {
        $text = 'Organise ' . str_repeat('the files ', 60);

        $result = (new HeuristicTaskAssistant())->parseTask(new ParseTaskRequest($text, self::TODAY, 'UTC'));

        self::assertLessThanOrEqual(80, mb_strlen($result['title']));
        self::assertStringEndsWith('…', $result['title']);
    }

    public function testIsDeterministicAndOffline(): void
    {
        $assistant = new HeuristicTaskAssistant();
        $request = new ParseTaskRequest('pay rent tomorrow', self::TODAY, 'UTC');

        self::assertSame($assistant->parseTask($request), $assistant->parseTask($request));
        self::assertSame('heuristic', $assistant->source());
        self::assertNull($assistant->model());
    }

    /** @return iterable<string, array{string, ?string, string, ?string, string}> */
    public static function suggestions(): iterable
    {
        yield 'category and priority' => [
            'Pay the electricity bill urgently', null, 'urgent', 'finance',
            'Matched "pay" which suggests finance and "urgently" which suggests urgent priority.',
        ];
        yield 'description counts' => [
            'Renew', 'insurance policy expires, important', 'high', 'finance',
            'Matched "insurance" which suggests finance and "important" which suggests high priority.',
        ];
        yield 'category only' => ['Book dentist', null, 'medium', 'health', 'Matched "dentist" which suggests health.'];
        yield 'nothing matches' => ['Zzz', null, 'medium', null, 'No strong keywords found, so medium priority and no category were suggested.'];
    }

    #[DataProvider('suggestions')]
    public function testSuggest(string $title, ?string $description, string $priority, ?string $category, string $rationale): void
    {
        self::assertSame(
            ['priority' => $priority, 'category' => $category, 'rationale' => $rationale],
            (new HeuristicTaskAssistant())->suggest(new SuggestRequest($title, $description)),
        );
    }
}
