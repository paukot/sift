import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Ban, LoaderCircle, Undo2 } from 'lucide-react';
import { type FormEvent, useEffect, useId, useRef, useState } from 'react';
import BackLink from '@/components/BackLink';
import EmptyState from '@/components/EmptyState';
import LocalTime from '@/components/LocalTime';
import PageHeader from '@/components/PageHeader';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { BlockedCompaniesPageProps } from '@/contracts/pages';

const SUGGESTION_DELAY_MS = 250;

export default function BlockedCompanies({ companies, suggestions, settingsUrl }: BlockedCompaniesPageProps) {
    const { nav, auth } = usePage().props;
    const nameId = useId();
    const reasonId = useId();
    const listId = useId();
    const form = useForm({ name: '', reason: '' });
    const [unblocking, setUnblocking] = useState<string | null>(null);
    const suggestionTimer = useRef<number | undefined>(undefined);

    useEffect(() => () => window.clearTimeout(suggestionTimer.current), []);

    const changeName = (name: string) => {
        form.setData('name', name);
        window.clearTimeout(suggestionTimer.current);
        suggestionTimer.current = window.setTimeout(() => {
            router.reload({ only: ['suggestions'], data: { q: name } });
        }, SUGGESTION_DELAY_MS);
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        window.clearTimeout(suggestionTimer.current);
        form.post(nav.blockedCompanies, { preserveScroll: true, onSuccess: () => form.reset() });
    };

    const unblock = (url: string) => {
        router.delete(url, {
            preserveScroll: true,
            onStart: () => setUnblocking(url),
            onFinish: () => setUnblocking(null),
        });
    };

    return (
        <>
            <Head title="Blocked companies" />
            <BackLink href={settingsUrl}>{auth.user?.isAdmin === true ? 'Back to settings' : 'Back to account'}</BackLink>
            <PageHeader
                title="Blocked companies"
                icon={Ban}
                description="Their listings are still collected, but hidden from the Feed, Listings and Dashboard, and never alerted. Unblocking brings everything back at once."
            />

            <form onSubmit={submit} aria-label="Block a company" className="rounded-xl border bg-card p-5">
                <div className="grid gap-4 md:grid-cols-[1fr_1fr_auto] md:items-end">
                    <div className="flex flex-col gap-1.5">
                        <Label htmlFor={nameId}>Company name</Label>
                        <Input
                            id={nameId}
                            value={form.data.name}
                            list={listId}
                            maxLength={200}
                            required
                            autoComplete="off"
                            onChange={(event) => changeName(event.target.value)}
                        />
                        <datalist id={listId}>
                            {suggestions.map((suggestion) => (
                                <option key={suggestion} value={suggestion} />
                            ))}
                        </datalist>
                    </div>
                    <div className="flex flex-col gap-1.5">
                        <Label htmlFor={reasonId}>Reason (optional)</Label>
                        <Input
                            id={reasonId}
                            value={form.data.reason}
                            maxLength={500}
                            onChange={(event) => form.setData('reason', event.target.value)}
                        />
                    </div>
                    <Button type="submit" disabled={form.processing}>
                        {form.processing ? <LoaderCircle className="animate-spin" aria-hidden="true" /> : <Ban aria-hidden="true" />}
                        Block company
                    </Button>
                </div>
                <p className="mt-2 text-xs text-muted-foreground">
                    The whole name must match, ignoring case, punctuation and Polish diacritics. “Acme” and “Acme Sp. z o.o.” are
                    separate companies.
                </p>
            </form>

            {companies.length === 0 ? (
                <EmptyState className="mt-6" icon={Ban} title="No companies are blocked." />
            ) : (
                <div
                    role="region"
                    aria-label="Blocked companies table, scrollable"
                    tabIndex={0}
                    className="relative mt-6 overflow-x-auto rounded-xl border bg-card"
                >
                    <table className="data-table">
                        <thead>
                            <tr>
                                <th scope="col">Company</th>
                                <th scope="col">Reason</th>
                                <th scope="col">Blocked</th>
                                <th scope="col">
                                    <span className="sr-only">Actions</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {companies.map((company) => (
                                <tr key={company.id}>
                                    <th scope="row">{company.name}</th>
                                    <td className="text-sm text-muted-foreground">{company.reason ?? '—'}</td>
                                    <td className="text-xs text-muted-foreground">
                                        <LocalTime value={company.blockedAt} />
                                    </td>
                                    <td className="text-right">
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            disabled={unblocking === company.unblockUrl}
                                            onClick={() => unblock(company.unblockUrl)}
                                        >
                                            <Undo2 aria-hidden="true" />
                                            Unblock
                                            <span className="sr-only"> {company.name}</span>
                                        </Button>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
        </>
    );
}
