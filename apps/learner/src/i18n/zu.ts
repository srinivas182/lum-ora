import type { Strings } from './en';

/**
 * isiZulu. Scaffold only: Lumora's isiZulu reviewer completes and signs off
 * these strings before launch (Delivery Plan, Languages workstream, Sprint 6).
 * Anything missing falls back to English.
 */
export const zu: Partial<Strings> = {
  // A general "hello" for every time of day until the reviewer supplies time-specific greetings.
  'home.morning': 'Sawubona',
  'home.afternoon': 'Sawubona',
  'home.evening': 'Sawubona',
  'common.continue': 'Qhubeka',
  'common.back': 'Emuva',
  'door.home': 'Ekhaya',
};
