import { worlds } from '@lumora/tokens';
import { useEffect, useState } from 'react';
import { api, messageOf } from '../lib/api';

type Row = { code: string; name: string };
interface SubjectsView { subjects: Row[]; options: Record<string, Row[]>; rules: { electives: number }; locked: boolean }

/**
 * Grades 10–12 (Sprint 6D): electives are locked after the first choice, so
 * a learner asks their parent to change them; the parent approves in Lumora.
 */
export function MySubjects({ learnerUuid, world }: { learnerUuid: string; world: keyof typeof worlds }) {
    const w = worlds[world];
    const [data, setData] = useState<SubjectsView | null>(null);
    const [picking, setPicking] = useState<string[] | null>(null);
    const [note, setNote] = useState<string | null>(null);
    useEffect(() => {
        api<{ data: SubjectsView }>('GET', `/api/v1/learners/${learnerUuid}/subjects`).then((r) => setData(r.data)).catch(() => undefined);
    }, [learnerUuid]);
    if (!data || !data.locked || !data.options.elective) return null;
    const electives = data.options.elective;
    const current = data.subjects.filter((s) => electives.some((e) => e.code === s.code)).map((s) => s.code);
    const need = data.rules.electives;

    async function ask() {
        if (!picking || !data) return;
        const keep = data.subjects.filter((s) => !electives.some((e) => e.code === s.code)).map((s) => s.code);
        try {
            await api('POST', `/api/v1/learners/${learnerUuid}/approvals`, { kind: 'subjects', codes: [...keep, ...picking] });
            setNote('Sent! Your grown-up will see your request in Lumora.');
            setPicking(null);
        } catch (e) {
            setNote(messageOf(e));
        }
    }

    return (
        <section className="space-y-3 border p-5" style={{ background: w.colors.surface, borderColor: w.colors.border, borderRadius: w.radius.lg }} aria-label="My subjects">
            <h2 className="font-display text-lg font-extrabold">My subjects</h2>
            <p className="text-sm">{data.subjects.map((s) => s.name).join(' · ')}</p>
            {picking === null ? (
                <button type="button" onClick={() => { setPicking(current); setNote(null); }} className="text-sm font-bold underline">Ask to change my electives</button>
            ) : (
                <div className="space-y-2">
                    <p className="text-sm" style={{ color: w.colors.textMuted }}>Choose {need}. Your grown-up approves the change.</p>
                    <div className="grid gap-2 sm:grid-cols-2">
                        {electives.map((e) => (
                            <label key={e.code} className="flex items-center gap-2 text-sm">
                                <input type="checkbox" checked={picking.includes(e.code)} disabled={!picking.includes(e.code) && picking.length >= need}
                                    onChange={(ev) => setPicking(ev.target.checked ? [...picking, e.code] : picking.filter((c) => c !== e.code))} />
                                {e.name}
                            </label>
                        ))}
                    </div>
                    <div className="flex gap-2">
                        <button type="button" disabled={picking.length !== need} onClick={() => void ask()} className="rounded-full px-4 py-2 font-display font-extrabold disabled:opacity-40" style={{ background: w.colors.primary, color: w.colors.onPrimary }}>Send to my grown-up</button>
                        <button type="button" onClick={() => setPicking(null)} className="rounded-full border px-4 py-2 font-bold" style={{ borderColor: w.colors.border }}>Cancel</button>
                    </div>
                </div>
            )}
            {note && <p className="text-sm font-bold">{note}</p>}
        </section>
    );
}
