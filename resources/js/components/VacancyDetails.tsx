import { Link } from '@inertiajs/react';
import { Check, ExternalLink, Minus } from 'lucide-react';
import { type ReactNode, useId } from 'react';
import ExpiryNote from '@/components/ExpiryNote';
import { FactItem, FactList } from '@/components/FactList';
import LocalTime from '@/components/LocalTime';
import { WorkflowStatusBadge } from '@/components/StatusBadges';
import TechChip from '@/components/TechChip';
import type { ClusterMember, CompanyActivity, ReadingVacancy, SkillFit } from '@/contracts/pages';

/** The heading level of the blocks: 2 on the vacancy's own page, 3 in the reading pane, where its title is the h2. */
type Level = 2 | 3;

function Block({ title, level, children }: { title: string; level: Level; children: ReactNode }) {
    const id = useId();
    const Heading = level === 2 ? 'h2' : 'h3';

    return (
        <section aria-labelledby={id} className="flex flex-col gap-3">
            <Heading id={id} className={level === 2 ? 'text-xl leading-7 font-semibold text-foreground' : 'text-base font-semibold text-foreground'}>
                {title}
            </Heading>
            {children}
        </section>
    );
}

function firstWith(members: ClusterMember[], has: (member: ClusterMember) => boolean): ClusterMember | undefined {
    return members.find((member) => member.isRepresentative && has(member)) ?? members.find(has);
}

/**
 * What decides whether a vacancy is worth reading: pay exactly as published, how and where the work is done, the boards
 * that list it and how long it stays open.
 */
export function VacancyFacts({ cluster, members }: Pick<ReadingVacancy, 'cluster' | 'members'>) {
    const main = firstWith(members, () => true);
    const paid = firstWith(members, (member) => member.salaries.length > 0);

    return (
        <FactList columns={2}>
            <FactItem term="Pay" className="sm:col-span-2">
                {paid === undefined ? (
                    <span className="text-muted-foreground">No board publishes it</span>
                ) : (
                    <ul className="flex flex-col gap-1">
                        {paid.salaries.map((salary, index) => (
                            <li key={`${salary.formatted}-${index}`}>
                                <span className="num font-medium">{salary.formatted}</span>
                                {salary.contractLabel !== null && <span className="text-muted-foreground"> {salary.contractLabel}</span>}
                                {!salary.isExplicit && <span className="text-warning"> inferred, not stated</span>}
                            </li>
                        ))}
                    </ul>
                )}
            </FactItem>
            <FactItem term="Work mode">
                {main?.workMode ?? 'not stated'}
                {main?.officeFrequency != null && <span className="text-muted-foreground">, {main.officeFrequency}</span>}
            </FactItem>
            <FactItem term="Seniority">{main?.seniorityName ?? 'not stated'}</FactItem>
            <FactItem term="Locations">{main === undefined || main.locations.length === 0 ? 'not stated' : main.locations.join('; ')}</FactItem>
            <FactItem term="Published">
                <span className="flex flex-wrap items-center gap-x-3 gap-y-1">
                    <LocalTime value={main?.publishedAt ?? null} empty="not stated" />
                    <ExpiryNote openUntil={cluster.openUntil} isExpired={cluster.isExpired} />
                </span>
            </FactItem>
            <FactItem term="Listed on" className="sm:col-span-2">
                <ul className="flex flex-wrap gap-x-5 gap-y-1">
                    {members.map((member) => (
                        <li key={member.listingId}>
                            {member.externalUrl === null ? (
                                <span className="text-muted-foreground">
                                    {member.sourceName}
                                    {!member.isLive && ' (taken down)'}
                                </span>
                            ) : (
                                <a
                                    href={member.externalUrl}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    className="link inline-flex min-h-6 items-center gap-1"
                                >
                                    {member.sourceName}
                                    <ExternalLink className="size-3.5" aria-hidden="true" />
                                    <span className="sr-only"> (opens in a new tab)</span>
                                </a>
                            )}
                        </li>
                    ))}
                </ul>
            </FactItem>
        </FactList>
    );
}

function SkillRow({ label, icon, skills }: { label: string; icon: ReactNode; skills: string[] }) {
    if (skills.length === 0) {
        return null;
    }

    return (
        <div className="flex flex-col gap-1.5 sm:flex-row sm:gap-4">
            <dt className="flex w-36 shrink-0 items-center gap-1.5 self-start pt-0.5 text-sm text-muted-foreground">
                {icon}
                {label}
            </dt>
            <dd>
                <ul className="flex flex-wrap gap-1.5">
                    {skills.map((skill) => (
                        <li key={skill}>
                            <TechChip>{skill}</TechChip>
                        </li>
                    ))}
                </ul>
            </dd>
        </div>
    );
}

