import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { Ban, CircleUser, KeyRound, Save } from 'lucide-react';
import { type FormEvent, useId } from 'react';
import FieldError from '@/components/FieldError';
import PageHeader from '@/components/PageHeader';
import { Button, buttonVariants } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { AccountPageProps } from '@/contracts/pages';

const panelClasses = 'flex flex-col gap-4 rounded-xl border bg-card p-5';

export default function AccountShow({ account, timezones, urls }: AccountPageProps) {
    const { nav } = usePage().props;
    const ids = useId();
    const details = useForm({ name: account.name, timezone: account.timezone });
    const password = useForm({ current_password: '', password: '', password_confirmation: '' });

    const saveDetails = (event: FormEvent) => {
        event.preventDefault();
        details.put(urls.update, { preserveScroll: true });
    };

    const changePassword = (event: FormEvent) => {
        event.preventDefault();
        password.put(urls.password, { preserveScroll: true, onSuccess: () => password.reset() });
    };

    const secret = (name: keyof typeof password.data, label: string, autoComplete: string) => (
        <div className="flex flex-col gap-1.5">
            <Label htmlFor={`${ids}-${name}`}>{label}</Label>
            <Input
                id={`${ids}-${name}`}
                type="password"
                autoComplete={autoComplete}
                required
                value={password.data[name]}
                onChange={(event) => password.setData(name, event.target.value)}
            />
            <FieldError message={password.errors[name]} />
        </div>
    );

    return (
        <>
            <Head title="Account" />
            <PageHeader
                title="Account"
                icon={CircleUser}
                description={`You sign in as ${account.email}.`}
                actions={
                    <Link href={nav.blockedCompanies} className={buttonVariants({ variant: 'outline' })}>
                        <Ban aria-hidden="true" />
                        Blocked companies
                    </Link>
                }
            />

            <div className="grid gap-6 lg:grid-cols-2">
                <form onSubmit={saveDetails} aria-label="Your details" className={panelClasses}>
                    <h2 className="text-base font-semibold">Your details</h2>
                    <div className="flex flex-col gap-1.5">
                        <Label htmlFor={`${ids}-name`}>Name</Label>
                        <Input
                            id={`${ids}-name`}
                            value={details.data.name}
                            required
                            maxLength={255}
                            autoComplete="name"
                            onChange={(event) => details.setData('name', event.target.value)}
                        />
                        <FieldError message={details.errors.name} />
                    </div>
                    <div className="flex flex-col gap-1.5">
                        <Label htmlFor={`${ids}-timezone`}>Timezone</Label>
                        <Input
                            id={`${ids}-timezone`}
                            list={`${ids}-timezones`}
                            value={details.data.timezone}
                            required
                            autoComplete="off"
                            onChange={(event) => details.setData('timezone', event.target.value)}
                        />
                        <datalist id={`${ids}-timezones`}>
                            {timezones.map((timezone) => (
                                <option key={timezone} value={timezone} />
                            ))}
                        </datalist>
                        <FieldError message={details.errors.timezone} />
                    </div>
                    <Button type="submit" className="self-start" disabled={details.processing}>
                        <Save aria-hidden="true" />
                        Save details
                    </Button>
                </form>

                <form onSubmit={changePassword} aria-label="Change password" className={panelClasses}>
                    <h2 className="text-base font-semibold">Change password</h2>
                    {secret('current_password', 'Current password', 'current-password')}
                    {secret('password', 'New password (12 characters or more)', 'new-password')}
                    {secret('password_confirmation', 'New password again', 'new-password')}
                    <Button type="submit" className="self-start" disabled={password.processing}>
                        <KeyRound aria-hidden="true" />
                        Change password
                    </Button>
                </form>
            </div>
        </>
    );
}
