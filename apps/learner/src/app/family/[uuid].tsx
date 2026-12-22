import { Redirect, router, useLocalSearchParams } from 'expo-router';
import { useCallback, useEffect, useState } from 'react';
import { Alert, Linking, Text, View } from 'react-native';
import { AvatarBadge } from '@/components/avatar';
import { ContactField, contactValue, type ContactMethod } from '@/components/contact-field';
import { Card, GrownUpScreen, Row, Toggle } from '@/components/grown-up-ui';
import { Button, CodeBoxes, Field, Input, Notice } from '@/components/ui';
import { messageOf, request, type Learner, type LearnerPlan, type PlacementResult, ApiError, MASTERY_LABEL, type CalendarView, type LumMessage, type MasteryView } from '@/lib/api';
import { ChildLessonsCard } from '@/components/help-now';
import { ChildPlacementsCard } from '@/components/placements';
import { GoalPicker } from '@/components/learning-calendar';
import { NotificationSettings } from '@/components/notification-settings';
import { ChildOverview } from '@/components/parent-dashboard';
import { ParentCareersCard } from '@/components/careers';
import { ParentPortfolioCard } from '@/components/portfolio';
import { SchoolLinkCard } from '@/components/school-link';
import { ParentStrengthCard, SparkCards } from '@/components/strength-map';
import { gatePassedRecently } from '@/session/gate-pass';
import { useSession } from '@/session/session';
import { fontFamily } from '@/theme/world';
import { tr } from '@/i18n/tr';

interface Purpose { purpose: string; required: boolean; granted: boolean; title: string; body: string; changed_at: string | null }
interface HistoryEntry { purpose: string; granted: boolean; recorded_at: string; source: string }
interface ExportEntry { id: number; status: string; requested_at: string }

const when = (iso: string) => new Date(iso).toLocaleString('en-ZA', { dateStyle: 'medium', timeStyle: 'short' });

/**
 * One child, in the app (same features as the parent portal, Sprint 2D):
 * Consent & privacy with history, data download, profile, own login (13+),
 * and closing the profile.
 */
