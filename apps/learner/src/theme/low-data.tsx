import NetInfo, { type NetInfoState } from '@react-native-community/netinfo';
import { lowDataEnabled, type ConnectionInfo, type LowDataPreference } from '@lumora/core';
import { createContext, useContext, useEffect, useMemo, useState, type ReactNode } from 'react';
import { Platform } from 'react-native';
import { getItem, keys, setItem } from '@/lib/storage';

interface LowDataValue {
  enabled: boolean;
  preference: LowDataPreference;
  setPreference: (p: LowDataPreference) => void;
}

const LowDataContext = createContext<LowDataValue>({ enabled: false, preference: 'auto', setPreference: () => undefined });

function infoFrom(state: NetInfoState): ConnectionInfo {
  const details = state.details as { cellularGeneration?: string | null; isConnectionExpensive?: boolean } | null;
  const browser = Platform.OS === 'web' ? (globalThis.navigator as Navigator & { connection?: { effectiveType?: string; saveData?: boolean } }).connection : undefined;
  return {
    type: state.type,
    generation: details?.cellularGeneration ?? browser?.effectiveType ?? null,
    isExpensive: details?.isConnectionExpensive ?? null,
    saveData: browser?.saveData ?? null,
  };
}

/**
 * Low-data mode (R3): on automatically on slow or metered connections, or
 * set by hand in Me. Screens read `enabled` to skip autoplay animation,
 * load smaller images and avoid prefetching.
 */
export function LowDataProvider({ children }: { children: ReactNode }) {
  const [preference, setPref] = useState<LowDataPreference>('auto');
  const [info, setInfo] = useState<ConnectionInfo>({});

  useEffect(() => {
    void getItem(keys.lowData).then((v) => (v === 'on' || v === 'off' || v === 'auto') && setPref(v));
    return NetInfo.addEventListener((state) => setInfo(infoFrom(state)));
  }, []);

  const value = useMemo<LowDataValue>(() => ({
    enabled: lowDataEnabled(preference, info),
    preference,
    setPreference: (p) => {
      setPref(p);
      void setItem(keys.lowData, p);
    },
  }), [preference, info]);

  return <LowDataContext.Provider value={value}>{children}</LowDataContext.Provider>;
}

export const useLowData = () => useContext(LowDataContext);
