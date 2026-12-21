import { careerSpeech, nqfLabel, requirementText, shortDate } from '@lumora/core';
import { router, useLocalSearchParams } from 'expo-router';
import { useEffect, useState, type ReactNode } from 'react';
import { Linking, Pressable, StyleSheet, Text, View } from 'react-native';
import { CareerVideo, WhyThis } from '@/components/careers';
import { WorldScreen } from '@/components/ui';
import { WorldNav } from '@/components/world-nav';
import { useT } from '@/i18n/use-t';
import { request, type CareerPage } from '@/lib/api';
import { useSession } from '@/session/session';
import { deviceReadAloud } from '@/speech/read-aloud';
import { fontFamily, useWorld } from '@/theme/world';

/** A career page (Sprint 8C), the same as the website. */
export default function CareerScreen() {
  const { slug } = useLocalSearchParams<{ slug: string }>();
  const { world } = useWorld();
  const t = useT();
  const { learner, learnerToken, guardianToken, account } = useSession();
  const token = learnerToken ?? guardianToken;
  const locale = account?.locale ?? 'en';
  const c = world.colors;
  const little = world.key === 'little';
  const [page, setPage] = useState<CareerPage | null>(null);
  const [missing, setMissing] = useState(false);
  useEffect(() => {
    if (!learner || !slug) return;
    request<{ data: CareerPage }>('GET', `/learners/${learner.uuid}/careers/${slug}?lang=${locale}`, undefined, token).then((r) => setPage(r.data)).catch(() => setMissing(true));
  }, [learner, slug, token, locale]);
  const box = { backgroundColor: c.surface, borderColor: c.border, borderRadius: world.radius.lg };
  const toggle = () => {
    if (!page || !learner) return;
    request(page.saved ? 'DELETE' : 'POST', `/learners/${learner.uuid}/careers/${page.slug}/save`, undefined, token).then(() => setPage({ ...page, saved: !page.saved })).catch(() => undefined);
  };
  const Section = ({ title, children }: { title: string; children: ReactNode }) => (
    <View style={[styles.section, box]}><Text style={[styles.h2, { color: c.text }]} accessibilityRole="header">{title}</Text>{children}</View>
  );

  return (
    <WorldScreen footer={<WorldNav />}>
      <Pressable accessibilityRole="link" onPress={() => (router.canGoBack() ? router.back() : router.replace('/explore'))} style={{ minHeight: 40, justifyContent: 'center' }}>
        <Text style={[styles.bold, { color: c.accentText }]}>← {t('careers.back')}</Text>
      </Pressable>
      {missing && <Text style={[styles.bold, { color: c.text }]}>{t('careers.none')}</Text>}
      {page && (
        <View style={{ gap: 12 }}>
          <View style={styles.head}>
            <Text style={{ fontSize: 44 }}>{page.icon}</Text>
            <View style={{ flex: 1 }}>
              <Text style={[styles.h1, { color: c.text }]} accessibilityRole="header">{page.name}</Text>
              {!little && <Text style={[styles.small, { color: c.textMuted }]}>{[page.demand === 'high' && t('careers.demand'), nqfLabel(page.nqf, t)].filter(Boolean).join(' · ')}</Text>}
            </View>
          </View>
          <View style={styles.actions}>
            <Pressable accessibilityRole="button" onPress={() => void deviceReadAloud.speak(careerSpeech(page, little), { language: locale })} style={[styles.pill, { borderColor: c.border, minHeight: world.touchTarget }]}>
              <Text style={[styles.bold, { color: c.text }]}>🔊 {t('careers.listen')}</Text>
            </Pressable>
            {page.can_save && !little && (
              <Pressable accessibilityRole="button" accessibilityState={{ selected: page.saved }} onPress={toggle}
                style={[styles.pill, { borderColor: c.border, backgroundColor: page.saved ? c.accentSoft : c.primary, minHeight: world.touchTarget }]}>
                <Text style={[styles.bold, { color: page.saved ? c.text : c.onPrimary }]}>{page.saved ? `★ ${t('careers.unsave')}` : `☆ ${t('careers.save')}`}</Text>
              </Pressable>
            )}
          </View>
          {little ? <Text style={[styles.section, box, styles.big, { color: c.text }]}>{page.little || page.about}</Text> : (
            <>
              {page.match && (
                <View style={[styles.section, box]}>
                  <Text style={[styles.h2, { color: c.text }]}>{page.match.percent !== null ? t('careers.percent', { n: page.match.percent }) : t(`careers.level.${page.match.level}`)}</Text>
                  <WhyThis why={page.match.why} />
                </View>
              )}
              <CareerVideo video={page.video} name={page.name} locale={locale} />
              <Section title={t('careers.about')}><Text style={[styles.body, { color: c.text }]}>{page.about}</Text></Section>
              {page.simulation && (
                <View style={[styles.section, box, { backgroundColor: c.accentSoft }]}>
                  <Text style={[styles.h2, { color: c.text }]} accessibilityRole="header">🦺 {page.simulation.title}</Text>
                  <Text style={[styles.small, { color: c.text }]}>{page.simulation.summary} · {t('sim.minutes', { n: page.simulation.minutes })}{page.simulation.finished ? ` · ✓ ${t('sim.done')}` : ''}</Text>
                  <Pressable accessibilityRole="button" onPress={() => router.push(`/simulation/${page.simulation?.key ?? ''}`)} style={[styles.pill, { borderColor: c.primary, backgroundColor: c.primary, minHeight: world.touchTarget, alignSelf: 'flex-start' }]}>
                    <Text style={[styles.bold, { color: c.onPrimary }]}>{page.simulation.finished ? t('sim.tryAgain') : t('sim.try')}</Text>
                  </Pressable>
                </View>
              )}
              <Section title={t('careers.day')}><Text style={[styles.body, { color: c.text }]}>{page.day}</Text></Section>
              {page.skills.length > 0 && (
                <Section title={t('careers.skills')}>
                  <View style={styles.chips}>{page.skills.map((s) => <Text key={s} style={[styles.chip, { backgroundColor: c.accentSoft, color: c.text }]}>{s}</Text>)}</View>
                </Section>
              )}
              <Section title={t('careers.areas')}>
                <Text style={[styles.bold, { color: c.text }]}>{page.areas.filter((a) => a.weight >= 0.5).map((a) => `${a.icon} ${a.name}`).join(' · ')}</Text>
              </Section>
              {page.subjects.length > 0 && (
                <Section title={t('careers.subjects')}>
                  {page.subjects.map((s) => (
                    <View key={s.name} style={styles.subject}>
                      <Text style={[styles.body, { color: c.text, flex: 1 }]}>{s.name}</Text>
                      <Text style={[styles.small, { color: s.need === 'required' ? c.accentText : c.textMuted, fontFamily: fontFamily.bodyBold }]}>{t(`careers.${s.need}`)}</Text>
                    </View>
                  ))}
                </Section>
              )}
              <Section title={t('careers.paths')}>
                {page.paths.map((p, i) => (
                  <View key={i} style={[styles.path, { backgroundColor: c.backgroundAlt }]}>
                    <Text style={[styles.bold, { color: c.text }]}>{t(`careers.route.${p.route}`)} · {t('careers.nqf', { n: p.nqf })}{p.duration ? ` · ${p.duration}` : ''}</Text>
                    <Text style={[styles.small, { color: c.text }]}>{p.description}</Text>
                  </View>
                ))}
                <Text style={[styles.small, { color: c.textMuted }]}>{t('careers.paths.note')}</Text>
              </Section>
              <Section title={t('careers.study')}>
                {page.where_to_study.length === 0 && <Text style={[styles.small, { color: c.textMuted }]}>{t('careers.study.empty')}</Text>}
                {page.where_to_study.map((p) => (
                  <View key={p.id} style={[styles.path, { backgroundColor: c.backgroundAlt }]}>
                    <Text style={[styles.bold, { color: c.text }]}>{p.institution.short_name ?? p.institution.name} · {p.name}</Text>
                    <Text style={[styles.small, { color: c.text }]}>
                      {t(`careers.study.q.${p.qualification}`)}
                      {p.duration_years ? ` · ${t('careers.study.years', { n: p.duration_years })}` : ''}
                      {p.min_aps !== null ? ` · ${t('careers.study.aps', { n: p.min_aps })}` : ''}
                      {p.aps_maths_lit !== null ? ` · ${t('careers.study.apsMl', { n: p.aps_maths_lit })}` : ''}
                    </Text>
                    {p.requirements.length > 0 && (
                      <Text style={[styles.small, { color: c.text }]}>
                        <Text style={styles.bold}>{t('careers.study.needs')}: </Text>
                        {p.requirements.map((g) => requirementText(g, (n) => t('careers.study.level', { n }), t('careers.study.or'))).join('; ')}
                      </Text>
                    )}
                    <Text style={[styles.small, { color: p.stale ? c.accentText : c.textMuted }]}>
                      {p.stale ? t('careers.study.stale') : t('careers.study.verified', { year: p.requirements_year ?? '', date: shortDate(p.verified_at) })}
                    </Text>
                    {p.source_url && (
                      <Pressable accessibilityRole="link" onPress={() => void Linking.openURL(p.source_url ?? '')}>
                        <Text style={[styles.small, { color: c.accentText, textDecorationLine: 'underline' }]}>{t('careers.study.source')}</Text>
                      </Pressable>
                    )}
                  </View>
                ))}
              </Section>
              {page.sources.length > 0 && (
                <Text style={[styles.small, { color: c.textMuted }]}>
                  {t('careers.source', { source: page.sources.map((s) => s.label).join('; ') + (page.ofo_code ? ` (OFO ${page.ofo_code})` : ''), date: page.checked_at ?? '' })}
                </Text>
              )}
            </>
          )}
        </View>
      )}
    </WorldScreen>
  );
}

const styles = StyleSheet.create({
  h1: { fontFamily: fontFamily.heading, fontSize: 26 },
  h2: { fontFamily: fontFamily.heading, fontSize: 19 },
  body: { fontFamily: fontFamily.body, fontSize: 15 },
  small: { fontFamily: fontFamily.body, fontSize: 13 },
  bold: { fontFamily: fontFamily.bodyBold, fontSize: 15 },
  big: { fontFamily: fontFamily.bodyBold, fontSize: 20 },
  head: { flexDirection: 'row', alignItems: 'center', gap: 12 },
  actions: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  pill: { borderWidth: 1, borderRadius: 999, paddingHorizontal: 16, justifyContent: 'center' },
  section: { gap: 8, padding: 14, borderWidth: 1 },
  chips: { flexDirection: 'row', flexWrap: 'wrap', gap: 6 },
  chip: { fontFamily: fontFamily.bodyBold, fontSize: 13, borderRadius: 999, paddingHorizontal: 10, paddingVertical: 4, overflow: 'hidden' },
  subject: { flexDirection: 'row', alignItems: 'center', gap: 8 },
  path: { gap: 2, borderRadius: 14, padding: 10 },
});
