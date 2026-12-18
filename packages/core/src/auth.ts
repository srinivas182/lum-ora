/**
 * Client-side rules for sign-in screens and the parent gate, shared by the
 * web portals and the learner app. The server enforces the same limits; these
 * only drive the UI (timers, input clean-up, lock messages).
 */

/** Keeps digits only and trims to the code length (handles pasted "123 456" or "Code: 123456"). */
export function sanitiseCode(input: string, length = 6): string {
  return input.replace(/\D/g, '').slice(0, length);
}

/**
 * Normalises a South African mobile number for display and sending:
 * "082 123 4567" → "+27821234567". Returns null if it is not a phone number.
 * Mirrors App\Support\PhoneNumber::normalise().
 */
export function normalisePhone(input: string): string | null {
  let digits = input.trim().replace(/[^\d+]/g, '');
  if (digits.startsWith('00')) digits = `+${digits.slice(2)}`;
  else if (/^0\d{9}$/.test(digits)) digits = `+27${digits.slice(1)}`;
  else if (/^27\d{9}$/.test(digits)) digits = `+${digits}`;
  if (!/^\+[1-9]\d{7,14}$/.test(digits)) return null;
  if (digits.startsWith('+27') && !/^\+27[1-8]\d{8}$/.test(digits)) return null;
  return digits;
}

export function isEmail(input: string): boolean {
  return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(input.trim());
}

/** "+27821234567" → "+27 82 ••• 4567". Mirrors PhoneNumber::mask(). */
export function maskPhone(e164: string): string {
  return e164.startsWith('+27') ? `+27 ${e164.slice(3, 5)} ••• ${e164.slice(-4)}` : `${e164.slice(0, 4)} ••• ${e164.slice(-4)}`;
}

/** Seconds left before "Resend code" is allowed again. */
export function secondsLeft(untilEpochMs: number, nowMs: number = Date.now()): number {
  return Math.max(0, Math.ceil((untilEpochMs - nowMs) / 1000));
}

/** "0:30", "1:05". */
export function formatCountdown(seconds: number): string {
  const s = Math.max(0, Math.floor(seconds));
  return `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}`;
}

export const PIN_MAX_TRIES = 5;
export const PIN_LOCK_MS = 15 * 60 * 1000;

export interface PinGateState {
  failures: number;
  lockedUntil: number | null;
}

export const initialPinGate: PinGateState = { failures: 0, lockedUntil: null };

/** The parent gate after one PIN attempt. Five wrong PINs lock it for 15 minutes. */
export function afterPinAttempt(state: PinGateState, correct: boolean, nowMs: number = Date.now()): PinGateState {
  if (isPinLocked(state, nowMs)) return state;
  if (correct) return initialPinGate;
  const failures = state.failures + 1;
  return failures >= PIN_MAX_TRIES ? { failures, lockedUntil: nowMs + PIN_LOCK_MS } : { failures, lockedUntil: null };
}

export function isPinLocked(state: PinGateState, nowMs: number = Date.now()): boolean {
  return state.lockedUntil !== null && nowMs < state.lockedUntil;
}

export function pinTriesLeft(state: PinGateState): number {
  return Math.max(0, PIN_MAX_TRIES - state.failures);
}

/** PINs a child could guess. Mirrors ParentPinService::WEAK. */
const WEAK_PINS = new Set(['0000', '1111', '2222', '3333', '4444', '5555', '6666', '7777', '8888', '9999', '1234', '4321', '1212', '2580', '0852']);

export function isAcceptablePin(pin: string): boolean {
  return /^\d{4}$/.test(pin) && !WEAK_PINS.has(pin);
}