export default function ChildSettings() {
  const { uuid } = useLocalSearchParams<{ uuid: string }>();
  const { guardianToken, refresh } = useSession();
  const [allowed] = useState(() => gatePassedRecently());
  const [learner, setLearner] = useState<Learner | null>(null);
  const [purposes, setPurposes] = useState<Purpose[]>([]);
  const [history, setHistory] = useState<HistoryEntry[]>([]);
  const [exports, setExports] = useState<ExportEntry[]>([]);
  const [name, setName] = useState('');
  const [confirmName, setConfirmName] = useState('');
  const [notice, setNotice] = useState<{ tone: 'success' | 'error'; text: string } | null>(null);
  const base = `/learners/${uuid}`;
  const call = useCallback(<T,>(method: 'GET' | 'POST' | 'PATCH' | 'DELETE', path: string, body?: unknown) => request<T>(method, path, body, guardianToken), [guardianToken]);

  const load = useCallback(async () => {
    try {
      const [l, c, h, x] = await Promise.all([
        call<{ data: Learner }>('GET', base),
        call<{ purposes: Purpose[] }>('GET', `${base}/consents`),
        call<{ data: HistoryEntry[] }>('GET', `${base}/consents/history`),
        call<{ data: ExportEntry[] }>('GET', `${base}/data-exports`),
      ]);
      setLearner(l.data);
      setName(l.data.display_name);
      setPurposes(c.purposes);
      setHistory(h.data);
      setExports(x.data);
    } catch (e) {
      setNotice({ tone: 'error', text: messageOf(e) });
    }
  }, [base, call]);
  useEffect(() => { void load(); }, [load]);

  if (!allowed) return <Redirect href="/who" />;
  if (!learner) return <GrownUpScreen title={tr('ui.loading')}>{notice && <Notice tone="error">{notice.text}</Notice>}</GrownUpScreen>;

  async function run(action: () => Promise<unknown>, success?: string) {
    setNotice(null);
    try {
      await action();
      await load();
      if (success) setNotice({ tone: 'success', text: success });
    } catch (e) {
      setNotice({ tone: 'error', text: messageOf(e) });
    }
  }

  const change = (p: Purpose, granted: boolean) => {
    const go = () => void run(() => call('POST', `${base}/consents`, { purpose: p.purpose, granted }), granted ? tr('ui.consent-given') : tr('ui.consent-withdrawn'));
    if (granted) return go();
    Alert.alert(`Turn off “${p.title}”?`, tr('ui.you-can-turn-it-back-on'), [{ text: tr('common.cancel'), style: 'cancel' }, { text: tr('ui.turn-off'), style: 'destructive', onPress: go }]);
  };

  return (
    <GrownUpScreen title={learner.display_name} sub={`${tr('ui.age', { age: learner.age })}${learner.grade ? ` · ${learner.grade.name}` : ''} · ${learner.world.band}`}>
      <View style={{ alignItems: 'flex-start' }}><AvatarBadge choice={learner.avatar} world={learner.world.key} size={72} /></View>
      {notice && <Notice tone={notice.tone}>{notice.text}</Notice>}

      <ChildOverview learnerUuid={learner.uuid} name={learner.first_name} token={guardianToken} />
      <SparkCards learnerUuid={learner.uuid} name={learner.first_name} token={guardianToken} />
      <ParentStrengthCard learnerUuid={learner.uuid} name={learner.first_name} token={guardianToken} />
      <ParentCareersCard learnerUuid={learner.uuid} name={learner.first_name} token={guardianToken} />
      <ParentPortfolioCard learnerUuid={learner.uuid} name={learner.first_name} token={guardianToken} />
      <SchoolLinkCard learnerUuid={learner.uuid} name={learner.first_name} token={guardianToken} />
      <LearningCard learner={learner} token={guardianToken} />
      <ChildLessonsCard learner={learner} token={guardianToken} />
      <ChildPlacementsCard learner={learner} token={guardianToken} />

      <Card title={tr('ui.consent-privacy')} body={tr('ui.what-lumora-may-do-for-this')}>
        {purposes.map((p) => (
          <Row key={p.purpose} label={p.title} detail={p.required ? `${p.body} (required)` : p.body}
            right={<Toggle label={p.title} value={p.granted} disabled={p.required} onChange={(v) => change(p, v)} />} />
        ))}
      </Card>

      <Card title={tr('ui.consent-history')}>
        {history.length === 0 && <Text style={{ fontFamily: fontFamily.body, color: '#647084' }}>{tr('ui.no-changes-yet')}</Text>}
        {history.slice(0, 20).map((h, i) => <Row key={i} label={`${h.granted ? 'Given' : tr('ui.withdrawn')}: ${purposes.find((p) => p.purpose === h.purpose)?.title ?? h.purpose}`} detail={when(h.recorded_at)} />)}
      </Card>

      <Card title={tr('ui.download-this-childs-data')} body={tr('ui.a-readable-pdf-and-a-json')}>
        {exports.map((x) => (
          <Row key={x.id} label={`Requested ${when(x.requested_at)}`} detail={x.status === 'ready' ? 'Ready' : x.status === 'expired' ? tr('ui.expired') : tr('ui.preparing')}
            right={x.status === 'ready' ? <Button variant="link" label={tr('ui.open-pdf')} onPress={() => void call<{ url: string }>('POST', `${base}/data-exports/${x.id}/link`, { format: 'pdf' }).then((r) => Linking.openURL(r.url)).catch((e) => setNotice({ tone: 'error', text: messageOf(e) }))} /> : undefined} />
        ))}
        <Button variant="ghost" label={tr('ui.prepare-a-download')} onPress={() => void run(() => call('POST', `${base}/data-exports`), tr('ui.we-are-preparing-the-download-check'))} />
      </Card>

      <Card title={tr('ui.profile')}>
        <Field label={tr('ui.name-shown-in-lumora')}><Input value={name} onChangeText={setName} maxLength={40} /></Field>
        <Button variant="dark" label={tr('ui.save')} onPress={() => void run(() => call('PATCH', base, { display_name: name }).then(refresh), tr('ui.saved'))} />
      </Card>

      {(learner.can_have_own_login || learner.has_own_login) && <OwnLogin learner={learner} base={base} call={call} onChanged={() => void load()} />}

      <Card title={tr('ui.close-profile')} body={tr('ui.closing-hides-the-profile-at-once')}>
        <Field label={tr('ui.type-name-to-confirm', { name: learner.first_name })}><Input value={confirmName} onChangeText={setConfirmName} autoCapitalize="words" /></Field>
        <Button variant="ghost" label={tr('ui.close-profile-of', { name: learner.first_name })} disabled={confirmName.trim() !== learner.first_name}
          onPress={() => void call('DELETE', base, { confirm_name: confirmName.trim() }).then(refresh).then(() => router.replace('/grown-ups')).catch((e) => setNotice({ tone: 'error', text: messageOf(e) }))} />
      </Card>
      <Button variant="ghost" label={tr('common.back')} onPress={() => router.back()} />
    </GrownUpScreen>
  );
}

