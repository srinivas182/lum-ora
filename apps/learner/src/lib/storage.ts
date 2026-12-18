import * as SecureStore from 'expo-secure-store';
import { Platform } from 'react-native';

/**
 * Where the app keeps its tokens and small preferences.
 * - Android / iOS: the OS keystore (expo-secure-store).
 * - Web: sessionStorage, cleared when the tab closes. The web build is for
 *   quick access on shared computers, so it never remembers a child's
 *   session after the browser closes.
 */
const web = Platform.OS === 'web';

export async function getItem(key: string): Promise<string | null> {
  if (web) {
    try {
      return globalThis.sessionStorage?.getItem(key) ?? null;
    } catch {
      return null;
    }
  }
  return SecureStore.getItemAsync(key);
}

export async function setItem(key: string, value: string | null): Promise<void> {
  if (web) {
    try {
      if (value === null) globalThis.sessionStorage?.removeItem(key);
      else globalThis.sessionStorage?.setItem(key, value);
    } catch {
      // Private browsing can refuse storage; the session then lasts until reload.
    }
    return;
  }
  if (value === null) await SecureStore.deleteItemAsync(key);
  else await SecureStore.setItemAsync(key, value);
}

export const keys = {
  guardianToken: 'lumora.guardian_token',
  learnerToken: 'lumora.learner_token',
  learnerUuid: 'lumora.learner_uuid',
  lastWorld: 'lumora.last_world',
  lowData: 'lumora.low_data',
  pinGate: 'lumora.pin_gate',
} as const;
