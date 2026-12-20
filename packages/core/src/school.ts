/**
 * School Hub class codes (Sprint 10D), shared by the website and the app.
 * Codes are 6 characters from an alphabet without 0/O or 1/I/L, so they are
 * easy to read aloud; families may type them in lower case or with spaces.
 */
export const CLASS_CODE_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

/** Upper-cases, drops spaces and dashes, keeps at most 6 characters. */
export function normaliseClassCode(input: string): string {
  return input.toUpperCase().replace(/[^A-Z0-9]/g, '').slice(0, 6);
}

/** Is this a complete code made only of allowed characters? */
export function isClassCode(input: string): boolean {
  const code = normaliseClassCode(input);
  return code.length === 6 && [...code].every((c) => CLASS_CODE_ALPHABET.includes(c));
}
