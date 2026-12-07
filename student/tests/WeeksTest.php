<?php
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../src/weeks.php';

class WeeksTest extends TestCase
{
    private const DEPLOYED_TUESDAY = '2026-09-01';

    private static function cases(string $group): array
    {
        $all = json_decode(file_get_contents(__DIR__ . '/../../shared/test-cases/weeks.json'), true, flags: JSON_THROW_ON_ERROR);
        return array_map(fn ($case) => [$case], $all[$group]);
    }

    public static function weekRangeCases(): array
    {
        return self::cases('weekRange');
    }

    public static function dueOnCases(): array
    {
        return self::cases('dueOn');
    }

    public static function weekLabelCases(): array
    {
        return self::cases('weekLabel');
    }

    #[DataProvider('weekRangeCases')]
    public function testWeekRangeMatchesTheSharedCases(array $case): void
    {
        $range = array_map(fn ($day) => $day->format('Y-m-d'), weekRange($case['deployedOn'], $case['week']));
        $this->assertSame($case['expected'], $range);
    }

    #[DataProvider('dueOnCases')]
    public function testDueDateMatchesTheSharedCases(array $case): void
    {
        $this->assertSame($case['expected'] . ' 12:00', weekDueAt($case['deployedOn'], $case['week'], $case['rules'])->format('Y-m-d H:i'));
    }

    #[DataProvider('weekLabelCases')]
    public function testWeekLabelMatchesTheSharedCases(array $case): void
    {
        $this->assertSame($case['expected'], weekLabel(weekRange($case['deployedOn'], $case['week'])));
    }

    public function testTheWeekendAfterAWeekStillCountsAsThatWeek(): void
    {
        $this->assertSame(0, weekNumberOn(self::DEPLOYED_TUESDAY, '2026-08-31'));
        $this->assertSame(1, weekNumberOn(self::DEPLOYED_TUESDAY, '2026-09-01'));
        $this->assertSame(1, weekNumberOn(self::DEPLOYED_TUESDAY, '2026-09-06'));
        $this->assertSame(2, weekNumberOn(self::DEPLOYED_TUESDAY, '2026-09-07'));
        $this->assertSame(2, weekNumberOn(self::DEPLOYED_TUESDAY, '2026-09-12'));
        $this->assertSame(5, weekNumberOn(self::DEPLOYED_TUESDAY, '2026-10-03'));
    }

    public function testAWeekOpensForReportingOnItsFriday(): void
    {
        $this->assertNull(nextWeekToReport(self::DEPLOYED_TUESDAY, '2026-09-03', []));
        $this->assertSame(1, nextWeekToReport(self::DEPLOYED_TUESDAY, '2026-09-04', []));
    }

    public function testTheNextWeekToReportIsTheFirstOneMissing(): void
    {
        $this->assertSame(2, nextWeekToReport(self::DEPLOYED_TUESDAY, '2026-09-20', [1, 3]));
        $this->assertNull(nextWeekToReport(self::DEPLOYED_TUESDAY, '2026-09-15', [1, 2]));
    }

    public function testWhenEveryOpenWeekIsReportedThePageSaysWhenTheNextOneOpens(): void
    {
        $now = reportingWeek(self::DEPLOYED_TUESDAY, [], [1], '2026-09-08');

        $this->assertNull($now['week']);
        $this->assertSame('2026-09-11', $now['opensOn']->format('Y-m-d'));
    }

    public function testTheReportingWeekComesWithItsDatesAndDueTime(): void
    {
        $now = reportingWeek(self::DEPLOYED_TUESDAY, [], [], '2026-09-04');

        $this->assertSame(1, $now['week']);
        $this->assertSame('Sep 1 – 4', weekLabel($now['range']));
        $this->assertSame('2026-09-07 12:00', $now['due']->format('Y-m-d H:i'));
    }

    public function testAReportIsLateOnlyAfterTheDueTime(): void
    {
        $now = reportingWeek('2026-09-01', [], [], '2026-09-10');

        $this->assertFalse(isLate($now, new DateTimeImmutable('2026-09-07 11:59')));
        $this->assertTrue(isLate($now, new DateTimeImmutable('2026-09-07 12:01')));
        $this->assertFalse(isLate(null, new DateTimeImmutable('2026-09-07 12:01')));
    }
}
