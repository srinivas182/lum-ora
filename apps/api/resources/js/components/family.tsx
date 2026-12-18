import { ageOn, dateOfBirthProblem, parseDate, worldForBirthDate } from '@lumora/core';
import type { AvatarChoice } from '@lumora/avatar';
import { worlds } from '@lumora/tokens';
import { useState } from 'react';
import type { ConsentItem, Grade } from '../lib/api';
import { AvatarBadge } from './avatar';
import { Field, Select, TextInput, Toggle, WorldChip } from './ui';

export interface ChildDraft {
    first_name: string;
    date_of_birth: string;
    grade_code: string;
    home_language: string;
}

export const emptyChild: ChildDraft = { first_name: '', date_of_birth: '', grade_code: '', home_language: 'en' };

/** The grade a child of this age usually starts the year in (from the curriculum's typical ages). */
export function suggestedGrade(dob: string, grades: Grade[]): string {
    const date = parseDate(dob);
    if (!date) return '';
    // CAPS years start in January, so use the age on 1 January this year.
    const age = ageOn(date, new Date(new Date().getFullYear(), 0, 1));
    const match = [...grades].reverse().find((g) => (g.typical_age ?? 0) <= age);
    return match?.code ?? '';
}

export function childProblems(child: ChildDraft): Partial<Record<keyof ChildDraft, string>> {
    const problems: Partial<Record<keyof ChildDraft, string>> = {};
    if (!child.first_name.trim()) problems.first_name = 'Enter your child’s first name.';
    else if (!/^[\p{L}\p{M}' .-]+$/u.test(child.first_name.trim())) problems.first_name = 'Use letters only.';
    const dob = dateOfBirthProblem(child.date_of_birth);
    if (dob) problems.date_of_birth = dob;
    return problems;
}

/** Day / month / year pickers: easier than a calendar for a birthday years ago. */
export function DateOfBirth({ value, onChange, invalid, id }: { value: string; onChange: (v: string) => void; invalid?: boolean; id: string }) {
    const [y, m, d] = value ? value.split('-') : ['', '', ''];
    const year = new Date().getFullYear();
    const set = (part: 'y' | 'm' | 'd', next: string) => {
        const parts = { y, m, d, [part]: next };
        onChange(parts.y && parts.m && parts.d ? `${parts.y}-${parts.m}-${parts.d}` : `${parts.y}-${parts.m}-${parts.d}`.replace(/^--$/, ''));
    };
    const months = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
    return (
        <div className="grid grid-cols-[1fr_1.6fr_1.2fr] gap-2" id={id}>
            <Select aria-label="Day" value={d} onChange={(e) => set('d', e.target.value)} invalid={invalid}>
                <option value="">Day</option>
                {Array.from({ length: 31 }, (_, i) => String(i + 1).padStart(2, '0')).map((v) => <option key={v} value={v}>{Number(v)}</option>)}
            </Select>
            <Select aria-label="Month" value={m} onChange={(e) => set('m', e.target.value)} invalid={invalid}>
                <option value="">Month</option>
                {months.map((name, i) => <option key={name} value={String(i + 1).padStart(2, '0')}>{name}</option>)}
            </Select>
            <Select aria-label="Year" value={y} onChange={(e) => set('y', e.target.value)} invalid={invalid}>
                <option value="">Year</option>
                {Array.from({ length: 19 }, (_, i) => String(year - i)).map((v) => <option key={v} value={v}>{v}</option>)}
            </Select>
        </div>
    );
}

/** One child's details with a live preview of the world they will open in. */
export function ChildFields({ child, onChange, grades, languages, errors, index }: { child: ChildDraft; onChange: (c: ChildDraft) => void; grades: Grade[]; languages: Record<string, string>; errors: Partial<Record<keyof ChildDraft, string>>; index: number }) {
    const date = parseDate(child.date_of_birth);
    const valid = date && !dateOfBirthProblem(child.date_of_birth);
    const world = valid ? worldForBirthDate(date) : null;

    return (
        <div className="space-y-4">
            <Field label="First name" htmlFor={`child-${index}-name`} error={errors.first_name}>
                <TextInput id={`child-${index}-name`} autoComplete="off" value={child.first_name} onChange={(e) => onChange({ ...child, first_name: e.target.value })} invalid={!!errors.first_name} />
            </Field>
            <Field label="Date of birth" htmlFor={`child-${index}-dob`} error={errors.date_of_birth}>
                <DateOfBirth
                    id={`child-${index}-dob`}
                    value={child.date_of_birth}
                    invalid={!!errors.date_of_birth}
                    onChange={(dob) => onChange({ ...child, date_of_birth: dob, grade_code: child.grade_code || suggestedGrade(dob, grades) })}
                />
            </Field>
            {world && (
                <div className="flex items-center justify-between gap-3 rounded-2xl px-4 py-3" style={{ background: worlds[world].colors.background }}>
                    <span className="text-sm font-medium" style={{ color: worlds[world].colors.text }}>
                        {child.first_name.trim() || 'Your child'} will open Lumora in
                    </span>
                    <WorldChip world={world} />
                </div>
            )}
            <div className="grid gap-4 sm:grid-cols-2">
                <Field label="Grade (optional)" htmlFor={`child-${index}-grade`} hint="You can change this later.">
                    <Select id={`child-${index}-grade`} value={child.grade_code} onChange={(e) => onChange({ ...child, grade_code: e.target.value })}>
                        <option value="">Not sure yet</option>
                        {grades.map((g) => <option key={g.code} value={g.code}>{g.name}</option>)}
                    </Select>
                </Field>
                <Field label="Home language" htmlFor={`child-${index}-lang`}>
                    <Select id={`child-${index}-lang`} value={child.home_language} onChange={(e) => onChange({ ...child, home_language: e.target.value })}>
                        {Object.entries(languages).map(([code, name]) => <option key={code} value={code}>{name}</option>)}
                    </Select>
                </Field>
            </div>
        </div>
    );
}

export type { ConsentItem } from '../lib/api';

/** Each purpose with a toggle and a plain-language "what this means". The required purpose comes first. */
export function ConsentList({ items, value, onChange, busy }: { items: ConsentItem[]; value: Record<string, boolean>; onChange: (purpose: string, granted: boolean) => void; busy?: string | null }) {
    const [open, setOpen] = useState<string | null>(null);
    const draft = items.some((i) => i.is_draft);
    return (
        <div className="space-y-3">
            {draft && <p className="rounded-xl bg-[#FFF8E6] px-3 py-2 text-xs font-bold text-[#7A4D00]">Draft wording – pending legal review</p>}
            {items.map((item) => (
                <div key={item.purpose} className="rounded-2xl bg-white p-4 ring-1 ring-inset ring-lumora-line">
                    <div className="flex items-start justify-between gap-4">
                        <div>
                            <p className="font-bold">{item.title}</p>
                            {item.required && <p className="mt-0.5 text-xs font-bold text-lumora-muted uppercase">Required to create the profile</p>}
                        </div>
                        <Toggle
                            label={item.title}
                            checked={item.required ? true : !!value[item.purpose]}
                            disabled={item.required || busy === item.purpose}
                            onChange={(granted) => onChange(item.purpose, granted)}
                        />
                    </div>
                    <button type="button" className="mt-2 text-sm font-bold text-lumora-muted underline underline-offset-4 hover:text-lumora-charcoal" aria-expanded={open === item.purpose} onClick={() => setOpen(open === item.purpose ? null : item.purpose)}>
                        What this means
                    </button>
                    {open === item.purpose && <p className="mt-2 text-sm leading-relaxed text-lumora-muted">{item.body}</p>}
                </div>
            ))}
        </div>
    );
}

/** Initial of a child's name in their world's colours (until the avatar builder in Sprint 2). */
export function ChildBadge({ name, world, size = 48, avatar }: { name: string; world: 'little' | 'rising' | 'future'; size?: number; avatar?: AvatarChoice | null }) {
    if (avatar) return <AvatarBadge choice={avatar} world={world} size={size} />;
    const w = worlds[world];
    return (
        <span className="inline-flex shrink-0 items-center justify-center rounded-full font-display font-extrabold" style={{ width: size, height: size, background: w.colors.accentSoft, color: w.colors.text, boxShadow: `inset 0 0 0 3px ${w.colors.accent}`, fontSize: size * 0.42 }} aria-hidden>
            {name.trim().charAt(0).toUpperCase() || '?'}
        </span>
    );
}
