import { useEffect, useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { useT } from '@/i18n/use-t';
import { messageOf, request } from '@/lib/api';
import { useSession } from '@/session/session';
import { fontFamily, useWorld } from '@/theme/world';

interface Data { chosen: string | null; resolved: string; options: { code: string; name: string; stage: string }[] }

/** Me → Voice language (Sprint 24A, S24-3), the same as the website: the language Lum hears, replies and speaks in. */
export function VoiceLanguage() {
  const t = useT();
  const { world } = useWorld();
  const { learner, learnerToken, guardianToken, refresh } = useSession();
  const token = learnerToken ?? guardianToken;
  const c = world.colors;
  const [data, setData] = useState<Data | null>(null);
  const [error, setError] = useState<string>();
  useEffect(() => {
    if (!learner) return;
    request<{ data: Data }>('GET', `/learners/${learner.uuid}/voice-language`, undefined, token).then((r) => setData(r.data)).catch(() => undefined);
  }, [learner, token]);
  if (!learner || !data || data.options.length <= 2) return null;
  const choose = async (code: string | null) => {
    try {
      setData((await request<{ data: Data }>('PUT', `/learners/${learner.uuid}/voice-language`, { language: code }, token)).data);
      await refresh().catch(() => undefined);
    } catch (e) { setError(messageOf(e)); }
  };
  const pill = (code: string | null, label: string) => (
    <Pressable key={code ?? 'follow'} accessibilityRole="radio" accessibilityState={{ checked: data.chosen === code }} onPress={() => void choose(code)}
      style={[styles.option, { minHeight: Math.min(world.touchTarget, 52) }, data.chosen === code && styles.optionOn]}>
      <Text style={[styles.optionText, data.chosen === code && { color: '#FFFFFF' }]}>{label}</Text>
    </Pressable>
  );
  return (
    <View style={[styles.card, { backgroundColor: c.surface, borderColor: c.border, borderRadius: world.radius.lg }]}>
      <Text style={[styles.section, { color: c.text }]}>🗣️ {t('voice.title')}</Text>
      <Text style={[styles.meta, { color: c.textMuted }]}>{t('voice.intro')}</Text>
      <View style={styles.row} accessibilityRole="radiogroup">
        {pill(null, t('voice.follow'))}
        {data.options.map((o) => pill(o.code, o.stage === 'testing' ? `${o.name} (${t('voice.testing')})` : o.name))}
      </View>
      {!!error && <Text accessibilityRole="alert" style={[styles.meta, { color: '#B42318' }]}>{error}</Text>}
    </View>
  );
}

const styles = StyleSheet.create({
  card: { borderWidth: 1, padding: 16, gap: 8 },
  section: { fontFamily: fontFamily.heading, fontSize: 17 },
  meta: { fontFamily: fontFamily.body, fontSize: 14 },
  row: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  option: { borderRadius: 14, borderWidth: 1, borderColor: '#D0D5DD', paddingHorizontal: 14, justifyContent: 'center', backgroundColor: '#FFFFFF' },
  optionOn: { backgroundColor: '#17202D', borderColor: '#17202D' },
  optionText: { fontFamily: fontFamily.bodyBold, fontSize: 15, color: '#17202D' },
});
