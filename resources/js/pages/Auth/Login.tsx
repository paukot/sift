import { Head, useForm, usePage } from '@inertiajs/react';
import { Funnel, LoaderCircle, LogIn } from 'lucide-react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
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
            <main className="relative flex min-h-svh items-center justify-center overflow-hidden px-4 py-12">
                <div
                    aria-hidden="true"
                    className="pointer-events-none absolute top-[-20%] left-1/2 size-[42rem] -translate-x-1/2 rounded-full bg-violet-500/15 blur-3xl"
                />
                <div
                    aria-hidden="true"
                    className="pointer-events-none absolute inset-0 bg-[radial-gradient(circle_at_1px_1px,rgb(255_255_255/0.05)_1px,transparent_0)] bg-size-[24px_24px] mask-[radial-gradient(ellipse_at_center,black_30%,transparent_75%)]"
                />

                <div className="relative flex w-full max-w-sm flex-col items-center gap-6">
                    <span className="flex size-12 items-center justify-center rounded-2xl bg-linear-to-br from-violet-400 to-indigo-500 text-violet-950 shadow-xl shadow-violet-500/25">
                        <Funnel className="size-6" aria-hidden="true" />
                    </span>

                    <Card className="w-full bg-card/80 backdrop-blur-xl">
                        <CardHeader className="text-center">
                            <CardTitle>
                                <h1 className="text-xl font-semibold tracking-tight">Log in to {appName}</h1>
                            </CardTitle>
                            <CardDescription>Your job market radar.</CardDescription>
                        </CardHeader>
                        <CardContent>
                            <form onSubmit={submit} className="flex flex-col gap-5" noValidate>
                                <div className="flex flex-col gap-2">
                                    <Label htmlFor="email">Email</Label>
                                    <Input
                                        id="email"
                                        name="email"
                                        type="email"
                                        autoComplete="username"
                                        required
                                        autoFocus
                                        value={data.email}
                                        onChange={(event) => setData('email', event.target.value)}
                                        aria-invalid={errors.email !== undefined}
                                        aria-describedby={errors.email !== undefined ? 'email-error' : undefined}
                                        className="h-9"
                                    />
                                    {errors.email !== undefined && (
                                        <p id="email-error" role="alert" className="text-sm text-destructive">
                                            {errors.email}
                                        </p>
                                    )}
                                </div>

                                <div className="flex flex-col gap-2">
                                    <Label htmlFor="password">Password</Label>
                                    <Input
                                        id="password"
                                        name="password"
                                        type="password"
                                        autoComplete="current-password"
                                        required
                                        value={data.password}
                                        onChange={(event) => setData('password', event.target.value)}
                                        aria-invalid={errors.password !== undefined}
                                        aria-describedby={errors.password !== undefined ? 'password-error' : undefined}
                                        className="h-9"
                                    />
                                    {errors.password !== undefined && (
                                        <p id="password-error" role="alert" className="text-sm text-destructive">
                                            {errors.password}
                                        </p>
                                    )}
                                </div>

                                <div className="flex items-center gap-2">
                                    <Checkbox
                                        id="remember"
                                        name="remember"
                                        checked={data.remember}
                                        onCheckedChange={(checked) => setData('remember', checked === true)}
                                    />
                                    <Label htmlFor="remember" className="font-normal">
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
