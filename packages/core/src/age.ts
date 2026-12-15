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
