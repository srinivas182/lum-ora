/**
 * Sprint 17C: the Lum AI → "Ask a teacher" summary the learner approved, held
 * in memory only until the booking is made (never stored on the device).
 */
export interface Handoff { summary: string; subject: string | null }

let pending: Handoff | null = null;

export const handoff = {
  set(h: Handoff | null): void { pending = h; },
  get(): Handoff | null { return pending; },
};
