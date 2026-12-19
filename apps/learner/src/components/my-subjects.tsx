import { useEffect, useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { messageOf, request } from '@/lib/api';
import { useSession } from '@/session/session';
import { fontFamily, useWorld } from '@/theme/world';
import { tr } from '@/i18n/tr';

type Row = { code: string; name: string };
interface SubjectsView { subjects: Row[]; options: Record<string, Row[]>; rules: { electives: number }; locked: boolean }

/** Grades 10–12 (Sprint 6D): ask a parent to change electives, as on the website. */
export function MySubjects() {
  const { world } = useWorld();
  const { learner, learnerToken, guardianToken } = useSession();
  const token = learnerToken ?? guardianToken;
  const c = world.colors;
  const [data, setData] = useState<SubjectsView | null>(null);
  const [picking, setPicking] = useState<string[] | null>(null);
  const [note, setNote] = useState<string>();
  useEffect(() => {
    if (!learner) return;
    request<{ data: SubjectsView }>('GET', `/learners/${learner.uuid}/subjects`, undefined, token).then((r) => setData(r.data)).catch(() => undefined);
  }, [learner, token]);
  if (!data || !data.locked || !data.options.elective || !learner) return null;
  const electives = data.options.elective;
  const need = data.rules.electives;

  async function ask() {
    if (!picking || !data || !learner) return;
    const keep = data.subjects.filter((s) => !electives.some((e) => e.code === s.code)).map((s) => s.code);
    try {
      await request('POST', `/learners/${learner.uuid}/approvals`, { kind: 'subjects', codes: [...keep, ...picking] }, token);
      setNote(tr('ui.sent-your-grownup-will-see-your'));
      setPicking(null);
    } catch (e) {
      setNote(messageOf(e));
    }
  }

  return (
    <View style={[styles.card, { backgroundColor: c.surface, borderColor: c.border, borderRadius: world.radius.lg }]} accessibilityLabel={tr('ui.my-subjects')}>
      <Text style={[styles.h2, { color: c.text }]}>{tr('ui.my-subjects')}</Text>
      <Text style={[styles.body, { color: c.text }]}>{data.subjects.map((s) => s.name).join(' · ')}</Text>
      {picking === null ? (
        <Pressable accessibilityRole="button" onPress={() => { setPicking(data.subjects.filter((s) => electives.some((e) => e.code === s.code)).map((s) => s.code)); setNote(undefined); }}>
          <Text style={[styles.link, { color: c.text }]}>{tr('ui.ask-to-change-my-electives')}</Text>
        </Pressable>
      ) : (
        <View style={{ gap: 6 }}>
          <Text style={[styles.body, { color: c.textMuted }]}>Choose {need}. Your grown-up approves the change.</Text>
          {electives.map((e) => {
            const on = picking.includes(e.code);
            const disabled = !on && picking.length >= need;
            return (
              <Pressable key={e.code} accessibilityRole="checkbox" accessibilityState={{ checked: on, disabled }} disabled={disabled}
                onPress={() => setPicking(on ? picking.filter((x) => x !== e.code) : [...picking, e.code])} style={[styles.option, { borderColor: on ? c.primary : c.border, opacity: disabled ? 0.4 : 1 }]}>
                <Text style={[styles.body, { color: c.text }]}>{on ? '☑' : '☐'} {e.name}</Text>
              </Pressable>
            );
          })}
          <View style={{ flexDirection: 'row', gap: 8 }}>
            <Pressable accessibilityRole="button" disabled={picking.length !== need} onPress={() => void ask()} style={[styles.btn, { backgroundColor: c.primary, opacity: picking.length === need ? 1 : 0.4 }]}>
              <Text style={[styles.btnText, { color: c.onPrimary }]}>{tr('ui.send-to-my-grownup')}</Text>
            </Pressable>
            <Pressable accessibilityRole="button" onPress={() => setPicking(null)} style={[styles.btn, { borderWidth: 1, borderColor: c.border }]}><Text style={[styles.btnText, { color: c.text }]}>{tr('common.cancel')}</Text></Pressable>
          </View>
        </View>
      )}
      {note && <Text style={[styles.body, { color: c.text, fontFamily: fontFamily.bodyBold }]}>{note}</Text>}
    </View>
  );
}

const styles = StyleSheet.create({
  card: { padding: 16, borderWidth: 1, gap: 8 },
  h2: { fontFamily: fontFamily.heading, fontSize: 18 },
  body: { fontFamily: fontFamily.body, fontSize: 14 },
  link: { fontFamily: fontFamily.bodyBold, fontSize: 14, textDecorationLine: 'underline' },
  option: { borderWidth: 1, borderRadius: 12, padding: 10, minHeight: 44, justifyContent: 'center' },
  btn: { borderRadius: 999, paddingHorizontal: 16, minHeight: 44, justifyContent: 'center' },
  btnText: { fontFamily: fontFamily.headingBold, fontSize: 14 },
});
