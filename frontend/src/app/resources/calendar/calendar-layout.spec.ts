import { assignLanes, parseLocal, place, shiftAnchor, startOfWeek, viewRange, ymd } from './calendar-layout';

describe('calendar layout', () => {
  it('parses API wall-clock datetimes as local time', () => {
    const d = parseLocal('2030-06-03 14:30:00');
    expect([d.getFullYear(), d.getMonth(), d.getDate(), d.getHours(), d.getMinutes()]).toEqual([2030, 5, 3, 14, 30]);
    expect(ymd(parseLocal('2030-06-03'))).toBe('2030-06-03');
  });

  it('builds week ranges starting on Monday', () => {
    expect(ymd(startOfWeek(parseLocal('2030-06-09')))).toBe('2030-06-03'); // Sunday → Monday before
    const range = viewRange('week', parseLocal('2030-06-05'));
    expect(range.columns.map((c) => c.key)).toEqual(['2030-06-03', '2030-06-04', '2030-06-05', '2030-06-06', '2030-06-07', '2030-06-08', '2030-06-09']);
    expect(range.columns.filter((c) => c.weekend).length).toBe(2);
  });

  it('builds day (24 hours) and month ranges', () => {
    expect(viewRange('day', parseLocal('2030-06-03 15:00')).columns.length).toBe(24);
    expect(viewRange('month', parseLocal('2030-02-10')).columns.length).toBe(28);
    expect(ymd(shiftAnchor('month', parseLocal('2030-01-31'), 1))).toBe('2030-02-01');
  });

  it('places intervals as percentages and clips to the range', () => {
    const day = viewRange('day', parseLocal('2030-06-03'));
    const p = place(parseLocal('2030-06-03 06:00'), parseLocal('2030-06-03 12:00'), day)!;
    expect(p.left).toBeCloseTo(25);
    expect(p.width).toBeCloseTo(25);

    const clipped = place(parseLocal('2030-06-02 20:00'), parseLocal('2030-06-03 06:00'), day)!;
    expect(clipped.left).toBe(0);
    expect(clipped.clippedStart).toBe(true);

    expect(place(parseLocal('2030-06-04 01:00'), parseLocal('2030-06-04 02:00'), day)).toBeNull();
  });

  it('stacks overlapping events into lanes but reuses free lanes', () => {
    const iv = (s: string, e: string) => ({ start: parseLocal(s), end: parseLocal(e) });
    const { lanes, count } = assignLanes([
      iv('2030-06-03 09:00', '2030-06-03 11:00'),
      iv('2030-06-03 10:00', '2030-06-03 12:00'),
      iv('2030-06-03 11:00', '2030-06-03 13:00'),
    ]);
    expect(lanes).toEqual([0, 1, 0]);
    expect(count).toBe(2);
  });
});
