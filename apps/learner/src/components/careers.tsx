import { careerSpeech, nqfLabel, whyLines } from '@lumora/core';
import { router } from 'expo-router';
import { useEffect, useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { useT } from '@/i18n/use-t';
import { request, type CareerCard, type CareerHelper, type CareersOverview } from '@/lib/api';
import { useSession } from '@/session/session';
import { deviceReadAloud } from '@/speech/read-aloud';
import { fontFamily, useWorld } from '@/theme/world';

/**
 * Careers in Explore (Sprint 8C), the same as the website:
 * - 1–7: "People who help us", tap to hear (no matching, S8-2);
 * - 8–18: matches across at least three areas with "Why this?", saved
 *   careers, and a link to browse every career (S8-3).
 */
export function CareersSection() {
  const { world } = useWorld();
  const t = useT();
  const { learner, learnerToken, guardianToken, account } = useSession();
  const token = learnerToken ?? guardianToken;
  const locale = account?.locale ?? 'en';
  const c = world.colors;
  const [data, setData] = useState<CareersOverview | null>(null);
  useEffect(() => {
    if (!learner) return;
    request<{ data: CareersOverview }>('GET', `/learners/${learner.uuid}/careers?lang=${locale}`, undefined, token).then((r) => setData(r.data)).catch(() => undefined);
  }, [learner, token, locale]);
  if (!data || !learner) return null;

  if (data.world === 'little') {
    if (data.helpers.length === 0) return null;
    return (
      <View style={{ gap: 10 }}>
        <Text style={[styles.h2, { color: c.text }]} accessibilityRole="header">{t('careers.helpers')}</Text>
        <Text style={[styles.small, { color: c.textMuted }]}>{t('careers.helpers.body')}</Text>
        <View style={styles.grid}>{data.helpers.map((h) => <HelperTile key={h.slug} h={h} />)}</View>
      </View>
    );
  }

  const toggle = (card: CareerCard) => {
    const on = !card.saved;
    request(on ? 'POST' : 'DELETE', `/learners/${learner.uuid}/careers/${card.slug}/save`, undefined, token).then(() => {
      setData((d) => d && {
        ...d,
        matches: d.matches.map((m) => (m.slug === card.slug ? { ...m, saved: on } : m)),
        saved: on ? [{ ...card, saved: true, match: null }, ...d.saved.filter((s) => s.slug !== card.slug)] : d.saved.filter((s) => s.slug !== card.slug),
      });
    }).catch(() => undefined);
  };
  const title = t(world.key === 'future' ? 'careers.title.future' : 'careers.title');
  return (
    <View style={{ gap: 10 }}>
      <Text style={[styles.h2, { color: c.text }]} accessibilityRole="header">{title}</Text>
      {data.starter && <Text style={[styles.small, { color: c.textMuted }]}>{t('careers.starter')}</Text>}
      {data.sharpen && <Text style={[styles.small, { color: c.textMuted }]}>{t('careers.sharpen')}</Text>}
      {!data.starter && <Text style={[styles.bold, { color: c.text }]}>{t('careers.might')}</Text>}
      {data.matches.map((m) => <CareerTile key={m.slug} c={m} onSave={data.can_save ? toggle : undefined} />)}
      {data.saved.length > 0 && (
        <>
          <Text style={[styles.h2, { color: c.text, fontSize: 18 }]} accessibilityRole="header">{t('careers.saved')}</Text>
          {data.saved.map((m) => <CareerTile key={`s-${m.slug}`} c={m} onSave={data.can_save ? toggle : undefined} />)}
        </>
      )}
      <Pressable accessibilityRole="link" onPress={() => router.push('/careers')} style={{ minHeight: world.touchTarget, justifyContent: 'center' }}>
        <Text style={[styles.bold, { color: c.accentText, textDecorationLine: 'underline' }]}>{t('careers.browse')}</Text>
      </Pressable>
    </View>
  );
}

export function HelperTile({ h }: { h: CareerHelper }) {
  const { world } = useWorld();
  const { account } = useSession();
  const c = world.colors;
  return (
    <Pressable accessibilityRole="button" accessibilityLabel={h.name}
      onPress={() => void deviceReadAloud.speak(careerSpeech({ name: h.name, about: '', little: h.little }, true), { language: account?.locale ?? 'en' })}
      style={[styles.helper, { backgroundColor: c.surface, borderColor: c.border, borderRadius: world.radius.lg, minHeight: world.touchTarget * 2 }]}>
      <Text style={{ fontSize: 44 }}>{h.icon}</Text>
      <Text style={[styles.title, { color: c.text, textAlign: 'center' }]}>{h.name}</Text>
      <Text>🔊</Text>
    </Pressable>
  );
}

export function CareerTile({ c: card, onSave }: { c: CareerCard; onSave?: (c: CareerCard) => void }) {
  const { world } = useWorld();
  const t = useT();
  const c = world.colors;
  const [open, setOpen] = useState(false);
  const meta = [card.match && (card.match.percent !== null ? t('careers.percent', { n: card.match.percent }) : t(`careers.level.${card.match.level}`)), card.demand === 'high' && t('careers.demand'), nqfLabel(card.nqf, t)].filter(Boolean).join(' · ');
  return (
    <View style={[styles.tile, { backgroundColor: c.surface, borderColor: c.border, borderRadius: world.radius.lg }]}>
      <View style={styles.row}>
        <Text style={{ fontSize: 28 }}>{card.icon}</Text>
        <Pressable accessibilityRole="link" style={{ flex: 1 }} onPress={() => router.push(`/careers/${card.slug}`)}>
          <Text style={[styles.title, { color: c.text }]}>{card.name}</Text>
          {meta !== '' && <Text style={[styles.small, { color: c.textMuted }]}>{meta}</Text>}
        </Pressable>
        {onSave && (
          <Pressable accessibilityRole="button" accessibilityState={{ selected: card.saved }} onPress={() => onSave(card)}
            style={[styles.save, { borderColor: c.border, backgroundColor: card.saved ? c.accentSoft : 'transparent' }]}>
            <Text style={[styles.bold, { color: c.text, fontSize: 13 }]}>{card.saved ? `★ ${t('careers.unsave')}` : `☆ ${t('careers.save')}`}</Text>
          </Pressable>
        )}
      </View>
      {card.about !== '' && <Text style={[styles.body, { color: c.text }]}>{card.about}</Text>}
      {card.match && (
        <>
          <Pressable accessibilityRole="button" accessibilityState={{ expanded: open }} onPress={() => setOpen(!open)}>
            <Text style={[styles.bold, { color: c.accentText, textDecorationLine: 'underline', fontSize: 14 }]}>{t('strengths.why')}</Text>
          </Pressable>
          {open && <WhyThis why={card.match.why} />}
        </>
      )}
    </View>
  );
}

export function WhyThis({ why }: { why: NonNullable<CareerCard['match']>['why'] }) {
  const { world } = useWorld();
  const t = useT();
  const c = world.colors;
  return (
    <View style={[styles.why, { backgroundColor: c.accentSoft }]}>
      <Text style={[styles.bold, { color: c.text, fontSize: 14 }]}>{why.areas.map((a) => a.icon).join(' ')} {whyLines(why, t).join(' ')}</Text>
      {why.notes.length > 0 && <Text style={[styles.small, { color: c.text }]}>{t('careers.why.did')}</Text>}
      {why.notes.map((n) => <Text key={n} style={[styles.small, { color: c.text }]}>• {n}</Text>)}
    </View>
  );
}

/** The parent's view (Sprint 8C): top matches and what the child saved; helpers for 1–7. */
export function ParentCareersCard({ learnerUuid, name, token }: { learnerUuid: string; name: string; token: string | null }) {
  const t = useT();
  const { account } = useSession();
  const locale = account?.locale ?? 'en';
  const [data, setData] = useState<CareersOverview | null>(null);
  useEffect(() => {
    request<{ data: CareersOverview }>('GET', `/learners/${learnerUuid}/careers?lang=${locale}`, undefined, token).then((r) => setData(r.data)).catch(() => undefined);
  }, [learnerUuid, locale, token]);
  if (!data) return null;
  if (data.world === 'little') {
    if (data.helpers.length === 0) return null;
    return (
      <View style={styles.parent}>
        <Text style={styles.parentTitle}>{t('careers.helpers')}</Text>
        <Text style={[styles.small, { color: '#647084' }]}>{t('parent.careers.helpers', { name })}</Text>
        <Text style={{ fontSize: 24 }}>{data.helpers.map((h) => h.icon).join(' ')}</Text>
      </View>
    );
  }
  return (
    <View style={styles.parent}>
      <Text style={styles.parentTitle}>{t('parent.careers.title', { name })}</Text>
      <Text style={[styles.small, { color: '#647084' }]}>{t('parent.careers.body', { name })}</Text>
      <Text style={styles.parentBold}>{t('parent.careers.saved', { name })}</Text>
      {data.saved.length === 0 ? <Text style={[styles.small, { color: '#17202D' }]}>{t('parent.careers.none', { name })}</Text> : (
        <View style={styles.chips}>{data.saved.map((s) => <Text key={s.slug} style={styles.chip}>{s.icon} {s.name}</Text>)}</View>
      )}
      {!data.starter && data.matches.length > 0 && (
        <>
          <Text style={styles.parentBold}>{t('parent.careers.top')}</Text>
          {data.matches.slice(0, 4).map((m) => (
            <View key={m.slug} style={styles.parentRow}>
              <Text style={styles.parentBold}>{m.icon} {m.name}{m.match?.percent != null ? ` · ${t('careers.percent', { n: m.match.percent })}` : ''}</Text>
              {m.match && <Text style={[styles.small, { color: '#647084' }]}>{whyLines(m.match.why, t).join(' ')}{m.match.why.notes[0] ? ` ${m.match.why.notes[0]}.` : ''}</Text>}
            </View>
          ))}
        </>
      )}
    </View>
  );
}

const styles = StyleSheet.create({
  h2: { fontFamily: fontFamily.heading, fontSize: 22 },
  title: { fontFamily: fontFamily.heading, fontSize: 17 },
  small: { fontFamily: fontFamily.body, fontSize: 13 },
  body: { fontFamily: fontFamily.body, fontSize: 15 },
  bold: { fontFamily: fontFamily.bodyBold, fontSize: 15 },
  grid: { flexDirection: 'row', flexWrap: 'wrap', gap: 10 },
  helper: { width: '47%', alignItems: 'center', justifyContent: 'center', gap: 6, padding: 14, borderWidth: 1 },
  tile: { gap: 8, padding: 14, borderWidth: 1 },
  row: { flexDirection: 'row', alignItems: 'flex-start', gap: 10 },
  save: { borderWidth: 1, borderRadius: 999, paddingHorizontal: 12, paddingVertical: 8, minHeight: 40, justifyContent: 'center' },
  why: { gap: 4, borderRadius: 16, padding: 12 },
  parent: { gap: 10, backgroundColor: '#FFFFFF', borderRadius: 20, borderWidth: 1, borderColor: '#E6E9EF', padding: 16 },
  parentTitle: { fontFamily: fontFamily.heading, fontSize: 18, color: '#17202D' },
  parentBold: { fontFamily: fontFamily.bodyBold, fontSize: 15, color: '#17202D' },
  parentRow: { gap: 2, backgroundColor: '#F6F7F9', borderRadius: 14, padding: 10 },
  chips: { flexDirection: 'row', flexWrap: 'wrap', gap: 6 },
  chip: { fontFamily: fontFamily.bodyBold, fontSize: 13, color: '#17202D', backgroundColor: '#FFE9A8', borderRadius: 999, paddingHorizontal: 10, paddingVertical: 4, overflow: 'hidden' },
});
