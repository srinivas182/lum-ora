import { cells } from '@lumora/core';
import { EARTH, GROUND, MATERIAL_COLOUR, WATER, WEAK, type ViewProps } from './shared';

/**
 * The simple (2D) Workbench view (Sprint 9B, S9-4): a side view of the same
 * build model, for low-end devices, low-data mode and anyone who prefers it.
 * Every cell is a button for screen readers and keyboards.
 */
export default function View2D({ scene, design, cursor, weak, testing, onCell, label }: ViewProps) {
    const size = 48;
    const W = scene.width * size;
    const H = scene.height * size;
    const yTop = (y: number) => H - (y + 1) * size;
    const road = scene.road ?? 0;
    return (
        <svg viewBox={`0 0 ${W} ${H}`} className="block h-auto w-full touch-manipulation select-none" role="grid" aria-label={label} style={{ background: '#E8F4FF' }}>
            {scene.ground.map((g, x) => (
                <g key={`g${x}`}>
                    {g > 0 ? <rect x={x * size} y={H - g * size} width={size} height={g * size} fill={EARTH} /> : <rect x={x * size} y={H - Math.max(1, road - 1) * size + size * 0.4} width={size} height={Math.max(1, road - 1) * size - size * 0.4} fill={WATER} opacity={0.7} />}
                    {g > 0 && <rect x={x * size} y={H - g * size} width={size} height={6} fill={GROUND} />}
                </g>
            ))}
            {weak.map((s, i) => <rect key={`w${i}`} x={s.from * size} y={yTop(road) - 4} width={(s.to - s.from + 1) * size} height={size + 8} fill="none" stroke={WEAK} strokeWidth={4} strokeDasharray="8 6" rx={6} />)}
            {design.map((p, i) => cells(p).map(([x, y], k) => (
                <rect key={`p${i}-${k}`} x={x * size + 2} y={yTop(y) + 2} width={size - 4} height={size - 4} rx={p.kind === 'block' ? 4 : 2}
                    fill={MATERIAL_COLOUR[p.material] ?? '#999'} stroke="#2B2B2B" strokeOpacity={0.35} strokeWidth={1.5}>
                    {p.kind === 'brace' && <title>brace</title>}
                </rect>
            )))}
            {design.filter((p) => p.kind === 'brace').map((p, i) => <path key={`b${i}`} d={`M${p.x * size + 4} ${yTop(p.y) + 4} L${p.x * size + size - 4} ${yTop(p.y) + size - 4} M${p.x * size + size - 4} ${yTop(p.y) + 4} L${p.x * size + 4} ${yTop(p.y) + size - 4}`} stroke="#5B3A1A" strokeWidth={3} />)}
            {testing && road > 0 && (
                <rect x={0} y={yTop(road + 1) + 10} width={size * 1.2} height={size * 0.8} rx={8} fill="#F4B740" stroke="#2B2B2B">
                    <animate attributeName="x" from={0} to={W - size * 1.2} dur="1.4s" fill="freeze" />
                </rect>
            )}
            {Array.from({ length: scene.width * scene.height }, (_, k) => {
                const x = k % scene.width;
                const y = Math.floor(k / scene.width);
                const here = cursor?.x === x && cursor?.y === y;
                return (
                    <rect key={`c${k}`} role="gridcell" aria-label={`${x + 1}, ${y + 1}`} x={x * size} y={yTop(y)} width={size} height={size}
                        fill="transparent" stroke={here ? '#17202D' : '#00000012'} strokeWidth={here ? 3 : 1} onClick={() => onCell(x, y)} style={{ cursor: 'pointer' }} />
                );
            })}
        </svg>
    );
}
