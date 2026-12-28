import { isAcceptablePin, OWN_LOGIN_MIN_AGE } from '@lumora/core';
import { worlds } from '@lumora/tokens';
import { usePage } from '@inertiajs/react';
import { useMemo, useState, type ReactNode } from 'react';
import AuthLayout from '../../components/AuthLayout';
import CodeStep from '../../components/CodeStep';
import ContactInput, { contactValue, type ContactMethod } from '../../components/ContactInput';
import { ChildBadge, ChildFields, childProblems, ConsentList, DateOfBirth, emptyChild, type ChildDraft, type ConsentItem } from '../../components/family';
import { Alert, ArrowLeft, Button, Check, Field, OtpInput, PasswordInput, Plus, School, Select, Spark, Steps, Teacher, TextInput, Users, WorldChip } from '../../components/ui';
import { api, ApiError, messageOf, otp, type Grade, type Learner, type OtpChallenge } from '../../lib/api';
import { tr } from '../../lib/i18n';

interface Props {
    languages: Record<string, string>;
    uiLocales: string[];
    grades: Grade[];
    consents: ConsentItem[];
    invitation: { token: string; first_name: string; date_of_birth: string } | null;
    signedIn: boolean;
    /** Sprint 24B: a referral or campaign code from a shared link. */
    refCode?: string | null;
}

type Step = 'role' | 'contact' | 'code' | 'about' | 'pin' | 'children' | 'consent' | 'done' | 'teen' | 'waitlist';
const numbered: Step[] = ['contact', 'code', 'about', 'pin', 'children', 'consent'];

/**
 * Stepped parent sign-up (UI standard: visual role choice, never a plain form).
 * Role → number/email → code → about you → parent PIN → children (siblings in
 * one flow) → consent per child → done. Signed-in parents start at "children".
 */
