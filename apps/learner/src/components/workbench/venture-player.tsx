import { blankVenture, checkVenture, formatRand, VENTURE_LIMITS, ventureNumbers, ventureVars, words, type VentureCheck, type VenturePlan, type VentureScene, type VentureSection, type VentureTest } from '@lumora/core';
import type { StringKey } from '@lumora/i18n';
import { router } from 'expo-router';
import { useEffect, useMemo, useRef, useState } from 'react';
import { Pressable, ScrollView, StyleSheet, Text, TextInput, View } from 'react-native';
import { celebrate } from '@/components/celebration';
import { useT } from '@/i18n/use-t';
import { messageOf, request, type ChallengeTestReply, type ChallengeView, type VentureFeedbackReply, type WorkbenchResult } from '@/lib/api';
import { fontFamily, useWorld } from '@/theme/world';

const STEP_ICON: Record<VentureSection, string> = { idea: '💡', customer: '🧑‍🤝‍🧑', price: '💰', pitch: '📣' };
type NumKey = 'cost' | 'price' | 'fixed' | 'units';

/** A check's message in the learner's language, with money in rand (as on the website). */
export function useVentureMessage() {
  const t = useT();
  return (ch: VentureCheck) => {
    const vars = ventureVars(ch);
    if (typeof vars.part === 'string') vars.part = t(`venture.part.${vars.part}` as StringKey);
    return t(ch.message as StringKey, vars);
  };
}

/** The numbers panel (also used read-only in the portfolio). */
export function VentureNumbers({ plan }: { plan: VenturePlan }) {
  const t = useT();
  const { world } = useWorld();
  const col = world.colors;
  const n = ventureNumbers(plan);
  const tile = (label: string, value: string, bad = false) => (
    <View key={label} style={[styles.tile, { backgroundColor: bad ? '#FEE4E2' : col.accentSoft }]}>
      <Text style={[styles.small, { color: col.textMuted, fontFamily: fontFamily.bodyBold }]}>{label}</Text>
      <Text style={[styles.h2, { color: bad ? '#B42318' : col.text }]}>{value}</Text>
    </View>
  );
  return (
    <View style={styles.grid}>
      {tile(t('venture.n.profit'), formatRand(n.profit_cents), (n.profit_cents ?? 0) < 0)}
      {tile(t('venture.n.margin'), n.margin === null ? '—' : `${n.margin}%`, (n.margin ?? 0) < 0)}
      {tile(t('venture.n.breakeven'), n.breakeven === null ? '—' : t('venture.n.perMonth', { n: n.breakeven }))}
      {tile((n.monthly_cents ?? 0) < 0 ? t('venture.n.loss') : t('venture.n.monthly'), formatRand(n.monthly_cents), (n.monthly_cents ?? 0) < 0)}
    </View>
  );
}

/**
 * Venture builder in the app (Sprint 23A), the same as the website: idea →
 * customer → price → pitch, live numbers and checks from @lumora/core, Lum's
 * feedback on a step, then "Check my plan" on the server.
 */
