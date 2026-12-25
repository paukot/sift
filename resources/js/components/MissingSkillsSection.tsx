import { Link } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useId } from 'react';
import DataTable from '@/components/DataTable';
import SectionHeader from '@/components/SectionHeader';
import { buttonVariants } from '@/components/ui/button';
import type { MissingSkills } from '@/contracts/pages';

/**
 * What the jobs in the feed ask for and each preset does not name. A skill the user already has goes into the preset
 * from here; what is left is what is worth learning.
 */
export default function MissingSkillsSection({ presets }: { presets: MissingSkills[] }) {
    const headingId = useId();

    return (
        <section aria-labelledby={headingId} className="flex flex-col gap-5">
            <SectionHeader
                id={headingId}
                title="Skills worth learning"
                description="Required by jobs in your feed today and not named in the preset that found them. If you know one already, add it and those jobs score higher. The filters above do not apply here."
            />
            {presets.length === 0 ? (
                <p className="text-sm text-muted-foreground">Nothing yet: your feed has no open jobs.</p>
            ) : (
                <div className="grid items-start gap-6 lg:grid-cols-2">
                    {presets.map((preset) => (
                        <PresetSkills key={preset.presetName} preset={preset} />
                    ))}
                </div>
            )}
        </section>
    );
}

function PresetSkills({ preset }: { preset: MissingSkills }) {
    return (
        <div className="flex min-w-0 flex-col gap-3">
            <h3 className="text-sm font-semibold text-foreground">
                {preset.presetName}
                <span className="num ml-2 font-normal text-muted-foreground">
                    {preset.jobs} open {preset.jobs === 1 ? 'job' : 'jobs'}
                </span>
            </h3>
            {preset.skills.length === 0 ? (
                <p className="text-sm text-muted-foreground">The preset names every skill these jobs require.</p>
            ) : (
                <DataTable label={`Skills missing from ${preset.presetName}, scrollable`} density="compact">
                    <thead>
                        <tr>
                            <th scope="col">Skill</th>
                            <th scope="col">Jobs that require it</th>
                            <th scope="col">
                                <span className="sr-only">Add to the preset</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        {preset.skills.map((skill) => (
                            <tr key={skill.name}>
                                <th scope="row" className="font-medium text-foreground">
                                    {skill.name}
                                </th>
                                <td className="w-1/2">
                                    <div className="flex items-center gap-3">
                                        <span className="num w-6 text-right text-foreground">{skill.jobs}</span>
                                        <span className="h-1.5 flex-1 rounded-full bg-muted" aria-hidden="true">
                                            <span
                                                className="block h-full rounded-full bg-chart-1"
                                                style={{ width: `${(skill.jobs / preset.jobs) * 100}%` }}
                                            />
                                        </span>
                                    </div>
                                </td>
                                <td className="text-right">
                                    <Link
                                        href={skill.addUrl}
                                        aria-label={`Add ${skill.name} to ${preset.presetName}`}
                                        className={buttonVariants({ variant: 'ghost', size: 'xs' })}
                                    >
                                        <Plus aria-hidden="true" />
                                        Add to preset
                                    </Link>
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </DataTable>
            )}
        </div>
    );
}
