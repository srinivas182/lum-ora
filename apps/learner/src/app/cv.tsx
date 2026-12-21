import { File, Paths } from 'expo-file-system';
import { router } from 'expo-router';
import * as Sharing from 'expo-sharing';
import { useEffect, useState } from 'react';
import { Pressable, Share, StyleSheet, Switch, Text, TextInput, View } from 'react-native';
import { WorldScreen } from '@/components/ui';
import { useT } from '@/i18n/use-t';
import { API_URL, messageOf, request, type CvDocument, type CvEditable, type CvLink, type CvView } from '@/lib/api';
import { useSession } from '@/session/session';
import { fontFamily, useWorld } from '@/theme/world';

/**
 * The digital CV (Sprint 16A), the same as the website: the learner's own
 * words and section choices, a preview, the PDF (downloaded with the
 * learner's token and opened in the share sheet) and expiring share links.
 */
export default function CvScreen() {
  const t = useT();
  const tk = (key: string) => t(key as Parameters<typeof t>[0]);
  const { world } = useWorld();
  const c = world.colors;
  const { learner, learnerToken, guardianToken } = useSession();
  const token = learnerToken ?? guardianToken;
  const base = learner ? `/learners/${learner.uuid}` : null;
  const [view, setView] = useState<CvView | null>(null);
  const [form, setForm] = useState<CvEditable | null>(null);
  const [days, setDays] = useState(30);
  const [note, setNote] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    if (base) request<{ data: CvView }>('GET', `${base}/cv`, undefined, token).then((r) => { setView(r.data); setForm(r.data.cv); }).catch((e) => setNote(messageOf(e)));
  }, [base, token]);

  const save = async () => {
    if (!base || !form || !view) return;
    setBusy(true);
    setNote(null);
    try {
      const r = await request<{ data: { cv: CvEditable; document: CvDocument } }>('PUT', `${base}/cv`, form, token);
      setView({ ...view, cv: r.data.cv, document: r.data.document });
      setNote(t('cv.saved'));
    } catch (e) {
      setNote(messageOf(e));
    } finally {
      setBusy(false);
    }
  };
  const download = async () => {
    if (!base || !token) return;
    setBusy(true);
    try {
      const file = await File.createDownloadTask(`${API_URL}/api/v1${base}/cv/pdf`, new File(Paths.cache, 'lumora-cv.pdf'), {
        headers: { Authorization: `Bearer ${token}`, Accept: 'application/pdf', 'X-Lumora-Client': 'app' },
      }).downloadAsync();
      if (file && (await Sharing.isAvailableAsync())) await Sharing.shareAsync(file.uri, { mimeType: 'application/pdf', UTI: 'com.adobe.pdf' });
    } catch (e) {
      setNote(messageOf(e));
    } finally {
      setBusy(false);
    }
  };
  const makeLink = async () => {
    if (!base || !view) return;
    try {
      const r = await request<{ data: { url: string; link: CvLink } }>('POST', `${base}/cv/links`, { days }, token);
      setView({ ...view, links: [r.data.link, ...view.links] });
      await Share.share({ message: r.data.url, url: r.data.url });
    } catch (e) {
      setNote(messageOf(e));
    }
  };
  const turnOff = async (id: number) => {
    if (!base || !view) return;
    const r = await request<{ data: { links: CvLink[] } }>('DELETE', `${base}/cv/links/${id}`, undefined, token);
    setView({ ...view, links: r.data.links });
  };

  const box = { backgroundColor: c.surface, borderColor: c.border, borderRadius: world.radius.lg };
  const edit = !!view?.can_edit;
  const field = (label: string, value: string | null, onChange: (v: string) => void, opts: { max: number; multiline?: boolean; help?: string; placeholder?: string; email?: boolean }) => (
    <View style={{ gap: 4 }}>
      <Text style={[styles.bold, { color: c.text }]}>{label}</Text>
      <TextInput editable={edit} value={value ?? ''} onChangeText={onChange} maxLength={opts.max} multiline={opts.multiline} placeholder={opts.placeholder} placeholderTextColor={c.textMuted}
        keyboardType={opts.email ? 'email-address' : 'default'} autoCapitalize={opts.email ? 'none' : 'sentences'} accessibilityLabel={label}
        style={[styles.input, { borderColor: c.border, color: c.text, minHeight: opts.multiline ? 90 : undefined }]} />
      {opts.help && <Text style={[styles.small, { color: c.textMuted }]}>{opts.help}</Text>}
    </View>
  );
  const button = (label: string, onPress: () => void, primary = true) => (
    <Pressable accessibilityRole="button" disabled={busy} onPress={onPress} style={[styles.button, { backgroundColor: primary ? c.primary : c.accentSoft, minHeight: world.touchTarget, opacity: busy ? 0.5 : 1 }]}>
      <Text style={[styles.bold, { color: primary ? c.onPrimary : c.text }]}>{label}</Text>
    </Pressable>
  );
  const doc = view?.document;

  return (
    <WorldScreen>
      <Pressable accessibilityRole="link" onPress={() => (router.canGoBack() ? router.back() : router.replace('/explore'))} style={{ minHeight: 40, justifyContent: 'center' }}>
        <Text style={[styles.bold, { color: c.accentText }]}>← {t('careers.all')}</Text>
      </Pressable>
      <Text style={[styles.h1, { color: c.text }]} accessibilityRole="header">{t('cv.title')}</Text>
      <Text style={[styles.body, { color: c.text }]}>{t('cv.intro')}</Text>
      <Text style={[styles.small, { color: c.textMuted }]}>{t('cv.private')}</Text>
      {view && form && doc && (
        <View style={{ gap: 12 }}>
          {!edit && <Text style={[styles.bold, styles.note, { backgroundColor: c.accentSoft, color: c.text }]}>{t('cv.readOnly', { name: learner?.first_name ?? '' })}</Text>}
          <View style={[styles.section, box]}>
            {field(t('cv.name'), form.display_name, (v) => setForm({ ...form, display_name: v || null }), { max: 120, help: t('cv.nameHelp'), placeholder: learner?.first_name })}
            {field(t('cv.headline'), form.headline, (v) => setForm({ ...form, headline: v || null }), { max: 140, placeholder: t('cv.headlinePh') })}
            {field(t('cv.about'), form.about, (v) => setForm({ ...form, about: v || null }), { max: 800, multiline: true })}
            {view.contact_allowed && field(t('cv.contact'), form.contact_email, (v) => setForm({ ...form, contact_email: v || null }), { max: 191, help: t('cv.contactHelp'), email: true })}
          </View>
          <View style={[styles.section, box]}>
            <Text style={[styles.h2, { color: c.text }]}>{t('cv.activities')}</Text>
            {form.activities.map((a, i) => (
              <View key={i} style={[styles.note, { backgroundColor: c.backgroundAlt, gap: 6 }]}>
                {(['title', 'where', 'year', 'detail'] as const).map((k) => (
                  <TextInput key={k} editable={edit} value={a[k] ?? ''} placeholder={tk(`cv.${k === 'title' ? 'activity' : k}`)} placeholderTextColor={c.textMuted} accessibilityLabel={tk(`cv.${k === 'title' ? 'activity' : k}`)}
                    maxLength={k === 'detail' ? 300 : k === 'year' ? 20 : 120} onChangeText={(v) => setForm({ ...form, activities: form.activities.map((x, j) => (j === i ? { ...x, [k]: k === 'title' ? v : v || null } : x)) })}
                    style={[styles.input, { borderColor: c.border, color: c.text }]} />
                ))}
                {edit && <Pressable accessibilityRole="button" onPress={() => setForm({ ...form, activities: form.activities.filter((_, j) => j !== i) })}><Text style={[styles.small, { color: c.accentText }]}>{t('cv.remove')}</Text></Pressable>}
              </View>
            ))}
            {edit && form.activities.length < 10 && button(`+ ${t('cv.addActivity')}`, () => setForm({ ...form, activities: [...form.activities, { title: '', where: null, year: null, detail: null }] }), false)}
          </View>
          <View style={[styles.section, box]}>
            <Text style={[styles.h2, { color: c.text }]}>{t('cv.show')}</Text>
            {view.sections.map((s) => (
              <View key={s} style={styles.row}>
                <Text style={[styles.body, { color: c.text, flex: 1 }]}>{tk(`cv.s.${s}`)}</Text>
                <Switch disabled={!edit} value={form.sections[s]} onValueChange={(v) => setForm({ ...form, sections: { ...form.sections, [s]: v } })} accessibilityLabel={tk(`cv.s.${s}`)} />
              </View>
            ))}
          </View>
          {edit && button(t('cv.save'), () => void save())}
          {button(`⬇ ${t('cv.download')}`, () => void download(), false)}
          {note && <Text accessibilityLiveRegion="polite" style={[styles.bold, { color: c.text }]}>{note}</Text>}

          <View style={[styles.section, { backgroundColor: '#FFFFFF', borderColor: c.border, borderRadius: world.radius.lg }]} accessibilityLabel={t('cv.preview')}>
            <Text style={[styles.small, { color: '#8A93A3' }]}>{t('cv.preview').toUpperCase()}</Text>
            <Text style={[styles.h1, { color: '#1E2430' }]}>{doc.name}</Text>
            {!!doc.headline && <Text style={[styles.bold, { color: '#A0521A' }]}>{doc.headline}</Text>}
            <Text style={[styles.small, { color: '#5B6575' }]}>{[doc.grade, doc.school, doc.contact_email].filter(Boolean).join(' · ')}</Text>
            {!!doc.about && <Text style={[styles.body, { color: '#1E2430' }]}>{doc.about}</Text>}
            {doc.strengths.length > 0 && <Text style={[styles.small, { color: '#1E2430' }]}><Text style={styles.bold}>{tk('cv.s.strengths')}: </Text>{doc.strengths.join(' · ')}</Text>}
            {doc.subjects.length > 0 && <Text style={[styles.small, { color: '#1E2430' }]}><Text style={styles.bold}>{tk('cv.s.subjects')}: </Text>{doc.subjects.map((s) => (s.mark !== null ? `${s.name} ${s.mark}%` : s.name)).join(' · ')}</Text>}
            {doc.projects.length > 0 && <Text style={[styles.small, { color: '#1E2430' }]}><Text style={styles.bold}>{tk('cv.s.projects')}: </Text>{doc.projects.map((p) => p.title).join(' · ')}</Text>}
            {doc.activities.length > 0 && <Text style={[styles.small, { color: '#1E2430' }]}><Text style={styles.bold}>{t('cv.activities')}: </Text>{doc.activities.map((a) => a.title).join(' · ')}</Text>}
            {doc.badges.length > 0 && <Text style={[styles.small, { color: '#1E2430' }]}><Text style={styles.bold}>{tk('cv.s.badges')}: </Text>{doc.badges.join(' · ')}</Text>}
            {doc.careers.length > 0 && <Text style={[styles.small, { color: '#1E2430' }]}><Text style={styles.bold}>{tk('cv.s.careers')}: </Text>{doc.careers.join(' · ')}</Text>}
          </View>

          {edit && (
            <View style={[styles.section, box]}>
              <Text style={[styles.h2, { color: c.text }]}>{t('cv.share')}</Text>
              <Text style={[styles.small, { color: c.textMuted }]}>{t('cv.shareHelp')}</Text>
              <View style={styles.wrap}>
                {view.link_days.map((d) => (
                  <Pressable key={d} accessibilityRole="button" accessibilityState={{ selected: days === d }} onPress={() => setDays(d)}
                    style={[styles.chip, { borderColor: days === d ? c.primary : c.border, backgroundColor: days === d ? c.accentSoft : c.surface }]}>
                    <Text style={[styles.small, { color: c.text }]}>{t('cv.days', { n: d })}</Text>
                  </Pressable>
                ))}
              </View>
              {button(t('cv.makeLink'), () => void makeLink())}
              {view.links.map((l) => (
                <View key={l.id} style={[styles.row, { justifyContent: 'space-between' }]}>
                  <Text style={[styles.small, { color: c.text, flex: 1 }]}>…/cv/{l.hint}… · {l.active ? t('cv.linkActive', { date: l.expires_at, n: l.views }) : t('cv.linkOff')}</Text>
                  {l.active && <Pressable accessibilityRole="button" onPress={() => void turnOff(l.id)}><Text style={[styles.small, { color: c.accentText }]}>{t('cv.turnOff')}</Text></Pressable>}
                </View>
              ))}
            </View>
          )}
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
  section: { borderWidth: 1, padding: 12, gap: 10 },
  note: { borderRadius: 12, padding: 10 },
  input: { borderWidth: 1, borderRadius: 12, padding: 10, fontFamily: fontFamily.body, fontSize: 15 },
  row: { flexDirection: 'row', alignItems: 'center', gap: 8 },
  wrap: { flexDirection: 'row', flexWrap: 'wrap', gap: 6 },
  chip: { borderWidth: 1, borderRadius: 999, paddingHorizontal: 12, paddingVertical: 6 },
  button: { borderRadius: 16, alignItems: 'center', justifyContent: 'center', paddingHorizontal: 16 },
});
