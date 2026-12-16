import { Head, Link, router, useHttp } from '@inertiajs/react';
import { useState } from 'react';
import ConfirmDialog from '@/components/ConfirmDialog';
import LocalTime from '@/components/LocalTime';
import PresetPreviewPanel from '@/components/PresetPreviewPanel';
import type { PresetPreviewResult, PresetShowPageProps, PresetVersionItem } from '@/contracts/pages';
import { buttonPrimary, buttonSecondary, focusRing } from '@/lib/ui';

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
        <li className="rounded-lg border border-slate-200 bg-white p-4">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h3 className="flex flex-wrap items-center gap-2 text-base font-semibold">
                        Version {version.version}
                        {version.isActive && (
                            <span className="inline-flex items-center gap-1 rounded-full border border-green-300 bg-green-50 px-2 py-0.5 text-xs font-medium text-green-900">
                                <span aria-hidden="true">✓</span>
                                Active
                            </span>
                        )}
                    </h3>
                    <p className="mt-0.5 text-xs text-slate-600">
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
                    <button type="button" onClick={runPreview} disabled={preview.processing} className={buttonSecondary}>
                        {preview.processing ? 'Previewing...' : result === null ? 'Preview' : 'Preview again'}
                    </button>
                    <Link href={version.urls.edit} className={buttonSecondary}>
                        New version from this
                    </Link>
                    {!version.isActive && (
                        <button type="button" onClick={() => onActivate(version)} className={buttonPrimary}>
                            {version.isRollback ? 'Roll back to this version' : 'Activate'}
                        </button>
                    )}
                </div>
            </div>

            <dl className="mt-3 grid gap-x-6 gap-y-1 text-sm md:grid-cols-2">
                <div className="flex gap-2">
                    <dt className="text-slate-600">Roles</dt>
                    <dd>{version.summary.roles.length === 0 ? 'any' : version.summary.roles.join(', ')}</dd>
                </div>
                <div className="flex gap-2">
                    <dt className="text-slate-600">Required skills</dt>
                    <dd>{version.summary.requiredSkills.length === 0 ? 'none' : version.summary.requiredSkills.join(', ')}</dd>
                </div>
                <div className="flex gap-2">
                    <dt className="text-slate-600">Work modes</dt>
                    <dd>{version.summary.workModes.length === 0 ? 'any' : version.summary.workModes.join(', ')}</dd>
                </div>
                <div className="flex gap-2">
                    <dt className="text-slate-600">Thresholds</dt>
                    <dd>
                        selected from {version.summary.eligibilityThreshold}, alert from {version.summary.notificationThreshold}
                    </dd>
                </div>
            </dl>

            <details className="mt-3">
                <summary className={`cursor-pointer text-xs font-medium text-indigo-700 ${focusRing}`}>Show the configuration</summary>
                <pre className="mt-2 max-h-96 overflow-auto rounded-md bg-slate-50 p-3 font-mono text-xs">{version.configurationJson}</pre>
            </details>

            <div aria-live="polite">
                {failure !== null && (
                    <p role="alert" className="mt-3 rounded-md border border-red-300 bg-red-50 px-4 py-2 text-sm text-red-900">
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
            <div>
                <Link href={urls.index} className={`text-sm text-indigo-700 underline ${focusRing}`}>
                    ← Presets
                </Link>
                <div className="mt-2 flex flex-wrap items-baseline justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-semibold">{preset.name}</h1>
                        {preset.description !== null && <p className="mt-1 text-sm text-slate-700">{preset.description}</p>}
                        <p className="mt-1 text-sm text-slate-700">
                            Priority {preset.priority} · {preset.matchCount} open {preset.matchCount === 1 ? 'match' : 'matches'} in your
                            feed
                            {!preset.enabled && ' · disabled'}
                        </p>
                    </div>
                    <div className="flex gap-2">
                        <a href={urls.export} className={buttonSecondary}>
                            Download JSON
                        </a>
                        <Link href={urls.newVersion} className={buttonPrimary}>
                            New version
                        </Link>
                    </div>
                </div>
                {activeVersionId === null && (
                    <p role="status" className="mt-4 rounded-md border border-amber-300 bg-amber-50 px-4 py-2 text-sm text-amber-900">
                        <span aria-hidden="true">! </span>
                        No version is active, so this preset selects nothing yet. Preview a version, then activate it.
                    </p>
                )}
            </div>

            <h2 className="mt-8 text-lg font-semibold">Version history</h2>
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
