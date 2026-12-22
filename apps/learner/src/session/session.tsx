import { setLocale } from '@/i18n/tr';
import { createContext, useCallback, useContext, useEffect, useMemo, useState, type ReactNode } from 'react';
import { Platform } from 'react-native';
import { request, type Account, type Learner } from '@/lib/api';
import { getItem, keys, setItem } from '@/lib/storage';

/**
 * Who is using the app right now.
 *
 * - "signedOut": welcome and sign-in screens.
 * - "picker": a parent is signed in on this device; "Who's learning?".
 * - "learner": a child's world is open (child session token, limited to that
 *   one learner) or a teen is signed in with their own login.
 *
 * The parent's token stays on the device so the parent can come back after
 * the PIN; a child session token can never manage the family or consents.
 */
type Status = 'loading' | 'signedOut' | 'picker' | 'learner' | 'teacher';

interface SessionValue {
  status: Status;
  account: Account | null;
  learner: Learner | null;
  /** True when a teen signed in with their own login (no picker, no gate). */
  ownLogin: boolean;
  guardianToken: string | null;
  learnerToken: string | null;
  signedIn: (token: string, account: Account) => Promise<void>;
  openLearner: (learner: Learner) => Promise<void>;
  leaveLearner: () => Promise<void>;
  refresh: () => Promise<void>;
  signOut: () => Promise<void>;
}

const SessionContext = createContext<SessionValue | null>(null);

const deviceName = () => (Platform.OS === 'web' ? 'Lumora web' : Platform.OS === 'ios' ? 'iPhone or iPad' : 'Android device');

export function SessionProvider({ children }: { children: ReactNode }) {
  const [status, setStatus] = useState<Status>('loading');
  const [account, setAccount] = useState<Account | null>(null);
  const [learner, setLearner] = useState<Learner | null>(null);
  const [guardianToken, setGuardianToken] = useState<string | null>(null);
  const [learnerToken, setLearnerToken] = useState<string | null>(null);

  useEffect(() => setLocale(account?.locale), [account]); // Sprint 7E: tr() follows the account

  const isTeen = (a: Account | null) => !!a && a.roles.includes('learner') && !a.roles.includes('parent');
  // Sprint 16B: a teacher-only account goes to the teacher screens.
  const isTeacher = (a: Account | null) => !!a && (a.roles.includes('teacher') || a.roles.includes('mentor')) && !a.roles.includes('parent') && !a.roles.includes('learner');

  const clear = useCallback(async () => {
    await Promise.all([setItem(keys.guardianToken, null), setItem(keys.learnerToken, null), setItem(keys.learnerUuid, null)]);
    setAccount(null);
    setLearner(null);
    setGuardianToken(null);
    setLearnerToken(null);
    setStatus('signedOut');
  }, []);

  // Restore the session on launch.
  useEffect(() => {
    void (async () => {
      const [token, childToken, childUuid] = await Promise.all([getItem(keys.guardianToken), getItem(keys.learnerToken), getItem(keys.learnerUuid)]);
      if (!token) return setStatus('signedOut');
      try {
        const { data } = await request<{ data: Account }>('GET', '/auth/me', undefined, token);
        setGuardianToken(token);
        setAccount(data);
        if (isTeacher(data)) return setStatus('teacher');
        if (isTeen(data) && data.learners[0]) {
          setLearner(data.learners[0]);
          return setStatus('learner');
        }
        const child = data.learners.find((l) => l.uuid === childUuid);
        if (child && childToken) {
          setLearnerToken(childToken);
          setLearner(child);
          return setStatus('learner');
        }
        setStatus('picker');
      } catch {
        await clear();
      }
    })();
  }, [clear]);

  const signedIn = useCallback(async (token: string, next: Account) => {
    await setItem(keys.guardianToken, token);
    setGuardianToken(token);
    setAccount(next);
    if (isTeacher(next)) {
      setStatus('teacher');
    } else if (isTeen(next) && next.learners[0]) {
      setLearner(next.learners[0]);
      setStatus('learner');
    } else {
      setStatus('picker');
    }
  }, []);

  const openLearner = useCallback(async (child: Learner) => {
    const { token } = await request<{ token: string }>('POST', `/learners/${child.uuid}/session`, { device_name: deviceName() }, guardianToken);
    await Promise.all([setItem(keys.learnerToken, token), setItem(keys.learnerUuid, child.uuid)]);
    setLearnerToken(token);
    setLearner(child);
    setStatus('learner');
  }, [guardianToken]);

  /** Back to "Who's learning?". Call only after the parent gate. The child token is revoked on the server. */
  const leaveLearner = useCallback(async () => {
    if (learnerToken) await request('POST', '/auth/logout', undefined, learnerToken).catch(() => undefined);
    await Promise.all([setItem(keys.learnerToken, null), setItem(keys.learnerUuid, null)]);
    setLearnerToken(null);
    setLearner(null);
    setStatus('picker');
  }, [learnerToken]);

  const refresh = useCallback(async () => {
    if (!guardianToken) return;
    const { data } = await request<{ data: Account }>('GET', '/auth/me', undefined, guardianToken);
    setAccount(data);
    if (learner) setLearner(data.learners.find((l) => l.uuid === learner.uuid) ?? learner);
  }, [guardianToken, learner]);

  const signOut = useCallback(async () => {
    await Promise.all([
      learnerToken ? request('POST', '/auth/logout', undefined, learnerToken).catch(() => undefined) : Promise.resolve(),
      guardianToken ? request('POST', '/auth/logout', undefined, guardianToken).catch(() => undefined) : Promise.resolve(),
    ]);
    await clear();
  }, [clear, guardianToken, learnerToken]);

  const value = useMemo<SessionValue>(
    () => ({ status, account, learner, ownLogin: isTeen(account), guardianToken, learnerToken, signedIn, openLearner, leaveLearner, refresh, signOut }),
    [status, account, learner, guardianToken, learnerToken, signedIn, openLearner, leaveLearner, refresh, signOut],
  );

  return <SessionContext.Provider value={value}>{children}</SessionContext.Provider>;
}

export function useSession(): SessionValue {
  const ctx = useContext(SessionContext);
  if (!ctx) throw new Error('useSession must be used inside <SessionProvider>');
  return ctx;
}
