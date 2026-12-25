import { Head, Link, router, useHttp } from '@inertiajs/react';
import { Archive, CircleAlert, CircleCheck, Download, LoaderCircle, Pencil, SlidersHorizontal, TriangleAlert } from 'lucide-react';
import { useState } from 'react';
import BackLink from '@/components/BackLink';
import { FactItem, FactList } from '@/components/FactList';
import LocalTime from '@/components/LocalTime';
import PageHeader from '@/components/PageHeader';
import PresetActions, { PresetEnabledSwitch } from '@/components/PresetActions';
import PresetPreviewPanel from '@/components/PresetPreviewPanel';
import SectionHeader from '@/components/SectionHeader';
import { StatusPill } from '@/components/StatusBadges';
import { Alert, AlertTitle } from '@/components/ui/alert';
import { Button, buttonVariants } from '@/components/ui/button';
import type { PresetPreviewResult, PresetShowPageProps, PresetVersionItem } from '@/contracts/pages';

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
        <li className="flex flex-col gap-4 p-5 sm:p-6">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="flex flex-col gap-1">
                    <h3 className="flex flex-wrap items-center gap-2 text-base font-semibold text-foreground">
                        <span>Version {version.version}</span>
                        {version.isActive && (
                            <StatusPill tone="success" icon={CircleCheck}>
                                Active
                            </StatusPill>
                        )}
                    </h3>
                    <p className="text-xs leading-5 text-muted-foreground">
                        Created <LocalTime value={version.createdAt} /> ·{' '}
                        {version.activatedAt === null ? (
                            'never activated'
                        ) : (
                            <>
                                first activated <LocalTime value={version.activatedAt} />
                            </>
                        )}{' '}
                        · <span className="num">{version.shortHash}</span>
                    </p>
                </div>

                <div className="flex flex-wrap items-center gap-2">
                    <Button type="button" variant="outline" size="sm" onClick={runPreview} disabled={preview.processing}>
                        {preview.processing && <LoaderCircle className="animate-spin" aria-hidden="true" />}
                        {preview.processing ? 'Previewing…' : result === null ? 'Preview' : 'Preview again'}
                    </Button>
                    {!archived && (
                        <Link href={version.urls.edit} className={buttonVariants({ variant: 'outline', size: 'sm' })}>
                            Edit from this version
                        </Link>
                    )}
                    {!archived && !version.isActive && (
                        <Button type="button" variant="outline" size="sm" onClick={activate} disabled={activating}>
                            {activating && <LoaderCircle className="animate-spin" aria-hidden="true" />}
                            {activating ? 'Working…' : version.isRollback ? 'Roll back to this version' : 'Activate'}
                        </Button>
                    )}
                </div>
            </div>

            <FactList columns={2}>
                <FactItem term="Roles" layout="inline">
                    {version.summary.roles.length === 0 ? 'any' : version.summary.roles.join(', ')}
                </FactItem>
                <FactItem term="Required skills" layout="inline">
                    {version.summary.requiredSkills.length === 0 ? 'none' : version.summary.requiredSkills.join(', ')}
                </FactItem>
                <FactItem term="Work modes" layout="inline">
                    {version.summary.workModes.length === 0 ? 'any' : version.summary.workModes.join(', ')}
                </FactItem>
                <FactItem term="Thresholds" layout="inline">
                    selected from {version.summary.eligibilityThreshold}, alert from {version.summary.notificationThreshold}
                </FactItem>
            </FactList>

            <details>
                <summary className="text-sm font-medium text-ring">Show the configuration</summary>
                <pre className="relative mt-3 max-h-96 overflow-auto rounded-lg bg-surface-subtle p-4 font-mono text-[13px] leading-6 text-foreground-secondary">
                    {version.configurationJson}
                </pre>
            </details>

            <div aria-live="polite" className="flex flex-col gap-3 empty:hidden">
                {failure !== null && (
                    <Alert variant="destructive">
                        <CircleAlert aria-hidden="true" />
                        <AlertTitle className="font-normal">{failure}</AlertTitle>
                    </Alert>
                )}
                {result !== null && <PresetPreviewPanel result={result} />}
            </div>
        </li>
    );
}

export default function PresetShow({ preset, activeVersionId, versions, urls }: PresetShowPageProps) {
    const isArchived = preset.archivedAt !== null;

    return (
        <>
            <Head title={preset.name} />

            <div className="flex flex-col gap-3">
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
                            Priority <span className="num">{preset.priority}</span> · <span className="num">{preset.matchCount}</span> open {preset.matchCount === 1 ? 'match' : 'matches'} in your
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
                        <div className="pt-1">
                            <PresetEnabledSwitch name={preset.name} enabled={preset.enabled} url={urls.enabled} />
                        </div>
                    )}
                </PageHeader>
            </div>

            {isArchived ? (
                <Alert role="status" variant="info">
                    <Archive aria-hidden="true" />
                    <AlertTitle className="font-normal">
                        Archived <LocalTime value={preset.archivedAt} />. It matches nothing and cannot be changed; duplicate it to
                        work with a copy.
                    </AlertTitle>
                </Alert>
            ) : activeVersionId === null ? (
                <Alert role="status" variant="warning">
                    <TriangleAlert aria-hidden="true" />
                    <AlertTitle className="font-normal">
                        No version is active, so this preset selects nothing yet. Edit and save it, or activate a version below.
                    </AlertTitle>
                </Alert>
            ) : (
                !preset.enabled && (
                    <Alert role="status" variant="warning">
                        <TriangleAlert aria-hidden="true" />
                        <AlertTitle className="font-normal">
                            This preset is switched off: it is not evaluated and has no matches in the feed.
                        </AlertTitle>
                    </Alert>
                )
            )}

            <section aria-labelledby="versions-heading" className="flex flex-col gap-4">
                <SectionHeader id="versions-heading" title="Version history" />
                <ul className="divide-y divide-border rounded-xl border border-border bg-card">
                    {versions.map((version) => (
                        <VersionCard key={version.id} version={version} archived={isArchived} />
                    ))}
                </ul>
            </section>
        </>
    );
}
