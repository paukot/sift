import { ExternalLink } from 'lucide-react';
import { FactItem, FactList } from '@/components/FactList';
import LocalTime from '@/components/LocalTime';
import TechChip from '@/components/TechChip';
import type { KeptAd } from '@/contracts/pages';

/**
 * The user's own copy of the ad they applied to. It starts open once no board has the text any more, which is when it
 * is needed: before an interview, months after the ad was taken down.
 */
export default function KeptAdSection({ ad, startsOpen }: { ad: KeptAd; startsOpen: boolean }) {
    return (
        <section aria-label="The ad you applied to">
            <details open={startsOpen} className="group">
                <summary className="rounded-sm text-xl leading-7 font-semibold text-foreground outline-none focus-visible:ring-2 focus-visible:ring-ring">
                    The ad you applied to
                    <span className="mt-1 block text-sm leading-6 font-normal text-muted-foreground">
                        Your copy from <LocalTime value={ad.keptAt} />. It stays when boards change or remove the ad.
                    </span>
                </summary>
                <div className="mt-5 flex flex-col gap-6">
                    <FactList columns={2}>
                        <FactItem term="Title">{ad.title}</FactItem>
                        <FactItem term="Company">{ad.company ?? 'not stated'}</FactItem>
                        <FactItem term="Pay" className="sm:col-span-2">
                            {ad.salaries.length === 0 ? (
                                'not stated'
                            ) : (
                                <ul className="flex flex-col gap-1">
                                    {ad.salaries.map((salary, index) => (
                                        <li key={`${salary.formatted}-${index}`}>
                                            <span className="num font-medium">{salary.formatted}</span>
                                            {salary.contractLabel !== null && <span className="text-muted-foreground"> {salary.contractLabel}</span>}
                                            {!salary.isExplicit && <span className="text-warning"> inferred, not stated</span>}
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </FactItem>
                        <FactItem term="Work mode">{ad.workMode ?? 'not stated'}</FactItem>
                        <FactItem term="Locations">{ad.locations.length === 0 ? 'not stated' : ad.locations.join('; ')}</FactItem>
                        <FactItem term="Source" className="sm:col-span-2">
                            {ad.externalUrl === null ? (
                                ad.sourceName
                            ) : (
                                <a href={ad.externalUrl} target="_blank" rel="noopener noreferrer" className="link inline-flex min-h-6 items-center gap-1">
                                    {ad.sourceName}
                                    <ExternalLink className="size-3.5" aria-hidden="true" />
                                    <span className="sr-only"> (opens in a new tab)</span>
                                </a>
                            )}
                        </FactItem>
                    </FactList>
                    {ad.skills.length > 0 && (
                        <ul aria-label="Skills in the ad" className="flex flex-wrap gap-1.5">
                            {ad.skills.map((skill) => (
                                <li key={`${skill.name}-${skill.requirement}`}>
                                    <TechChip>
                                        {skill.name}
                                        <span className="ml-1 text-muted-foreground">{skill.requirement}</span>
                                    </TechChip>
                                </li>
                            ))}
                        </ul>
                    )}
                    {ad.description === null ? (
                        <p className="text-sm leading-6 text-muted-foreground">No board gave Sift the text of this ad when you applied.</p>
                    ) : (
                        <div className="max-w-[70ch] text-[0.9375rem] leading-7 break-words whitespace-pre-wrap text-foreground-secondary">{ad.description}</div>
                    )}
                </div>
            </details>
        </section>
    );
}
