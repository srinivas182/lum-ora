import NetInfo from '@react-native-community/netinfo';
import { File, Paths } from 'expo-file-system';
import { request, type OfflineCoachPack } from '@/lib/api';

/**
 * Offline coaching (Sprint 4A). The app keeps the next two plan topics in a
 * file per learner and queues answers given without a connection. When the
 * connection is back the queue is sent and the server re-marks every answer;
 * only the server's marks count. Low-data mode skips the download on
 * expensive connections.
 */

export interface QueuedAnswer { item: string; version: number; response: unknown; ms: number; answered_at: string }
export interface QueuedSession { client_id: string; topic: string; explanation_seen: boolean; answers: QueuedAnswer[] }

const packFile = (learner: string) => new File(Paths.document, `coach-pack-${learner}.json`);
const queueFile = (learner: string) => new File(Paths.document, `coach-queue-${learner}.json`);

async function readJson<T>(file: File): Promise<T | null> {
  try {
    return file.exists ? (JSON.parse(await file.text()) as T) : null;
  } catch {
    return null;
  }
}

async function writeJson(file: File, value: unknown): Promise<void> {
  if (!file.exists) file.create();
  await file.write(JSON.stringify(value));
}

export async function isOnline(): Promise<boolean> {
  const s = await NetInfo.fetch();
  return s.isConnected !== false && s.isInternetReachable !== false;
}

/** Downloads the pack (skipped in low-data mode); failures are silent, the last pack stays. */
export async function refreshPack(learner: string, token: string | null, lowData: boolean): Promise<void> {
  if (lowData || !(await isOnline())) return;
  try {
    const { data } = await request<{ data: OfflineCoachPack }>('GET', `/learners/${learner}/coach/offline-pack`, undefined, token);
    await writeJson(packFile(learner), data);
  } catch {
    // Keep the previous pack.
  }
}

export async function loadPack(learner: string): Promise<OfflineCoachPack | null> {
  return readJson<OfflineCoachPack>(packFile(learner));
}

export async function queueSession(learner: string, session: QueuedSession): Promise<void> {
  const queue = (await readJson<QueuedSession[]>(queueFile(learner))) ?? [];
  await writeJson(queueFile(learner), [...queue.filter((q) => q.client_id !== session.client_id), session]);
}

/** Sends queued sessions; each is kept until the server confirms it. */
export async function syncQueue(learner: string, token: string | null): Promise<number> {
  const queue = (await readJson<QueuedSession[]>(queueFile(learner))) ?? [];
  const ready = queue.filter((q) => q.answers.length > 0);
  if (ready.length === 0 || !(await isOnline())) return 0;
  try {
    await request('POST', `/learners/${learner}/coach/offline-sync`, { sessions: ready.slice(0, 10) }, token);
    const sent = new Set(ready.slice(0, 10).map((q) => q.client_id));
    await writeJson(queueFile(learner), queue.filter((q) => !sent.has(q.client_id)));
    return sent.size;
  } catch {
    return 0;
  }
}

/** Calls sync whenever the connection comes back. Returns the unsubscribe function. */
export function syncWhenOnline(learner: string, token: string | null): () => void {
  return NetInfo.addEventListener((s) => {
    if (s.isConnected) void syncQueue(learner, token);
  });
}