export default function SignUp({ languages, uiLocales, grades, consents, invitation, signedIn, refCode }: Props) {
    const [ref, setRef] = useState(refCode ?? '');
    const [step, setStep] = useState<Step>(signedIn ? 'children' : invitation ? 'contact' : 'role');
    const [method, setMethod] = useState<ContactMethod>('phone');
    const [contact, setContact] = useState('');
    const [challenge, setChallenge] = useState<OtpChallenge | null>(null);
    const [verification, setVerification] = useState<string | null>(null);
    const [about, setAbout] = useState({ name: '', locale: 'en', other: '', password: '', accept: false });
    const [pin, setPin] = useState({ first: '', second: '' });
    const [children, setChildren] = useState<ChildDraft[]>([invitation ? { ...emptyChild, first_name: invitation.first_name, date_of_birth: invitation.date_of_birth } : { ...emptyChild }]);
    const [childErrors, setChildErrors] = useState<Partial<Record<keyof ChildDraft, string>>[]>([]);
    const [choices, setChoices] = useState<Record<string, boolean>[]>([{}]);
    const [created, setCreated] = useState<Learner[]>([]);
    const [duplicate, setDuplicate] = useState<number | null>(null);
    const [error, setError] = useState<string>();
    const [busy, setBusy] = useState(false);
    const [waitRole, setWaitRole] = useState<'school' | 'teacher'>('school');
    // Sprint 16B: teachers sign up here too, then apply in the teacher portal.
    const [joinAs, setJoinAs] = useState<'parent' | 'teacher' | 'mentor' | 'host'>('parent');
    const { links } = usePage<{ links: { learner_app: string } }>().props;

    const flow = joinAs !== 'parent' ? numbered.slice(0, 3) : numbered;
    const stepNumber = flow.indexOf(step) + 1;
    const title = useMemo(() => ({ role: 'Join Lumora', teen: 'Ask a parent', waitlist: 'Join the waitlist', done: 'All set' } as Record<string, string>)[step] ?? 'Create your family account', [step]);

    async function run(task: () => Promise<void>) {
        setBusy(true);
        setError(undefined);
        try {
            await task();
        } catch (e) {
            if (!(e instanceof ApiError && e.reason === 'possible_duplicate')) setError(messageOf(e));
        } finally {
            setBusy(false);
        }
    }

    const sendCode = () => run(async () => {
        const { value, error: invalid } = contactValue(method, contact);
        if (!value) throw new ApiError(invalid ?? '', 422);
        try {
            setChallenge(await otp.request(value, 'sign_up'));
            setStep('code');
        } catch (e) {
            if (e instanceof ApiError && e.reason === 'account_exists') throw new ApiError('This number or email already has a Lumora account. Sign in instead.', 409);
            throw e;
        }
    });

    const register = () => run(async () => {
        if (!about.name.trim()) throw new ApiError('Enter your name.', 422);
        if (method === 'email' && about.password.length < 10) throw new ApiError('Choose a password of at least 10 characters.', 422);
        if (!about.accept) throw new ApiError('Please agree to the terms and privacy policy.', 422);
        await api('POST', '/session/register', {
            verification_token: verification,
            name: about.name.trim(),
            locale: about.locale,
            password: about.password || null,
            email: method === 'phone' && about.other ? about.other : null,
            phone: method === 'email' && about.other ? about.other : null,
            accept_terms: about.accept,
            role: joinAs,
            ref: joinAs === 'parent' && ref.trim() ? ref.trim() : null,
        });
        if (joinAs !== 'parent') {
            window.location.href = joinAs === 'host' ? '/host' : '/teach';
            return;
        }
        setStep('pin');
    });

    const savePin = () => run(async () => {
        if (!isAcceptablePin(pin.first)) throw new ApiError('Choose 4 digits that are hard to guess (not 1234 or 0000).', 422);
        if (pin.first !== pin.second) throw new ApiError('The two PINs do not match.', 422);
        await api('POST', '/api/v1/me/pin', { pin: pin.first, pin_confirmation: pin.second });
        setStep('children');
    });

    function checkChildren() {
        const problems = children.map(childProblems);
        setChildErrors(problems);
        if (problems.every((p) => Object.keys(p).length === 0)) {
            setChoices(children.map((_, i) => choices[i] ?? {}));
            setStep('consent');
        }
    }

    const createChildren = (confirmIndex: number | null = null) => run(async () => {
        const made: Learner[] = [...created];
        for (let i = made.length; i < children.length; i++) {
            const child = children[i];
            try {
                const { data } = await api<{ data: Learner }>('POST', '/api/v1/learners', {
                    ...child,
                    grade_code: child.grade_code || null,
                    consents: { ...choices[i], account: true },
                    confirm_duplicate: confirmIndex === i,
                    invitation_token: invitation && i === 0 ? invitation.token : null,
                });
                made.push(data);
                setCreated([...made]);
            } catch (e) {
                if (e instanceof ApiError && e.reason === 'possible_duplicate') {
                    setDuplicate(i);
                }
                throw e;
            }
        }
        setDuplicate(null);
        setStep('done');
    });

    const back = (to: Step) => (
        <button type="button" onClick={() => { setStep(to); setError(undefined); }} className="mb-6 inline-flex items-center gap-2 text-sm font-bold text-lumora-muted hover:text-lumora-charcoal">
            <ArrowLeft /> Back
        </button>
    );

    const heading = (h: string, p?: ReactNode) => (
        <div className="mb-6">
            {stepNumber > 0 && <div className="mb-6"><Steps current={stepNumber} total={flow.length} label={`Step ${stepNumber} of ${flow.length}`} /></div>}
            <h1 className="font-display text-3xl font-extrabold tracking-tight sm:text-4xl">{h}</h1>
            {p && <p className="mt-2 text-lumora-muted">{p}</p>}
        </div>
    );

    return (
        <AuthLayout title={joinAs !== 'parent' && step !== 'role' ? (joinAs === 'mentor' ? 'Apply to mentor' : joinAs === 'host' ? 'Host on Lumora' : 'Apply to teach') : title}>
            {step === 'role' && (
                <div>
                    {heading('Who’s joining?', 'Pick the one that fits you best.')}
                    <div className="grid gap-3">
                        <RoleCard icon={<Users />} title="Parent or guardian" text="Set up your family, add your children and choose what they can use." onClick={() => { setJoinAs('parent'); setStep('contact'); }} highlight />
                        <RoleCard icon={<Spark />} title={`I’m ${OWN_LOGIN_MIN_AGE} or older`} text="Ask a parent to set up your account. Only they can give consent." onClick={() => setStep('teen')} />
                        <div className="grid grid-cols-2 gap-3">
                            <RoleCard icon={<School />} title="School" text="School Hub · coming soon" onClick={() => { setWaitRole('school'); setStep('waitlist'); }} muted />
                            <RoleCard icon={<Teacher />} title="Teacher" text="Apply to teach on Lumora" onClick={() => { setJoinAs('teacher'); setStep('contact'); }} />
                        </div>
                        <RoleCard icon={<Spark />} title="Mentor" text="Share your career with learners aged 13–18, paid or as a volunteer." onClick={() => { setJoinAs('mentor'); setStep('contact'); }} />
                        <RoleCard icon={<School />} title="Organisation" text="Offer job shadowing or internships to learners aged 14–18." onClick={() => { setJoinAs('host'); setStep('contact'); }} />
                    </div>
                    <p className="mt-6 text-center text-sm text-lumora-muted">
                        Already have an account? <a href="/sign-in" className="font-bold text-lumora-charcoal underline decoration-lumora-yellow decoration-2 underline-offset-4">Sign in</a>
                    </p>
                </div>
            )}

            {step === 'teen' && <TeenStart onBack={() => setStep('role')} />}
            {step === 'waitlist' && <Waitlist role={waitRole} onBack={() => setStep('role')} />}

            {step === 'contact' && (
                <form onSubmit={(e) => { e.preventDefault(); void sendCode(); }}>
                    {!invitation && back('role')}
                    {invitation && <div className="mb-6"><Alert tone="info"><strong>{invitation.first_name}</strong> asked you to set up their Lumora account. Only a parent or guardian can do this.</Alert></div>}
                    {heading('Your number or email', 'We’ll send a code to check it’s you.')}
                    <ContactInput method={method} onMethod={setMethod} value={contact} onChange={setContact} error={error} />
                    <Button type="submit" block loading={busy} className="mt-6">Send code</Button>
                </form>
            )}

            {step === 'code' && challenge && (
                <div>
                    <div className="mb-6"><Steps current={2} total={numbered.length} label={`Step 2 of ${numbered.length}`} /></div>
                    <CodeStep challenge={challenge} onChallenge={setChallenge} onBack={() => setStep('contact')} onVerified={(token) => { setVerification(token); setStep('about'); }} />
                </div>
            )}

            {step === 'about' && (
                <form onSubmit={(e) => { e.preventDefault(); void register(); }} className="space-y-5">
                    {heading('About you')}
                    <Field label="Your full name" htmlFor="name">
                        <TextInput id="name" autoComplete="name" value={about.name} onChange={(e) => setAbout({ ...about, name: e.target.value })} />
                    </Field>
                    <Field label="Language for Lumora" htmlFor="locale" hint="More South African languages are coming.">
                        <Select id="locale" value={about.locale} onChange={(e) => setAbout({ ...about, locale: e.target.value })}>
                            {uiLocales.map((code) => <option key={code} value={code}>{languages[code]}</option>)}
                        </Select>
                    </Field>
                    <Field label={method === 'phone' ? 'Email (optional)' : 'Mobile number (optional)'} htmlFor="other" hint={method === 'phone' ? 'For receipts and a second way to sign in.' : 'For WhatsApp updates and a second way to sign in.'}>
                        <TextInput id="other" type={method === 'phone' ? 'email' : 'tel'} value={about.other} onChange={(e) => setAbout({ ...about, other: e.target.value })} />
                    </Field>
                    <Field label={method === 'email' ? 'Password' : 'Password (optional)'} htmlFor="password" hint={method === 'email' ? 'At least 10 characters. A short sentence is easy to remember.' : 'You can always sign in with a code instead. Add a password later if you like.'}>
                        <PasswordInput id="password" autoComplete="new-password" value={about.password} onChange={(e) => setAbout({ ...about, password: e.target.value })} />
                    </Field>
                    {joinAs === 'parent' && (
                        <Field label={tr('ref.signupCode')} htmlFor="ref">
                            <TextInput id="ref" value={ref} maxLength={24} autoComplete="off" onChange={(e) => setRef(e.target.value.toUpperCase())} />
                        </Field>
                    )}
                    <label className="flex items-start gap-3 rounded-2xl bg-white p-4 text-sm ring-1 ring-inset ring-lumora-line">
                        <input type="checkbox" className="mt-0.5 h-5 w-5 accent-lumora-charcoal" checked={about.accept} onChange={(e) => setAbout({ ...about, accept: e.target.checked })} />
                        <span>I agree to the Lumora <a href="/terms" className="font-bold underline">terms</a> and <a href="/privacy" className="font-bold underline">privacy policy</a>{joinAs === 'teacher' ? ', and that Lumora will check my ID, qualifications, SACE registration and police clearance before I can teach.' : joinAs === 'mentor' ? ', and that Lumora will check my ID, police clearance and experience before I can mentor.' : joinAs === 'host' ? ', and that Lumora will check my organisation and every supervisor before we can host learners.' : ', and I am the parent or legal guardian of the children I add.'}</span>
                    </label>
                    {error && <Alert tone="error">{error}</Alert>}
                    <Button type="submit" block loading={busy}>Continue</Button>
                </form>
            )}

            {step === 'pin' && (
                <form onSubmit={(e) => { e.preventDefault(); void savePin(); }} className="space-y-6">
                    {heading('Set your parent PIN', 'On a shared phone or tablet, your PIN keeps grown-up settings safe. Children need it to leave their world or switch child.')}
                    <Field label="Choose 4 digits">
                        <OtpInput length={4} masked value={pin.first} onChange={(v) => setPin({ ...pin, first: v })} label="New PIN" />
                    </Field>
                    <Field label="Type them again">
                        <OtpInput length={4} masked autoFocus={false} value={pin.second} onChange={(v) => setPin({ ...pin, second: v })} label="Confirm PIN" />
                    </Field>
                    {error && <Alert tone="error">{error}</Alert>}
                    <Button type="submit" block loading={busy} disabled={pin.first.length < 4 || pin.second.length < 4}>Save PIN</Button>
                </form>
            )}

            {step === 'children' && (
                <div>
                    {!signedIn && back('pin')}
                    {heading(signedIn ? 'Add a child' : 'Add your children', 'Add brothers and sisters together. Each child opens Lumora in the world for their age.')}
                    <div className="space-y-4">
                        {children.map((child, i) => (
                            <div key={i} className="rounded-3xl bg-white p-5 ring-1 ring-lumora-line">
                                <div className="mb-4 flex items-center justify-between">
                                    <p className="font-display font-extrabold">Child {i + 1}</p>
                                    {children.length > 1 && (
                                        <button type="button" className="text-sm font-bold text-lumora-muted hover:text-[#B42318]" onClick={() => setChildren(children.filter((_, j) => j !== i))}>Remove</button>
                                    )}
                                </div>
                                <ChildFields index={i} child={child} grades={grades} languages={languages} errors={childErrors[i] ?? {}} onChange={(c) => setChildren(children.map((x, j) => (j === i ? c : x)))} />
                            </div>
                        ))}
                        {children.length < 8 && (
                            <Button variant="ghost" block onClick={() => setChildren([...children, { ...emptyChild }])}><Plus /> Add another child</Button>
                        )}
                        <Button block onClick={checkChildren}>Continue</Button>
                    </div>
                </div>
            )}

            {step === 'consent' && (
                <div>
                    {back('children')}
                    {heading('Your choices for each child', 'As POPIA requires, you decide separately for each child. You can change these at any time in the Consent & Privacy Centre.')}
                    <div className="space-y-8">
                        {children.map((child, i) => (
                            <section key={i} aria-label={`Choices for ${child.first_name}`} className={i < created.length ? 'opacity-60' : ''}>
                                <div className="mb-3 flex items-center gap-3">
                                    <ChildBadge name={child.first_name} world={created[i]?.world.key ?? 'rising'} size={40} />
                                    <p className="font-display text-lg font-extrabold">{child.first_name}</p>
                                    {i < created.length && <span className="ml-auto inline-flex items-center gap-1 text-sm font-bold text-[#067647]"><Check size={16} /> Added</span>}
                                </div>
                                <ConsentList items={consents} value={choices[i] ?? {}} onChange={(purpose, granted) => setChoices(choices.map((c, j) => (j === i ? { ...c, [purpose]: granted } : c)))} />
                                {duplicate === i && (
                                    <div className="mt-3 space-y-3">
                                        <Alert tone="warning">You already added {child.first_name} with this date of birth. Add another child with the same details?</Alert>
                                        <div className="flex gap-2">
                                            <Button variant="dark" onClick={() => createChildren(i)}>Yes, add</Button>
                                            <Button variant="ghost" onClick={() => { setChildren(children.filter((_, j) => j !== i)); setDuplicate(null); }}>Remove this child</Button>
                                        </div>
                                    </div>
                                )}
                            </section>
                        ))}
                        {error && <Alert tone="error">{error}</Alert>}
                        <Button block loading={busy} onClick={() => createChildren()}>Agree and create {children.length > 1 ? 'profiles' : 'profile'}</Button>
                    </div>
                </div>
            )}

            {step === 'done' && (
                <div className="space-y-6">
                    <div className="flex h-16 w-16 items-center justify-center rounded-full bg-lumora-yellow text-lumora-charcoal"><Check size={32} /></div>
                    <h1 className="font-display text-4xl font-extrabold tracking-tight">You’re all set!</h1>
                    <div className="space-y-2">
                        {created.map((l) => (
                            <div key={l.uuid} className="flex items-center gap-3 rounded-2xl bg-white p-3 ring-1 ring-lumora-line">
                                <ChildBadge name={l.first_name} world={l.world.key} size={40} />
                                <div className="flex-1">
                                    <p className="font-bold">{l.first_name}</p>
                                    <p className="text-sm text-lumora-muted">Age {l.age}</p>
                                </div>
                                <WorldChip world={l.world.key} label={worlds[l.world.key].name} />
                            </div>
                        ))}
                    </div>
                    <p className="text-lumora-muted">Open Lumora on this device, or get the app on your children’s phone or tablet. Sign in with the same number or email, then pick who’s learning.</p>
                    <div className="grid gap-3 sm:grid-cols-2">
                        <Button onClick={() => window.location.assign('/parent')}>Go to my family</Button>
                        <Button variant="ghost" onClick={() => window.location.assign(links.learner_app)}>Open Lumora</Button>
                    </div>
                </div>
            )}
        </AuthLayout>
    );
}

