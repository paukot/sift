import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { Ban, CircleUser, KeyRound, Save } from 'lucide-react';
import { type FormEvent, useId } from 'react';
import FormField from '@/components/FormField';
import PageHeader from '@/components/PageHeader';
import SectionHeader from '@/components/SectionHeader';
import { Button, buttonVariants } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import type { AccountPageProps } from '@/contracts/pages';

const sectionClasses = 'grid gap-5 md:grid-cols-[16rem_minmax(0,28rem)] md:gap-10';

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
        <FormField label={label} htmlFor={`${ids}-${name}`} error={password.errors[name]} required>
            <Input
                id={`${ids}-${name}`}
                type="password"
                autoComplete={autoComplete}
                required
                value={password.data[name]}
                onChange={(event) => password.setData(name, event.target.value)}
                aria-invalid={password.errors[name] !== undefined}
            />
        </FormField>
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

            <div className="section-stack">
                <form onSubmit={saveDetails} aria-label="Your details" className={sectionClasses}>
                    <SectionHeader title="Your details" description="Times across Sift are shown in your timezone." className="content-start" />
                    <div className="flex flex-col gap-5">
                        <FormField label="Name" htmlFor={`${ids}-name`} error={details.errors.name} required>
                            <Input
                                id={`${ids}-name`}
                                value={details.data.name}
                                required
                                maxLength={255}
                                autoComplete="name"
                                onChange={(event) => details.setData('name', event.target.value)}
                                aria-invalid={details.errors.name !== undefined}
                            />
                        </FormField>
                        <FormField label="Timezone" htmlFor={`${ids}-timezone`} error={details.errors.timezone} required>
                            <Input
                                id={`${ids}-timezone`}
                                list={`${ids}-timezones`}
                                value={details.data.timezone}
                                required
                                autoComplete="off"
                                onChange={(event) => details.setData('timezone', event.target.value)}
                                aria-invalid={details.errors.timezone !== undefined}
                            />
                            <datalist id={`${ids}-timezones`}>
                                {timezones.map((timezone) => (
                                    <option key={timezone} value={timezone} />
                                ))}
                            </datalist>
                        </FormField>
                        <Button type="submit" className="self-start" disabled={details.processing}>
                            <Save aria-hidden="true" />
                            Save details
                        </Button>
                    </div>
                </form>

                <form onSubmit={changePassword} aria-label="Change password" className={sectionClasses}>
                    <SectionHeader title="Change password" className="content-start" />
                    <div className="flex flex-col gap-5">
                        {secret('current_password', 'Current password', 'current-password')}
                        {secret('password', 'New password (12 characters or more)', 'new-password')}
                        {secret('password_confirmation', 'New password again', 'new-password')}
                        <Button type="submit" variant="outline" className="self-start" disabled={password.processing}>
                            <KeyRound aria-hidden="true" />
                            Change password
                        </Button>
                    </div>
                </form>
            </div>
        </>
    );
}
