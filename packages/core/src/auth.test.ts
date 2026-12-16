import { describe, expect, it } from 'vitest';
import {
  afterPinAttempt, formatCountdown, initialPinGate, isAcceptablePin, isEmail, isPinLocked, maskPhone,
  normalisePhone, pinTriesLeft, PIN_LOCK_MS, sanitiseCode, secondsLeft,
} from './auth';

describe('one-time codes', () => {
  it('keeps digits only when a code is pasted', () => {
    expect(sanitiseCode('Your code: 123 456')).toBe('123456');
    expect(sanitiseCode('1234567890')).toBe('123456');
    expect(sanitiseCode('12a3')).toBe('123');
  });

  it('counts down the resend timer', () => {
    expect(secondsLeft(31_000, 1_000)).toBe(30);
    expect(secondsLeft(1_000, 5_000)).toBe(0);
    expect(formatCountdown(65)).toBe('1:05');
    expect(formatCountdown(0)).toBe('0:00');
  });
});

describe('phone numbers (mirrors the API)', () => {
  it.each([
    ['082 123 4567', '+27821234567'],
    ['+27 82 123 4567', '+27821234567'],
    ['0027821234567', '+27821234567'],
    ['+447700900123', '+447700900123'],
    ['082 123', null],
    ['+27091234567', null],
  ])('%s → %s', (input, expected) => {
    expect(normalisePhone(input)).toBe(expected);
  });

  it('masks numbers and recognises emails', () => {
    expect(maskPhone('+27821234567')).toBe('+27 82 ••• 4567');
    expect(isEmail('nomsa@example.co.za')).toBe(true);
    expect(isEmail('nomsa@')).toBe(false);
  });
});

describe('parent gate', () => {
  it('locks for 15 minutes after five wrong PINs', () => {
    let state = initialPinGate;
    for (let i = 0; i < 4; i++) state = afterPinAttempt(state, false, 0);
    expect(pinTriesLeft(state)).toBe(1);
    expect(isPinLocked(state, 0)).toBe(false);

    state = afterPinAttempt(state, false, 0);
    expect(isPinLocked(state, 1)).toBe(true);
    expect(afterPinAttempt(state, true, 1)).toBe(state); // the right PIN does not open it while locked
    expect(isPinLocked(state, PIN_LOCK_MS + 1)).toBe(false);
    expect(afterPinAttempt(state, true, PIN_LOCK_MS + 1)).toEqual(initialPinGate);
  });

  it('rejects PINs a child could guess', () => {
    expect(isAcceptablePin('1234')).toBe(false);
    expect(isAcceptablePin('0000')).toBe(false);
    expect(isAcceptablePin('48a6')).toBe(false);
    expect(isAcceptablePin('4826')).toBe(true);
  });
});
