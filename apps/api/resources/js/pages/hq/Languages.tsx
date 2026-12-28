import { router, usePage } from '@inertiajs/react';
import { useRef, useState } from 'react';
import HqLayout from '../../components/HqLayout';
import { Alert, Button, Card, Select, TextInput } from '../../components/ui';
import { api, messageOf } from '../../lib/api';

interface Lang {
    code: string; name: string; stage: 'off' | 'testing' | 'live'; notes: string | null; checks: Record<string, { by: string; at: string }>; live_at: string | null;
    voice: { source: string; voice: string | null }; samples: string[]; testers: { uuid: string; first_name: string }[]; learners: number;
}
interface Props { languages: Lang[]; checks: Record<string, string>; flags: { uuid: string; language: string; kind: string; text: string; suggestion: string | null; created_at: string }[]; glossary: Record<string, number> }

const STAGE: Record<string, string> = { off: 'bg-slate-100', testing: 'bg-amber-100 text-amber-800', live: 'bg-emerald-100 text-emerald-800' };

/** HQ → Languages (Sprint 24A): a voice language goes live only after a reviewer has ticked every check. */
export default function Languages({ languages, checks, flags, glossary }: Props) {
    const { flash, errors } = usePage<{ flash?: { status?: string }; errors: Record<string, string> }>().props;
    return (
        <HqLayout title="Languages">
            <div className="max-w-6xl space-y-5">
                <p className="max-w-3xl text-sm text-lumora-muted">English and isiZulu are always on. Other languages move Off → Testing → Live. In Testing only the learners you add as testers can choose the language; it goes live only when a reviewer has ticked all four checks. Voices come from HQ → Console (device, Azure or Google); voice questions need a speech service in HQ → Integrations.</p>
                {flash?.status && <Alert tone="success">{flash.status}</Alert>}
                {Object.keys(errors ?? {}).length > 0 && <Alert tone="error">{Object.values(errors).join(' ')}</Alert>}
                {languages.map((l) => <LanguageCard key={l.code} l={l} checks={checks} glossary={glossary[l.code] ?? 0} />)}
                <Flags flags={flags} languages={languages} />
            </div>
        </HqLayout>
    );
}

