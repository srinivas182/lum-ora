import { Head } from '@inertiajs/react';
import { brand, contrastRatio, masteryLevels, worldCssVariables, worldKeys, worlds, type WorldKey } from '@lumora/tokens';
import type { CSSProperties } from 'react';

interface Props {
    app: { name: string; version: string; environment: string };
    worldBands: { key: WorldKey; from: number; to: number }[];
}

const masteryLabel = { not_started: 'Not started', practising: 'Practising', confident: 'Confident', mastered: 'Mastered' } as const;

/**
 * Sprint 0 design-system reference: the three age worlds rendered from the
 * shared @lumora/tokens package, with the age bands served by the API
 * (App\Domain\Learners\AgeWorld) to prove both sides agree.
 */
export default function DesignSystem({ app, worldBands }: Props) {
    return (
        <>
            <Head title="Design system" />
            <main className="ds">
                <header className="ds-head">
                    <div className="ds-brand">
                        <img src="/lumora-logo.png" alt="" width={44} height={44} />
                        <span>Lumora</span>
                        <em>
                            v{app.version} · {app.environment}
                        </em>
                    </div>
                    <h1>
                        One brand. <span>Three age worlds.</span>
                    </h1>
                    <p>
                        Every colour, radius and size below comes from <code>@lumora/tokens</code>, the same package the
                        learner app uses on Android, iOS and the web.
                    </p>
                </header>

                <section className="ds-grid">
                    {worldKeys.map((key) => {
                        const w = worlds[key];
                        const band = worldBands.find((b) => b.key === key);
                        return (
                            <article key={key} className="ds-world" data-world={key} style={worldCssVariables(key) as CSSProperties}>
                                <div className="ds-world-top">
                                    <small>
                                        {w.band} · {band?.from}–{band?.to}
                                    </small>
                                    <h2>{w.name}</h2>
                                </div>
                                <div className="ds-swatches">
                                    {Object.entries(w.colors).map(([name, value]) => (
                                        <div key={name} className="ds-swatch">
                                            <i style={{ background: value }} />
                                            <span>{name}</span>
                                            <code>{value}</code>
                                        </div>
                                    ))}
                                </div>
                                <div className="ds-row">
                                    <button type="button" className="ds-btn">
                                        Continue
                                    </button>
                                    <button type="button" className="ds-btn ds-btn-ghost">
                                        Ask Lumi
                                    </button>
                                </div>
                                <div className="ds-row">
                                    {masteryLevels.map((m) => (
                                        <span key={m} className="ds-chip" style={{ background: w.mastery[m].background, color: w.mastery[m].text }}>
                                            {masteryLabel[m]}
                                        </span>
                                    ))}
                                </div>
                                <dl className="ds-facts">
                                    <div>
                                        <dt>Touch target</dt>
                                        <dd>{w.touchTarget}px</dd>
                                    </div>
                                    <div>
                                        <dt>Type scale</dt>
                                        <dd>×{w.typeScale}</dd>
                                    </div>
                                    <div>
                                        <dt>Text contrast</dt>
                                        <dd>{contrastRatio(w.colors.text, w.colors.background).toFixed(1)}:1</dd>
                                    </div>
                                    <div>
                                        <dt>Read aloud</dt>
                                        <dd>{w.speakPrompts ? 'Always' : 'On request'}</dd>
                                    </div>
                                </dl>
                            </article>
                        );
                    })}
                </section>
                <footer className="ds-foot">
                    Brand constants: yellow {brand.yellow}, charcoal {brand.charcoal}. Manrope for headings, DM Sans for text.
                </footer>
            </main>
        </>
    );
}
