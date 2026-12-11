/**
 * Props shared with every Inertia page by App\Http\Middleware\HandleInertiaRequests.
 */
export type AuthUser = {
    id: string;
    name: string;
    email: string;
};

export type FlashMessages = {
    success: string | null;
    error: string | null;
};

export type SharedProps = {
    appName: string;
    auth: {
        user: AuthUser | null;
    };
    flash: FlashMessages;
};

/**
 * Props specific to each page component, keyed by the Inertia component name.
 * Pages without page-specific props use an empty object.
 */
export type LoginPageProps = Record<string, never>;

export type DashboardPageProps = Record<string, never>;
