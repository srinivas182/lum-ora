import { LAB_MODELS, type DesignDoc, type LabModel, type Placement, type Scene, type VenturePlan } from '@lumora/core';
import { router } from 'expo-router';
import { useEffect, useState } from 'react';
import { Image, Pressable, StyleSheet, Text, View } from 'react-native';
import { EvidenceVideo } from '@/components/workbench/make-player';
import { DesignView } from '@/components/workbench/design-player';
import { VentureSummary } from '@/components/workbench/venture-player';
import { View2D } from '@/components/workbench/view-2d';
import { useT } from '@/i18n/use-t';
import { API_URL, request, type PortfolioProject, type PortfolioView } from '@/lib/api';
import { useSession } from '@/session/session';
import { fontFamily, useWorld } from '@/theme/world';

const pick = (text: { en: string; zu?: string }, locale: string) => (locale === 'zu' && text.zu ? text.zu : text.en);

/**
 * Portfolio v1 (Sprint 10C, S10-6), the same as the website: milestones,
 * projects (build picture, lab results, make photos/video/voice with the
 * reflection), badges and avatar items. Used by the learner and the parent.
 */
export function PortfolioBody({ data, token, family = false }: { data: PortfolioView; token: string | null; family?: boolean }) {
  const t = useT();
  const { world } = useWorld();
  const { account } = useSession();
  const locale = account?.locale ?? 'en';
  const c = world.colors;
  const m = data.milestones;
  const card = [styles.card, { backgroundColor: c.surface, borderColor: c.border, borderRadius: world.radius.lg }];
  const tiles: [string, number, string][] = [
    ['📘', m.topics_mastered, t('portfolio.m.topics')], ['🧩', m.challenges, t('portfolio.m.challenges')], ['🔬', m.labs, t('portfolio.m.labs')],
    ['🎨', m.makes, t('portfolio.m.makes')], ['⭐', m.skills_complete, t('portfolio.m.skills')], ['📅', m.learning_days, t('portfolio.m.days')],
  ];
  return (
    <View style={{ gap: 16 }}>
      <View style={card}>
        <Text style={[styles.h2, { color: c.text }]} accessibilityRole="header">{t('portfolio.milestones')}</Text>
        <View style={styles.tiles}>
          {tiles.map(([icon, n, label]) => (
            <View key={label} accessible accessibilityLabel={`${n} ${label}`} style={[styles.tile, { backgroundColor: c.accentSoft, borderRadius: world.radius.md }]}>
              <Text style={{ fontSize: 20 }}>{icon}</Text>
              <Text style={[styles.count, { color: c.text }]}>{n}</Text>
              <Text style={[styles.small, { color: c.textMuted, textAlign: 'center' }]}>{label}</Text>
            </View>
          ))}
        </View>
      </View>

      <Text style={[styles.h2, { color: c.text }]} accessibilityRole="header">{t('portfolio.projects')}</Text>
      {data.projects.length === 0 ? (
        <View style={card}>
          <Text style={[styles.body, { color: c.textMuted }]}>{t('portfolio.projects.empty')}</Text>
          {!family && (
            <Pressable accessibilityRole="button" onPress={() => router.push('/build')} style={[styles.primary, { backgroundColor: c.primary, borderRadius: world.radius.md, minHeight: world.touchTarget }]}>
              <Text style={[styles.bold, { color: c.onPrimary }]}>{t('portfolio.projects.start')}</Text>
            </Pressable>
          )}
        </View>
      ) : data.projects.map((p) => <Project key={p.uuid} p={p} token={token} family={family} locale={locale} />)}

      <View style={card}>
        <Text style={[styles.h2, { color: c.text }]} accessibilityRole="header">{t('portfolio.badges')}</Text>
        {data.badges.length === 0 && <Text style={[styles.body, { color: c.textMuted }]}>{t('portfolio.badges.empty')}</Text>}
        {data.badges.map((b) => (
          <View key={b.key} style={[styles.badge, { backgroundColor: c.accentSoft, borderRadius: world.radius.md }]} accessible accessibilityLabel={`${pick(b.title, locale)}. ${pick(b.about, locale)}`}>
            <Text style={{ fontSize: 30 }}>{b.icon}</Text>
            <View style={{ flex: 1 }}>
              <Text style={[styles.bold, { color: c.text }]}>{pick(b.title, locale)}</Text>
              <Text style={[styles.small, { color: c.textMuted }]}>{pick(b.about, locale)}</Text>
            </View>
          </View>
        ))}
        {data.still_to_earn.length > 0 && (
          <>
            <Text style={[styles.bold, { color: c.textMuted, marginTop: 8 }]}>{t('portfolio.still')}</Text>
            <View style={styles.chips}>
              {data.still_to_earn.map((b) => <Text key={b.key} style={[styles.chip, { borderColor: c.border, color: c.textMuted }]}>{b.icon} {pick(b.title, locale)}</Text>)}
            </View>
          </>
        )}
        {data.avatar_items.length > 0 && (
          <>
            <Text style={[styles.bold, { color: c.textMuted, marginTop: 8 }]}>{t('portfolio.items')}</Text>
            <Text style={[styles.body, { color: c.text }]}>{data.avatar_items.map((i) => i.name).join(' · ')}</Text>
          </>
        )}
      </View>
    </View>
  );
}

