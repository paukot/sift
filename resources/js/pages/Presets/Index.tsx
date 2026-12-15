import { Head, Link } from '@inertiajs/react';
import LocalTime from '@/components/LocalTime';
import type { PresetListItem, PresetsIndexPageProps } from '@/contracts/pages';
import { buttonPrimary, focusRing } from '@/lib/ui';

function PresetRow({ preset }: { preset: PresetListItem }) {
    return (
        <tr className="align-top">
            <th scope="row" className="px-4 py-3 text-left font-normal">
                <Link href={preset.urls.show} className={`font-medium text-indigo-700 underline ${focusRing}`}>
                    {preset.name}
                </Link>
                {preset.description !== null && <div className="mt-0.5 text-xs text-slate-700">{preset.description}</div>}
                {preset.templateCode !== null && (
                    <div className="mt-0.5 text-xs text-slate-500">From template {preset.templateCode}</div>
                )}
            </th>
            <td className="px-4 py-3 text-sm">
                {preset.activeVersion === null ? (
                    <span className="inline-flex items-center gap-1 rounded-full border border-slate-300 bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-800">
                        <span aria-hidden="true">○</span>
                        Not active
                    </span>
                ) : (
                    <>
                        <span className="inline-flex items-center gap-1 rounded-full border border-green-300 bg-green-50 px-2 py-0.5 text-xs font-medium text-green-900">
                            <span aria-hidden="true">✓</span>
                            Version {preset.activeVersion.version} active
                        </span>
                        <div className="mt-1 text-xs text-slate-600">
                            Since <LocalTime value={preset.activeVersion.activatedAt} empty="unknown" />
                        </div>
                    </>
                )}
                {!preset.enabled && <div className="mt-1 text-xs font-medium text-amber-900">Disabled</div>}
            </td>
            <td className="px-4 py-3 text-sm">{preset.versionCount}</td>
            <td className="px-4 py-3 text-sm">{preset.priority}</td>
            <td className="px-4 py-3 text-sm font-medium">{preset.matchCount}</td>
        </tr>
    );
}

export default function PresetsIndex({ presets, urls }: PresetsIndexPageProps) {
    return (
        <>
            <Head title="Presets" />
            <div className="flex flex-wrap items-baseline justify-between gap-4">
                <div>
                    <h1 className="text-2xl font-semibold">Presets</h1>
                    <p className="mt-1 text-sm text-slate-700">
                        A preset says which listings count as a match and how they are scored. Saved versions never change; a
                        change is a new version that you preview, then activate.
                    </p>
                </div>
                <Link href={urls.create} className={buttonPrimary}>
                    New preset
                </Link>
            </div>

            {presets.length === 0 ? (
                <div className="mt-8 rounded-lg border border-dashed border-slate-300 bg-white px-6 py-10 text-center">
                    <p className="font-medium text-slate-900">You have no presets yet.</p>
                    <p className="mt-1 text-sm text-slate-700">
                        Create one, or install the shipped templates with{' '}
                        <code className="rounded bg-slate-100 px-1 py-0.5 font-mono text-xs">php artisan presets:install-templates</code>.
                    </p>
                </div>
            ) : (
                <div className="mt-6 overflow-x-auto rounded-lg border border-slate-200 bg-white">
                    <table className="w-full text-left">
                        <caption className="sr-only">Your presets</caption>
                        <thead className="border-b border-slate-200 bg-slate-50 text-xs uppercase tracking-wide text-slate-600">
                            <tr>
                                <th scope="col" className="px-4 py-2 font-medium">
                                    Preset
                                </th>
                                <th scope="col" className="px-4 py-2 font-medium">
                                    State
                                </th>
                                <th scope="col" className="px-4 py-2 font-medium">
                                    Versions
                                </th>
                                <th scope="col" className="px-4 py-2 font-medium">
                                    Priority
                                </th>
                                <th scope="col" className="px-4 py-2 font-medium">
                                    Open matches
                                </th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-200">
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
