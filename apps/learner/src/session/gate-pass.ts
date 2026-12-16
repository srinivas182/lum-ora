/**
 * Remembers, in memory only, that the parent PIN was just entered, so a
 * grown-up screen opened by a deep link or the back button cannot skip the
 * gate. The pass lasts two minutes and never survives an app restart.
 */
const PASS_MS = 2 * 60 * 1000;
let passedAt = 0;

export function markGatePassed(now: number = Date.now()): void {
  passedAt = now;
}

export function gatePassedRecently(now: number = Date.now()): boolean {
  return now - passedAt < PASS_MS;
}

export function clearGatePass(): void {
  passedAt = 0;
}
