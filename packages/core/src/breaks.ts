/**
 * Gentle breaks (Sprint 11B, S11-4), the same rule on the website and in the
 * app. Only active, visible learning counts: time with no tap or key for 2
 * minutes doesn't, and being away for 5 minutes already is a break. A break
 * is advice, never a lock-out (the daily limit and bedtime are the hard stops).
 */

export interface BreakState {
  /** Seconds of active learning since the last break. */
  active: number;
  /** Epoch ms of the last tick and the last interaction. */
  lastTick: number;
  lastInteraction: number;
}

export const IDLE_SECONDS = 120;
export const AWAY_RESET_SECONDS = 300;
/** At most this much time counts from one tick (a sleeping laptop is not learning). */
const MAX_STEP_SECONDS = 60;

export function freshBreakState(now: number): BreakState {
  return { active: 0, lastTick: now, lastInteraction: now };
}

export function interacted(state: BreakState, now: number): BreakState {
  return { ...state, lastInteraction: now };
}

/** Moves the clock on: counts the time if the learner was visible and active. */
export function tick(state: BreakState, now: number, visible: boolean): BreakState {
  const gap = Math.max(0, (now - state.lastTick) / 1000);
  if (gap >= AWAY_RESET_SECONDS) return freshBreakState(now);
  const idle = (now - state.lastInteraction) / 1000 > IDLE_SECONDS;
  const add = visible && !idle ? Math.min(gap, MAX_STEP_SECONDS) : 0;
  return { ...state, active: state.active + add, lastTick: now };
}

export function breakDue(state: BreakState, everyMinutes: number): boolean {
  return everyMinutes > 0 && state.active >= everyMinutes * 60;
}

export type BreakKey = 'stretch' | 'breathe' | 'water';
export interface BreakActivity { key: BreakKey; icon: string; title: { en: string; zu: string }; steps: { en: string; zu: string }[] }

/** One minute each; spoken step by step. */
export const BREAK_ACTIVITIES: BreakActivity[] = [
  { key: 'stretch', icon: '🌳', title: { en: 'Stretch like a tree', zu: 'Yelula njengesihlahla' }, steps: [
    { en: 'Stand up tall.', zu: 'Sukuma ume uqonde.' },
    { en: 'Reach your arms up high, like branches.', zu: 'Phakamisa izingalo zakho phezulu, njengamagatsha.' },
    { en: 'Sway slowly in the wind.', zu: 'Nyakaza kancane emoyeni.' },
    { en: 'Wiggle your fingers like leaves.', zu: 'Nyakazisa iminwe yakho njengamaqabunga.' },
  ] },
  { key: 'breathe', icon: '🫧', title: { en: 'Breathe with Lumi', zu: 'Phefumula noLumi' }, steps: [
    { en: 'Breathe in slowly… 1, 2, 3, 4.', zu: 'Phefumulela ngaphakathi kancane… 1, 2, 3, 4.' },
    { en: 'Breathe out slowly… 1, 2, 3, 4.', zu: 'Phefumulela ngaphandle kancane… 1, 2, 3, 4.' },
    { en: 'Again: in… and out.', zu: 'Futhi: ngaphakathi… nangaphandle.' },
    { en: 'One more time. Well done!', zu: 'Kanye futhi. Wenze kahle!' },
  ] },
  { key: 'water', icon: '💧', title: { en: 'Drink some water', zu: 'Phuza amanzi' }, steps: [
    { en: 'Go and get a glass of water.', zu: 'Hamba uyothatha ingilazi yamanzi.' },
    { en: 'Take a few sips.', zu: 'Phuza kancane.' },
    { en: 'Look out of the window for a moment.', zu: 'Bheka ngefasitela isikhashana.' },
    { en: 'Ready to learn again!', zu: 'Usulungele ukufunda futhi!' },
  ] },
];

export const BREAK_SECONDS = 60;
