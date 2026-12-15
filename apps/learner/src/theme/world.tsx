import { createContext, useContext, useMemo, useState, type ReactNode } from 'react';
import { worlds, type WorldKey, type WorldTheme } from '@lumora/tokens';

interface WorldContextValue {
  world: WorldTheme;
  setWorld: (key: WorldKey) => void;
}

const WorldContext = createContext<WorldContextValue | null>(null);

/**
 * Provides the active age world. In Sprint 0 the world is chosen in preview
 * mode; from Sprint 1 it comes from the signed-in learner's date of birth
 * (see @lumora/core worldForBirthDate).
 */
export function WorldProvider({ initial = 'little', children }: { initial?: WorldKey; children: ReactNode }) {
  const [key, setKey] = useState<WorldKey>(initial);
  const value = useMemo(() => ({ world: worlds[key], setWorld: setKey }), [key]);
  return <WorldContext.Provider value={value}>{children}</WorldContext.Provider>;
}

export function useWorld(): WorldContextValue {
  const ctx = useContext(WorldContext);
  if (!ctx) throw new Error('useWorld must be used inside <WorldProvider>');
  return ctx;
}

export const fontFamily = {
  heading: 'Manrope_800ExtraBold',
  headingBold: 'Manrope_700Bold',
  body: 'DMSans_400Regular',
  bodyBold: 'DMSans_700Bold',
} as const;
