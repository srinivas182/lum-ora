import type { WorldKey } from '@lumora/tokens';

/** Whole years between a date of birth and a reference date (birthday-exact). */
export function ageOn(dateOfBirth: Date, on: Date = new Date()): number {
  let age = on.getFullYear() - dateOfBirth.getFullYear();
  const beforeBirthday =
    on.getMonth() < dateOfBirth.getMonth() ||
    (on.getMonth() === dateOfBirth.getMonth() && on.getDate() < dateOfBirth.getDate());
  if (beforeBirthday) age--;
  return age;
}

/**
 * The age world a learner belongs to. The switch happens exactly on the
 * 8th and 14th birthdays. Learners older than 18 stay in The Studio.
 * Must match App\Domain\Learners\AgeWorld::forAge() in the API.
 */
export function worldForAge(age: number): WorldKey {
  if (age < 8) return 'little';
  if (age < 14) return 'rising';
  return 'future';
}

export function worldForBirthDate(dateOfBirth: Date, on: Date = new Date()): WorldKey {
  return worldForAge(ageOn(dateOfBirth, on));
}

/** Lumora serves ages 1 to 18. Mirrors LearnerProfile::MIN_AGE / MAX_AGE. */
export const MIN_AGE = 1;
export const MAX_AGE = 18;

/** Learners this age or older may have their own login. Mirrors LearnerProfile::OWN_LOGIN_MIN_AGE. */
export const OWN_LOGIN_MIN_AGE = 13;

/** Parses "YYYY-MM-DD" as a local date (no time-zone shift), or null. */
export function parseDate(value: string): Date | null {
  const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value);
  if (!m) return null;
  const date = new Date(Number(m[1]), Number(m[2]) - 1, Number(m[3]));
  return date.getMonth() === Number(m[2]) - 1 ? date : null;
}

/** Why a date of birth is not accepted, or null when it is fine. */
export function dateOfBirthProblem(value: string, on: Date = new Date()): string | null {
  const dob = parseDate(value);
  if (!dob || dob > on) return 'Enter a valid date of birth.';
  const age = ageOn(dob, on);
  if (age < MIN_AGE || age > MAX_AGE) return 'Lumora is for children and teenagers aged 1 to 18.';
  return null;
}

/** The next date the learner moves to a new world (8th or 14th birthday), or null if they are already in The Studio. */
export function nextWorldSwitch(dateOfBirth: Date, on: Date = new Date()): Date | null {
  for (const birthday of [8, 14]) {
    const date = new Date(dateOfBirth.getFullYear() + birthday, dateOfBirth.getMonth(), dateOfBirth.getDate());
    if (date > on) return date;
  }
  return null;
}
