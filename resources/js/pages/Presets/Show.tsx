import { Head, Link, router, useHttp } from '@inertiajs/react';
import { useState } from 'react';
import { Archive, CircleCheck, Download, Pencil, SlidersHorizontal, TriangleAlert } from 'lucide-react';
import BackLink from '@/components/BackLink';
import LocalTime from '@/components/LocalTime';
import PageHeader from '@/components/PageHeader';
import PresetActions, { PresetEnabledSwitch } from '@/components/PresetActions';
import { StatusPill } from '@/components/StatusBadges';
import { Alert, AlertTitle } from '@/components/ui/alert';
import PresetPreviewPanel from '@/components/PresetPreviewPanel';
import type { PresetPreviewResult, PresetShowPageProps, PresetVersionItem } from '@/contracts/pages';
import { buttonVariants } from '@/components/ui/button';

function VersionCard({ version, archived }: { version: PresetVersionItem; archived: boolean }) {
    const preview = useHttp<Record<string, never>, PresetPreviewResult>({});
    const [activating, setActivating] = useState(false);
    const [result, setResult] = useState<PresetPreviewResult | null>(null);
    const [failure, setFailure] = useState<string | null>(null);

    // One click: the other version stays in the history, so switching back is one click too.
    const activate = () =>
        router.post(
            version.urls.activate,
            { confirm: true },
            { preserveScroll: true, onStart: () => setActivating(true), onFinish: () => setActivating(false) },
        );

    const runPreview = () => {
        setFailure(null);
        preview
            .post(version.urls.preview)
            .then(setResult)
            .catch(() => setFailure('The preview could not run. Try again.'));
    };

    return (
        <li className="rounded-xl border bg-card p-5">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h3 className="flex flex-wrap items-center gap-2 text-base font-semibold">
                        Version {version.version}
                        {version.isActive && (
                            <StatusPill tone="success" icon={CircleCheck}>
                                Active
                            </StatusPill>
                        )}
                    </h3>
                    <p className="mt-0.5 text-xs text-muted-foreground">
                        Created <LocalTime value={version.createdAt} /> · {' '}
                        {version.activatedAt === null ? (
                            'never activated'
                        ) : (
                            <>
                                first activated <LocalTime value={version.activatedAt} />
                            </>
                        )}{' '}
                        · <span className="font-mono">{version.shortHash}</span>
                    </p>
                </div>

                <div className="flex flex-wrap items-center gap-2">
                    <button type="button" onClick={runPreview} disabled={preview.processing} className={buttonVariants({ variant: 'outline' })}>
                        {preview.processing ? 'Previewing...' : result === null ? 'Preview' : 'Preview again'}
                    </button>
                    {!archived && (
                        <Link href={version.urls.edit} className={buttonVariants({ variant: 'outline' })}>
                            Edit from this version
                        </Link>
                    )}
                    {!archived && !version.isActive && (
                        <button type="button" onClick={activate} disabled={activating} className={buttonVariants()}>
                            {activating ? 'Working…' : version.isRollback ? 'Roll back to this version' : 'Activate'}
                        </button>
                    )}
                </div>
            </div>

            <dl className="mt-3 grid gap-x-6 gap-y-1 text-sm md:grid-cols-2">
                <div className="flex gap-2">
                    <dt className="text-muted-foreground">Roles</dt>
                    <dd>{version.summary.roles.length === 0 ? 'any' : version.summary.roles.join(', ')}</dd>
                </div>
                <div className="flex gap-2">
                    <dt className="text-muted-foreground">Required skills</dt>
                    <dd>{version.summary.requiredSkills.length === 0 ? 'none' : version.summary.requiredSkills.join(', ')}</dd>
                </div>
                <div className="flex gap-2">
                    <dt className="text-muted-foreground">Work modes</dt>
                    <dd>{version.summary.workModes.length === 0 ? 'any' : version.summary.workModes.join(', ')}</dd>
                </div>
                <div className="flex gap-2">
                    <dt className="text-muted-foreground">Thresholds</dt>
                    <dd>
                        selected from {version.summary.eligibilityThreshold}, alert from {version.summary.notificationThreshold}
                    </dd>
                </div>
            </dl>

            <details className="mt-3">
                <summary className="cursor-pointer text-xs font-medium text-primary">Show the configuration</summary>
                <pre className="relative mt-2 max-h-96 overflow-auto rounded-md bg-muted/40 p-3 font-mono text-xs">{version.configurationJson}</pre>
            </details>

            <div aria-live="polite">
                {failure !== null && (
                    <p role="alert" className="mt-3 rounded-md border border-destructive/30 bg-destructive/10 px-4 py-2 text-sm text-destructive">
                        {failure}
                    </p>
                )}
                {result !== null && (
                    <div className="mt-4">
                        <PresetPreviewPanel result={result} />
                    </div>
                )}
            </div>
        </li>
    );
}

export default function PresetShow({ preset, activeVersionId, versions, urls }: PresetShowPageProps) {
    const isArchived = preset.archivedAt !== null;

    return (
        <>
            <Head title={preset.name} />
            <BackLink href={urls.index}>Back to presets</BackLink>
            <PageHeader
                title={preset.name}
                icon={SlidersHorizontal}
                description={
                    <>
                        {preset.description !== null && (
                            <>
                                {preset.description}
                                <br />
                            </>
                        )}
                        Priority {preset.priority} · {preset.matchCount} open {preset.matchCount === 1 ? 'match' : 'matches'} in your
                        feed
                    </>
                }
                actions={
                    <>
                        {!isArchived && (
                            <Link href={urls.newVersion} className={buttonVariants()}>
                                <Pencil aria-hidden="true" />
                                Edit
                            </Link>
                        )}
                        <PresetActions name={preset.name} urls={urls} archived={isArchived} />
                        <a href={urls.export} className={buttonVariants({ variant: 'outline' })}>
                            <Download aria-hidden="true" />
                            Download JSON
                        </a>
                    </>
                }
            >
                {!isArchived && (
                    <div className="mt-1">
                        <PresetEnabledSwitch name={preset.name} enabled={preset.enabled} url={urls.enabled} />
                    </div>
                )}
            </PageHeader>

            {isArchived ? (
                <Alert role="status">
                    <Archive aria-hidden="true" />
                    <AlertTitle className="font-normal">
                        Archived <LocalTime value={preset.archivedAt} />. It matches nothing and cannot be changed; duplicate it to
                        work with a copy.
                    </AlertTitle>
                </Alert>
            ) : activeVersionId === null ? (
                <Alert role="status" className="border-warning/30 bg-warning/10 text-warning">
                    <TriangleAlert aria-hidden="true" />
                    <AlertTitle className="font-normal text-foreground">
                        No version is active, so this preset selects nothing yet. Edit and save it, or activate a version below.
                    </AlertTitle>
                </Alert>
            ) : (
                !preset.enabled && (
                    <Alert role="status" className="border-warning/30 bg-warning/10 text-warning">
                        <TriangleAlert aria-hidden="true" />
                        <AlertTitle className="font-normal text-foreground">
                            This preset is switched off: it is not evaluated and has no matches in the feed.
                        </AlertTitle>
                    </Alert>
                )
            )}

            <h2 className="mt-8 text-base font-semibold">Version history</h2>
            <ul className="mt-3 flex flex-col gap-4">
                {versions.map((version) => (
                    <VersionCard key={version.id} version={version} archived={isArchived} />
                ))}
            </ul>
        </>
    );
}
