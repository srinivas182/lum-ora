import { router } from 'expo-router';
import { useEffect, useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { WorldScreen } from '@/components/ui';
import { WorldNav } from '@/components/world-nav';
import { useT } from '@/i18n/use-t';
import { request, type WorkbenchSkill } from '@/lib/api';
import { useSession } from '@/session/session';
import { fontFamily, useWorld } from '@/theme/world';

/** Build door: the Skills Workbench (Sprint 9C), the same as the website. */
export default function BuildScreen() {
  const { world } = useWorld();
  const t = useT();
  const { learner, learnerToken, guardianToken, account } = useSession();
  const token = learnerToken ?? guardianToken;
  const locale = account?.locale ?? 'en';
  const c = world.colors;
  const [skills, setSkills] = useState<WorkbenchSkill[] | null>(null);
  useEffect(() => {
    if (!learner) return;
    request<{ data: { skills: WorkbenchSkill[] } }>('GET', `/learners/${learner.uuid}/skills?lang=${locale}`, undefined, token).then((r) => setSkills(r.data.skills)).catch(() => setSkills([]));
  }, [learner, token, locale]);
  const box = { backgroundColor: c.surface, borderColor: c.border, borderRadius: world.radius.lg };
  return (
    <WorldScreen footer={<WorldNav />}>
      <Text style={[styles.h1, { color: c.text }]} accessibilityRole="header">{t('workbench.title')}</Text>
      {skills?.length === 0 && <Text style={[styles.card, box, styles.bold, { color: c.text }]}>{t('workbench.skills.none')}</Text>}
      {skills?.map((s) => (
        <View key={s.key} style={[styles.card, box]}>
          <View style={styles.row}>
            <Text style={[styles.icon, { backgroundColor: s.colour + '33', borderRadius: world.radius.md }]}>{s.icon}</Text>
            <View style={{ flex: 1 }}>
              <Text style={[styles.h2, { color: c.text }]} accessibilityRole="header">{s.name}</Text>
              <Text style={[styles.small, { color: c.textMuted }]}>{s.description} · {t('workbench.progress', { n: s.passed, total: s.total })}</Text>
            </View>
          </View>
          {s.levels.map((l) => (
            <View key={l.number} style={{ gap: 8 }}>
              <Text style={[styles.bold, { color: c.text }]}>{t('workbench.level', { n: l.number, name: l.name })}</Text>
              {l.challenges.map((ch) => {
                const locked = ch.state === 'locked';
                return (
                  <Pressable key={ch.uuid} accessibilityRole="button" accessibilityState={{ disabled: locked }} accessibilityHint={locked ? t('workbench.locked') : undefined} disabled={locked}
                    onPress={() => router.push(`/build/${ch.uuid}`)}
                    style={[styles.challenge, { borderColor: c.border, borderRadius: world.radius.md, opacity: locked ? 0.55 : 1, backgroundColor: ch.state === 'passed' ? c.accentSoft : 'transparent', minHeight: world.touchTarget }]}>
                    <Text>{locked ? '🔒' : ch.state === 'passed' ? '✅' : '🛠️'}</Text>
                    <Text style={[styles.bold, { color: c.text, flex: 1 }]}>{ch.title}</Text>
                    <Text style={[styles.small, { color: c.textMuted }]}>{ch.state === 'passed' ? t('workbench.state.passed') : locked ? '' : t('workbench.minutes', { n: ch.minutes })}</Text>
                  </Pressable>
                );
              })}
            </View>
          ))}
        </View>
      ))}
    </WorldScreen>
  );
}

const styles = StyleSheet.create({
  h1: { fontFamily: fontFamily.heading, fontSize: 28 },
  h2: { fontFamily: fontFamily.heading, fontSize: 21 },
  bold: { fontFamily: fontFamily.bodyBold, fontSize: 15 },
  small: { fontFamily: fontFamily.body, fontSize: 13 },
  card: { gap: 12, padding: 14, borderWidth: 1 },
  row: { flexDirection: 'row', alignItems: 'center', gap: 12 },
  icon: { fontSize: 30, width: 54, height: 54, textAlign: 'center', textAlignVertical: 'center', lineHeight: 54, overflow: 'hidden' },
  challenge: { flexDirection: 'row', alignItems: 'center', gap: 10, padding: 12, borderWidth: 1 },
});
