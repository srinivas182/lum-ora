/**
 * Low-data mode (Sprint 1, addition R3). Data is expensive in South Africa, so
 * the app turns off autoplay animations, loads smaller images and skips
 * prefetching on slow or metered connections. The person can always override.
 */

export interface ConnectionInfo {
  /** "wifi", "cellular", "ethernet", "none", "unknown" (NetInfo / Network Information API). */
  type?: string | null;
  /** "slow-2g", "2g", "3g", "4g", or NetInfo's cellularGeneration ("2g" | "3g" | "4g" | "5g"). */
  generation?: string | null;
  /** The OS marks the connection as metered or expensive. */
  isExpensive?: boolean | null;
  /** The browser's Save-Data / data saver setting. */
  saveData?: boolean | null;
}

export type LowDataPreference = 'auto' | 'on' | 'off';

/** Whether the connection alone suggests low-data mode. */
export function connectionIsSlow(info: ConnectionInfo): boolean {
  if (info.saveData) return true;
  const generation = (info.generation ?? '').toLowerCase();
  if (generation === 'slow-2g' || generation === '2g' || generation === '3g') return true;
  return info.type === 'cellular' && info.isExpensive === true && generation !== '5g';
}

export function lowDataEnabled(preference: LowDataPreference, info: ConnectionInfo): boolean {
  if (preference === 'on') return true;
  if (preference === 'off') return false;
  return connectionIsSlow(info);
}
