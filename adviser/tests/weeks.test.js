const { weekRange, weekDueOn, missingWeeks, isPastNoon, weekLabel, dueLabel } = require('../lib/weeks');
const cases = require('../../shared/test-cases/weeks.json');

const DEPLOYED_TUESDAY = '2026-09-01';

test.each(cases.weekRange)('week $week after deploying on $deployedOn runs $expected', ({ deployedOn, week, expected }) => {
    expect(weekRange(deployedOn, week)).toEqual(expected);
});

test.each(cases.dueOn)('week $week after deploying on $deployedOn is due $expected', ({ deployedOn, week, rules, expected }) => {
    expect(weekDueOn(deployedOn, week, rules)).toBe(expected);
});

test.each(cases.weekLabel)('week $week after deploying on $deployedOn reads $expected', ({ deployedOn, week, expected }) => {
    expect(weekLabel(weekRange(deployedOn, week))).toBe(expected);
});

test('a week is missing once its friday came and nothing was sent for it', () => {
    expect(missingWeeks(DEPLOYED_TUESDAY, '2026-09-03', [], [])).toEqual([]);
    expect(missingWeeks(DEPLOYED_TUESDAY, '2026-09-20', [1, 3], []).map(missing => missing.week)).toEqual([2]);
    expect(missingWeeks(DEPLOYED_TUESDAY, '2026-09-11', [1], [])).toEqual([
        { week: 2, range: ['2026-09-07', '2026-09-11'], due: '2026-09-14' },
    ]);
});

test('overdue starts at 12 noon on the due date', () => {
    expect(isPastNoon('2026-09-14', new Date(2026, 8, 14, 11, 59))).toBe(false);
    expect(isPastNoon('2026-09-14', new Date(2026, 8, 14, 12, 0))).toBe(true);
    expect(isPastNoon('2026-09-14', new Date(2026, 8, 15, 8, 0))).toBe(true);
});

test('the due label names the weekday', () => {
    expect(dueLabel('2026-10-12')).toBe('Monday, Oct 12');
});
