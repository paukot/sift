import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Ban, LoaderCircle, Undo2 } from 'lucide-react';
import { type FormEvent, useEffect, useId, useRef, useState } from 'react';
import BackLink from '@/components/BackLink';
import DataTable from '@/components/DataTable';
import EmptyState from '@/components/EmptyState';
import FormField from '@/components/FormField';
import LocalTime from '@/components/LocalTime';
import PageHeader from '@/components/PageHeader';
import SectionHeader from '@/components/SectionHeader';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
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

            <div className="flex flex-col gap-3">
                <BackLink href={settingsUrl}>{auth.user?.isAdmin === true ? 'Back to settings' : 'Back to account'}</BackLink>
                <PageHeader
                    title="Blocked companies"
                    icon={Ban}
                    description="Their listings are still collected, but hidden from the Feed, Listings and Dashboard, and never alerted. Unblocking brings everything back at once."
                />
            </div>

            <div className="section-stack">
                <form onSubmit={submit} aria-label="Block a company" className="flex flex-col gap-5">
                    <SectionHeader
                        title="Block a company"
                        description="The whole name must match, ignoring case, punctuation, Polish diacritics and the legal form: blocking “Acme” also blocks “Acme Sp. z o.o.”, but not “Acme Polska”."
                    />
                    <div className="grid gap-4 md:grid-cols-[1fr_1fr_auto] md:items-start">
                        <FormField label="Company name" htmlFor={nameId} error={form.errors.name} required>
                            <Input
                                id={nameId}
                                value={form.data.name}
                                list={listId}
                                maxLength={200}
                                required
                                autoComplete="off"
                                onChange={(event) => changeName(event.target.value)}
                                aria-invalid={form.errors.name !== undefined}
                            />
                            <datalist id={listId}>
                                {suggestions.map((suggestion) => (
                                    <option key={suggestion} value={suggestion} />
                                ))}
                            </datalist>
                        </FormField>
                        <FormField label="Reason (optional)" htmlFor={reasonId} error={form.errors.reason}>
                            <Input
                                id={reasonId}
                                value={form.data.reason}
                                maxLength={500}
                                onChange={(event) => form.setData('reason', event.target.value)}
                                aria-invalid={form.errors.reason !== undefined}
                            />
                        </FormField>
                        <Button type="submit" disabled={form.processing} className="md:mt-6.5">
                            {form.processing ? <LoaderCircle className="animate-spin" aria-hidden="true" /> : <Ban aria-hidden="true" />}
                            Block company
                        </Button>
                    </div>
                </form>

                {companies.length === 0 ? (
                    <div>
                        <EmptyState icon={Ban} title="No companies are blocked." />
                    </div>
                ) : (
                    <div className="flex flex-col gap-5">
                        <SectionHeader
                            title="Blocked list"
                            actions={
                                <p className="text-sm text-muted-foreground">
                                    <span className="num text-foreground">{companies.length}</span> blocked
                                </p>
                            }
                        />
                        <DataTable label="Blocked companies table, scrollable">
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
                                        <th scope="row" className="font-medium text-foreground">
                                            {company.name}
                                        </th>
                                        <td className="text-foreground-secondary">{company.reason ?? '—'}</td>
                                        <td className="num text-xs whitespace-nowrap text-muted-foreground">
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
                        </DataTable>
                    </div>
                )}
            </div>
        </>
    );
}
