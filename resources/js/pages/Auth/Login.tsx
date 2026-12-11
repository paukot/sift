import { Head, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import type { LoginPageProps } from '@/contracts/pages';

const focusRing =
    'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-600';

export default function Login(_props: LoginPageProps) {
    const { appName, urls } = usePage().props;
    const { data, setData, post, processing, errors } = useForm({
        email: '',
        password: '',
        remember: false,
    });

    const submit = (event: FormEvent<HTMLFormElement>): void => {
        event.preventDefault();
        post(urls.login);
    };

    return (
        <>
            <Head title="Log in" />
            <main className="mx-auto flex min-h-screen w-full max-w-sm flex-col justify-center gap-6 px-4">
                <h1 className="text-2xl font-semibold">Log in to {appName}</h1>

                <form onSubmit={submit} className="flex flex-col gap-4" noValidate>
                    <div className="flex flex-col gap-1">
                        <label htmlFor="email" className="text-sm font-medium">
                            Email
                        </label>
                        <input
                            id="email"
                            name="email"
                            type="email"
                            autoComplete="username"
                            required
                            value={data.email}
                            onChange={(event) => setData('email', event.target.value)}
                            aria-invalid={errors.email !== undefined}
                            aria-describedby={errors.email !== undefined ? 'email-error' : undefined}
                            className={`rounded-md border border-slate-300 bg-white px-3 py-2 ${focusRing}`}
                        />
                        {errors.email !== undefined && (
                            <p id="email-error" role="alert" className="text-sm text-red-700">
                                {errors.email}
                            </p>
                        )}
                    </div>

                    <div className="flex flex-col gap-1">
                        <label htmlFor="password" className="text-sm font-medium">
                            Password
                        </label>
                        <input
                            id="password"
                            name="password"
                            type="password"
                            autoComplete="current-password"
                            required
                            value={data.password}
                            onChange={(event) => setData('password', event.target.value)}
                            aria-invalid={errors.password !== undefined}
                            aria-describedby={errors.password !== undefined ? 'password-error' : undefined}
                            className={`rounded-md border border-slate-300 bg-white px-3 py-2 ${focusRing}`}
                        />
                        {errors.password !== undefined && (
                            <p id="password-error" role="alert" className="text-sm text-red-700">
                                {errors.password}
                            </p>
                        )}
                    </div>

                    <div className="flex items-center gap-2">
                        <input
                            id="remember"
                            name="remember"
                            type="checkbox"
                            checked={data.remember}
                            onChange={(event) => setData('remember', event.target.checked)}
                            className={`size-4 rounded border-slate-300 ${focusRing}`}
                        />
                        <label htmlFor="remember" className="text-sm">
                            Remember me
                        </label>
                    </div>

                    <button
                        type="submit"
                        disabled={processing}
                        className={`rounded-md bg-indigo-600 px-4 py-2 font-medium text-white hover:bg-indigo-700 disabled:opacity-50 ${focusRing}`}
                    >
                        {processing ? 'Logging in...' : 'Log in'}
                    </button>
                </form>
            </main>
        </>
    );
}