function RoleCard({ icon, title, text, onClick, highlight, muted }: { icon: ReactNode; title: string; text: string; onClick: () => void; highlight?: boolean; muted?: boolean }) {
    return (
        <button
            type="button"
            onClick={onClick}
            className={`group flex w-full items-start gap-4 rounded-3xl p-5 text-left transition hover:-translate-y-0.5 focus-visible:outline-3 focus-visible:outline-lumora-yellow ${
                highlight ? 'bg-lumora-charcoal text-white shadow-[0_14px_34px_rgba(23,32,45,0.25)]' : 'bg-white ring-1 ring-lumora-line hover:ring-lumora-charcoal'
            } ${muted ? 'flex-col gap-3' : ''}`}
        >
            <span className={`flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl ${highlight ? 'bg-lumora-yellow text-lumora-charcoal' : 'bg-lumora-canvas'}`}>{icon}</span>
            <span>
                <span className="block font-display text-lg font-extrabold">{title}</span>
                <span className={`mt-1 block text-sm ${highlight ? 'text-white/70' : 'text-lumora-muted'}`}>{text}</span>
            </span>
        </button>
    );
}

/** Teen-start (R5): a 13+ learner asks a parent to finish sign-up. */
function TeenStart({ onBack }: { onBack: () => void }) {
    const [form, setForm] = useState({ first_name: '', date_of_birth: '', parent: '' });
    const [sent, setSent] = useState<string | null>(null);
    const [error, setError] = useState<string>();
    const [busy, setBusy] = useState(false);

    async function submit() {
        setBusy(true);
        setError(undefined);
        try {
            const res = await api<{ sent_to: string }>('POST', '/api/v1/parent-invitations', { first_name: form.first_name, date_of_birth: form.date_of_birth, parent_destination: form.parent });
            setSent(res.sent_to);
        } catch (e) {
            setError(messageOf(e));
        } finally {
            setBusy(false);
        }
    }

    if (sent) {
        return (
            <div className="space-y-5">
                <h1 className="font-display text-3xl font-extrabold tracking-tight">Message sent!</h1>
                <p className="text-lumora-muted">We sent a link to <strong className="text-lumora-charcoal">{sent}</strong>. Ask your parent to open it. When they’ve set up your account, they can give you your own login.</p>
                <Button variant="ghost" block onClick={onBack}>Done</Button>
            </div>
        );
    }

    return (
        <form className="space-y-5" onSubmit={(e) => { e.preventDefault(); void submit(); }}>
            <button type="button" onClick={onBack} className="inline-flex items-center gap-2 text-sm font-bold text-lumora-muted hover:text-lumora-charcoal"><ArrowLeft /> Back</button>
            <div>
                <h1 className="font-display text-3xl font-extrabold tracking-tight">Ask a parent to join</h1>
                <p className="mt-2 text-lumora-muted">Lumora needs a parent or guardian to set up your account. We’ll send them a link.</p>
            </div>
            <Field label="Your first name" htmlFor="teen-name">
                <TextInput id="teen-name" value={form.first_name} onChange={(e) => setForm({ ...form, first_name: e.target.value })} />
            </Field>
            <Field label="Your date of birth" htmlFor="teen-dob">
                <DateOfBirth id="teen-dob" value={form.date_of_birth} onChange={(v) => setForm({ ...form, date_of_birth: v })} />
            </Field>
            <Field label="Your parent’s mobile number or email" htmlFor="teen-parent">
                <TextInput id="teen-parent" value={form.parent} onChange={(e) => setForm({ ...form, parent: e.target.value })} placeholder="082 123 4567 or parent@example.co.za" />
            </Field>
            {error && <Alert tone="error">{error}</Alert>}
            <Button type="submit" block loading={busy}>Send to my parent</Button>
        </form>
    );
}

