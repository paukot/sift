import { Head, useForm, usePage } from '@inertiajs/react';
import { Funnel, LoaderCircle, LogIn } from 'lucide-react';
import type { FormEvent } from 'react';
import FormField from '@/components/FormField';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { LoginPageProps } from '@/contracts/pages';

export default function Login(_props: LoginPageProps) {
    const { appName, nav } = usePage().props;
    const { data, setData, post, processing, errors } = useForm({
        email: '',
        password: '',
        remember: false,
    });

    const submit = (event: FormEvent<HTMLFormElement>): void => {
        event.preventDefault();
        post(nav.login);
    };

    return (
        <>
            <Head title="Log in" />
            <main className="flex min-h-svh items-center justify-center px-4 py-12">
                <div className="flex w-full max-w-sm flex-col gap-8">
                    <div className="flex flex-col gap-3">
                        <span className="mb-3 flex size-10 items-center justify-center rounded-lg border border-border text-primary">
                            <Funnel className="size-5" aria-hidden="true" />
                        </span>
                        <p className="eyebrow">Job market radar</p>
                        <h1 className="text-3xl font-normal tracking-[-0.025em] text-foreground">Log in to {appName}</h1>
                    </div>

                    <Card className="bg-surface-subtle">
                        <CardContent>
                            <form onSubmit={submit} className="flex flex-col gap-5" noValidate>
                                <FormField label="Email" htmlFor="email" error={errors.email} required>
                                    <Input
                                        id="email"
                                        className="h-11 bg-background"
                                        name="email"
                                        type="email"
                                        autoComplete="username"
                                        required
                                        autoFocus
                                        value={data.email}
                                        onChange={(event) => setData('email', event.target.value)}
                                        aria-invalid={errors.email !== undefined}
                                    />
                                </FormField>

                                <FormField label="Password" htmlFor="password" error={errors.password} required>
                                    <Input
                                        id="password"
                                        className="h-11 bg-background"
                                        name="password"
                                        type="password"
                                        autoComplete="current-password"
                                        required
                                        value={data.password}
                                        onChange={(event) => setData('password', event.target.value)}
                                        aria-invalid={errors.password !== undefined}
                                    />
                                </FormField>

                                <div className="flex items-center gap-2.5">
                                    <Checkbox
                                        id="remember"
                                        name="remember"
                                        checked={data.remember}
                                        onCheckedChange={(checked) => setData('remember', checked === true)}
                                    />
                                    <Label htmlFor="remember" className="font-normal text-foreground-secondary">
                                        Remember me
                                    </Label>
                                </div>

                                <Button type="submit" size="lg" disabled={processing} className="w-full">
                                    {processing ? (
                                        <LoaderCircle className="animate-spin" aria-hidden="true" />
                                    ) : (
                                        <LogIn aria-hidden="true" />
                                    )}
                                    {processing ? 'Logging in…' : 'Log in'}
                                </Button>
                            </form>
                        </CardContent>
                    </Card>
                </div>
            </main>
        </>
    );
}
