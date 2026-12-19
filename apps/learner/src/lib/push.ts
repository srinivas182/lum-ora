import * as Notifications from 'expo-notifications';
import { router } from 'expo-router';
import { Platform } from 'react-native';
import { request, type AppConfig } from '@/lib/api';
import { appRoute } from '@/lib/logic';

/**
 * App push (Sprint 6C). The Expo project ID comes from Lumora's server
 * (HQ → Integrations → Expo push), so push can be switched on after the apps
 * are published. Without it, or without permission, nothing is registered.
 */

Notifications.setNotificationHandler({
  handleNotification: async () => ({ shouldShowBanner: true, shouldShowList: true, shouldPlaySound: false, shouldSetBadge: false }),
});

let lastRegistered: string | null = null;

/**
 * Registers this device: for the parent (picker) or the child in use on it.
 * Called again whenever the active profile changes.
 */
export async function registerPush(token: string, learnerUuid: string | null): Promise<void> {
  try {
    const { data } = await request<{ data: AppConfig }>('GET', '/app-config');
    if (!data.expo_project_id) return;
    if (Platform.OS === 'android') {
      await Notifications.setNotificationChannelAsync('default', { name: 'Lumora', importance: Notifications.AndroidImportance.DEFAULT });
    }
    let perm = await Notifications.getPermissionsAsync();
    if (!perm.granted) perm = await Notifications.requestPermissionsAsync();
    if (!perm.granted && perm.ios?.status !== Notifications.IosAuthorizationStatus.PROVISIONAL) return;
    const expo = await Notifications.getExpoPushTokenAsync({ projectId: data.expo_project_id });
    const key = `${expo.data}|${learnerUuid ?? ''}|${token.slice(-8)}`;
    if (key === lastRegistered) return;
    await request('POST', '/me/push-tokens', { platform: Platform.OS === 'ios' ? 'ios' : 'android', token: expo.data, learner: learnerUuid }, token);
    lastRegistered = key;
  } catch {
    // Offline or push not set up: try again next time the app opens.
  }
}

/** Opens the right screen when a notification is tapped. Returns a cleanup function. */
export function listenForTaps(): () => void {
  const sub = Notifications.addNotificationResponseReceivedListener((response) => {
    const route = appRoute((response.notification.request.content.data as { url?: string } | undefined)?.url);
    if (route) router.push(route as never);
  });
  return () => sub.remove();
}
