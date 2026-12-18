import { parseDate, worldForBirthDate } from '@lumora/core';
import { worlds, type WorldKey, type WorldTheme } from '@lumora/tokens';
import { createContext, useContext, useEffect, useMemo, useState, type ReactNode } from 'react';
import { AppState } from 'react-native';
import { msUntilMidnight } from '@/lib/logic';
import { getItem, keys, setItem } from '@/lib/storage';
import { useSession } from '@/session/session';

interface WorldContextValue {
  world: WorldTheme;
  /** Set when the learner has just moved into a new world (birthday): shows Lumi's welcome. */
  justArrived: WorldKey | null;
  dismissArrival: () => void;
}

const WorldContext = createContext<WorldContextValue | null>(null);

/**
 * The active age world comes from the signed-in learner's real date of birth
 * (replacing the Sprint 0 preview switcher). It is re-checked when the app
 * comes to the foreground and at midnight, so the switch happens on the
 * 8th and 14th birthday itself. Before sign-in the app uses Rising Builders.
 */
export function WorldProvider({ children }: { children: ReactNode }) {
  const { learner } = useSession();
  const [today, setToday] = useState(() => new Date());
  const [justArrived, setJustArrived] = useState<WorldKey | null>(null);

  useEffect(() => {
    const sub = AppState.addEventListener('change', (state) => state === 'active' && setToday(new Date()));
    let timer = setTimeout(function tick() {
      setToday(new Date());
      timer = setTimeout(tick, msUntilMidnight());
    }, msUntilMidnight());
    return () => {
      sub.remove();
      clearTimeout(timer);
    };
  }, []);

  const key: WorldKey = useMemo(() => {
    const dob = learner ? parseDate(learner.date_of_birth) : null;
    return dob ? worldForBirthDate(dob, today) : 'rising';
  }, [learner, today]);

  // Remember the last world per learner to notice a birthday move.
  useEffect(() => {
    if (!learner) return;
    void (async () => {
      const storageKey = `${keys.lastWorld}.${learner.uuid}`;
      const last = await getItem(storageKey);
      if (last && last !== key) setJustArrived(key);
      await setItem(storageKey, key);
    })();
  }, [learner, key]);

  const value = useMemo(() => ({ world: worlds[key], justArrived, dismissArrival: () => setJustArrived(null) }), [key, justArrived]);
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
