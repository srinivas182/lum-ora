import { useEffect, useState } from 'react';
import { api, messageOf, type AppConfig, type NotificationChannel, type NotificationPreferences } from '../lib/api';
import { Alert, Button, Card } from './ui';
import { tr } from '../lib/i18n';

const LABEL = (): Record<NotificationChannel, string> => ({ in_app: tr('ui.in-lumora'), push: 'Push', whatsapp: 'WhatsApp', email: 'E-mail', sms: 'SMS' });

function urlBase64ToUint8Array(base64: string): Uint8Array {
    const padded = (base64 + '='.repeat((4 - (base64.length % 4)) % 4)).replace(/-/g, '+').replace(/_/g, '/');
    return Uint8Array.from(atob(padded), (c) => c.charCodeAt(0));
}

/** Turns on push in this browser with the VAPID key HQ set up (no rebuild needed). */
async function enableBrowserPush(): Promise<string | null> {
    if (!('serviceWorker' in navigator) || !('PushManager' in window)) return tr('ui.this-browser-cant-show-notifications');
    const { data } = await api<{ data: AppConfig }>('GET', '/api/v1/app-config');
    if (!data.web_push_public_key) return tr('ui.website-notifications-are-not-switched-on');
    if ((await Notification.requestPermission()) !== 'granted') return tr('ui.notifications-are-blocked-for-lumora-in');
    const registration = await navigator.serviceWorker.register('/sw.js');
    const subscription = await registration.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: urlBase64ToUint8Array(data.web_push_public_key) as BufferSource });
    const json = subscription.toJSON();
    await api('POST', '/api/v1/me/push-tokens', { platform: 'web', token: json.endpoint, keys: json.keys });
    return null;
}

/**
 * Notification settings (Sprint 6C): which messages come on which channel,
 * quiet hours for the family, and push in this browser. Pass a child's uuid
 * to manage that child's messages.
 */
export function NotificationSettings({ learnerUuid, title }: { learnerUuid?: string; title?: string }) {
    const [prefs, setPrefs] = useState<NotificationPreferences | null>(null);
    const [message, setMessage] = useState<{ tone: 'success' | 'error'; text: string } | null>(null);
    const [pushState, setPushState] = useState<string>(typeof Notification !== 'undefined' ? Notification.permission : 'default');
    const query = learnerUuid ? `?learner=${learnerUuid}` : '';

    useEffect(() => {
        api<{ data: NotificationPreferences }>('GET', `/api/v1/me/notification-preferences${query}`).then((r) => setPrefs(r.data)).catch((e) => setMessage({ tone: 'error', text: messageOf(e) }));
    }, [query]);

    async function save(body: Record<string, unknown>) {
        try {
            const r = await api<{ data: NotificationPreferences }>('PUT', `/api/v1/me/notification-preferences${query}`, { ...body, learner_settings: learnerUuid });
            setPrefs(r.data);
            setMessage({ tone: 'success', text: tr('ui.saved') });
        } catch (e) {
            setMessage({ tone: 'error', text: messageOf(e) });
        }
    }

    if (!prefs) return null;
    return (
        <Card className="space-y-4">
            <div>
                <h2 className="font-display text-xl font-extrabold">{title ?? tr('ui.notifications')}</h2>
                <p className="mt-1 text-sm text-lumora-muted">{tr('ui.choose-how-lumora-reaches-you-safety')}</p>
            </div>
            <ul className="divide-y divide-lumora-line">
                {prefs.types.map((t) => (
                    <li key={t.key} className="py-3">
                        <p className="font-bold">{t.label}</p>
                        <p className="text-sm text-lumora-muted">{t.description}</p>
                        <div className="mt-2 flex flex-wrap gap-3 text-sm">
                            {t.channels.map((c) => (
                                <label key={c.channel} className={`flex items-center gap-1.5 ${t.can_opt_out ? '' : 'opacity-60'}`}>
                                    <input type="checkbox" checked={c.enabled} disabled={!t.can_opt_out} onChange={(e) => void save({ preferences: [{ type: t.key, channel: c.channel, enabled: e.target.checked }] })} />
                                    {LABEL()[c.channel]}
                                </label>
                            ))}
                        </div>
                    </li>
                ))}
            </ul>
            {!learnerUuid && (
                <div className="space-y-3 border-t border-lumora-line pt-4">
                    <p className="font-bold">{tr('ui.quiet-hours')}</p>
                    <p className="text-sm text-lumora-muted">No reminders for you or your children between these times (South African time). Messages wait until the morning; safety alerts still come.</p>
                    <div className="flex flex-wrap items-center gap-2 text-sm">
                        {tr('ui.from')} <input type="time" value={prefs.quiet_start} onChange={(e) => setPrefs({ ...prefs, quiet_start: e.target.value })} className="rounded-xl border border-lumora-line px-3 py-2" />
                        to <input type="time" value={prefs.quiet_end} onChange={(e) => setPrefs({ ...prefs, quiet_end: e.target.value })} className="rounded-xl border border-lumora-line px-3 py-2" />
                        <Button variant="ghost" onClick={() => void save({ quiet_start: prefs.quiet_start, quiet_end: prefs.quiet_end })}>{tr('ui.save-quiet-hours')}</Button>
                    </div>
                    <div className="flex flex-wrap items-center gap-3">
                        {pushState === 'granted' ? <p className="text-sm font-bold">{tr('ui.notifications-are-on-in-this-browser')}</p> : (
                            <Button variant="ghost" onClick={async () => { const err = await enableBrowserPush().catch((e) => messageOf(e)); setPushState(err ? 'default' : 'granted'); if (err) setMessage({ tone: 'error', text: err }); }}>
                                {tr('ui.turn-on-notifications-in-this-browser')}
                            </Button>
                        )}
                    </div>
                </div>
            )}
            {message && <Alert tone={message.tone}>{message.text}</Alert>}
        </Card>
    );
}