/** A teen (13+) gets their own sign-in: a code to the teen's phone or email confirms it. */
function OwnLogin({ learner, base, call, onChanged }: { learner: Learner; base: string; call: <T>(m: 'GET' | 'POST' | 'PATCH' | 'DELETE', p: string, b?: unknown) => Promise<T>; onChanged: () => void }) {
  const [method, setMethod] = useState<ContactMethod>('phone');
  const [value, setValue] = useState('');
  const [error, setError] = useState<string>();
  const [challenge, setChallenge] = useState<{ challenge_id: string; destination_masked: string } | null>(null);
  const [code, setCode] = useState('');

  const confirm = (value: string) => {
    if (!challenge) return;
    setError(undefined);
    void call('POST', `${base}/login/confirm`, { challenge_id: challenge.challenge_id, code: value })
      .then(() => { setChallenge(null); setCode(''); onChanged(); })
      .catch((e) => { setCode(''); setError(messageOf(e)); });
  };

  if (learner.has_own_login) {
    return (
      <Card title={tr('ui.own-login')} body={`${learner.first_name} signs in with their own number or email.`}>
        <Button variant="ghost" label={tr('ui.remove-own-login')} onPress={() => void call('DELETE', `${base}/login`).then(onChanged)} />
      </Card>
    );
  }
  if (challenge) {
    return (
      <Card title={tr('ui.own-login')} body={`Ask ${learner.first_name} for the code sent to ${challenge.destination_masked}.`}>
        <CodeBoxes value={code} onChange={setCode} label={tr('ui.code')} onComplete={(v) => confirm(v)} invalid={!!error} />
        {error && <Notice tone="error">{error}</Notice>}
        <Button label={tr('ui.confirm')} disabled={code.length < 6} onPress={() => confirm(code)} />
        <Button variant="link" label={tr('common.back')} onPress={() => { setChallenge(null); setCode(''); }} />
      </Card>
    );
  }
  return (
    <Card title={tr('ui.own-login-13')} body={`Let ${learner.first_name} sign in on their own phone. They will get a code to confirm.`}>
      <ContactField method={method} onMethod={setMethod} value={value} onChange={setValue} error={error} />
      <Button variant="dark" label={tr('ui.send-code')} onPress={() => {
        const c = contactValue(method, value);
        if (!c.value) return setError(c.error);
        void call<{ challenge_id: string; destination_masked: string }>('POST', `${base}/login`, { destination: c.value })
          .then(setChallenge)
          .catch((e) => setError(messageOf(e)));
      }} />
    </Card>
  );
}

