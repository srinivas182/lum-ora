import { DMSans_400Regular, DMSans_700Bold } from '@expo-google-fonts/dm-sans';
import { Manrope_700Bold, Manrope_800ExtraBold, useFonts } from '@expo-google-fonts/manrope';
import { Stack, router, useSegments } from 'expo-router';
import * as SplashScreen from 'expo-splash-screen';
import { StatusBar } from 'expo-status-bar';
import { useEffect } from 'react';
import { BreakHost, noteInteraction } from '@/components/break-host';
import { CelebrationHost } from '@/components/celebration';
import { listenForTaps, registerPush } from '@/lib/push';
import { View } from 'react-native';
import { SafeAreaProvider } from 'react-native-safe-area-context';

import { SessionProvider, useSession } from '@/session/session';
import { LowDataProvider } from '@/theme/low-data';
import { WorldProvider } from '@/theme/world';

SplashScreen.preventAutoHideAsync();

const authRoutes = new Set(['welcome', 'sign-in', 'sign-up']);
const pickerRoutes = new Set(['who', 'grown-ups', 'family']);

/** Sends each kind of session to the right place: welcome, "Who's learning?", or the learner's world. */
function Guard() {
  const { status, learner, guardianToken, learnerToken } = useSession();

  // Push (Sprint 6C): register this device for the parent or the child using it, and open tapped notifications.
  useEffect(() => listenForTaps(), []);
  useEffect(() => {
    const token = learnerToken ?? guardianToken;
    if (token && (status === 'picker' || status === 'learner')) void registerPush(token, status === 'learner' ? learner?.uuid ?? null : null);
  }, [status, learner?.uuid, guardianToken, learnerToken]);
  const needsOnboarding = status === 'learner' && learner !== null && !learner.onboarded;
  const segments = useSegments();
  const first = segments[0] ?? '';

  useEffect(() => {
    if (status === 'loading') return;
    SplashScreen.hideAsync();
    if (status === 'signedOut' && !authRoutes.has(first)) router.replace('/welcome');
    else if (status === 'picker' && !pickerRoutes.has(first)) router.replace('/who');
    else if (status === 'teacher' && first !== 'teach') router.replace('/teach');
    else if (needsOnboarding && first !== 'onboarding' && first !== 'avatar') router.replace('/onboarding');
    else if (status === 'learner' && (authRoutes.has(first) || pickerRoutes.has(first))) router.replace('/');
  }, [status, first, needsOnboarding]);

  return (
    <View style={{ flex: 1 }} onTouchStart={noteInteraction}>
      <Stack screenOptions={{ headerShown: false, animation: 'fade' }} />
      <CelebrationHost />
      <BreakHost />
    </View>
  );
}

export default function RootLayout() {
  const [loaded] = useFonts({ Manrope_700Bold, Manrope_800ExtraBold, DMSans_400Regular, DMSans_700Bold });
  if (!loaded) return null;

  return (
    <SafeAreaProvider>
      <SessionProvider>
        <LowDataProvider>
          <WorldProvider>
            <StatusBar style="dark" />
            <Guard />
          </WorldProvider>
        </LowDataProvider>
      </SessionProvider>
    </SafeAreaProvider>
  );
}