/** The skills a vacancy asks for, against the ones the preset names. */
export function VacancySkills({ skillFit, members, level }: { skillFit: SkillFit | null; members: ClusterMember[]; level: Level }) {
    const skills = firstWith(members, (member) => member.skills.length > 0)?.skills ?? [];
    const compared = new Set(skillFit === null ? [] : [...skillFit.known, ...skillFit.missing]);
    const rest = skills.filter((skill) => !compared.has(skill.name));
    const named = (...requirements: string[]) => rest.filter((skill) => requirements.includes(skill.requirement)).map((skill) => skill.name);

    if (skills.length === 0 && skillFit === null) {
        return null;
    }

    return (
        <Block title="Skills" level={level}>
            <dl className="flex flex-col gap-3">
                {skillFit !== null && (
                    <>
                        <SkillRow label="In your preset" icon={<Check className="size-3.5 text-success" aria-hidden="true" />} skills={skillFit.known} />
                        <SkillRow label="Not in it" icon={<Minus className="size-3.5 text-warning" aria-hidden="true" />} skills={skillFit.missing} />
                    </>
                )}
                <SkillRow label="Required" icon={null} skills={named('required')} />
                <SkillRow label="Nice to have" icon={null} skills={named('preferred', 'optional')} />
                <SkillRow label="Mentioned" icon={null} skills={named('mentioned')} />
            </dl>
            {skillFit !== null && <p className="text-xs leading-5 text-muted-foreground">Compared with {skillFit.presetName}.</p>}
        </Block>
    );
}

/** The ad's own text, from the board the feed shows or else the first one that has any. */
export function VacancyDescription({ members, level }: { members: ClusterMember[]; level: Level }) {
    const source = firstWith(members, (member) => member.description !== null && member.description !== '');

    return (
        <Block title="Description" level={level}>
            {source === undefined ? (
                <p className="text-sm leading-6 text-muted-foreground">No board gives Sift the text of this ad. Open it on the board to read it.</p>
            ) : (
                <>
                    <div className="max-w-[70ch] text-[0.9375rem] leading-7 break-words whitespace-pre-wrap text-foreground-secondary">
                        {source.description}
                    </div>
                    <p className="text-xs leading-5 text-muted-foreground">Text from {source.sourceName}.</p>
                </>
            )}
        </Block>
    );
}

/** What else the company has open, how often it has posted this title, and whether the user applied there before. */
export function AboutCompany({ name, company, level }: { name: string; company: CompanyActivity; level: Level }) {
    const more = company.openCount - company.openVacancies.length;

    return (
        <Block title={`About ${name}`} level={level}>
            <p className="text-sm leading-6 text-foreground-secondary">
                {company.timesPosted > 1 ? (
                    <>
                        Has posted this title <span className="num">{company.timesPosted}</span> times since <LocalTime value={company.firstPostedAt} />.
                    </>
                ) : (
                    'The first time Sift has seen it post this title.'
                )}
            </p>

            {company.applications.length > 0 && (
                <div className="flex flex-col gap-1.5">
                    <p className="text-sm font-medium text-foreground">Your applications there</p>
                    <ul className="flex flex-col gap-1.5">
                        {company.applications.map((application, index) => (
                            <li key={`${application.title}-${index}`} className="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm">
                                {application.url === null ? (
                                    <span className="text-foreground">{application.title}</span>
                                ) : (
                                    <Link href={application.url} className="link-title inline-flex min-h-6 items-center font-normal">
                                        {application.title}
                                    </Link>
                                )}
                                <WorkflowStatusBadge status={application.status} />
                                {application.on !== null && <span className="num text-xs text-muted-foreground">{application.on}</span>}
                            </li>
                        ))}
                    </ul>
                </div>
            )}

            {company.openVacancies.length > 0 && (
                <div className="flex flex-col gap-1.5">
                    <p className="text-sm font-medium text-foreground">Also open</p>
                    <ul className="flex flex-col gap-1.5">
                        {company.openVacancies.map((vacancy) => (
                            <li key={vacancy.url} className="flex flex-wrap items-center gap-x-3 text-sm">
                                <Link href={vacancy.url} className="link-title inline-flex min-h-6 items-center font-normal">
                                    {vacancy.title}
                                </Link>
                                <span className="text-xs text-muted-foreground">
                                    {vacancy.cities.join(', ')}
                                    {vacancy.cities.length > 0 && vacancy.score !== null && ', '}
                                    {vacancy.score !== null && `score ${vacancy.score}`}
                                </span>
                            </li>
                        ))}
                    </ul>
                    {more > 0 && (
                        <p className="text-xs leading-5 text-muted-foreground">
                            and <span className="num">{more}</span> more
                        </p>
                    )}
                </div>
            )}
        </Block>
    );
}