export function VenturePlayer({ c, learnerUuid, token }: { c: ChallengeView; learnerUuid: string; token: string | null }) {
  const t = useT();
  const msg = useVentureMessage();
  const { world } = useWorld();
  const col = world.colors;
  const scene = c.scene as unknown as VentureScene;
  const tests = c.tests as unknown as VentureTest[];
  const sections = scene.sections?.length ? scene.sections : (['idea'] as VentureSection[]);
  const base = `/learners/${learnerUuid}`;
  const [plan, setPlan] = useState<VenturePlan>(() => ({ ...blankVenture(), ...((c.attempt?.design ?? c.start ?? {}) as unknown as Partial<VenturePlan>) }));
  const [tab, setTab] = useState<VentureSection>(sections[0] as VentureSection);
  const [raw, setRaw] = useState<Record<NumKey, string>>(() => ({ cost: String(plan.price.cost ?? ''), price: String(plan.price.price ?? ''), fixed: String(plan.price.fixed ?? ''), units: String(plan.price.units ?? '') }));
  const [result, setResult] = useState<WorkbenchResult | null>(c.attempt?.result ?? null);
  const [reply, setReply] = useState<ChallengeTestReply | null>(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [lum, setLum] = useState<{ busy: boolean; reply: VentureFeedbackReply | null }>({ busy: false, reply: null });
  const [hints, setHints] = useState<Set<number>>(new Set());
  const [attempt, setAttempt] = useState<string | null>(c.attempt?.uuid ?? null);
  const starting = useRef<Promise<string | null> | null>(null);
  const timer = useRef<ReturnType<typeof setTimeout> | null>(null);
  const live = useMemo(() => checkVenture(scene, plan, tests), [scene, plan, tests]);
  const box = [styles.card, { backgroundColor: col.surface, borderColor: col.border, borderRadius: world.radius.lg }];
  const inputStyle = [styles.input, { borderColor: col.border, color: col.text }];

  const ensure = async (): Promise<string | null> => {
    if (attempt || !c.can_build) return attempt;
    starting.current ??= request<{ data: { uuid: string } }>('POST', `${base}/challenges/${c.uuid}/attempts`, {}, token).then((r) => { setAttempt(r.data.uuid); return r.data.uuid; });
    return starting.current;
  };
  const update = (next: VenturePlan) => {
    if (!c.can_build) return;
    setPlan(next);
    setResult(null);
    if (timer.current) clearTimeout(timer.current);
    timer.current = setTimeout(() => {
      void ensure().then((id) => (id ? request('PUT', `${base}/challenge-attempts/${id}`, { design: next }, token) : null)).then(() => setError(null)).catch((e) => setError(messageOf(e)));
    }, 800);
  };
  useEffect(() => () => { if (timer.current) clearTimeout(timer.current); }, []);
  const set = <K extends keyof VenturePlan>(k: K, v: VenturePlan[K]) => update({ ...plan, [k]: v });
  const typeNumber = (k: NumKey, v: string) => {
    const clean = k === 'units' ? v.replace(/[^\d]/g, '') : v.replace(/[^\d.,]/g, '');
    setRaw({ ...raw, [k]: clean });
    const n = Number(clean.replace(',', '.'));
    const value = clean.trim() === '' || !Number.isFinite(n) ? null : k === 'units' ? Math.min(VENTURE_LIMITS.units, Math.trunc(n)) : Math.min(VENTURE_LIMITS.money, Math.round(n * 100) / 100);
    set('price', { ...plan.price, [k]: value });
  };

  const check = async () => {
    setBusy(true);
    setError(null);
    try {
      const id = await ensure();
      if (!id) return;
      const r = await request<{ data: ChallengeTestReply }>('POST', `${base}/challenge-attempts/${id}/test`, { design: plan }, token);
      celebrate(r.data.celebrate);
      setResult(r.data.result);
      setReply(r.data);
    } catch (e) {
      setError(messageOf(e));
    } finally {
      setBusy(false);
    }
  };
  const askLum = async () => {
    setLum({ busy: true, reply: null });
    try {
      const id = await ensure();
      if (!id) return;
      const r = await request<{ data: VentureFeedbackReply }>('POST', `${base}/challenge-attempts/${id}/venture-feedback`, { section: tab, design: plan }, token);
      setLum({ busy: false, reply: r.data });
    } catch (e) {
      setLum({ busy: false, reply: { available: false, reason: 'error', message: messageOf(e), feedback: null, remaining: null } });
    }
  };
  const showLum = c.can_build && !['offline', 'consent', 'off'].includes(c.coach?.reason ?? '');
  const field = (label: string, value: string, on: (v: string) => void, max: number, multiline = false) => (
    <View style={{ gap: 4 }}>
      <Text style={[styles.bold, { color: col.text }]}>{label}</Text>
      <TextInput value={value} onChangeText={on} maxLength={max} multiline={multiline} editable={c.can_build} accessibilityLabel={label} style={[...inputStyle, multiline ? { minHeight: 80 } : null]} />
    </View>
  );

  return (
    <View style={{ gap: 12 }}>
      <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={{ gap: 8 }} accessibilityRole="tablist">
        {sections.map((s, i) => (
          <Pressable key={s} accessibilityRole="tab" accessibilityState={{ selected: tab === s }} onPress={() => { setTab(s); setLum({ busy: false, reply: null }); }}
            style={[styles.pill, { borderColor: tab === s ? col.primary : col.border, backgroundColor: tab === s ? col.primary : col.surface }]}>
            <Text style={[styles.bold, { color: tab === s ? col.onPrimary : col.text }]}>{i + 1}. {STEP_ICON[s]} {t(`venture.step.${s}` as StringKey)}</Text>
          </Pressable>
        ))}
      </ScrollView>
      <View style={box}>
        {tab === 'idea' && (
          <>
            {field(t('venture.idea.name'), plan.idea.name, (v) => set('idea', { ...plan.idea, name: v }), VENTURE_LIMITS.name)}
            {field(t('venture.idea.problem'), plan.idea.problem, (v) => set('idea', { ...plan.idea, problem: v }), VENTURE_LIMITS.text, true)}
            {field(t('venture.idea.solution'), plan.idea.solution, (v) => set('idea', { ...plan.idea, solution: v }), VENTURE_LIMITS.text, true)}
          </>
        )}
        {tab === 'customer' && (
          <>
            {field(t('venture.customer.who'), plan.customer.who, (v) => set('customer', { ...plan.customer, who: v }), VENTURE_LIMITS.text)}
            {field(t('venture.customer.where'), plan.customer.where, (v) => set('customer', { ...plan.customer, where: v }), VENTURE_LIMITS.text)}
            <Text style={[styles.bold, { color: col.text }]}>{t('venture.customer.notes')}</Text>
            {plan.customer.notes.map((n, i) => (
              <View key={i} style={[styles.note, { backgroundColor: col.accentSoft }]}>
                <TextInput value={n.person} placeholder={t('venture.customer.person')} maxLength={VENTURE_LIMITS.person} editable={c.can_build} accessibilityLabel={t('venture.customer.person')} style={inputStyle}
                  onChangeText={(v) => set('customer', { ...plan.customer, notes: plan.customer.notes.map((x, j) => (j === i ? { ...x, person: v } : x)) })} />
                <TextInput value={n.said} placeholder={t('venture.customer.said')} maxLength={VENTURE_LIMITS.said} editable={c.can_build} accessibilityLabel={t('venture.customer.said')} style={inputStyle}
                  onChangeText={(v) => set('customer', { ...plan.customer, notes: plan.customer.notes.map((x, j) => (j === i ? { ...x, said: v } : x)) })} />
                {c.can_build && <Pressable accessibilityRole="button" onPress={() => set('customer', { ...plan.customer, notes: plan.customer.notes.filter((_, j) => j !== i) })}><Text style={[styles.link, { color: col.text }]}>{t('venture.customer.remove')}</Text></Pressable>}
              </View>
            ))}
            {c.can_build && plan.customer.notes.length < VENTURE_LIMITS.notes && (
              <Pressable accessibilityRole="button" onPress={() => set('customer', { ...plan.customer, notes: [...plan.customer.notes, { person: '', said: '' }] })} style={[styles.pill, { borderColor: col.border, alignSelf: 'flex-start' }]}>
                <Text style={[styles.bold, { color: col.text }]}>+ {t('venture.customer.add')}</Text>
              </Pressable>
            )}
          </>
        )}
        {tab === 'price' && (['cost', 'price', 'fixed', 'units'] as const).map((k) => (
          <View key={k} style={{ gap: 4 }}>
            <Text style={[styles.bold, { color: col.text }]}>{t(`venture.price.${k}`)}</Text>
            <TextInput value={raw[k]} onChangeText={(v) => typeNumber(k, v)} keyboardType={k === 'units' ? 'number-pad' : 'decimal-pad'} editable={c.can_build} accessibilityLabel={t(`venture.price.${k}`)} style={inputStyle} />
          </View>
        ))}
        {tab === 'pitch' && (
          <>
            {field(t('venture.pitch.label'), plan.pitch, (v) => set('pitch', v), VENTURE_LIMITS.pitch, true)}
            <Text style={[styles.small, { color: col.textMuted }]}>{t('venture.pitch.words', { n: words(plan.pitch) })}</Text>
          </>
        )}
        <Text style={[styles.small, { color: col.textMuted }]}>🔒 {t('venture.safety')}</Text>
        {!!error && <Text accessibilityRole="alert" style={[styles.small, { color: '#B42318' }]}>{error}</Text>}
      </View>
      {showLum && (
        <View style={box} accessibilityLiveRegion="polite">
          <Pressable accessibilityRole="button" disabled={lum.busy} onPress={() => void askLum()} style={[styles.pill, { borderColor: col.primary, alignSelf: 'flex-start', opacity: lum.busy ? 0.5 : 1 }]}>
            <Text style={[styles.bold, { color: col.accentText }]}>✨ {lum.busy ? t('venture.lum.thinking') : t('venture.lum')}</Text>
          </Pressable>
          {!!lum.reply?.feedback && (
            <View style={[styles.note, { backgroundColor: col.accentSoft }]}>
              <Text style={[styles.bold, { color: col.text }]}>{t('venture.lum.title')}</Text>
              <Text style={[styles.small, { color: col.text }]}>{lum.reply.feedback}</Text>
              {lum.reply.remaining !== null && <Text style={[styles.small, { color: col.textMuted }]}>{t('venture.lum.left', { n: lum.reply.remaining })}</Text>}
            </View>
          )}
          {lum.reply && !lum.reply.available && <Text style={[styles.small, { color: col.text }]}>{lum.reply.message}</Text>}
          <Text style={[styles.small, { color: col.textMuted }]}>{t('venture.lum.note')}</Text>
        </View>
      )}
      {sections.includes('price') && (
        <View style={box} accessibilityLiveRegion="polite">
          <Text style={[styles.h2, { color: col.text }]}>{t('venture.numbers')}</Text>
          <VentureNumbers plan={plan} />
        </View>
      )}
      <View style={box} accessibilityLiveRegion="polite">
        <Text style={[styles.h2, { color: col.text }]}>{t('venture.live')}</Text>
        {live.checks.map((ch, i) => <Text key={`${ch.key}${i}`} style={[styles.small, { color: col.text }]}>{ch.passed ? '✅' : '⚠️'} {msg(ch)}</Text>)}
      </View>
      <View style={box}>
        <Text style={[styles.h2, { color: col.text }]}>{t('workbench.steps')}</Text>
        {c.steps.map((s, i) => (
          <View key={i} style={{ gap: 4 }}>
            <Text style={[styles.bold, { color: col.text }]}>{i + 1}. {s.text}</Text>
            {!!s.hint && (hints.has(i) ? <Text style={[styles.small, { backgroundColor: col.accentSoft, color: col.text, padding: 8, borderRadius: 10 }]}>💡 {s.hint}</Text>
              : <Pressable accessibilityRole="button" onPress={() => { setHints(new Set(hints).add(i)); if (attempt) request('POST', `${base}/challenge-attempts/${attempt}/hint`, {}, token).catch(() => undefined); }}><Text style={[styles.link, { color: col.accentText }]}>{t('workbench.hint')}</Text></Pressable>)}
          </View>
        ))}
      </View>
      {c.can_build && (
        <Pressable accessibilityRole="button" disabled={busy} onPress={() => void check()} style={[styles.btn, { backgroundColor: col.primary, opacity: busy ? 0.5 : 1, minHeight: world.touchTarget + 8 }]}>
          <Text style={[styles.h2, { color: col.onPrimary }]}>📋 {t('venture.check')}</Text>
        </Pressable>
      )}
      {result && !busy && (
        <View style={[...box, { borderColor: result.passed ? '#2E9E5B' : col.border }]} accessibilityLiveRegion="polite">
          <Text style={[styles.h2, { color: col.text }]}>{result.passed ? `🎉 ${t('workbench.pass.title')}` : t('workbench.notyet')}</Text>
          {!result.passed && (result.checks as unknown as VentureCheck[]).filter((x) => !x.passed).map((ch, i) => <Text key={i} style={[styles.small, { color: col.text }]}>⚠️ {msg(ch)}</Text>)}
          {result.passed && !!(reply?.next ?? c.next) && (
            <Pressable accessibilityRole="button" onPress={() => router.replace(`/build/${reply?.next ?? c.next}`)} style={[styles.btn, { backgroundColor: col.primary }]}><Text style={[styles.bold, { color: col.onPrimary }]}>{t('workbench.next')} →</Text></Pressable>
          )}
        </View>
      )}
    </View>
  );
}

/** Sprint 23A: a passed venture plan in the portfolio. */
export function VentureSummary({ plan }: { plan: VenturePlan }) {
  const t = useT();
  const { world } = useWorld();
  const col = world.colors;
  const n = ventureNumbers(plan);
  return (
    <View style={[styles.note, { backgroundColor: '#FFFBEB' }]}>
      {!!plan.idea?.name && <Text style={[styles.h2, { color: col.text }]}>💡 {plan.idea.name}</Text>}
      {!!plan.idea?.problem && <Text style={[styles.small, { color: col.text }]}>{t('venture.idea.problem')}: {plan.idea.problem}</Text>}
      {!!plan.idea?.solution && <Text style={[styles.small, { color: col.text }]}>{t('venture.idea.solution')}: {plan.idea.solution}</Text>}
      {n.profit_cents !== null && <Text style={[styles.small, { color: col.text }]}>💰 {t('venture.n.profit')}: {formatRand(n.profit_cents)}{n.margin !== null ? ` · ${t('venture.n.margin')} ${n.margin}%` : ''}</Text>}
      {!!plan.pitch && <Text style={[styles.small, { color: col.text, fontStyle: 'italic' }]}>📣 “{plan.pitch}”</Text>}
    </View>
  );
}

const styles = StyleSheet.create({
  card: { borderWidth: 1, padding: 14, gap: 10 },
  h2: { fontFamily: fontFamily.heading, fontSize: 19 },
  bold: { fontFamily: fontFamily.bodyBold, fontSize: 15 },
  small: { fontFamily: fontFamily.body, fontSize: 13 },
  link: { fontFamily: fontFamily.bodyBold, fontSize: 13, textDecorationLine: 'underline' },
  pill: { borderWidth: 1, borderRadius: 999, paddingHorizontal: 14, paddingVertical: 9 },
  input: { borderWidth: 1, borderRadius: 12, padding: 10, fontFamily: fontFamily.body, fontSize: 16, textAlignVertical: 'top' },
  note: { borderRadius: 12, padding: 10, gap: 6 },
  grid: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  tile: { borderRadius: 12, padding: 10, flexBasis: '47%', flexGrow: 1 },
  btn: { borderRadius: 999, paddingHorizontal: 18, paddingVertical: 10, alignItems: 'center', justifyContent: 'center' },
});
