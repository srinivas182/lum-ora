import { CLOTHING_COLOURS, HAIR_COLOURS, POSES, SKIN_TONES, VIEW_BOX, draw, portraitViewBox, randomChoice, type AvatarChoice, type AvatarWorld, type ClothingColour, type HairColour, type Slot } from '@lumora/avatar';
import { worlds } from '@lumora/tokens';
import { useEffect, useMemo, useState } from 'react';
import { api, messageOf, type AvatarItemState, type AvatarState } from '../lib/api';
import { speak } from '../lib/speech';
import { Alert, Button } from './ui';
import { tr } from '../lib/i18n';

/** Draws an avatar with plain SVG (the app draws the same shapes with react-native-svg). */
export function AvatarFigure({ choice, world, size = 160, portrait = false, title }: { choice: AvatarChoice; world: AvatarWorld; size?: number; portrait?: boolean; title?: string }) {
    const shapes = useMemo(() => draw(choice, world), [choice, world]);
    return (
        <svg viewBox={portrait ? portraitViewBox(world) : VIEW_BOX} width={size} height={portrait ? size : (size * 260) / 200} role={title ? 'img' : undefined} aria-label={title} aria-hidden={title ? undefined : true}>
            {shapes.map((s, i) => (
                <path key={i} d={s.d} fill={s.fill ?? 'none'} stroke={s.stroke} strokeWidth={s.strokeWidth} strokeLinecap="round" strokeLinejoin="round" opacity={s.opacity} />
            ))}
        </svg>
    );
}

/** Round avatar badge (parent portal cards, Who's learning). */
export function AvatarBadge({ choice, world, size = 56 }: { choice: AvatarChoice; world: AvatarWorld; size?: number }) {
    const w = worlds[world];
    return (
        <span className="inline-flex shrink-0 overflow-hidden rounded-full" style={{ width: size, height: size, background: w.colors.accentSoft, boxShadow: `inset 0 0 0 3px ${w.colors.accent}` }} aria-hidden>
            <AvatarFigure choice={choice} world={world} size={size} portrait />
        </span>
    );
}

type Tab = 'look' | 'hair' | 'clothes' | 'extras';

const say = (text: string) => speak(text);

/**
 * The avatar builder on the website (Sprint 2C), for each age world:
 * - Little Builders: four big picture steps, read aloud.
 * - Rising Builders: tabs per part.
 * - Future Builders: every style, with locked items showing how to earn them.
 * Surprise me, undo and save in every world.
 */