function LanguageCard({ l, checks, glossary }: { l: Lang; checks: Record<string, string>; glossary: number }) {
    const done = Object.keys(checks).filter((k) => l.checks[k]).length;
    const [tester, setTester] = useState('');
    const [notes, setNotes] = useState(l.notes ?? '');
    return (
        <Card className="space-y-4">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 className="font-display text-2xl font-extrabold">{l.name} <span className={`ml-1 rounded-full px-2 py-0.5 align-middle text-xs font-bold ${STAGE[l.stage]}`}>{l.stage}</span></h2>
                    <p className="text-sm text-lumora-muted">Voice: {l.voice.source}{l.voice.voice ? ` (${l.voice.voice})` : ''} · {glossary} glossary terms · {l.learners} learners chose it{l.live_at ? ` · live since ${l.live_at.slice(0, 10)}` : ''}</p>
                </div>
                <div className="flex flex-wrap items-center gap-2">
                    {l.stage !== 'off' && <Button variant="ghost" onClick={() => router.put(`/hq/languages/${l.code}/stage`, { stage: 'off', notes }, { preserveScroll: true })}>Switch off</Button>}
                    {l.stage === 'off' && <Button onClick={() => router.put(`/hq/languages/${l.code}/stage`, { stage: 'testing', notes }, { preserveScroll: true })}>Start testing</Button>}
                    {l.stage === 'testing' && <Button disabled={done < Object.keys(checks).length} onClick={() => router.put(`/hq/languages/${l.code}/stage`, { stage: 'live', notes }, { preserveScroll: true })}>Go live ({done}/{Object.keys(checks).length})</Button>}
                </div>
            </div>
            {l.stage !== 'off' && (
                <>
                    <div className="grid gap-4 lg:grid-cols-2">
                        <section className="space-y-2">
                            <h3 className="font-bold">QA checklist</h3>
                            {Object.entries(checks).map(([k, label]) => (
                                <label key={k} className="flex items-start gap-2 text-sm">
                                    <input type="checkbox" className="mt-1" checked={!!l.checks[k]} onChange={(e) => router.put(`/hq/languages/${l.code}/check`, { check: k, passed: e.target.checked }, { preserveScroll: true })} />
                                    <span>{label}{l.checks[k] && <span className="block text-xs text-lumora-muted">✓ {l.checks[k].by}, {l.checks[k].at.slice(0, 10)}</span>}</span>
                                </label>
                            ))}
                            <textarea aria-label="Reviewer notes" rows={2} placeholder="Reviewer notes (saved with the next stage change)" className="block w-full rounded-xl border p-2 text-sm" value={notes} onChange={(e) => setNotes(e.target.value)} />
                        </section>
                        <Tests l={l} />
                    </div>
                    <section className="space-y-2">
                        <h3 className="font-bold">Testers {l.stage === 'live' ? '(everyone can choose it now)' : ''}</h3>
                        <div className="flex flex-wrap gap-2">
                            {l.testers.map((t) => <span key={t.uuid} className="inline-flex items-center gap-1 rounded-full bg-lumora-canvas px-3 py-1 text-sm">{t.first_name}<button type="button" aria-label={`Remove ${t.first_name}`} className="font-bold" onClick={() => router.post(`/hq/languages/${l.code}/testers`, { learner: t.uuid, remove: true }, { preserveScroll: true })}>×</button></span>)}
                            {l.testers.length === 0 && <span className="text-sm text-lumora-muted">No testers yet.</span>}
                        </div>
                        <div className="flex max-w-lg gap-2">
                            <TextInput aria-label="Learner ID" placeholder="Learner ID (from HQ → Families)" value={tester} onChange={(e) => setTester(e.target.value.trim())} />
                            <Button disabled={tester.length < 30} onClick={() => router.post(`/hq/languages/${l.code}/testers`, { learner: tester }, { preserveScroll: true, onSuccess: () => setTester('') })}>Add tester</Button>
                        </div>
                    </section>
                </>
            )}
        </Card>
    );
}

/** The three in-page tests: hear samples, try a voice question, see a Lum reply. */
function Tests({ l }: { l: Lang }) {
    const [out, setOut] = useState<Record<string, string>>({});
    const [busy, setBusy] = useState<string | null>(null);
    const [question, setQuestion] = useState('');
    const rec = useRef<MediaRecorder | null>(null);
    const say = (k: string, v: string) => setOut((o) => ({ ...o, [k]: v }));
    const play = async (i: number) => {
        setBusy(`s${i}`);
        try {
            const r = await api<{ data: { source: string; url?: string; text: string } }>('GET', `/hq/languages/${l.code}/sample?i=${i}`);
            if (r.data.url) await new Audio(r.data.url).play();
            else say('sample', 'No server voice for this language yet: set Azure or Google in HQ → Console.');
        } catch (e) { say('sample', messageOf(e)); } finally { setBusy(null); }
    };
    const record = async () => {
        if (rec.current) { rec.current.stop(); return; }
        try {
            const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
            const chunks: Blob[] = [];
            const r = new MediaRecorder(stream, { mimeType: 'audio/webm;codecs=opus' });
            r.ondataavailable = (e) => chunks.push(e.data);
            r.onstop = async () => {
                stream.getTracks().forEach((t) => t.stop());
                rec.current = null;
                setBusy('listen');
                const form = new FormData();
                form.append('audio', new Blob(chunks, { type: 'audio/webm' }), 'q.webm');
                form.append('format', 'webm');
                try { say('listen', (await api<{ data: { text: string } }>('POST', `/hq/languages/${l.code}/listen`, form)).data.text || '(nothing heard)'); } catch (e) { say('listen', messageOf(e)); } finally { setBusy(null); }
            };
            rec.current = r;
            r.start();
            setBusy('recording');
            setTimeout(() => r.state === 'recording' && r.stop(), 8000);
        } catch (e) { say('listen', messageOf(e)); }
    };
    return (
        <section className="space-y-3 text-sm">
            <h3 className="font-bold">Tests</h3>
            <div className="space-y-1">
                <p className="font-semibold">1. Read-aloud samples</p>
                {l.samples.map((s, i) => <p key={i} className="flex items-center gap-2"><button type="button" aria-label={`Play sample ${i + 1}`} disabled={busy !== null} onClick={() => void play(i)} className="rounded-full border px-2">▶</button>{s}</p>)}
                {out.sample && <p className="text-amber-800">{out.sample}</p>}
            </div>
            <div className="space-y-1">
                <p className="font-semibold">2. Voice question</p>
                <Button variant="ghost" onClick={() => void record()} disabled={busy === 'listen'}>{busy === 'recording' ? '■ Stop' : '🎙 Record up to 8 seconds'}</Button>
                {out.listen && <p className="rounded-xl bg-lumora-canvas p-2">“{out.listen}”</p>}
            </div>
            <div className="space-y-1">
                <p className="font-semibold">3. Lum’s reply</p>
                <div className="flex gap-2">
                    <TextInput aria-label="Question for Lum" placeholder="e.g. What is a fraction?" value={question} onChange={(e) => setQuestion(e.target.value)} />
                    <Button disabled={question.length < 3 || busy !== null} onClick={async () => { setBusy('reply'); try { say('reply', (await api<{ data: { reply: string } }>('POST', `/hq/languages/${l.code}/reply`, { question })).data.reply); } catch (e) { say('reply', messageOf(e)); } finally { setBusy(null); } }}>Ask</Button>
                </div>
                {out.reply && <p className="whitespace-pre-line rounded-xl bg-lumora-canvas p-2">{out.reply}</p>}
            </div>
        </section>
    );
}

