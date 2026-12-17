import { Head, Link } from '@inertiajs/react';
import { Archive, CircleCheck, CircleDashed, Pencil, Plus, SlidersHorizontal } from 'lucide-react';
import DataTable from '@/components/DataTable';
import EmptyState from '@/components/EmptyState';
import LocalTime from '@/components/LocalTime';
import PageHeader from '@/components/PageHeader';
import PresetActions, { PresetEnabledSwitch } from '@/components/PresetActions';
import { StatusPill } from '@/components/StatusBadges';
import { buttonVariants } from '@/components/ui/button';
import type { PresetListItem, PresetsIndexPageProps } from '@/contracts/pages';

function PresetRow({ preset }: { preset: PresetListItem }) {
    const isArchived = preset.archivedAt !== null;

    return (
        <tr>
            <th scope="row" className="min-w-64">
                <Link href={preset.urls.show} className="link font-medium">
                    {preset.name}
                </Link>
                {preset.description !== null && <div className="mt-0.5 text-xs leading-5 text-muted-foreground">{preset.description}</div>}
                {preset.templateCode !== null && (
                    <div className="mt-0.5 text-xs leading-5 text-muted-foreground">From template {preset.templateCode}</div>
                )}
            </th>
            <td>
                {isArchived ? (
                    <div className="flex flex-col gap-1">
                        <StatusPill tone="neutral" icon={Archive}>
                            Archived
                        </StatusPill>
                        <div className="text-xs leading-5 text-muted-foreground">
                            <LocalTime value={preset.archivedAt} />
                        </div>
                    </div>
                ) : (
                    <PresetEnabledSwitch name={preset.name} enabled={preset.enabled} url={preset.urls.enabled} />
                )}
            </td>
            <td>
                <div className="flex flex-col gap-1">
                    {preset.activeVersion === null ? (
                        <StatusPill tone="neutral" icon={CircleDashed}>
                            Not active
                        </StatusPill>
                    ) : (
                        <>
                            <StatusPill tone="success" icon={CircleCheck}>
                                Version {preset.activeVersion.version}
                            </StatusPill>
                            <div className="text-xs leading-5 text-muted-foreground">
                                Since <LocalTime value={preset.activeVersion.activatedAt} empty="unknown" />
                            </div>
                        </>
                    )}
                    {preset.versionCount > 1 && <div className="text-xs leading-5 text-muted-foreground">{preset.versionCount} versions</div>}
                </div>
            </td>
            <td className="tabular-nums text-foreground">{preset.priority}</td>
            <td className="font-semibold tabular-nums text-foreground">{preset.matchCount}</td>
            <td>
                <div className="flex justify-end gap-1.5">
                    {!isArchived && (
                        <Link
                            href={preset.urls.edit}
                            className={buttonVariants({ variant: 'outline', size: 'icon-sm' })}
                            aria-label={`Edit ${preset.name}`}
                            title="Edit"
                        >
                            <Pencil aria-hidden="true" />
                        </Link>
                    )}
                    <PresetActions name={preset.name} urls={preset.urls} archived={isArchived} compact />
                </div>
            </td>
        </tr>
    );
}

export default function PresetsIndex({ presets, showArchived, archivedCount, urls }: PresetsIndexPageProps) {
    return (
        <>
            <Head title="Presets" />
            <PageHeader
                title="Presets"
                icon={SlidersHorizontal}
                description="A preset says which listings count as a match and how they are scored. Saving a change applies it at once, and earlier versions stay in its history."
                actions={
                    <>
                        {(archivedCount > 0 || showArchived) && (
                            <Link
                                href={showArchived ? urls.index : `${urls.index}?archived=1`}
                                className={buttonVariants({ variant: 'outline' })}
                                preserveScroll
                            >
                                <Archive aria-hidden="true" />
                                {showArchived ? 'Hide archived' : `Show archived (${archivedCount})`}
                            </Link>
                        )}
                        <Link href={urls.create} className={buttonVariants()}>
                            <Plus aria-hidden="true" />
                            New preset
                        </Link>
                    </>
                }
            />

            {presets.length === 0 ? (
                <EmptyState icon={SlidersHorizontal} title={archivedCount > 0 ? 'All your presets are archived.' : 'You have no presets yet.'}>
                    Create one, or install the shipped templates with{' '}
                    <code className="rounded bg-muted px-1.5 py-0.5 font-mono text-xs text-foreground">
                        php artisan presets:install-templates
                    </code>
                    .
                </EmptyState>
            ) : (
                <DataTable label="Presets table, scrollable" caption="Your presets">
                    <thead>
                        <tr>
                            <th scope="col" className="min-w-64">
                                Preset
                            </th>
                            <th scope="col">Matching</th>
                            <th scope="col">Version</th>
                            <th scope="col">Priority</th>
                            <th scope="col">Open matches</th>
                            <th scope="col">
                                <span className="sr-only">Actions</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        {presets.map((preset) => (
                            <PresetRow key={preset.id} preset={preset} />
                        ))}
                    </tbody>
                </DataTable>
            )}
        </>
    );
}
