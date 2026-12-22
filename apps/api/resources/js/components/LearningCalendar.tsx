import { monthGrid, shiftMonth, todayInSouthAfrica, weekDates, weekSummary, type LearningWeek } from '@lumora/core';
import { worlds } from '@lumora/tokens';
import { useEffect, useState } from 'react';
import { api, type CalendarView } from '../lib/api';
import { currentLocale, tr } from '../lib/i18n';

type WorldKey = keyof typeof worlds;
const DAY = () => tr('ui.day-letters').split(',');
const DAY_NAME = () => [tr('ui.monday'), tr('ui.tuesday'), tr('ui.wednesday'), tr('ui.thursday'), tr('ui.friday'), tr('ui.saturday'), tr('ui.sunday')];

/** This week as seven calm dots plus one kind sentence (Sprint 5B). No streaks. */
export function WeekStrip({ week, world }: { week: LearningWeek; world: WorldKey }) {
    const w = worlds[world];
    const today = todayInSouthAfrica();
    const dates = weekDates(today);
    return (
        <section aria-label={tr('ui.my-learning-week')} className="border p-5" style={{ background: w.colors.surface, borderColor: w.colors.border, borderRadius: w.radius.lg }}>
            <p className="font-display text-lg font-extrabold">{weekSummary(week, world, currentLocale())}</p>
            <ol className="mt-3 flex justify-between gap-1">
                {dates.map((d, i) => {
                    const learned = week.days.includes(d);
                    return (
                        <li key={d} className="flex flex-col items-center gap-1" aria-label={`${DAY_NAME()[i]}${learned ? ', learned' : ''}`}>
                            <span className="flex h-9 w-9 items-center justify-center rounded-full border-2 text-sm font-extrabold"
                                style={{ borderColor: d === today ? w.colors.primary : w.colors.border, background: learned ? w.colors.accent : 'transparent', color: learned ? '#fff' : w.colors.textMuted }}>
                                {learned ? '✓' : ''}
                            </span>
                            <span className="text-xs font-bold" style={{ color: w.colors.textMuted }} aria-hidden>{DAY()[i]}</span>
                        </li>
                    );
                })}
            </ol>
        </section>
    );
}

/** Goal picker (1–7 learning days a week). */
export function GoalPicker({ learnerUuid, goal, onSaved }: { learnerUuid: string; goal: number; onSaved?: (week: LearningWeek) => void }) {
    const [value, setValue] = useState(goal);
    useEffect(() => setValue(goal), [goal]);
    return (
        <div className="flex flex-wrap items-center gap-2" role="radiogroup" aria-label={tr('ui.learning-days-a-week')}>
            {[1, 2, 3, 4, 5, 6, 7].map((n) => (
                <button key={n} type="button" role="radio" aria-checked={value === n}
                    onClick={() => { setValue(n); void api<{ data: LearningWeek }>('PUT', `/api/v1/learners/${learnerUuid}/weekly-goal`, { weekly_goal: n }).then((r) => onSaved?.(r.data)); }}
                    className={`h-11 w-11 rounded-xl font-display font-extrabold ${value === n ? 'bg-lumora-charcoal text-white' : 'bg-lumora-canvas text-lumora-muted'}`}>{n}</button>
            ))}
        </div>
    );
}

/** Month view of learning days, with the weekly goal (Sprint 5B). */
export function MonthCalendar({ learnerUuid, world }: { learnerUuid: string; world: WorldKey }) {
    const w = worlds[world];
    const [month, setMonth] = useState(() => todayInSouthAfrica().slice(0, 7));
    const [data, setData] = useState<CalendarView | null>(null);
    useEffect(() => {
        api<{ data: CalendarView }>('GET', `/api/v1/learners/${learnerUuid}/calendar?month=${month}`).then((r) => setData(r.data)).catch(() => undefined);
    }, [learnerUuid, month]);
    if (!data) return null;
    const learned = new Map(data.days.map((d) => [d.date, d]));
    const planned = new Set(data.revision ?? []);
    const today = todayInSouthAfrica();
    const label = `${tr('ui.months').split(',')[Number(month.slice(5, 7)) - 1] ?? ''} ${month.slice(0, 4)}`;
    return (
        <section aria-label={tr('ui.my-learning-days')} className="space-y-3 border p-5" style={{ background: w.colors.surface, borderColor: w.colors.border, borderRadius: w.radius.lg }}>
            <div className="flex items-center justify-between">
                <h2 className="font-display text-lg font-extrabold">{tr('ui.my-learning-days')}</h2>
                <div className="flex items-center gap-1">
                    <button type="button" aria-label={tr('ui.previous-month')} onClick={() => setMonth(shiftMonth(month, -1))} className="h-10 w-10 rounded-full font-extrabold hover:bg-lumora-canvas">‹</button>
                    <span className="min-w-32 text-center font-bold">{label}</span>
                    <button type="button" aria-label={tr('ui.next-month')} disabled={month >= shiftMonth(today.slice(0, 7), 3)} onClick={() => setMonth(shiftMonth(month, 1))} className="h-10 w-10 rounded-full font-extrabold hover:bg-lumora-canvas disabled:opacity-30">›</button>
                </div>
            </div>
            <table className="w-full table-fixed text-center">
                <thead><tr>{DAY().map((d, i) => <th key={i} scope="col" className="pb-1 text-xs font-bold" style={{ color: w.colors.textMuted }}><abbr title={DAY_NAME()[i]} className="no-underline">{d}</abbr></th>)}</tr></thead>
                <tbody>
                    {monthGrid(month).map((row, r) => (
                        <tr key={r}>
                            {row.map((d, i) => {
                                const day = d ? learned.get(d) : undefined;
                                return (
                                    <td key={i} className="p-0.5">
                                        {d && (
                                            <span title={day ? tr('ui.day-items', { items: day.items, n: day.minutes }) : undefined} aria-label={`${d}${day ? `, ${tr('ui.learned-minutes', { n: day.minutes })}` : ''}${planned.has(d) ? `, ${tr('rev.calendarKey')}` : ''}`}
                                                className="mx-auto flex h-9 w-9 items-center justify-center rounded-full text-sm font-bold"
                                                style={{ background: day ? w.colors.accent : 'transparent', color: day ? '#fff' : d > today && !planned.has(d) ? w.colors.border : w.colors.text, outline: d === today ? `2px solid ${w.colors.primary}` : undefined, boxShadow: planned.has(d) && !day ? `inset 0 0 0 2px ${w.colors.accent}` : undefined }}>
                                                {Number(d.slice(8))}
                                            </span>
                                        )}
                                    </td>
                                );
                            })}
                        </tr>
                    ))}
                </tbody>
            </table>
            <p className="text-sm" style={{ color: w.colors.textMuted }}>{tr('ui.month-line', { n: data.days.length })}</p>
            {planned.size > 0 && <p className="flex items-center gap-2 text-sm"><span aria-hidden className="inline-block h-4 w-4 rounded-full" style={{ boxShadow: `inset 0 0 0 2px ${w.colors.accent}` }} />{tr('rev.calendarKey')}</p>}
            {data.can_set_goal && (
                <div className="space-y-2 border-t pt-3" style={{ borderColor: w.colors.border }}>
                    <p className="font-bold">{tr('ui.my-weekly-goal-learning-days-a')}</p>
                    <GoalPicker learnerUuid={learnerUuid} goal={data.week.goal} onSaved={(wk) => setData({ ...data, week: wk })} />
                </div>
            )}
        </section>
    );
}
