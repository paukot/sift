import { Head, router, useForm } from '@inertiajs/react';
import { Check, Copy, KeyRound, UserPlus, UserX, Users } from 'lucide-react';
import { type FormEvent, useEffect, useId, useRef, useState } from 'react';
import ConfirmDialog from '@/components/ConfirmDialog';
import DataTable from '@/components/DataTable';
import FormField from '@/components/FormField';
import PageHeader from '@/components/PageHeader';
import SectionHeader from '@/components/SectionHeader';
import { StatusPill } from '@/components/StatusBadges';
import { Alert, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import type { PeoplePageProps, PersonRow } from '@/contracts/pages';

type Pending = { person: PersonRow; action: 'password' | 'destroy' };

export default function People({ people, oneTimePassword, urls }: PeoplePageProps) {
    const ids = useId();
    const form = useForm({ name: '', email: '' });
    const [pending, setPending] = useState<Pending | null>(null);
    const [busy, setBusy] = useState(false);
    const [copied, setCopied] = useState(false);
    const copyTimer = useRef<number | undefined>(undefined);

    useEffect(() => () => window.clearTimeout(copyTimer.current), []);

    const copyPassword = async (password: string) => {
        try {
            await navigator.clipboard.writeText(password);
            setCopied(true);
            window.clearTimeout(copyTimer.current);
            copyTimer.current = window.setTimeout(() => setCopied(false), 2000);
        } catch {
            // Clipboard access may be unavailable in non-secure contexts; select-all remains available.
        }
    };

    const create = (event: FormEvent) => {
        event.preventDefault();
        form.post(urls.store, { preserveScroll: true, onSuccess: () => form.reset() });
    };

    const confirm = () => {
        if (!pending?.person.urls) {
            return;
        }

        const options = {
            preserveScroll: true,
            onStart: () => setBusy(true),
            onFinish: () => {
                setBusy(false);
                setPending(null);
            },
        };

        if (pending.action === 'destroy') {
            router.delete(pending.person.urls.destroy, options);

            return;
        }

        router.post(pending.person.urls.password, {}, options);
    };

    return (
        <>
            <Head title="People" />
            <PageHeader
                title="People"
                icon={Users}
                description="Accounts of this installation. Everyone has their own presets, feed, applications and notifications over the same collected listings."
            />

            {oneTimePassword !== null && (
                <Alert role="status" variant="success">
                    <KeyRound aria-hidden="true" />
                    <AlertTitle className="flex flex-wrap items-center justify-between gap-3 font-normal">
                        <span>
                            Password for {oneTimePassword.email}:{' '}
                            <code className="num rounded-md border border-border px-1.5 py-0.5 font-medium text-foreground select-all">
                                {oneTimePassword.password}
                            </code>
                            <br />
                            Hand it over now. It cannot be shown again.
                        </span>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() => void copyPassword(oneTimePassword.password)}
                        >
                            {copied ? <Check aria-hidden="true" /> : <Copy aria-hidden="true" />}
                            {copied ? 'Copied' : 'Copy password'}
                        </Button>
                    </AlertTitle>
                </Alert>
            )}

            <div className="section-stack">
                <form onSubmit={create} aria-label="Add a member" className="flex flex-col gap-5">
                    <SectionHeader title="Add a member" description="A one-time password is generated and shown once after creation." />
                    <div className="grid gap-4 md:grid-cols-[1fr_1fr_auto] md:items-start">
                        <FormField label="Name" htmlFor={`${ids}-name`} error={form.errors.name} required>
                            <Input
                                id={`${ids}-name`}
                                value={form.data.name}
                                required
                                maxLength={255}
                                autoComplete="off"
                                onChange={(event) => form.setData('name', event.target.value)}
                                aria-invalid={form.errors.name !== undefined}
                            />
                        </FormField>
                        <FormField label="Email" htmlFor={`${ids}-email`} error={form.errors.email} required>
                            <Input
                                id={`${ids}-email`}
                                type="email"
                                value={form.data.email}
                                required
                                maxLength={255}
                                autoComplete="off"
                                onChange={(event) => form.setData('email', event.target.value)}
                                aria-invalid={form.errors.email !== undefined}
                            />
                        </FormField>
                        <Button type="submit" className="md:mt-6.5" disabled={form.processing}>
                            <UserPlus aria-hidden="true" />
                            Add member
                        </Button>
                    </div>
                </form>

                <div className="flex flex-col gap-5">
                    <SectionHeader
                        title="Accounts"
                        actions={
                            <p className="text-sm text-muted-foreground">
                                <span className="num text-foreground">{people.length}</span> {people.length === 1 ? 'account' : 'accounts'}
                            </p>
                        }
                    />
                    <DataTable label="Accounts table, scrollable">
                        <thead>
                            <tr>
                                <th scope="col">Name</th>
                                <th scope="col">Email</th>
                                <th scope="col">Role</th>
                                <th scope="col">
                                    <span className="sr-only">Actions</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {people.map((person) => (
                                <tr key={person.id}>
                                    <td className="font-medium text-foreground">{person.name}</td>
                                    <td>{person.email}</td>
                                    <td>
                                        <div className="flex flex-wrap items-center gap-2">
                                            <StatusPill tone={person.isAdmin ? 'primary' : 'neutral'}>
                                                {person.isAdmin ? 'Admin' : 'Member'}
                                            </StatusPill>
                                            {person.isDeactivated && <StatusPill tone="danger">Deactivated</StatusPill>}
                                        </div>
                                    </td>
                                    <td>
                                        {person.urls !== null && (
                                            <div className="flex justify-end gap-2">
                                                <Button type="button" variant="outline" size="sm" onClick={() => setPending({ person, action: 'password' })}>
                                                    <KeyRound aria-hidden="true" />
                                                    Reset password
                                                </Button>
                                                <Button type="button" variant="outline" size="sm" onClick={() => setPending({ person, action: 'destroy' })}>
                                                    <UserX aria-hidden="true" />
                                                    Deactivate
                                                </Button>
                                            </div>
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </DataTable>
                </div>
            </div>

            <ConfirmDialog
                open={pending !== null}
                title={pending?.action === 'destroy' ? 'Deactivate this account?' : 'Reset this password?'}
                description={
                    pending?.action === 'destroy'
                        ? `${pending.person.name} is signed out, can no longer sign in, and gets no more alerts. Their data is kept.`
                        : `${pending?.person.name ?? ''} is signed out everywhere and needs the new password to sign in.`
                }
                confirmLabel={pending?.action === 'destroy' ? 'Deactivate' : 'Reset password'}
                processing={busy}
                onConfirm={confirm}
                onCancel={() => setPending(null)}
            />
        </>
    );
}
