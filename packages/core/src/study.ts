/**
 * Sprint 13A: shared wording helpers for university programmes, so the website
 * and the app describe requirements the same way.
 */
export interface StudyRequirementOption { code: string; name: string; min_level: number }

/** "Mathematics level 5 or Technical Mathematics level 5". */
export function requirementText(group: StudyRequirementOption[], levelWord: (n: number) => string, orWord: string): string {
  return group.map((o) => `${o.name} ${levelWord(o.min_level)}`).join(orWord);
}

/** A friendly date for "checked on": 2026-12-21 → 21 Dec 2026. */
export function shortDate(iso: string | null): string {
  if (!iso) return '';
  const [y, m, d] = iso.split('-').map(Number);
  const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
  if (!y || !m || !d) return iso;
  return `${d} ${months[m - 1]} ${y}`;
}

/** NSC achievement level from a percentage (the same bands as the server's APS engine). */
export function nscLevel(percent: number): number {
  if (percent >= 80) return 7;
  if (percent >= 70) return 6;
  if (percent >= 60) return 5;
  if (percent >= 50) return 4;
  if (percent >= 40) return 3;
  if (percent >= 30) return 2;
  return 1;
}

/** "Thu 4 Feb, 16:00" in South African time, for lesson times (Sprint 17A). */
export function lessonTime(iso: string): string {
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return iso;
  const sast = new Date(d.getTime() + 2 * 60 * 60 * 1000); // SAST is UTC+2 all year
  const days = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
  const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
  const hh = String(sast.getUTCHours()).padStart(2, '0');
  const mm = String(sast.getUTCMinutes()).padStart(2, '0');
  return `${days[sast.getUTCDay()]} ${sast.getUTCDate()} ${months[sast.getUTCMonth()]}, ${hh}:${mm}`;
}

/** The SAST calendar day of an ISO time, for grouping slots. */
export function sastDay(iso: string): string {
  return lessonTime(iso).split(',')[0] ?? iso;
}

/** Rands from cents: 30000 → "300", 15050 → "150.50". */
export function rands(cents: number): string {
  return cents % 100 === 0 ? String(cents / 100) : (cents / 100).toFixed(2);
}