/** School and Teacher interest (R6) until School Hub (Sprint 10) and Experts (Sprint 16) open. */
function Waitlist({ role, onBack }: { role: 'school' | 'teacher'; onBack: () => void }) {
    const [form, setForm] = useState({ email: '', name: '', organisation: '' });
    const [message, setMessage] = useState<string | null>(null);
    const [error, setError] = useState<string>();
    const [busy, setBusy] = useState(false);

    async function submit() {
        setBusy(true);
        setError(undefined);
        try {
            const res = await api<{ message: string }>('POST', '/api/v1/waitlist', { role, ...form });
            setMessage(res.message);
        } catch (e) {
            setError(messageOf(e));
        } finally {
            setBusy(false);
        }
    }

    return message ? (
        <div className="space-y-5">
            <h1 className="font-display text-3xl font-extrabold tracking-tight">You’re on the list</h1>
            <p className="text-lumora-muted">{message}</p>
            <Button variant="ghost" block onClick={onBack}>Back</Button>
        </div>
    ) : (
        <form className="space-y-5" onSubmit={(e) => { e.preventDefault(); void submit(); }}>
            <button type="button" onClick={onBack} className="inline-flex items-center gap-2 text-sm font-bold text-lumora-muted hover:text-lumora-charcoal"><ArrowLeft /> Back</button>
            <div>
                <h1 className="font-display text-3xl font-extrabold tracking-tight">{role === 'school' ? 'School Hub is coming' : 'Teach on Lumora soon'}</h1>
                <p className="mt-2 text-lumora-muted">{role === 'school' ? 'See your learners’ progress, weak topics and engagement. Leave your details and we’ll contact you first.' : 'Verified teachers will set their own rates and teach live. Leave your details to hear first.'}</p>
            </div>
            <Field label="Your name" htmlFor="w-name"><TextInput id="w-name" value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} /></Field>
            <Field label="Email" htmlFor="w-email"><TextInput id="w-email" type="email" value={form.email} onChange={(e) => setForm({ ...form, email: e.target.value })} /></Field>
            {role === 'school' && <Field label="School" htmlFor="w-org"><TextInput id="w-org" value={form.organisation} onChange={(e) => setForm({ ...form, organisation: e.target.value })} /></Field>}
            {error && <Alert tone="error">{error}</Alert>}
            <Button type="submit" block loading={busy}>Keep me posted</Button>
        </form>
    );
}
