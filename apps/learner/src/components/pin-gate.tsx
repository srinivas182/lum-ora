import { afterPinAttempt, initialPinGate, isPinLocked, pinTriesLeft, type PinGateState } from '@lumora/core';
import { useEffect, useState } from 'react';
import { Modal, Pressable, StyleSheet, Text, View } from 'react-native';
import { useT } from '@/i18n/use-t';
import { ApiError, request } from '@/lib/api';
import { getItem, keys, setItem } from '@/lib/storage';
import { useSession } from '@/session/session';
import { fontFamily } from '@/theme/world';
import { ForgotPin } from './forgot-pin';
import { Lumi } from './lumi';

/**
 * Parent gate: a number pad asking for the parent PIN. Checked on the server
 * (5 tries, then 15 minutes locked) and mirrored on the device so the lock
 * survives closing the app. Children see a calm grown-up screen, not an error.
 */
export function PinGate({ visible, onPass, onCancel }: { visible: boolean; onPass: () => void; onCancel: () => void }) {
  const t = useT();
  const { guardianToken, account } = useSession();
  const [pin, setPin] = useState('');
  const [state, setState] = useState<PinGateState>(initialPinGate);
  const [message, setMessage] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [forgot, setForgot] = useState(false);

  useEffect(() => {
    if (!visible) return;
    setPin('');
    setForgot(false);
    setMessage(account && !account.has_parent_pin ? t('gate.noPin') : null);
    void getItem(keys.pinGate).then((raw) => raw && setState(JSON.parse(raw) as PinGateState));
  }, [visible, account, t]);

  const locked = isPinLocked(state);

  async function check(value: string) {
    setBusy(true);
    let correct = false;
    try {
      await request('POST', '/me/pin/verify', { pin: value }, guardianToken);
      correct = true;
    } catch (e) {
      if (e instanceof ApiError && e.status === 423) setState({ failures: 5, lockedUntil: Date.now() + 15 * 60 * 1000 });
    }
    const next = afterPinAttempt(state, correct);
    setState(next);
    await setItem(keys.pinGate, JSON.stringify(next));
    setBusy(false);
    setPin('');
    if (correct) return onPass();
    setMessage(isPinLocked(next) ? t('gate.locked') : t('gate.wrong', { left: pinTriesLeft(next) }));
  }

  function press(digit: string) {
    if (busy || locked) return;
    const next = (pin + digit).slice(0, 4);
    setPin(next);
    if (next.length === 4) void check(next);
  }

  return (
    <Modal visible={visible} animationType="slide" transparent onRequestClose={onCancel}>
      <View style={styles.backdrop}>
        <View style={styles.sheet} accessibilityViewIsModal>
          {forgot ? (
            <ForgotPin onCancel={() => setForgot(false)} onDone={() => { setForgot(false); void setItem(keys.pinGate, JSON.stringify(initialPinGate)); onPass(); }} />
          ) : (<>
          <Lumi size={64} mood="resting" />
          <Text style={styles.title} accessibilityRole="header">{t('gate.title')}</Text>
          <Text style={styles.sub}>{t('gate.subtitle')}</Text>
          <View style={styles.dots} accessibilityLabel={`${pin.length} of 4 digits entered`}>
            {[0, 1, 2, 3].map((i) => <View key={i} style={[styles.dot, i < pin.length && styles.dotOn]} />)}
          </View>
          {message && <Text style={styles.message} accessibilityLiveRegion="assertive">{locked ? t('gate.locked') : message}</Text>}
          <View style={styles.pad}>
            {['1', '2', '3', '4', '5', '6', '7', '8', '9', '', '0', '⌫'].map((k, i) => (
              k === '' ? <View key={i} style={styles.key} /> : (
                <Pressable
                  key={i}
                  accessibilityRole="button"
                  accessibilityLabel={k === '⌫' ? 'Delete' : k}
                  disabled={locked || busy}
                  onPress={() => (k === '⌫' ? setPin(pin.slice(0, -1)) : press(k))}
                  style={({ pressed }) => [styles.key, styles.keyOn, pressed && { backgroundColor: '#E3E7EE' }, locked && { opacity: 0.4 }]}
                >
                  <Text style={styles.keyText}>{k}</Text>
                </Pressable>
              )
            ))}
          </View>
          {account?.has_parent_pin && <Pressable onPress={() => setForgot(true)} accessibilityRole="button" style={styles.cancel}><Text style={styles.cancelText}>Forgot the PIN?</Text></Pressable>}
          <Pressable onPress={onCancel} accessibilityRole="button" style={styles.cancel}><Text style={styles.cancelText}>{t('common.cancel')}</Text></Pressable>
          </>)}
        </View>
      </View>
    </Modal>
  );
}

const styles = StyleSheet.create({
  backdrop: { flex: 1, backgroundColor: 'rgba(23,32,45,0.55)', justifyContent: 'flex-end', alignItems: 'center' },
  sheet: { width: '100%', maxWidth: 440, backgroundColor: '#FFFFFF', borderTopLeftRadius: 32, borderTopRightRadius: 32, padding: 24, paddingBottom: 36, alignItems: 'center', gap: 10 },
  title: { fontFamily: fontFamily.heading, fontSize: 24, color: '#17202D' },
  sub: { fontFamily: fontFamily.body, fontSize: 15, color: '#647084', textAlign: 'center' },
  dots: { flexDirection: 'row', gap: 14, marginVertical: 10 },
  dot: { width: 16, height: 16, borderRadius: 8, borderWidth: 2, borderColor: '#17202D' },
  dotOn: { backgroundColor: '#17202D' },
  message: { fontFamily: fontFamily.bodyBold, fontSize: 14, color: '#B42318', textAlign: 'center' },
  pad: { flexDirection: 'row', flexWrap: 'wrap', width: 264, justifyContent: 'space-between', rowGap: 12, marginTop: 8 },
  key: { width: 76, height: 64, borderRadius: 20, alignItems: 'center', justifyContent: 'center' },
  keyOn: { backgroundColor: '#F5F7FA' },
  keyText: { fontFamily: fontFamily.heading, fontSize: 26, color: '#17202D' },
  cancel: { marginTop: 8, minHeight: 44, justifyContent: 'center' },
  cancelText: { fontFamily: fontFamily.headingBold, fontSize: 16, color: '#647084' },
});
