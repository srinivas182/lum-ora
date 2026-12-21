import { shortDate } from '@lumora/core';
import { router, useLocalSearchParams } from 'expo-router';
import { useEffect, useState } from 'react';
import { Linking, Pressable, StyleSheet, Text, TextInput, View } from 'react-native';
import { WorldScreen } from '@/components/ui';
import { useT } from '@/i18n/use-t';
import { messageOf, request, type BursaryItem, type BursarySearch } from '@/lib/api';
import { useSession } from '@/session/session';
import { fontFamily, useWorld } from '@/theme/world';

interface Filters { q: string; field: string; province: string; level: string; cover: string; deadline: string; saved: boolean }
const EMPTY: Filters = { q: '', field: '', province: '', level: '', cover: '', deadline: '', saved: false };
type Key = 'field' | 'province' | 'level' | 'cover' | 'deadline';

/**
 * The bursary finder (Sprint 15), the same as the website: verified
 * bursaries, filters, "matches your careers" first, and save for reminders.
 */
export default function BursariesScreen() {
  const t = useT();
  /** Labels for keys that come from the server (fields, covers, deadlines). */
  const tk = (key: string) => t(key as Parameters<typeof t>[0]);
  const { world } = useWorld();
  const c = world.colors;
  const { b: initial } = useLocalSearchParams<{ b?: string }>();
  const { learner, learnerToken, guardianToken } = useSession();
  const token = learnerToken ?? guardianToken;
  const base = learner ? `/learners/${learner.uuid}` : null;
  const [f, setF] = useState<Filters>(EMPTY);
  const [data, setData] = useState<BursarySearch | null>(null);
  const [filter, setFilter] = useState<Key | null>(null);
  const [open, setOpen] = useState<string | null>(initial ?? null);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    if (!base) return;
    const params = Object.entries(f).filter(([, v]) => v).map(([k, v]) => `${k}=${encodeURIComponent(v === true ? '1' : String(v))}`).join('&');
    const id = setTimeout(() => {
      request<{ data: BursarySearch }>('GET', `${base}/bursaries?${params}`, undefined, token).then((r) => setData(r.data)).catch((e) => setError(messageOf(e)));
    }, f.q ? 400 : 0);
    return () => clearTimeout(id);
  }, [base, f, token]);

  const toggle = async (b: BursaryItem) => {
    if (!base) return;
    try {
      await request(b.saved ? 'DELETE' : 'POST', `${base}/bursaries/${b.slug}/save`, {}, token);
      setData((d) => (d ? { ...d, bursaries: d.bursaries.map((x) => (x.slug === b.slug ? { ...x, saved: !x.saved } : x)) } : d));
    } catch (e) {
      setError(messageOf(e));
    }
  };
  const options = (k: Key): [string, string][] => {
    if (!data) return [];
    if (k === 'field') return data.options.fields.map((x) => [x, tk(`bur.f.${x}`)]);
    if (k === 'province') return Object.entries(data.options.provinces);
    if (k === 'level') return [['university', t('bur.level.university')], ['tvet', t('bur.level.tvet')]];
    if (k === 'cover') return data.options.covers.map((x) => [x, tk(`bur.c.${x}`)]);
    return data.options.deadlines.map((x) => [x, tk(`bur.dl.${x}`)]);
  };
  const labels: Record<Key, string> = { field: t('bur.field'), province: t('bur.province'), level: t('bur.level'), cover: t('bur.cover'), deadline: t('bur.deadline') };
  const box = { backgroundColor: c.surface, borderColor: c.border, borderRadius: world.radius.lg };
  const chip = (label: string, on: boolean, onPress: () => void, key: string) => (
    <Pressable key={key} accessibilityRole="button" accessibilityState={{ selected: on }} onPress={onPress} style={[styles.chip, { borderColor: on ? c.primary : c.border, backgroundColor: on ? c.accentSoft : c.surface }]}>
      <Text style={[styles.small, { color: c.text, fontFamily: fontFamily.bodyBold }]}>{label}</Text>
    </Pressable>
  );

  return (
    <WorldScreen>
      <Pressable accessibilityRole="link" onPress={() => (router.canGoBack() ? router.back() : router.replace('/explore'))} style={{ minHeight: 40, justifyContent: 'center' }}>
        <Text style={[styles.bold, { color: c.accentText }]}>← {t('careers.all')}</Text>
      </Pressable>
      <Text style={[styles.h1, { color: c.text }]} accessibilityRole="header">{t('bur.title')}</Text>
      <Text style={[styles.body, { color: c.text }]}>{t('bur.intro')}</Text>
      {data && (
        <View style={{ gap: 10 }}>
          <TextInput value={f.q} onChangeText={(q) => setF({ ...f, q })} placeholder={t('bur.search')} placeholderTextColor={c.textMuted} maxLength={60} accessibilityLabel={t('bur.search')}
            style={[styles.input, { borderColor: c.border, color: c.text }]} />
          <View style={styles.wrap}>
            {(Object.keys(labels) as Key[]).map((k) => chip(f[k] ? `${labels[k]}: ${options(k).find(([v]) => v === f[k])?.[1] ?? ''}` : `${labels[k]} ▾`, !!f[k] || filter === k, () => setFilter(filter === k ? null : k), k))}
            {chip(t('bur.savedOnly'), f.saved, () => setF({ ...f, saved: !f.saved }), 'saved')}
          </View>
          {filter && (
            <View style={[styles.wrap, styles.section, box]}>
              {chip(t('bur.any'), !f[filter], () => { setF({ ...f, [filter]: '' }); setFilter(null); }, 'any')}
              {options(filter).map(([v, l]) => chip(l, f[filter] === v, () => { setF({ ...f, [filter]: v }); setFilter(null); }, v))}
            </View>
          )}
          <Text style={[styles.small, { color: c.textMuted }]}>{t('bur.reminders')}</Text>
          {error && <Text accessibilityRole="alert" style={[styles.bold, { color: c.accentText }]}>{error}</Text>}
          {data.bursaries.length === 0 && <Text style={[styles.bold, { color: c.text }]}>{t('bur.none')}</Text>}
          {data.bursaries.map((b) => (
            <View key={b.slug} style={[styles.section, box, b.slug === open && { borderColor: c.primary }]}>
              {b.for_you && <Text style={[styles.tag, { color: c.accentText }]}>★ {t('bur.forYou').toUpperCase()}</Text>}
              <Pressable accessibilityRole="button" accessibilityState={{ expanded: open === b.slug }} onPress={() => setOpen(open === b.slug ? null : b.slug)}>
                <Text style={[styles.h2, { color: c.text }]}>{b.name}</Text>
              </Pressable>
              <Text style={[styles.small, { color: c.text }]}>{b.provider} · {b.fields.map((k) => tk(`bur.f.${k}`)).join(', ')} · {b.provinces?.length ? b.provinces.join(', ') : t('bur.national')}</Text>
              <Text style={[styles.bold, { color: b.days_left !== null && b.days_left <= 14 ? c.accentText : c.text }]}>
                {b.rolling ? t('bur.rolling') : `${t('bur.closes', { date: shortDate(b.closes_on) })} · ${b.days_left === 0 ? t('bur.lastDay') : t('bur.daysLeft', { n: b.days_left ?? 0 })}`}
                {!b.open && b.opens_on ? ` · ${t('bur.opens', { date: shortDate(b.opens_on) })}` : ''}
              </Text>
              {open === b.slug && (
                <View style={{ gap: 4 }}>
                  {!!b.description && <Text style={[styles.body, { color: c.text }]}>{b.description}</Text>}
                  {b.covers.length > 0 && <Text style={[styles.small, { color: c.text }]}>{t('bur.covers', { items: b.covers.map((k) => tk(`bur.c.${k}`)).join(', ') })}</Text>}
                  {!!b.requirements && <Text style={[styles.small, { color: c.text }]}>{t('bur.needs', { text: b.requirements })}</Text>}
                  <Text style={[styles.small, { color: b.stale ? c.accentText : c.textMuted }]}>{b.stale ? t('bur.stale') : t('bur.checked', { date: shortDate(b.verified_at) })}</Text>
                  {!!b.url && (
                    <Pressable accessibilityRole="link" onPress={() => void Linking.openURL(b.url ?? '')}>
                      <Text style={[styles.bold, { color: c.accentText, textDecorationLine: 'underline' }]}>{t('bur.apply')} ↗</Text>
                    </Pressable>
                  )}
                </View>
              )}
              <Pressable accessibilityRole="button" accessibilityState={{ selected: b.saved }} onPress={() => void toggle(b)}
                style={[styles.button, { backgroundColor: b.saved ? c.accentSoft : c.primary, minHeight: world.touchTarget }]}>
                <Text style={[styles.bold, { color: b.saved ? c.text : c.onPrimary }]}>{b.saved ? t('bur.saved') : t('bur.save')}</Text>
              </Pressable>
            </View>
          ))}
        </View>
      )}
    </WorldScreen>
  );
}

const styles = StyleSheet.create({
  h1: { fontFamily: fontFamily.heading, fontSize: 26 },
  h2: { fontFamily: fontFamily.heading, fontSize: 19 },
  body: { fontFamily: fontFamily.body, fontSize: 15, lineHeight: 22 },
  small: { fontFamily: fontFamily.body, fontSize: 13, lineHeight: 19 },
  bold: { fontFamily: fontFamily.bodyBold, fontSize: 15 },
  tag: { fontFamily: fontFamily.bodyBold, fontSize: 11, letterSpacing: 1 },
  section: { borderWidth: 1, padding: 12, gap: 6 },
  wrap: { flexDirection: 'row', flexWrap: 'wrap', gap: 6 },
  chip: { borderWidth: 1, borderRadius: 999, paddingHorizontal: 12, paddingVertical: 6 },
  input: { borderWidth: 1, borderRadius: 14, padding: 12, fontFamily: fontFamily.body, fontSize: 15 },
  button: { borderRadius: 16, alignItems: 'center', justifyContent: 'center', paddingHorizontal: 16, alignSelf: 'flex-start' },
});