function Project({ p, token, family, locale }: { p: PortfolioProject; token: string | null; family: boolean; locale: string }) {
  const t = useT();
  const { world } = useWorld();
  const c = world.colors;
  const title = pick(p.title, locale);
  const auth = token ? { Authorization: `Bearer ${token}` } : undefined;
  const spec = p.lab?.model && p.lab.model in LAB_MODELS ? LAB_MODELS[p.lab.model as LabModel] : null;
  const label = (k: string) => (spec?.inputs.includes(k) ? t(`workbench.lab.var.${k}` as 'workbench.lab.var.length') : spec?.outputs.some((o) => o.key === k) ? t(`workbench.lab.out.${k}` as 'workbench.lab.out.period') : k);
  return (
    <View style={[styles.card, { backgroundColor: c.surface, borderColor: c.border, borderRadius: world.radius.lg }]}>
      <Text style={[styles.small, { color: c.textMuted, fontFamily: fontFamily.bodyBold }]}>{p.skill.icon} {t(`portfolio.kind.${p.engine}` as 'portfolio.kind.build').toUpperCase()}</Text>
      <Text style={[styles.h3, { color: c.text }]} accessibilityRole="header">{title}</Text>
      <Text style={[styles.small, { color: c.textMuted }]}>{pick(p.summary, locale)}{p.done_at ? ` · ${new Date(p.done_at).toLocaleDateString(locale === 'zu' ? 'zu-ZA' : 'en-ZA')}` : ''}</Text>
      {p.build?.scene != null && (
        <View pointerEvents="none" importantForAccessibility="no-hide-descendants" accessibilityElementsHidden>
          <View2D scene={p.build.scene as Scene} design={(p.build.design ?? []) as Placement[]} cursor={null} tool={null} weak={[]} testing={false} onCell={() => undefined} label={title} />
        </View>
      )}
      {p.code && <Text style={styles.code}>{p.code.program}</Text>}
      {p.venture?.plan != null && <VentureSummary plan={p.venture.plan as VenturePlan} />}
      {p.design?.artboard && p.design.doc != null && (
        <View pointerEvents="none" importantForAccessibility="no-hide-descendants" accessibilityElementsHidden style={{ borderRadius: 12, overflow: 'hidden' }}>
          <DesignView artboard={p.design.artboard} doc={p.design.doc as DesignDoc} />
        </View>
      )}
      {p.lab && p.lab.results.length > 0 && (
        <View style={{ gap: 4 }}>
          <View style={styles.tr}>{Object.keys(p.lab.results[0]!).map((k) => <Text key={k} style={[styles.td, styles.bold, { color: c.textMuted }]}>{label(k)}</Text>)}</View>
          {p.lab.results.map((row, i) => <View key={i} style={styles.tr}>{Object.entries(row).map(([k, v]) => <Text key={k} style={[styles.td, { color: c.text }]}>{typeof v === 'boolean' ? (v ? '✓' : '✗') : String(v)}</Text>)}</View>)}
          {p.lab.answer && <Text style={[styles.body, { color: c.text }]}><Text style={styles.bold}>{t('portfolio.lab.found')}: </Text>{pick(p.lab.answer as { en: string; zu?: string }, locale)}</Text>}
        </View>
      )}
      {p.make && (
        <View style={{ gap: 8 }}>
          {p.make.evidence.map((e) => e.kind === 'photo'
            ? <Image key={e.uuid} source={{ uri: `${API_URL}${e.url}`, headers: auth }} style={styles.media} resizeMode="cover" accessibilityLabel={title} />
            : e.kind === 'video'
              ? <EvidenceVideo key={e.uuid} uri={`${API_URL}${e.url}`} headers={auth} />
              : <Text key={e.uuid} style={[styles.body, { color: c.text }]}>🎙️ {t('workbench.make.voice')}{e.transcript ? `: “${e.transcript}”` : ''}</Text>)}
          {p.make.reflection && (
            <View style={[styles.quote, { backgroundColor: c.accentSoft, borderRadius: world.radius.md }]}>
              <Text style={[styles.bold, { color: c.text }]}>{t('portfolio.reflection')}</Text>
              <Text style={[styles.body, { color: c.text }]}>{p.make.reflection}</Text>
            </View>
          )}
        </View>
      )}
      {!family && (
        <Pressable accessibilityRole="link" onPress={() => router.push(`/build/${p.challenge}`)}>
          <Text style={[styles.bold, { color: c.accentText ?? c.text, textDecorationLine: 'underline' }]}>{t('portfolio.open')}</Text>
        </Pressable>
      )}
    </View>
  );
}

