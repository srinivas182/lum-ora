/**
 * Consistency calendar helpers (Sprint 5B, S5-2), shared by web and app so
 * both say the same thing. There is deliberately no streak or
 * consecutive-day logic here: a missed day costs nothing.
 */

export interface LearningWeek {
  goal: number;
  /** ISO dates (Africa/Johannesburg) learned this week, Monday first. */
  days: string[];
  met: boolean;
  mastered: string[];
}

const join = (items: string[]): string => (items.length <= 1 ? items.join('') : `${items.slice(0, -1).join(', ')} and ${items[items.length - 1]}`);

/**
 * "3 learning days this week. You mastered Fractions." Kind at zero; never
 * mentions missed days. English or isiZulu (Sprint 7E).
 */
export function weekSummary(week: LearningWeek, world: 'little' | 'rising' | 'future', lang: string = 'en'): string {
  const n = week.days.length;
  if (lang === 'zu') {
    const mastered = week.mastered.length > 0 ? ` Usuyazi kahle: ${week.mastered.slice(0, 3).join(', ')}.` : '';
    if (world === 'little') return n === 0 ? 'Masidlale futhi sifunde kuleli sonto!' : `Ufunde ${n === 1 ? 'usuku olu-1' : `izinsuku ezingu-${n}`} kuleli sonto!${mastered}`;
    if (n === 0) return `Isonto elisha: umgomo wakho ${week.goal === 1 ? 'usuku olu-1' : `izinsuku ezingu-${week.goal}`} zokufunda.`;
    const days = `${n === 1 ? 'Usuku olu-1' : `Izinsuku ezingu-${n}`} zokufunda kuleli sonto`;
    return week.met ? `${days}. Umgomo ufinyelelwe!${mastered}` : `${days} kwezingu-${week.goal}.${mastered}`;
  }
  const mastered = week.mastered.length > 0 ? ` You mastered ${join(week.mastered.slice(0, 3))}.` : '';
  if (world === 'little') {
    return n === 0 ? 'Let’s play and learn this week!' : `You learned on ${n} ${n === 1 ? 'day' : 'days'} this week!${mastered}`;
  }
  if (n === 0) return `A new week: your goal is ${week.goal} learning ${week.goal === 1 ? 'day' : 'days'}.`;
  const days = `${n} learning ${n === 1 ? 'day' : 'days'} this week`;
  return week.met ? `${days}. Goal reached!${mastered}` : `${days} of your ${week.goal}.${mastered}`;
}

/** The seven dates of the week containing `today` (Monday first), as YYYY-MM-DD. */
export function weekDates(today: string): string[] {
  const d = new Date(`${today}T12:00:00Z`);
  const monday = new Date(d);
  monday.setUTCDate(d.getUTCDate() - ((d.getUTCDay() + 6) % 7));
  return Array.from({ length: 7 }, (_, i) => {
    const x = new Date(monday);
    x.setUTCDate(monday.getUTCDate() + i);
    return x.toISOString().slice(0, 10);
  });
}

/** Weeks of a month for a Monday-first grid; null pads the days outside the month. */
export function monthGrid(month: string): (string | null)[][] {
  const [y, m] = month.split('-').map(Number) as [number, number];
  const first = new Date(Date.UTC(y, m - 1, 1));
  const daysIn = new Date(Date.UTC(y, m, 0)).getUTCDate();
  const cells: (string | null)[] = Array.from({ length: (first.getUTCDay() + 6) % 7 }, () => null);
  for (let d = 1; d <= daysIn; d++) cells.push(`${month}-${String(d).padStart(2, '0')}`);
  while (cells.length % 7 !== 0) cells.push(null);
  return Array.from({ length: cells.length / 7 }, (_, i) => cells.slice(i * 7, i * 7 + 7));
}

/** Adds months to YYYY-MM. */
export function shiftMonth(month: string, by: number): string {
  const [y, m] = month.split('-').map(Number) as [number, number];
  const d = new Date(Date.UTC(y, m - 1 + by, 1));
  return d.toISOString().slice(0, 7);
}

/** Today's date in South Africa (YYYY-MM-DD), whatever the device's zone. */
export function todayInSouthAfrica(now: Date = new Date()): string {
  return new Date(now.getTime() + 2 * 3600_000).toISOString().slice(0, 10);
}