export function AvatarBuilder({ learnerUuid, name, onSaved }: { learnerUuid: string; name: string; onSaved?: (state: AvatarState) => void }) {
    const [state, setState] = useState<AvatarState | null>(null);
    const [choice, setChoice] = useState<AvatarChoice | null>(null);
    const [history, setHistory] = useState<AvatarChoice[]>([]);
    const [tab, setTab] = useState<Tab>('look');
    const [step, setStep] = useState(0);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string>();
    const [saved, setSaved] = useState(false);
    const url = `/api/v1/learners/${learnerUuid}/avatar`;

    useEffect(() => {
        api<{ data: AvatarState }>('GET', url)
            .then((r) => {
                setState(r.data);
                setChoice(r.data.choice);
            })
            .catch((e) => setError(messageOf(e)));
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [url]);

    if (!state || !choice) return error ? <Alert tone="error">{error}</Alert> : <p className="text-lumora-muted">{tr('ui.loading')}</p>;

    const world = state.world;
    const w = worlds[world];
    const earned = state.items.filter((i) => i.owned && i.unlock !== 'starter').map((i) => i.key);
    const change = (next: Partial<AvatarChoice>) => {
        setHistory((h) => [...h.slice(-19), choice]);
        setChoice({ ...choice, ...next });
        setSaved(false);
    };

    async function save() {
        setBusy(true);
        setError(undefined);
        try {
            const r = await api<{ data: AvatarState }>('PUT', url, { choice });
            setState(r.data);
            setChoice(r.data.choice);
            setSaved(true);
            if (world === 'little') say(`Looking great, ${name}!`);
            onSaved?.(r.data);
        } catch (e) {
            setError(messageOf(e));
        } finally {
            setBusy(false);
        }
    }

    const actions = (
        <div className="flex flex-wrap gap-2">
            <Button variant="ghost" onClick={() => change(randomChoice(earned, world))}>{tr('ui.surprise-me')}</Button>
            <Button variant="ghost" disabled={history.length === 0} onClick={() => { const prev = history[history.length - 1]; if (prev) { setChoice(prev); setHistory(history.slice(0, -1)); } }}>{tr('ui.undo')}</Button>
            <Button loading={busy} onClick={() => void save()}>{state.is_set ? tr('ui.save-changes') : tr('ui.save-my-avatar')}</Button>
        </div>
    );

    return (
        <div className="grid gap-6 lg:grid-cols-[320px_1fr]">
            <div className="flex flex-col items-center gap-4 self-start rounded-3xl p-6 lg:sticky lg:top-6" style={{ background: w.colors.background }}>
                <div className="motion-safe:transition-transform motion-safe:duration-300 motion-safe:hover:-translate-y-1">
                    <AvatarFigure choice={choice} world={world} size={240} title={`${name}'s avatar`} />
                </div>
                <p className="font-display text-lg font-extrabold" style={{ color: w.colors.text }}>{name}</p>
                {saved && <Alert tone="success">Saved. {name}'s avatar shows on the website and in the app.</Alert>}
                {error && <Alert tone="error">{error}</Alert>}
            </div>

            <div className="space-y-5">
                {world === 'little' ? (
                    <LittleSteps choice={choice} items={state.items} step={step} setStep={(s) => { setStep(s); say(LITTLE_STEPS()[s]!.title); }} change={change} world={world} />
                ) : (
                    <>
                        <div className="flex gap-1 overflow-x-auto rounded-2xl bg-white p-1 ring-1 ring-lumora-line" role="tablist">
                            {(['look', 'hair', 'clothes', 'extras'] as Tab[]).map((t) => (
                                <button key={t} role="tab" type="button" aria-selected={tab === t} onClick={() => setTab(t)}
                                    className={`shrink-0 rounded-xl px-4 py-2.5 font-display text-sm font-extrabold ${tab === t ? 'bg-lumora-charcoal text-white' : 'text-lumora-muted hover:text-lumora-charcoal'}`}>
                                    {{ look: tr('ui.skin-face'), hair: 'Hair', clothes: tr('ui.clothes'), extras: tr('ui.extras') }[t]}
                                </button>
                            ))}
                        </div>
                        {tab === 'look' && (
                            <>
                                <Swatches label={tr('ui.skin-tone')} colours={SKIN_TONES.map((c, i) => [String(i), c])} value={String(choice.skin)} onPick={(v) => change({ skin: Number(v) })} />
                                <Options label={tr('ui.face')} slot="face" choice={choice} items={state.items} world={world} change={change} />
                                <Options label={tr('ui.eyes')} slot="eyes" choice={choice} items={state.items} world={world} change={change} />
                                <fieldset className="space-y-2">
                                    <legend className="text-sm font-bold">{tr('ui.pose')}</legend>
                                    <div className="flex flex-wrap gap-2">
                                        {POSES.map((p) => (
                                            <button key={p} type="button" aria-pressed={(choice.pose ?? 'stand') === p} onClick={() => change({ pose: p })}
                                                className={`flex flex-col items-center rounded-2xl bg-white p-2 text-xs font-bold ring-2 ${(choice.pose ?? 'stand') === p ? 'ring-lumora-charcoal' : 'ring-lumora-line'}`}>
                                                <AvatarFigure choice={{ ...choice, pose: p }} world={world} size={64} />
                                                {{ stand: tr('ui.standing'), wave: tr('ui.waving'), cheer: tr('ui.cheering') }[p]}
                                            </button>
                                        ))}
                                    </div>
                                </fieldset>
                            </>
                        )}
                        {tab === 'hair' && (
                            <>
                                <Options label={tr('ui.style')} slot="hair" choice={choice} items={state.items} world={world} change={change} />
                                <Swatches label={tr('ui.hair-colour')} colours={Object.entries(HAIR_COLOURS)} value={choice.hairColour} onPick={(v) => change({ hairColour: v as HairColour })} />
                                {['doek', 'beanie', 'hijab'].includes(choice.hair) && <Swatches label={tr('ui.fabric-colour')} colours={Object.entries(CLOTHING_COLOURS)} value={choice.fabricColour} onPick={(v) => change({ fabricColour: v as ClothingColour })} />}
                            </>
                        )}
                        {tab === 'clothes' && (
                            <>
                                <Options label={tr('ui.top')} slot="top" choice={choice} items={state.items} world={world} change={change} />
                                <Swatches label={tr('ui.top-colour')} colours={Object.entries(CLOTHING_COLOURS)} value={choice.topColour} onPick={(v) => change({ topColour: v as ClothingColour })} />
                                <Options label={tr('ui.bottom')} slot="bottom" choice={choice} items={state.items} world={world} change={change} />
                                <Swatches label={tr('ui.bottom-colour')} colours={Object.entries(CLOTHING_COLOURS)} value={choice.bottomColour} onPick={(v) => change({ bottomColour: v as ClothingColour })} />
                                <Options label={tr('ui.shoes')} slot="shoes" choice={choice} items={state.items} world={world} change={change} full />
                                <Swatches label={tr('ui.shoe-colour')} colours={Object.entries(CLOTHING_COLOURS)} value={choice.shoesColour} onPick={(v) => change({ shoesColour: v as ClothingColour })} />
                            </>
                        )}
                        {tab === 'extras' && (
                            <>
                                <Options label={tr('ui.glasses')} slot="glasses" choice={choice} items={state.items} world={world} change={change} />
                                <Options label={tr('ui.on-my-head')} slot="headwear" choice={choice} items={state.items} world={world} change={change} />
                                <Options label={tr('ui.accessory')} slot="accessory" choice={choice} items={state.items} world={world} change={change} />
                                <Options label={tr('ui.in-my-hand')} slot="held" choice={choice} items={state.items} world={world} change={change} full />
                                <Swatches label={tr('ui.accessory-colour')} colours={Object.entries(CLOTHING_COLOURS)} value={choice.fabricColour} onPick={(v) => change({ fabricColour: v as ClothingColour })} />
                            </>
                        )}
                    </>
                )}
                {actions}
            </div>
        </div>
    );
}

const LITTLE_STEPS = () => [
    { title: tr('ui.pick-your-skin-colour') },
    { title: tr('ui.pick-your-hair') },
    { title: tr('ui.pick-your-favourite-colour') },
    { title: tr('ui.hat-or-backpack') },
] as const;

function LittleSteps({ choice, items, step, setStep, change, world }: { choice: AvatarChoice; items: AvatarItemState[]; step: number; setStep: (s: number) => void; change: (c: Partial<AvatarChoice>) => void; world: AvatarWorld }) {
    const tile = 'flex flex-col items-center justify-center gap-1 rounded-3xl bg-white p-2 ring-2 transition motion-safe:active:scale-95';
    const hairs = items.filter((i) => i.slot === 'hair' && i.owned && i.wearable_now);
    return (
        <div className="space-y-4">
            <div className="flex items-center gap-2" aria-label={`Step ${step + 1} of 4`}>
                {LITTLE_STEPS().map((s, i) => (
                    <button key={s.title} type="button" onClick={() => setStep(i)} className={`h-3 flex-1 rounded-full ${i <= step ? 'bg-lumora-coral' : 'bg-lumora-line'}`} aria-label={s.title} />
                ))}
            </div>
            <h2 className="font-display text-2xl font-extrabold">{LITTLE_STEPS()[step]!.title}</h2>
            {step === 0 && (
                <div className="grid grid-cols-5 gap-3">
                    {SKIN_TONES.map((c, i) => (
                        <button key={c} type="button" aria-label={`Skin tone ${i + 1}`} aria-pressed={choice.skin === i} onClick={() => change({ skin: i })} className={`${tile} aspect-square ${choice.skin === i ? 'ring-lumora-charcoal' : 'ring-transparent'}`}>
                            <span className="h-14 w-14 rounded-full" style={{ background: c }} />
                        </button>
                    ))}
                </div>
            )}
            {step === 1 && (
                <div className="grid grid-cols-3 gap-3 sm:grid-cols-4">
                    {hairs.map((h) => (
                        <button key={h.key} type="button" aria-pressed={choice.hair === h.key} onClick={() => change({ hair: h.key })} className={`${tile} ${choice.hair === h.key ? 'ring-lumora-charcoal' : 'ring-transparent'}`}>
                            <AvatarFigure choice={{ ...choice, hair: h.key }} world={world} size={84} portrait />
                            <span className="text-xs font-bold">{h.name}</span>
                        </button>
                    ))}
                </div>
            )}
            {step === 2 && (
                <div className="grid grid-cols-5 gap-3">
                    {Object.entries(CLOTHING_COLOURS).map(([k, c]) => (
                        <button key={k} type="button" aria-label={k} aria-pressed={choice.topColour === k} onClick={() => change({ topColour: k as ClothingColour, fabricColour: k as ClothingColour })} className={`${tile} aspect-square ${choice.topColour === k ? 'ring-lumora-charcoal' : 'ring-transparent'}`}>
                            <span className="h-14 w-14 rounded-2xl ring-1 ring-black/10" style={{ background: c }} />
                        </button>
                    ))}
                </div>
            )}
            {step === 3 && (
                <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                    {[
                        { label: tr('ui.nothing'), next: { headwear: null, accessory: null } },
                        { label: 'Cap', next: { headwear: 'cap', accessory: null } },
                        { label: tr('ui.sun-hat'), next: { headwear: 'bucket-hat', accessory: null } },
                        { label: tr('ui.backpack'), next: { headwear: null, accessory: 'backpack' } },
                    ].map((o) => {
                        const on = choice.headwear === o.next.headwear && choice.accessory === o.next.accessory;
                        return (
                            <button key={o.label} type="button" aria-pressed={on} onClick={() => change(o.next)} className={`${tile} ${on ? 'ring-lumora-charcoal' : 'ring-transparent'}`}>
                                <AvatarFigure choice={{ ...choice, ...o.next }} world={world} size={96} />
                                <span className="text-sm font-bold">{o.label}</span>
                            </button>
                        );
                    })}
                </div>
            )}
            <div className="flex gap-2">
                {step > 0 && <Button variant="ghost" onClick={() => setStep(step - 1)}>{tr('common.back')}</Button>}
                {step < 3 && <Button variant="dark" onClick={() => setStep(step + 1)}>{tr('discovery.next')}</Button>}
            </div>
        </div>
    );
}

function Swatches({ label, colours, value, onPick }: { label: string; colours: [string, string][]; value: string; onPick: (key: string) => void }) {
    return (
        <fieldset className="space-y-2">
            <legend className="text-sm font-bold">{label}</legend>
            <div className="flex flex-wrap gap-2">
                {colours.map(([key, hex]) => (
                    <button key={key} type="button" aria-label={`${label}: ${key.replace('-', ' ')}`} aria-pressed={value === key} onClick={() => onPick(key)}
                        className={`h-10 w-10 rounded-full ring-offset-2 ${value === key ? 'ring-2 ring-lumora-charcoal' : 'ring-1 ring-black/10'}`} style={{ background: hex }} />
                ))}
            </div>
        </fieldset>
    );
}

function Options({ label, slot, choice, items, world, change, full = false }: { label: string; slot: Slot; choice: AvatarChoice; items: AvatarItemState[]; world: AvatarWorld; change: (c: Partial<AvatarChoice>) => void; full?: boolean }) {
    const optional = ['glasses', 'headwear', 'accessory', 'held'].includes(slot);
    const list = items.filter((i) => i.slot === slot);
    const current = choice[slot as keyof AvatarChoice];
    return (
        <fieldset className="space-y-2">
            <legend className="text-sm font-bold">{label}</legend>
            <div className="grid grid-cols-3 gap-2 sm:grid-cols-4 xl:grid-cols-6">
                {optional && (
                    <button type="button" aria-pressed={current === null} onClick={() => change({ [slot]: null } as Partial<AvatarChoice>)}
                        className={`flex min-h-24 flex-col items-center justify-center rounded-2xl bg-white p-2 text-xs font-bold ring-2 ${current === null ? 'ring-lumora-charcoal' : 'ring-lumora-line'}`}>
                        {tr('ui.none')}
                    </button>
                )}
                {list.map((i) => {
                    const usable = i.owned && i.wearable_now;
                    const on = current === i.key;
                    return (
                        <button key={i.key} type="button" disabled={!usable} aria-pressed={on} title={usable ? i.name : `${i.name}: ${i.hint ?? 'locked'}`}
                            onClick={() => change({ [slot]: i.key } as Partial<AvatarChoice>)}
                            className={`relative flex flex-col items-center gap-1 rounded-2xl bg-white p-2 ring-2 ${on ? 'ring-lumora-charcoal' : 'ring-lumora-line'} ${usable ? '' : 'cursor-not-allowed'}`}>
                            <span className={usable ? '' : 'opacity-35 grayscale'}>
                                <AvatarFigure choice={{ ...choice, [slot]: i.key }} world={world} size={64} portrait={!full} />
                            </span>
                            <span className="text-center text-xs font-bold leading-tight">{i.name}</span>
                            {!usable && (
                                <>
                                    <span className="absolute right-2 top-2 rounded-full bg-lumora-charcoal px-1.5 text-[10px] font-bold text-white" aria-hidden>🔒</span>
                                    <span className="text-center text-[11px] leading-tight text-lumora-muted">{i.hint}</span>
                                </>
                            )}
                        </button>
                    );
                })}
            </div>
        </fieldset>
    );
}