/** The child's learning plan and placement results for the parent (Sprint 3D), same as the website's Learning tab. */
function LearningCard({ learner, token }: { learner: Learner; token: string | null }) {
  const [plan, setPlan] = useState<LearnerPlan | null>(null);
  const [results, setResults] = useState<PlacementResult[]>([]);
  const [why, setWhy] = useState<string | null>(null);
  const [mastery, setMastery] = useState<MasteryView | null>(null);
  const [tests, setTests] = useState<{ results: { topic: string; kind: string; score: number }[]; tests_included?: boolean } | null>(null);

  useEffect(() => {
    Promise.all([
      request<{ data: LearnerPlan }>('GET', `/learners/${learner.uuid}/plan`, undefined, token),
      request<{ data: PlacementResult[] }>('GET', `/learners/${learner.uuid}/placements/results`, undefined, token),
      request<{ data: NonNullable<typeof tests> }>('GET', `/learners/${learner.uuid}/assessments`, undefined, token),
      request<{ data: MasteryView }>('GET', `/learners/${learner.uuid}/mastery`, undefined, token),
    ]).then(([p, r, t, m]) => { setPlan(p.data); setResults(r.data); setTests(t.data); setMastery(m.data); }).catch(() => undefined);
  }, [learner.uuid, token]);

  if (!learner.onboarded) return <Card title={tr('ui.learning')} body={`${learner.first_name} hasn’t finished getting started. Open their world to choose a grade, languages and goals.`} />;
  if (!plan || !plan.available) return <Card title={tr('ui.learning')} body={plan ? tr('ui.children-under-grade-r-play-and') : tr('ui.loading')} />;

  return (
    <Card title={`Learning plan · Term ${plan.term}`}>
      {tests?.tests_included === false && (
        <Text style={styles.result}>{tr('ui.full-topic-tests-and-lum-ai')}. {tr('ui.premium-explainer', { name: learner.first_name })}</Text>
      )}
      <DailyTarget learner={learner} token={token} />
      <ParentWeek learner={learner} token={token} />
      <LumChats learner={learner} token={token} />
      <NotificationSettings token={token} learnerUuid={learner.uuid} title={tr('ui.reminders-for', { name: learner.first_name })} />
      {mastery && (
        <Text style={styles.result}>
          Mastery: {(['mastered', 'confident', 'practising'] as const).map((l) => `${mastery.topics.filter((t) => t.level === l).length} ${MASTERY_LABEL[l].toLowerCase()}`).join(' · ')}
          {mastery.week.limit !== null ? ` · coaching this week ${mastery.week.used} of ${mastery.week.limit}` : ''}
        </Text>
      )}
      {mastery?.history?.slice(0, 5).map((h, i) => <Text key={`h${i}`} style={styles.item}>{h.title} → {MASTERY_LABEL[h.to]} · {h.reason}</Text>)}
      {tests?.results.slice(0, 5).map((t, i) => <Text key={i} style={styles.item}>{t.topic} · {t.kind} · {Math.round(t.score)}%</Text>)}
      {results.map((r) => (
        <Text key={r.subject.code} style={styles.result}>
          {r.strengthen.length === 0 ? `${r.subject.name}: ready for this term’s work.` : `We found ${r.strengthen.length} topic${r.strengthen.length === 1 ? '' : 's'} to strengthen in ${r.subject.name}: ${r.strengthen.map((s) => s.title).join(', ')}.`}
        </Text>
      ))}
      {plan.subjects.map((s) => (
        <View key={s.code} style={{ gap: 4, marginTop: 8 }}>
          <Text style={styles.subject}>{s.name} · {s.done} of {s.total} done</Text>
          {s.items.map((i) => (
            <View key={i.topic}>
              <Text style={styles.item}>{i.status === 'done' ? '✓' : '○'} {i.title}{i.kind === 'catch_up' ? ` · Catch-up (${i.grade})` : ''}</Text>
              {i.kind === 'catch_up' && (
                <Text accessibilityRole="button" onPress={() => setWhy(why === i.topic ? null : i.topic)} style={styles.why}>
                  {why === i.topic ? `${i.reason}. The placement check showed this earlier topic needs another look first.` : tr('strengths.why')}
                </Text>
              )}
            </View>
          ))}
        </View>
      ))}
    </Card>
  );
}

/** A younger child's Lumi chats (Sprint 5C): visible to parents until 14, then private. */
function LumChats({ learner, token }: { learner: Learner; token: string | null }) {
  const [chats, setChats] = useState<{ uuid: string; topic: string | null; first: string | null; flagged: boolean }[] | null>(null);
  const [privateNow, setPrivate] = useState<{ messages_this_week: number; safety_alerts: number } | null>(null);
  const [open, setOpen] = useState<{ uuid: string; messages: LumMessage[] } | null>(null);
  useEffect(() => {
    request<{ data: NonNullable<typeof chats>; meta: { private: boolean; messages_this_week?: number; safety_alerts?: number } }>('GET', `/learners/${learner.uuid}/lum/conversations`, undefined, token)
      .then((r) => (r.meta.private ? setPrivate({ messages_this_week: r.meta.messages_this_week ?? 0, safety_alerts: r.meta.safety_alerts ?? 0 }) : setChats(r.data)))
      .catch((e) => { if (e instanceof ApiError && e.status === 403) setPrivate({ messages_this_week: 0, safety_alerts: 0 }); });
  }, [learner.uuid, token]);
  if (privateNow) return (
    <Text style={[styles.item, { marginBottom: 8 }]}>
      Lum AI: {tr('ui.questions-this-week', { n: privateNow.messages_this_week })}{privateNow.safety_alerts > 0 ? ` · ${tr('ui.safety-alerts-30-days', { n: privateNow.safety_alerts })}` : '.'} From 14, {learner.first_name}’s Lumi chats are private; you are still told if something suggests they may need support.
    </Text>
  );
  if (!chats) return null;
  return (
    <View style={{ gap: 4, marginBottom: 8 }}>
      <Text style={styles.subject}>{tr('ui.lum-ai-chats')}</Text>
      {chats.length === 0 && <Text style={styles.item}>{learner.first_name} hasn’t asked Lumi anything yet.</Text>}
      {chats.slice(0, 8).map((c) => (
        <View key={c.uuid}>
          <Text accessibilityRole="button" style={styles.item} onPress={() => (open?.uuid === c.uuid ? setOpen(null) : void request<{ data: { messages: LumMessage[] } }>('GET', `/learners/${learner.uuid}/lum/conversations/${c.uuid}`, undefined, token).then((r) => setOpen({ uuid: c.uuid, messages: r.data.messages })))}>
            {c.flagged ? '⚑ ' : '› '}{c.first ?? tr('ui.photo-question')}{c.topic ? ` · ${c.topic}` : ''}
          </Text>
          {open?.uuid === c.uuid && open.messages.map((m) => <Text key={m.uuid} style={[styles.why, { textDecorationLine: 'none' }]}>{m.role === 'lumi' ? 'Lumi' : learner.first_name}: {m.text}</Text>)}
        </View>
      ))}
    </View>
  );
}

