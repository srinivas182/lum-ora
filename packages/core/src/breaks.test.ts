import { describe, expect, it } from 'vitest';
import { BREAK_ACTIVITIES, breakDue, freshBreakState, interacted, tick } from './breaks';

const min = 60_000;

describe('gentle breaks (Sprint 11B)', () => {
  it('counts only active, visible time and suggests a break on time', () => {
    let s = freshBreakState(0);
    for (let t = 30_000; t <= 15 * min; t += 30_000) s = tick(interacted(s, t - 1000), t, true);
    expect(Math.round(s.active)).toBe(15 * 60);
    expect(breakDue(s, 15)).toBe(true);
    expect(breakDue(s, 25)).toBe(false);
    expect(breakDue(s, 0)).toBe(false);
  });
  it('does not count idle or hidden time', () => {
    let s = interacted(freshBreakState(0), 0);
    s = tick(s, 3 * min, true); // idle for 3 minutes
    expect(s.active).toBe(0);
    s = tick(interacted(s, 3 * min), 3 * min + 30_000, false); // tab hidden
    expect(s.active).toBe(0);
  });
  it('counts at most a minute per tick and treats 5 minutes away as a break', () => {
    let s = freshBreakState(0);
    s = tick(interacted(s, 0), 2 * min, true);
    expect(s.active).toBe(60);
    s = tick(interacted(s, 2 * min), 8 * min, true);
    expect(s.active).toBe(0);
  });
  it('has spoken steps in both languages for every activity', () => {
    for (const a of BREAK_ACTIVITIES) expect(a.steps.every((x) => x.en && x.zu)).toBe(true);
  });
});
