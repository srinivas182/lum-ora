/**
 * Career helpers (Sprint 8C), shared so the website and the apps word
 * "Why this?", NQF ranges and the read-aloud text the same way.
 */

export type Translate = (key: 'careers.why.uses' | 'careers.why.brightest' | 'careers.why.also' | 'careers.nqf', params?: Record<string, string | number>) => string;

export interface CareerWhy { areas: { name: string }[]; brightest: string | null; notes: string[] }

/** "Uses A, your brightest area." + "Also uses B." — or "Uses A & B." when neither is the brightest. */
export function whyLines(why: CareerWhy, t: Translate, and = ' & '): string[] {
  if (why.areas.length === 0) return [];
  const names = why.areas.map((a) => a.name);
  if (why.brightest && names.includes(why.brightest)) {
    const others = names.filter((n) => n !== why.brightest);
    return [t('careers.why.brightest', { area: why.brightest }), ...(others.length > 0 ? [t('careers.why.also', { areas: others.join(and) })] : [])];
  }
  return [t('careers.why.uses', { areas: names.join(and) })];
}

/** NQF 4, or NQF 6–8. */
export function nqfLabel(nqf: { min: number; max: number } | null, t: Translate): string | null {
  if (!nqf) return null;
  return t('careers.nqf', { n: nqf.min === nqf.max ? String(nqf.min) : `${nqf.min}–${nqf.max}` });
}

/** What read-aloud says on a career page: name, about, a day in the job. */
export function careerSpeech(page: { name: string; about: string; day?: string; little?: string }, little = false): string {
  if (little) return [page.name, page.little || page.about].filter(Boolean).join('. ');
  return [page.name, page.about, page.day].filter(Boolean).join(' ');
}