/** The child's portfolio on the parent's screen (Sprint 10C), the same as the website. */
export function ParentPortfolioCard({ learnerUuid, name, token }: { learnerUuid: string; name: string; token: string | null }) {
  const t = useT();
  const [data, setData] = useState<PortfolioView | null>(null);
  const [open, setOpen] = useState(false);
  useEffect(() => {
    request<{ data: PortfolioView }>('GET', `/learners/${learnerUuid}/portfolio`, undefined, token).then((r) => setData(r.data)).catch(() => undefined);
  }, [learnerUuid, token]);
  if (!data) return null;
  return (
    <View style={styles.parent}>
      <Text style={styles.parentTitle}>{t('portfolio.title', { name })}</Text>
      <Text style={[styles.small, { color: '#647084' }]}>{t('portfolio.parent.summary', { projects: data.projects.length, badges: data.badges.length })}</Text>
      {!open && data.badges.length > 0 && <Text style={{ fontSize: 24 }} accessibilityElementsHidden>{data.badges.slice(0, 8).map((b) => b.icon).join(' ')}</Text>}
      <Pressable accessibilityRole="button" accessibilityState={{ expanded: open }} onPress={() => setOpen(!open)} style={styles.parentButton}>
        <Text style={[styles.bold, { color: '#17202D' }]}>{t('portfolio.parent.view', { name })}</Text>
      </Pressable>
      {open && <PortfolioBody data={data} token={token} family />}
    </View>
  );
}

const styles = StyleSheet.create({
  code: { fontFamily: 'monospace', fontSize: 12, backgroundColor: '#101828', color: '#A6F4C5', padding: 10, borderRadius: 12 },
  card: { borderWidth: 1, padding: 16, gap: 8 },
  h2: { fontFamily: fontFamily.heading, fontSize: 21 },
  h3: { fontFamily: fontFamily.heading, fontSize: 18 },
  body: { fontFamily: fontFamily.body, fontSize: 15 },
  bold: { fontFamily: fontFamily.bodyBold, fontSize: 15 },
  small: { fontFamily: fontFamily.body, fontSize: 13 },
  count: { fontFamily: fontFamily.heading, fontSize: 22 },
  tiles: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  tile: { width: '31%', minWidth: 92, padding: 10, alignItems: 'center' },
  badge: { flexDirection: 'row', alignItems: 'center', gap: 12, padding: 10 },
  chips: { flexDirection: 'row', flexWrap: 'wrap', gap: 6 },
  chip: { borderWidth: 1, borderRadius: 999, paddingHorizontal: 10, paddingVertical: 5, fontFamily: fontFamily.body, fontSize: 13, opacity: 0.75 },
  primary: { justifyContent: 'center', alignItems: 'center', padding: 12 },
  tr: { flexDirection: 'row', gap: 6 },
  td: { flex: 1, fontFamily: fontFamily.body, fontSize: 13 },
  media: { width: '100%', aspectRatio: 4 / 3, borderRadius: 10 },
  quote: { padding: 10, gap: 2 },
  parent: { gap: 8, borderWidth: 1, borderColor: '#E2E6EC', borderRadius: 20, padding: 16, backgroundColor: '#FFFFFF' },
  parentTitle: { fontFamily: fontFamily.heading, fontSize: 18, color: '#17202D' },
  parentButton: { borderWidth: 1, borderColor: '#E2E6EC', borderRadius: 14, paddingHorizontal: 14, paddingVertical: 10, alignSelf: 'flex-start', minHeight: 44, justifyContent: 'center' },
});
