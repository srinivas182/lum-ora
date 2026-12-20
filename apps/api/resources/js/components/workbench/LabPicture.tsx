import type { LabModel } from '@lumora/core';

/** A small drawing of each lab (Sprint 10A) that follows the sliders. Decorative: the numbers carry the meaning. */
export function LabPicture({ model, inputs, outputs }: { model: LabModel; inputs: Record<string, number>; outputs: Record<string, number> }) {
    const v = (k: string) => Number(inputs[k] ?? 0);
    return (
        <svg viewBox="0 0 240 140" className="mx-auto h-36 w-full max-w-sm" aria-hidden>
            {model === 'pendulum' && (() => {
                const len = 20 + (v('length') / 200) * 100;
                const r = 6 + (v('mass') / 500) * 10;
                return (
                    <g>
                        <line x1={60} y1={10} x2={180} y2={10} stroke="#555" strokeWidth={4} />
                        <g style={{ transformOrigin: '120px 10px', animation: `lm-swing ${Math.max(0.6, outputs.period ?? 1)}s ease-in-out infinite alternate` }}>
                            <line x1={120} y1={10} x2={120} y2={10 + len} stroke="#333" strokeWidth={2} />
                            <circle cx={120} cy={10 + len + r} r={r} fill="#C8873A" />
                        </g>
                        <style>{'@keyframes lm-swing { from { transform: rotate(-22deg) } to { transform: rotate(22deg) } } @media (prefers-reduced-motion: reduce) { g { animation: none !important } }'}</style>
                    </g>
                );
            })()}
            {model === 'plant' && (() => {
                const h = 8 + (outputs.growth ?? 0) * 8;
                return (
                    <g>
                        <circle cx={40} cy={30} r={10 + v('light')} fill="#F4B740" opacity={0.25 + v('light') / 24} />
                        <rect x={95} y={110} width={50} height={28} rx={4} fill="#A0522D" />
                        <line x1={120} y1={110} x2={120} y2={110 - h} stroke="#3FA36B" strokeWidth={5} />
                        <ellipse cx={108} cy={110 - h * 0.6} rx={10} ry={5} fill="#3FA36B" /><ellipse cx={132} cy={110 - h * 0.8} rx={10} ry={5} fill="#3FA36B" />
                        {Array.from({ length: Math.round(v('water') / 40) }, (_, i) => <circle key={i} cx={180 + i * 10} cy={120} r={3} fill="#5AA9E6" />)}
                    </g>
                );
            })()}
            {model === 'dissolve' && (() => {
                const done = Math.max(0.05, Math.min(1, 60 / Math.max(1, outputs.time ?? 600)));
                return (
                    <g>
                        <path d="M80 30 L85 130 L155 130 L160 30" fill={`hsl(${210 - v('temperature') * 2}, 70%, 80%)`} stroke="#555" strokeWidth={3} />
                        {Array.from({ length: Math.round(12 * (1 - done)) }, (_, i) => <rect key={i} x={95 + (i % 6) * 9} y={118 - Math.floor(i / 6) * 7} width={6} height={6} fill="#fff" stroke="#bbb" />)}
                        {v('stirs') > 0 && <line x1={150} y1={20} x2={110} y2={115} stroke="#999" strokeWidth={4} />}
                    </g>
                );
            })()}
            {model === 'shadow' && (() => {
                const h = 20 + (v('height') / 200) * 80;
                const len = Math.min(220, (outputs.shadow ?? 0) * (h / Math.max(1, v('height'))));
                const a = (v('angle') * Math.PI) / 180;
                return (
                    <g>
                        <line x1={0} y1={125} x2={240} y2={125} stroke="#7DB46C" strokeWidth={4} />
                        <line x1={20} y1={125} x2={20} y2={125 - h} stroke="#8A6A4A" strokeWidth={5} />
                        <line x1={20} y1={125} x2={20 + len} y2={125} stroke="#333" strokeWidth={6} opacity={0.4} />
                        <circle cx={20 + Math.cos(a) * -1 * -150} cy={125 - Math.sin(a) * 110} r={10} fill="#F4B740" />
                    </g>
                );
            })()}
            {model === 'float' && (() => {
                const size = 14 + (v('volume') / 400) * 36;
                const floats = (outputs.floats ?? 0) === 1;
                const y = floats ? 60 - size * (outputs.density ?? 0.5) : 128 - size;
                return (
                    <g>
                        <rect x={20} y={60} width={200} height={70} fill="#5AA9E6" opacity={0.5} />
                        <rect x={120 - size / 2} y={y} width={size} height={size} rx={4} fill="#C8873A" stroke="#5B3A1A" />
                    </g>
                );
            })()}
        </svg>
    );
}
