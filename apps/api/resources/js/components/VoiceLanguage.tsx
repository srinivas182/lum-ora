import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { api, messageOf } from '../lib/api';
import { tr } from '../lib/i18n';

interface Data { chosen: string | null; resolved: string; options: { code: string; name: string; stage: string }[] }

/** Me → Voice language (Sprint 24A, S24-3): the language Lum hears, replies and speaks in. */
export function VoiceLanguage({ learnerUuid, border }: { learnerUuid: string; border: string }) {
    const [data, setData] = useState<Data | null>(null);
    const [error, setError] = useState<string | null>(null);
    useEffect(() => { api<{ data: Data }>('GET', `/api/v1/learners/${learnerUuid}/voice-language`).then((r) => setData(r.data)).catch(() => undefined); }, [learnerUuid]);
    if (!data || data.options.length <= 2) return null; // only English and isiZulu: nothing new to choose yet
    const choose = async (code: string | null) => {
        try { setData((await api<{ data: Data }>('PUT', `/api/v1/learners/${learnerUuid}/voice-language`, { language: code })).data); router.reload({ only: ['learner'] }); } catch (e) { setError(messageOf(e)); }
    };
    const pill = (code: string | null, label: string) => (
        <button key={code ?? 'follow'} type="button" role="radio" aria-checked={data.chosen === code} onClick={() => void choose(code)} className="min-h-11 rounded-xl px-3 font-bold ring-1 ring-lumora-line"
            style={{ background: data.chosen === code ? '#17202D' : 'white', color: data.chosen === code ? 'white' : '#17202D' }}>{label}</button>
    );
    return (
        <fieldset className="space-y-2 rounded-[var(--lm-radius-lg)] border bg-white p-4" style={{ borderColor: border }}>
            <legend className="sr-only">{tr('voice.title')}</legend>
            <p className="font-bold">🗣️ {tr('voice.title')}</p>
            <p className="text-sm opacity-70">{tr('voice.intro')}</p>
            <div className="flex flex-wrap gap-2" role="radiogroup" aria-label={tr('voice.title')}>
                {pill(null, tr('voice.follow'))}
                {data.options.map((o) => pill(o.code, o.stage === 'testing' ? `${o.name} (${tr('voice.testing')})` : o.name))}
            </div>
            {error && <p role="alert" className="text-sm text-red-700">{error}</p>}
        </fieldset>
    );
}
