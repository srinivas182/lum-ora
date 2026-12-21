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
