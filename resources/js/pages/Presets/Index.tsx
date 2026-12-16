import { Head, Link } from '@inertiajs/react';
import { CircleCheck, CircleDashed, Plus, SlidersHorizontal } from 'lucide-react';
import EmptyState from '@/components/EmptyState';
import LocalTime from '@/components/LocalTime';
import PageHeader from '@/components/PageHeader';
import { StatusPill } from '@/components/StatusBadges';
import type { PresetListItem, PresetsIndexPageProps } from '@/contracts/pages';
import { buttonVariants } from '@/components/ui/button';

function PresetRow({ preset }: { preset: PresetListItem }) {
    return (
        <tr>
            <th scope="row">
                <Link href={preset.urls.show} className="link">
                    {preset.name}
                </Link>
                {preset.description !== null && <div className="mt-0.5 text-xs text-muted-foreground">{preset.description}</div>}
                {preset.templateCode !== null && (
                    <div className="mt-0.5 text-xs text-muted-foreground">From template {preset.templateCode}</div>
                )}
            </th>
            <td>
                {preset.activeVersion === null ? (
                    <StatusPill tone="neutral" icon={CircleDashed}>
                        Not active
                    </StatusPill>
                ) : (
                    <>
                        <StatusPill tone="success" icon={CircleCheck}>
                            Version {preset.activeVersion.version} active
                        </StatusPill>
                        <div className="mt-1 text-xs text-muted-foreground">
                            Since <LocalTime value={preset.activeVersion.activatedAt} empty="unknown" />
                        </div>
                    </>
                )}
                {!preset.enabled && <div className="mt-1 text-xs font-medium text-warning">Disabled</div>}
            </td>
            <td>{preset.versionCount}</td>
            <td>{preset.priority}</td>
            <td className="font-medium tabular-nums">{preset.matchCount}</td>
        </tr>
    );
}

export default function PresetsIndex({ presets, urls }: PresetsIndexPageProps) {
    return (
        <>
            <Head title="Presets" />
            <PageHeader
                title="Presets"
                icon={SlidersHorizontal}
                description="A preset says which listings count as a match and how they are scored. Saved versions never change; a change is a new version that you preview, then activate."
                actions={
                    <Link href={urls.create} className={buttonVariants()}>
                        <Plus aria-hidden="true" />
                        New preset
                    </Link>
                }
            />

            {presets.length === 0 ? (
                <EmptyState icon={SlidersHorizontal} title="You have no presets yet.">
                    Create one, or install the shipped templates with{' '}
                    <code className="rounded bg-muted px-1 py-0.5 font-mono text-xs">php artisan presets:install-templates</code>.
                </EmptyState>
            ) : (
                <div className="relative overflow-x-auto rounded-xl border bg-card">
                    <table className="data-table text-left">
                        <caption>Your presets</caption>
                        <thead>
                            <tr>
                                <th scope="col">Preset</th>
                                <th scope="col">State</th>
                                <th scope="col">Versions</th>
                                <th scope="col">Priority</th>
                                <th scope="col">Open matches</th>
                            </tr>
                        </thead>
                        <tbody>
                            {presets.map((preset) => (
                                <PresetRow key={preset.id} preset={preset} />
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
        </>
    );
}
