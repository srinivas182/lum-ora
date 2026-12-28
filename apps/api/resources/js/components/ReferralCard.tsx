import { useEffect, useState } from 'react';
import { api, messageOf, type ReferralView } from '../lib/api';
import { tr } from '../lib/i18n';
import { Button, Card, TextInput } from './ui';

/** Parent → Invite a family (Sprint 24B, S24-5, S24-8): the code, a link to share, and counts only. */
export function ReferralCard() {
    const [data, setData] = useState<ReferralView | null>(null);
    const [copied, setCopied] = useState(false);
    const [editing, setEditing] = useState(false);
    const [code, setCode] = useState('');
    const [error, setError] = useState<string | null>(null);
    useEffect(() => { api<{ data: ReferralView }>('GET', '/api/v1/referrals').then((r) => setData(r.data)).catch(() => undefined); }, []);
    if (!data) return null;
    const copy = async () => { try { await navigator.clipboard.writeText(data.link); setCopied(true); } catch { /* ignore */ } };
    const share = async () => { try { await navigator.share({ text: tr('ref.message', { link: data.link }) }); } catch { await copy(); } };
    return (
        <Card className="space-y-3">
            <h2 className="font-display text-xl font-extrabold">🎁 {tr('ref.title')}</h2>
            <p className="text-sm text-lumora-muted">{tr('ref.intro')}</p>
            <div className="flex flex-wrap items-center gap-2">
                <span className="text-sm font-bold">{tr('ref.code')}:</span>
                <code className="rounded-xl bg-lumora-canvas px-3 py-1.5 font-display text-lg font-extrabold tracking-wide">{data.code}</code>
                <Button variant="ghost" onClick={() => void copy()}>{copied ? tr('ref.copied') : tr('ref.copy')}</Button>
                {'share' in navigator && <Button onClick={() => void share()}>{tr('ref.share')}</Button>}
            </div>
            <p className="text-sm">{tr('ref.counts', { joined: data.joined, rewarded: data.rewarded })}</p>
            {!data.changed && (editing ? (
                <div className="flex max-w-md gap-2">
                    <TextInput aria-label={tr('ref.change')} value={code} maxLength={20} onChange={(e) => setCode(e.target.value.toUpperCase())} />
                    <Button disabled={code.length < 4} onClick={async () => { try { setData((await api<{ data: ReferralView }>('PUT', '/api/v1/referrals/code', { code })).data); setEditing(false); setError(null); } catch (e) { setError(messageOf(e)); } }}>{tr('ref.save')}</Button>
                </div>
            ) : <button type="button" className="text-sm font-bold underline" onClick={() => { setCode(data.code); setEditing(true); }}>{tr('ref.change')}</button>)}
            {error && <p role="alert" className="text-sm text-red-700">{error}</p>}
        </Card>
    );
}
