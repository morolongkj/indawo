/**
 * Pure helpers for the resource timeline (no Angular). Datetimes from the API
 * are organisation wall-clock strings 'YYYY-MM-DD HH:MM:SS' and are treated as
 * local times throughout.
 */

export type CalendarView = 'day' | 'week' | 'month';

export interface Column {
  key: string;
  label: string;
  sublabel?: string;
  start: Date;
  end: Date;
  weekend?: boolean;
}

export interface TimelineRange {
  start: Date;
  end: Date;
  columns: Column[];
}

export interface Placement {
  left: number; // %
  width: number; // %
  lane: number;
  clippedStart: boolean;
  clippedEnd: boolean;
}

const WEEKDAY = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
const MONTH = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

export function parseLocal(value: string): Date {
  const [d, t = '00:00:00'] = value.replace('T', ' ').split(' ');
  const [y, m, day] = d.split('-').map(Number);
  const [hh, mm, ss = 0] = t.split(':').map(Number);
  return new Date(y, m - 1, day, hh, mm, ss);
}

export function ymd(date: Date): string {
  const pad = (n: number) => String(n).padStart(2, '0');
  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}

export function startOfDay(date: Date): Date {
  return new Date(date.getFullYear(), date.getMonth(), date.getDate());
}

export function addDays(date: Date, days: number): Date {
  return new Date(date.getFullYear(), date.getMonth(), date.getDate() + days, date.getHours(), date.getMinutes());
}

/** Monday of the week containing date. */
export function startOfWeek(date: Date): Date {
  const d = startOfDay(date);
  const offset = (d.getDay() + 6) % 7;
  return addDays(d, -offset);
}

export function viewRange(view: CalendarView, anchor: Date): TimelineRange {
  if (view === 'day') {
    const start = startOfDay(anchor);
    const columns: Column[] = Array.from({ length: 24 }, (_, h) => ({
      key: `h${h}`,
      label: `${String(h).padStart(2, '0')}:00`,
      start: new Date(start.getFullYear(), start.getMonth(), start.getDate(), h),
      end: new Date(start.getFullYear(), start.getMonth(), start.getDate(), h + 1),
    }));
    return { start, end: addDays(start, 1), columns };
  }

  const start = view === 'week' ? startOfWeek(anchor) : new Date(anchor.getFullYear(), anchor.getMonth(), 1);
  const days = view === 'week' ? 7 : new Date(anchor.getFullYear(), anchor.getMonth() + 1, 0).getDate();
  const columns: Column[] = Array.from({ length: days }, (_, i) => {
    const day = addDays(start, i);
    return {
      key: ymd(day),
      label: view === 'week' ? `${WEEKDAY[day.getDay()]} ${day.getDate()}` : String(day.getDate()),
      sublabel: view === 'week' ? MONTH[day.getMonth()] : WEEKDAY[day.getDay()].charAt(0),
      start: day,
      end: addDays(day, 1),
      weekend: day.getDay() === 0 || day.getDay() === 6,
    };
  });
  return { start, end: addDays(start, days), columns };
}

export function shiftAnchor(view: CalendarView, anchor: Date, direction: -1 | 1): Date {
  if (view === 'day') return addDays(anchor, direction);
  if (view === 'week') return addDays(anchor, 7 * direction);
  return new Date(anchor.getFullYear(), anchor.getMonth() + direction, 1);
}

export function rangeTitle(view: CalendarView, range: TimelineRange): string {
  const s = range.start;
  if (view === 'day') return `${WEEKDAY[s.getDay()]}, ${s.getDate()} ${MONTH[s.getMonth()]} ${s.getFullYear()}`;
  if (view === 'month') return `${MONTH[s.getMonth()]} ${s.getFullYear()}`;
  const e = addDays(range.end, -1);
  return `${s.getDate()} ${MONTH[s.getMonth()]} – ${e.getDate()} ${MONTH[e.getMonth()]} ${e.getFullYear()}`;
}

/** Horizontal position of an interval inside the range, or null when outside. */
export function place(start: Date, end: Date, range: TimelineRange): Omit<Placement, 'lane'> | null {
  const total = range.end.getTime() - range.start.getTime();
  const s = Math.max(start.getTime(), range.start.getTime());
  const e = Math.min(end.getTime(), range.end.getTime());
  if (e <= s) {
    return null;
  }
  return {
    left: ((s - range.start.getTime()) / total) * 100,
    width: Math.max(((e - s) / total) * 100, 0.4),
    clippedStart: start.getTime() < range.start.getTime(),
    clippedEnd: end.getTime() > range.end.getTime(),
  };
}

/**
 * Assigns stacking lanes so overlapping events in one row don't cover each
 * other (greedy interval partitioning). Returns lane per input index and the
 * number of lanes used.
 */
export function assignLanes(intervals: { start: Date; end: Date }[]): { lanes: number[]; count: number } {
  const order = intervals.map((iv, i) => ({ ...iv, i })).sort((a, b) => a.start.getTime() - b.start.getTime());
  const laneEnds: number[] = [];
  const lanes = new Array<number>(intervals.length).fill(0);

  for (const iv of order) {
    let lane = laneEnds.findIndex((end) => end <= iv.start.getTime());
    if (lane === -1) {
      lane = laneEnds.length;
      laneEnds.push(0);
    }
    laneEnds[lane] = iv.end.getTime();
    lanes[iv.i] = lane;
  }
  return { lanes, count: Math.max(1, laneEnds.length) };
}

export function durationLabel(start: Date, end: Date): string {
  const minutes = Math.round((end.getTime() - start.getTime()) / 60000);
  if (minutes % (24 * 60) === 0) return `${minutes / (24 * 60)} day(s)`;
  if (minutes < 60) return `${minutes} min`;
  return `${Math.floor(minutes / 60)}h${minutes % 60 ? ` ${minutes % 60}m` : ''}`;
}

