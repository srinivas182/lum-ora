import { router, useForm } from '@inertiajs/react';
import HqLayout, { StatusPill } from '../../components/HqLayout';
import { Alert, Button, Card, Field, Select, TextInput } from '../../components/ui';

interface StaffMember { id: number; name: string; email: string; role: string; status: string; two_factor: boolean; last_login: string | null }
interface Invitation { id: string; email: string; role: string; status: string; invited_by: string | null; expires_at: string }

/** HQ → Staff: invitation-only access, roles, deactivation, 2FA reset. */
export default function Staff({ staff, invitations, roles, inviteUrl }: { staff: StaffMember[]; invitations: Invitation[]; roles: { value: string; label: string }[]; inviteUrl: string | null }) {
    const form = useForm({ email: '', role: 'support' });
    const roleLabel = (v: string) => roles.find((r) => r.value === v)?.label ?? v;
    const patch = (id: number, data: Record<string, string | boolean>) => router.patch(`/hq/staff/${id}`, data, { preserveScroll: true });

    return (
        <HqLayout title="Staff">
            <div className="grid gap-6 xl:grid-cols-[2fr_1fr]">
                <Card className="overflow-x-auto !p-0">
                    <table className="w-full text-left text-sm">
                        <thead className="bg-lumora-canvas text-lumora-muted"><tr><th className="px-5 py-3">Name</th><th>Role</th><th>2FA</th><th>Last sign-in</th><th>Status</th><th className="px-5" /></tr></thead>
                        <tbody>
                            {staff.map((s) => (
                                <tr key={s.id} className="border-t border-lumora-line align-middle">
                                    <td className="px-5 py-3"><p className="font-bold">{s.name}</p><p className="text-lumora-muted">{s.email}</p></td>
                                    <td>
                                        <Select aria-label={`Role for ${s.name}`} className="!min-h-9 !py-1 text-sm" value={s.role} onChange={(e) => patch(s.id, { role: e.target.value })}>
                                            {roles.map((r) => <option key={r.value} value={r.value}>{r.label}</option>)}
                                        </Select>
                                    </td>
                                    <td>{s.two_factor ? <StatusPill tone="green">On</StatusPill> : <StatusPill tone="yellow">Not set up</StatusPill>}</td>
                                    <td className="text-lumora-muted">{s.last_login ? new Date(s.last_login).toLocaleDateString('en-ZA') : 'Never'}</td>
                                    <td>{s.status === 'active' ? <StatusPill tone="green">Active</StatusPill> : <StatusPill tone="grey">Inactive</StatusPill>}</td>
                                    <td className="space-x-2 px-5 text-right whitespace-nowrap">
                                        <button type="button" className="text-sm font-bold underline" onClick={() => patch(s.id, { reset_two_factor: true })}>Reset 2FA</button>
                                        <button type="button" className="text-sm font-bold underline" onClick={() => patch(s.id, { active: s.status !== 'active' })}>{s.status === 'active' ? 'Deactivate' : 'Reactivate'}</button>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </Card>

                <div className="space-y-6">
                    <Card>
                        <h2 className="font-display text-lg font-extrabold">Invite a staff member</h2>
                        <form className="mt-4 space-y-4" onSubmit={(e) => { e.preventDefault(); form.post('/hq/staff/invitations', { onSuccess: () => form.reset('email') }); }}>
                            <Field label="Work email" htmlFor="invite-email" error={form.errors.email}>
                                <TextInput id="invite-email" type="email" value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} />
                            </Field>
                            <Field label="Role" htmlFor="invite-role">
                                <Select id="invite-role" value={form.data.role} onChange={(e) => form.setData('role', e.target.value)}>
                                    {roles.map((r) => <option key={r.value} value={r.value}>{r.label}</option>)}
                                </Select>
                            </Field>
                            <Button type="submit" variant="dark" block loading={form.processing}>Send invitation</Button>
                        </form>
                        {inviteUrl && (
                            <div className="mt-4 space-y-2">
                                <Alert tone="warning">Send this link securely. It works once, for 72 hours.</Alert>
                                <code className="block rounded-xl bg-lumora-canvas p-3 text-xs break-all">{inviteUrl}</code>
                            </div>
                        )}
                    </Card>
                    <Card>
                        <h2 className="font-display text-lg font-extrabold">Invitations</h2>
                        <ul className="mt-3 space-y-2 text-sm">
                            {invitations.length === 0 && <li className="text-lumora-muted">None yet.</li>}
                            {invitations.map((i) => (
                                <li key={i.id} className="flex items-center justify-between gap-2 rounded-xl bg-lumora-canvas px-3 py-2">
                                    <span><span className="font-bold">{i.email}</span> <span className="text-lumora-muted">· {roleLabel(i.role)}</span></span>
                                    <span className="flex items-center gap-2">
                                        <StatusPill tone={i.status === 'pending' ? 'yellow' : i.status === 'accepted' ? 'green' : 'grey'}>{i.status}</StatusPill>
                                        {i.status === 'pending' && <button type="button" className="font-bold underline" onClick={() => router.delete(`/hq/staff/invitations/${i.id}`, { preserveScroll: true })}>Revoke</button>}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </Card>
                </div>
            </div>
        </HqLayout>
    );
}
