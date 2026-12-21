import { router } from '@inertiajs/react';
import React, { useState } from 'react';
import HqLayout from '../../components/HqLayout';
import { Button, Card } from '../../components/ui';

interface Scene { kind: string; place: string; text: string; character: string | null; goal: string | null; options: string[] | null }
interface Sim { key: string; title: string; summary: string; career: string | null; worlds: string[]; minutes: number; outfit: string[]; status: string; scenes: Scene[]; started: number; finished: number; flagged: number }

const KIND: Record<string, string> = { narrate: 'Lumi narrates', decide: 'Decision', roleplay: 'AI role-play', reflect: 'Reflection' };
const WORLD: Record<string, string> = { little: 'Little Builders', rising: 'Rising Builders', future: 'Future Builders' };

/** HQ → Simulations (Sprint 13B): scripts, characters and goals, how learners use them, and a publish switch. */
export default function Simulations({ canEdit, simulations }: { canEdit: boolean; simulations: Sim[] }) {
    return (
        <HqLayout title="Simulations">
            <div className="max-w-5xl space-y-6">
                <p className="text-lumora-muted">
                    A day in the job as scenes. Role-play characters answer through the AI with a fixed persona and goal, under the Lum AI safety rules, and use their scripted lines when no AI
                    provider is set up. Finishing earns the career outfit. Scripts are working drafts until Lumora approves them.
                </p>
                {simulations.map((s) => <SimCard key={s.key} sim={s} canEdit={canEdit} />)}
            </div>
        </HqLayout>
    );
}

function SimCard({ sim, canEdit }: { sim: Sim; canEdit: boolean }) {
    const [open, setOpen] = useState(false);
    const published = sim.status === 'published';
    return (
        <Card>
            <div className="flex flex-wrap items-start gap-3">
                <div className="min-w-0 flex-1">
                    <h2 className="font-display text-lg font-extrabold">{sim.title}</h2>
                    <p className="text-sm text-lumora-muted">{sim.career} · {sim.worlds.map((w) => WORLD[w]).join(', ')} · about {sim.minutes} minutes · outfit: {sim.outfit.join(', ')}</p>
                    <p className="mt-1 text-sm">{sim.summary}</p>
                    <p className="mt-1 text-xs">
                        <span className={`rounded-full px-2 py-0.5 font-bold ${published ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-700'}`}>{published ? 'Published' : 'Draft'}</span>{' '}
                        {sim.started} started · {sim.finished} finished{sim.flagged > 0 ? ` · ${sim.flagged} flagged (see Safety)` : ''}
                    </p>
                </div>
                <Button variant="ghost" onClick={() => setOpen(!open)}>{open ? 'Hide script' : 'Read script'}</Button>
                {canEdit && <Button variant={published ? 'ghost' : 'primary'} onClick={() => router.put(`/hq/simulations/${sim.key}`, { status: published ? 'draft' : 'published' }, { preserveScroll: true })}>{published ? 'Unpublish' : 'Publish'}</Button>}
            </div>
            {open && (
                <ol className="mt-4 space-y-3">
                    {sim.scenes.map((sc, i) => (
                        <li key={i} className="rounded-2xl bg-slate-50 p-3">
                            <p className="text-xs font-bold uppercase tracking-wide text-lumora-muted">{i + 1}. {KIND[sc.kind]}{sc.place ? ` · ${sc.place}` : ''}</p>
                            {sc.character && <p className="font-bold">{sc.character}</p>}
                            <p className="text-sm">{sc.text}</p>
                            {sc.options && <ul className="mt-1 list-disc pl-5 text-sm">{sc.options.map((o) => <li key={o}>{o}</li>)}</ul>}
                            {sc.goal && <p className="mt-1 text-xs text-lumora-muted"><b>Goal:</b> {sc.goal}</p>}
                        </li>
                    ))}
                </ol>
            )}
        </Card>
    );
}
