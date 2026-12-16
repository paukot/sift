import { Head, router, useForm } from '@inertiajs/react';
import { KeyRound, UserPlus, UserX, Users } from 'lucide-react';
import { type FormEvent, useId, useState } from 'react';
import ConfirmDialog from '@/components/ConfirmDialog';
import DataTable from '@/components/DataTable';
import FieldError from '@/components/FieldError';
import PageHeader from '@/components/PageHeader';
import { Alert, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { PeoplePageProps, PersonRow } from '@/contracts/pages';

type Pending = { person: PersonRow; action: 'password' | 'destroy' };

export default function People({ people, oneTimePassword, urls }: PeoplePageProps) {
    const ids = useId();
    const form = useForm({ name: '', email: '' });
    const [pending, setPending] = useState<Pending | null>(null);
    const [busy, setBusy] = useState(false);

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
                <Alert role="status" className="mb-6 border-success/30 bg-success/10">
                    <KeyRound aria-hidden="true" />
                    <AlertTitle className="font-normal text-foreground">
                        Password for {oneTimePassword.email}: <code className="font-mono font-semibold select-all">{oneTimePassword.password}</code>
                        <br />
                        Hand it over now. It cannot be shown again.
                    </AlertTitle>
                </Alert>
            )}

            <form onSubmit={create} aria-label="Add a member" className="rounded-xl border bg-card p-5">
                <div className="grid gap-4 md:grid-cols-[1fr_1fr_auto] md:items-start">
                    <div className="flex flex-col gap-1.5">
                        <Label htmlFor={`${ids}-name`}>Name</Label>
                        <Input
                            id={`${ids}-name`}
                            value={form.data.name}
                            required
                            maxLength={255}
                            autoComplete="off"
                            onChange={(event) => form.setData('name', event.target.value)}
                        />
                        <FieldError message={form.errors.name} />
                    </div>
                    <div className="flex flex-col gap-1.5">
                        <Label htmlFor={`${ids}-email`}>Email</Label>
                        <Input
                            id={`${ids}-email`}
                            type="email"
                            value={form.data.email}
                            required
                            maxLength={255}
                            autoComplete="off"
                            onChange={(event) => form.setData('email', event.target.value)}
                        />
                        <FieldError message={form.errors.email} />
                    </div>
                    <Button type="submit" className="md:mt-6" disabled={form.processing}>
                        <UserPlus aria-hidden="true" />
                        Add member
                    </Button>
                </div>
            </form>

            <DataTable label="Accounts table, scrollable" className="mt-6">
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
                            <td className="font-medium">{person.name}</td>
                            <td>{person.email}</td>
                            <td>
                                {person.isAdmin ? 'Admin' : 'Member'}
                                {person.isDeactivated && <span className="text-muted-foreground"> · deactivated</span>}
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