/** Learning days this week and the weekly goal (Sprint 5B). */
function ParentWeek({ learner, token }: { learner: Learner; token: string | null }) {
  const [data, setData] = useState<CalendarView | null>(null);
  useEffect(() => {
    request<{ data: CalendarView }>('GET', `/learners/${learner.uuid}/calendar`, undefined, token).then((r) => setData(r.data)).catch(() => undefined);
  }, [learner.uuid, token]);
  if (!data) return null;
  return (
    <View style={{ gap: 6, marginBottom: 8 }}>
      <Text style={styles.subject}>{tr('ui.learning-days')}</Text>
      <Text style={styles.item}>{learner.first_name} learned on {data.week.days.length} of a goal of {data.week.goal} days this week, and {data.days.length} days this month. No streaks; a missed day costs nothing.</Text>
      <GoalPicker learnerUuid={learner.uuid} goal={data.week.goal} token={token} onSaved={(wk) => setData({ ...data, week: wk })} />
    </View>
  );
}

/** Topics offered on the child's home each day (Sprint 5A). */
function DailyTarget({ learner, token }: { learner: Learner; token: string | null }) {
  const [value, setValue] = useState<number | null>(null);
  useEffect(() => {
    request<{ data: { daily_target: number } }>('GET', `/learners/${learner.uuid}/home`, undefined, token).then((r) => setValue(r.data.daily_target)).catch(() => undefined);
  }, [learner.uuid, token]);
  if (value === null) return null;
  const pick = (n: number) => { setValue(n); void request('PUT', `/learners/${learner.uuid}/home`, { daily_target: n }, token).catch(() => undefined); };
  return (
    <View style={{ gap: 6, marginBottom: 8 }}>
      <Text style={styles.subject}>{tr('ui.topics-a-day')}</Text>
      <View style={{ flexDirection: 'row', gap: 6 }} accessibilityRole="radiogroup">
        {[1, 2, 3, 4, 5, 6].map((n) => (
          <Text key={n} accessibilityRole="radio" accessibilityState={{ checked: value === n }} onPress={() => pick(n)}
            style={{ fontFamily: fontFamily.headingBold, fontSize: 15, minWidth: 40, textAlign: 'center', paddingVertical: 10, borderRadius: 12, overflow: 'hidden', backgroundColor: value === n ? '#17202D' : '#F5F7FA', color: value === n ? '#FFFFFF' : '#17202D' }}>{n}</Text>
        ))}
      </View>
    </View>
  );
}

const styles = {
  result: { fontFamily: fontFamily.bodyBold, fontSize: 15, color: '#17202D', marginBottom: 6 },
  subject: { fontFamily: fontFamily.headingBold, fontSize: 16, color: '#17202D' },
  item: { fontFamily: fontFamily.body, fontSize: 15, color: '#17202D' },
  why: { fontFamily: fontFamily.bodyBold, fontSize: 13, color: '#5B6472', textDecorationLine: 'underline' as const, marginLeft: 18 },
};
