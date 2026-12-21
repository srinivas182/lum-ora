import { router } from 'expo-router';
import { useEffect, useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { WorldScreen } from '@/components/ui';
import { useT } from '@/i18n/use-t';
import { messageOf, request, type SubjectCombo, type SubjectComboResult, type SubjectGuideOptions } from '@/lib/api';
import { useSession } from '@/session/session';
import { fontFamily, useWorld } from '@/theme/world';

const BLANK: SubjectCombo = { maths: 'MATH', electives: ['', '', ''] };

/**
 * The Grade 9 subject-choice guide (Sprint 14B), the same as the website:
 * up to three FET combinations compared against the learner's own careers,
 * with plain warnings. Guidance, not a decision.
 */
export default function SubjectGuideScreen() {
  const t = useT();
  const { world } = useWorld();
  const c = world.colors;
  const { learner, learnerToken, guardianToken, account } = useSession();
  const token = learnerToken ?? guardianToken;
  const locale = account?.locale === 'zu' ? 'zu' : 'en';
  const base = learner ? `/learners/${learner.uuid}` : null;
  const [options, setOptions] = useState<SubjectGuideOptions | null>(null);
  const [careers, setCareers] = useState<string[]>([]);
  const [combos, setCombos] = useState<SubjectCombo[]>([{ maths: 'MATH', electives: ['PHYS_SCI', 'LIFE_SCI', ''] }, { maths: 'MATH_LIT', electives: ['', '', ''] }]);
  const [picking, setPicking] = useState<{ combo: number; slot: number } | null>(null);
  const [results, setResults] = useState<SubjectComboResult[] | null>(null);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    if (base) request<{ data: SubjectGuideOptions }>('GET', `${base}/subject-guide?lang=${locale}`, undefined, token).then((r) => { setOptions(r.data); setCareers(r.data.careers.map((x) => x.slug)); }).catch((e) => setError(messageOf(e)));
  }, [base, token, locale]);

  const name = (code: string) => options?.maths.concat(options.electives).find((s) => s.code === code)?.name ?? code;
  const update = (i: number, next: SubjectCombo) => { setCombos(combos.map((x, j) => (j === i ? next : x))); setResults(null); };
  const compare = async () => {
    if (!base) return;
    setError(null);
    if (combos.some((x) => new Set(x.electives.filter(Boolean)).size !== 3)) { setError(t('sg.threeDifferent')); return; }
    try {
      setResults((await request<{ data: { combos: SubjectComboResult[] } }>('POST', `${base}/subject-guide/compare?lang=${locale}`, { combos, careers }, token)).data.combos);
    } catch (e) {
      setError(messageOf(e));
    }
  };
  const box = { backgroundColor: c.surface, borderColor: c.border, borderRadius: world.radius.lg };
  const tone = { open: '#1F7A4D', partly: c.accentText, closed: '#A23B3B' } as const;
  const pill = (label: string, on: boolean, onPress: () => void, key: string) => (
    <Pressable key={key} accessibilityRole="button" accessibilityState={{ selected: on }} onPress={onPress}
      style={[styles.pill, { borderColor: on ? c.primary : c.border, backgroundColor: on ? c.accentSoft : c.surface }]}>
      <Text style={[styles.small, { color: c.text, fontFamily: fontFamily.bodyBold }]}>{label}</Text>
    </Pressable>
  );

  return (
    <WorldScreen>
      <Pressable accessibilityRole="link" onPress={() => (router.canGoBack() ? router.back() : router.replace('/explore'))} style={{ minHeight: 40, justifyContent: 'center' }}>
        <Text style={[styles.bold, { color: c.accentText }]}>← {t('careers.all')}</Text>
      </Pressable>
      <Text style={[styles.h1, { color: c.text }]} accessibilityRole="header">{t('sg.title')}</Text>
      <Text style={[styles.body, { color: c.text }]}>{t('sg.intro')}</Text>
      <Text style={[styles.bold, { color: c.text }]}>{t('sg.guidance')}</Text>
      {options && (
        <View style={{ gap: 12 }}>
          <View style={[styles.section, box]}>
            <Text style={[styles.h2, { color: c.text }]}>{t('sg.careers')}</Text>
            <Text style={[styles.small, { color: c.textMuted }]}>{options.careers.length ? t('sg.careersHelp') : t('sg.noCareers')}</Text>
            <View style={styles.wrap}>
              {options.careers.map((x) => pill(`${x.icon} ${x.name}${x.why === 'saved' ? ' ★' : ''}`, careers.includes(x.slug), () => { setCareers(careers.includes(x.slug) ? careers.filter((s) => s !== x.slug) : [...careers, x.slug]); setResults(null); }, x.slug))}
            </View>
          </View>

          {combos.map((combo, i) => {
            const res = results?.[i];
            return (
              <View key={i} style={[styles.section, box]}>
                <View style={[styles.wrap, { justifyContent: 'space-between' }]}>
                  <Text style={[styles.h2, { color: c.text }]}>{t('sg.option', { n: i + 1 })}</Text>
                  {combos.length > 1 && <Pressable accessibilityRole="button" onPress={() => { setCombos(combos.filter((_, j) => j !== i)); setResults(null); }}><Text style={[styles.small, { color: c.accentText }]}>{t('sg.remove')}</Text></Pressable>}
                </View>
                <Text style={[styles.bold, { color: c.text }]}>{t('sg.maths')}</Text>
                <View style={styles.wrap}>{options.maths.map((m) => pill(m.name, combo.maths === m.code, () => update(i, { ...combo, maths: m.code }), m.code))}</View>
                {combo.electives.map((e, k) => (
                  <View key={k} style={{ gap: 4 }}>
                    <Pressable accessibilityRole="button" onPress={() => setPicking(picking?.combo === i && picking.slot === k ? null : { combo: i, slot: k })} style={[styles.select, { borderColor: c.border }]}>
                      <Text style={[styles.body, { color: e ? c.text : c.textMuted }]}>{t('sg.elective', { n: k + 1 })}: {e ? name(e) : t('sg.pick')} ▾</Text>
                    </Pressable>
                    {picking?.combo === i && picking.slot === k && (
                      <View style={styles.wrap}>
                        {options.electives.filter((s) => s.code === e || !combo.electives.includes(s.code)).map((s) => pill(s.name, s.code === e, () => { update(i, { ...combo, electives: combo.electives.map((x, m) => (m === k ? s.code : x)) }); setPicking(null); }, s.code))}
                      </View>
                    )}
                  </View>
                ))}
                {res && (
                  <View style={{ gap: 6 }} accessibilityLiveRegion="polite">
                    <Text style={[styles.h2, { color: c.text }]}>{t('sg.keeps', { n: res.open, total: res.careers.length })}</Text>
                    {res.warnings.map((k) => <Text key={k} style={[styles.small, styles.warn, { backgroundColor: c.accentSoft, color: c.text }]}>⚠️ {t(`sg.warn.${k}`)}</Text>)}
                    {res.careers.map((x) => (
                      <View key={x.slug}>
                        <Text style={[styles.small, { color: c.text }]}><Text style={styles.bold}>{x.name}</Text> · <Text style={[styles.bold, { color: tone[x.status] }]}>{t(`sg.status.${x.status}`)}</Text></Text>
                        {x.missing.length > 0 && <Text style={[styles.small, { color: c.text }]}>{t('sg.needs', { subjects: x.missing.join(', ') })}</Text>}
                        {x.partly.length > 0 && <Text style={[styles.small, { color: c.text }]}>{t('sg.partly', { subjects: x.partly.join(', ') })}</Text>}
                        {x.helpful.length > 0 && <Text style={[styles.small, { color: c.textMuted }]}>{t('sg.helps', { subjects: x.helpful.join(', ') })}</Text>}
                      </View>
                    ))}
                  </View>
                )}
              </View>
            );
          })}
          {combos.length < 3 && (
            <Pressable accessibilityRole="button" onPress={() => { setCombos([...combos, BLANK]); setResults(null); }} style={[styles.button, { backgroundColor: c.accentSoft, minHeight: world.touchTarget }]}>
              <Text style={[styles.bold, { color: c.text }]}>+ {t('sg.add')}</Text>
            </Pressable>
          )}
          <Pressable accessibilityRole="button" disabled={careers.length === 0} onPress={() => void compare()} style={[styles.button, { backgroundColor: c.primary, minHeight: world.touchTarget, opacity: careers.length === 0 ? 0.5 : 1 }]}>
            <Text style={[styles.bold, { color: c.onPrimary }]}>{t('sg.compare')}</Text>
          </Pressable>
          {error && <Text accessibilityRole="alert" style={[styles.bold, { color: c.accentText }]}>{error}</Text>}
        </View>
      )}
    </WorldScreen>
  );
}

const styles = StyleSheet.create({
  h1: { fontFamily: fontFamily.heading, fontSize: 26 },
  h2: { fontFamily: fontFamily.heading, fontSize: 18 },
  body: { fontFamily: fontFamily.body, fontSize: 15, lineHeight: 22 },
  small: { fontFamily: fontFamily.body, fontSize: 13, lineHeight: 19 },
  bold: { fontFamily: fontFamily.bodyBold, fontSize: 15 },
  section: { borderWidth: 1, padding: 12, gap: 8 },
  wrap: { flexDirection: 'row', flexWrap: 'wrap', gap: 6, alignItems: 'center' },
  pill: { borderWidth: 1, borderRadius: 999, paddingHorizontal: 12, paddingVertical: 6 },
  select: { borderWidth: 1, borderRadius: 12, padding: 10 },
  warn: { borderRadius: 10, padding: 8 },
  button: { borderRadius: 16, alignItems: 'center', justifyContent: 'center', paddingHorizontal: 16 },
});
