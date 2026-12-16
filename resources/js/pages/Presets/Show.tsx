import { Head, Link, router, useHttp } from '@inertiajs/react';
import { useState } from 'react';
import ConfirmDialog from '@/components/ConfirmDialog';
import { CircleCheck, Download, Plus, SlidersHorizontal, TriangleAlert } from 'lucide-react';
import BackLink from '@/components/BackLink';
import LocalTime from '@/components/LocalTime';
import PageHeader from '@/components/PageHeader';
import { StatusPill } from '@/components/StatusBadges';
import { Alert, AlertTitle } from '@/components/ui/alert';
import PresetPreviewPanel from '@/components/PresetPreviewPanel';
import type { PresetPreviewResult, PresetShowPageProps, PresetVersionItem } from '@/contracts/pages';
import { buttonVariants } from '@/components/ui/button';

function VersionCard({ version, onActivate }: { version: PresetVersionItem; onActivate: (version: PresetVersionItem) => void }) {
    const preview = useHttp<Record<string, never>, PresetPreviewResult>({});
    const [result, setResult] = useState<PresetPreviewResult | null>(null);
    const [failure, setFailure] = useState<string | null>(null);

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
                    <Link href={version.urls.edit} className={buttonVariants({ variant: 'outline' })}>
                        New version from this
                    </Link>
                    {!version.isActive && (
                        <button type="button" onClick={() => onActivate(version)} className={buttonVariants()}>
                            {version.isRollback ? 'Roll back to this version' : 'Activate'}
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
    const [target, setTarget] = useState<PresetVersionItem | null>(null);
    const [processing, setProcessing] = useState(false);

    const activate = () => {
        if (target === null) {
            return;
        }

        setProcessing(true);
        router.post(
            target.urls.activate,
            { confirm: true },
            {
                preserveScroll: true,
                onFinish: () => {
                    setProcessing(false);
                    setTarget(null);
                },
            },
        );
    };

    const isRollback = target?.isRollback === true;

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
                        {!preset.enabled && ' · disabled'}
                    </>
                }
                actions={
                    <>
                        <a href={urls.export} className={buttonVariants({ variant: 'outline' })}>
                            <Download aria-hidden="true" />
                            Download JSON
                        </a>
                        <Link href={urls.newVersion} className={buttonVariants()}>
                            <Plus aria-hidden="true" />
                            New version
                        </Link>
                    </>
                }
            />
            {activeVersionId === null && (
                <Alert role="status" className="border-warning/30 bg-warning/10 text-warning">
                    <TriangleAlert aria-hidden="true" />
                    <AlertTitle className="font-normal text-foreground">
                        No version is active, so this preset selects nothing yet. Preview a version, then activate it.
                    </AlertTitle>
                </Alert>
            )}

            <h2 className="mt-8 text-base font-semibold">Version history</h2>
            <ul className="mt-3 flex flex-col gap-4">
                {versions.map((version) => (
                    <VersionCard key={version.id} version={version} onActivate={setTarget} />
                ))}
            </ul>

            <ConfirmDialog
                open={target !== null}
                title={isRollback ? `Roll back to version ${target?.version ?? ''}?` : `Activate version ${target?.version ?? ''}?`}
                description={`${isRollback ? 'This returns the preset to an older version.' : 'This makes the version the one that scores listings.'} Every stored listing is re-evaluated in the background, and the feed changes as that finishes. Earlier evaluations are kept, and you can switch back at any time.`}
                confirmLabel={isRollback ? 'Roll back' : 'Activate'}
                confirmTone="primary"
                processing={processing}
                onConfirm={activate}
                onCancel={() => setTarget(null)}
            />
        </>
    );
}
