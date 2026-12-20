import { router } from '@inertiajs/react';
import React, { useState } from 'react';
import HqLayout from '../../components/HqLayout';
import { Button, Card, Field, Select, TextInput } from '../../components/ui';

type Text = { en: string; zu: string };
interface Badge { id?: number; key: string; icon: string; sort: number; active: boolean; source?: string; rule: { event: string; count: number } | null; avatar_item_key: string | null; learners?: number; title: Text; about: Text }
interface Props { canEdit: boolean; events: string[]; fixedEvents: string[]; items: { key: string; name: string }[]; badges: Badge[] }

const EVENT_LABEL: Record<string, string> = {
    session_done: 'Coaching session finished',
    term_complete: 'Every topic of a subject mastered for a term',
    topic_mastered: 'Topics mastered',
    challenge_passed: 'Workbench challenges passed',
    lab_passed: 'Labs passed',
    make_passed: 'Make & show passed',
    level_complete: 'Levels finished',
    skill_complete: 'Skills finished',
    skills_tried: 'Different skills with a pass',
};

/** HQ → Badges (Sprint 10C): wording, rule, avatar item unlocked. No points, no streaks: each badge marks a real step. */
export default function Badges({ canEdit, events, fixedEvents, items, badges }: Props) {
    const [adding, setAdding] = useState(false);
    return (
        <HqLayout title="Badges">
            <div className="max-w-5xl space-y-6">
                <p className="text-lumora-muted">
                    Each badge marks a real step in learning or making, and can unlock an avatar item. Wording is a working draft until Lumora signs it off.
                    Rules count the learner's own progress; learners who already meet a new rule receive it at their next step.
                </p>
                {canEdit && !adding && <Button onClick={() => setAdding(true)}>Add a badge</Button>}
                {adding && <BadgeCard badge={{ key: '', icon: '🎖️', sort: 50, active: true, rule: { event: 'challenge_passed', count: 5 }, avatar_item_key: null, title: { en: '', zu: '' }, about: { en: '', zu: '' } }} events={events} fixedEvents={fixedEvents} items={items} canEdit onDone={() => setAdding(false)} />}
                {badges.map((b) => <BadgeCard key={b.id} badge={b} events={events} fixedEvents={fixedEvents} items={items} canEdit={canEdit} />)}
            </div>
        </HqLayout>
    );
}

function BadgeCard({ badge, events, fixedEvents, items, canEdit, onDone }: { badge: Badge; events: string[]; fixedEvents: string[]; items: Props['items']; canEdit: boolean; onDone?: () => void }) {
    const [form, setForm] = useState(badge);
    const fixed = !!badge.rule && fixedEvents.includes(badge.rule.event);
    const setText = (field: 'title' | 'about', lang: 'en' | 'zu', v: string) => setForm({ ...form, [field]: { ...form[field], [lang]: v } });
    const save = () => {
        const opts = { preserveScroll: true, onSuccess: () => onDone?.() };
        if (badge.id) router.put(`/hq/badges/${badge.id}`, { ...form }, opts);
        else router.post('/hq/badges', { ...form }, opts);
    };
    return (
        <Card>
            <div className="flex flex-wrap items-center gap-3">
                <span aria-hidden className="grid h-12 w-12 place-items-center rounded-2xl bg-amber-50 text-2xl">{form.icon}</span>
                <div>
                    <h2 className="font-display text-lg font-extrabold">{form.title.en || 'New badge'}</h2>
                    <p className="text-sm text-lumora-muted">
                        {badge.id ? <code>{badge.key}</code> : 'New'} · {badge.learners ?? 0} learners · {badge.source === 'hq' ? 'edited in HQ' : 'seeded'}
                    </p>
                </div>
                <label className="ml-auto flex items-center gap-2 text-sm font-bold">
                    <input type="checkbox" checked={form.active} disabled={!canEdit} onChange={(e) => setForm({ ...form, active: e.target.checked })} /> Active
                </label>
            </div>
            <div className="mt-4 grid gap-3 sm:grid-cols-4">
                {!badge.id && <Labelled label="Key (a-z, 0-9, _)" value={form.key} onChange={(e) => setForm({ ...form, key: e.target.value })} />}
                <Labelled label="Icon (emoji)" value={form.icon} disabled={!canEdit} onChange={(e) => setForm({ ...form, icon: e.target.value })} />
                <Labelled label="Order" type="number" value={form.sort} disabled={!canEdit} onChange={(e) => setForm({ ...form, sort: Number(e.target.value) })} />
            </div>
            <div className="mt-3 grid gap-3 sm:grid-cols-2">
                {(['en', 'zu'] as const).map((lang) => (
                    <div key={lang} className="space-y-2">
                        <Labelled label={lang === 'en' ? 'Name (English)' : 'Name (isiZulu)'} value={form.title[lang]} disabled={!canEdit} onChange={(e) => setText('title', lang, e.target.value)} />
                        <Labelled label={lang === 'en' ? 'What it is for (English)' : 'What it is for (isiZulu)'} value={form.about[lang]} disabled={!canEdit} onChange={(e) => setText('about', lang, e.target.value)} />
                    </div>
                ))}
            </div>
            <div className="mt-3 grid gap-3 sm:grid-cols-3">
                {fixed ? (
                    <p className="text-sm text-lumora-muted sm:col-span-2">Earned by: {EVENT_LABEL[badge.rule!.event]} (set by the learning engine).</p>
                ) : (
                    <>
                        <Field label="Earned by">
                            <Select aria-label="Earned by" value={form.rule?.event ?? ''} disabled={!canEdit} onChange={(e) => setForm({ ...form, rule: { event: e.target.value, count: form.rule?.count ?? 1 } })}>
                                {events.map((ev) => <option key={ev} value={ev}>{EVENT_LABEL[ev] ?? ev}</option>)}
                            </Select>
                        </Field>
                        <Labelled label="How many" type="number" min={1} value={form.rule?.count ?? 1} disabled={!canEdit} onChange={(e) => setForm({ ...form, rule: { event: form.rule?.event ?? events[0], count: Number(e.target.value) } })} />
                    </>
                )}
                <Field label="Unlocks avatar item">
                    <Select aria-label="Unlocks avatar item" value={form.avatar_item_key ?? ''} disabled={!canEdit} onChange={(e) => setForm({ ...form, avatar_item_key: e.target.value || null })}>
                        <option value="">None</option>
                        {items.map((i) => <option key={i.key} value={i.key}>{i.name}</option>)}
                    </Select>
                </Field>
            </div>
            {canEdit && (
                <div className="mt-4 flex gap-2">
                    <Button onClick={save}>Save</Button>
                    {onDone && <Button variant="ghost" onClick={onDone}>Cancel</Button>}
                </div>
            )}
        </Card>
    );
}

function Labelled({ label, ...rest }: React.InputHTMLAttributes<HTMLInputElement> & { label: string }) {
    return <Field label={label}><TextInput aria-label={label} {...rest} /></Field>;
}