function Flags({ flags, languages }: { flags: Props['flags']; languages: Lang[] }) {
    const [f, setF] = useState({ language: languages[0]?.code ?? 'st', kind: 'phrase', text: '', suggestion: '' });
    return (
        <Card className="space-y-3">
            <h2 className="font-display text-xl font-extrabold">Reviewer flags</h2>
            <p className="text-sm text-lumora-muted">Flag a wrong word or phrase in a sample, a glossary term, a Lum reply or a screen. Translators work through the open list; screen text exports for them with <code>pnpm --filter @lumora/i18n catalogue export &lt;code&gt;</code>.</p>
            <div className="grid gap-2 sm:grid-cols-[8rem_8rem_1fr_1fr_auto] sm:items-end">
                <Select aria-label="Language" value={f.language} onChange={(e) => setF({ ...f, language: e.target.value })}>{languages.map((l) => <option key={l.code} value={l.code}>{l.name}</option>)}<option value="zu">isiZulu</option></Select>
                <Select aria-label="Kind" value={f.kind} onChange={(e) => setF({ ...f, kind: e.target.value })}>{['phrase', 'glossary', 'lum', 'screen'].map((k) => <option key={k}>{k}</option>)}</Select>
                <TextInput aria-label="What is wrong" placeholder="What is wrong" value={f.text} onChange={(e) => setF({ ...f, text: e.target.value })} />
                <TextInput aria-label="Better wording" placeholder="Better wording (optional)" value={f.suggestion} onChange={(e) => setF({ ...f, suggestion: e.target.value })} />
                <Button disabled={f.text.length < 2} onClick={() => router.post('/hq/languages/flags', f, { preserveScroll: true, onSuccess: () => setF({ ...f, text: '', suggestion: '' }) })}>Flag</Button>
            </div>
            <ul className="divide-y divide-lumora-line text-sm">
                {flags.map((x) => (
                    <li key={x.uuid} className="flex items-start justify-between gap-3 py-2">
                        <span><b>{x.language}</b> · {x.kind}: {x.text}{x.suggestion ? ` → “${x.suggestion}”` : ''}</span>
                        <button type="button" className="font-bold underline" onClick={() => router.put(`/hq/languages/flags/${x.uuid}`, {}, { preserveScroll: true })}>Resolved</button>
                    </li>
                ))}
                {flags.length === 0 && <li className="py-2 text-lumora-muted">No open flags.</li>}
            </ul>
        </Card>
    );
}
