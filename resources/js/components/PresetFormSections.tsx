import { Plus, Trash2 } from 'lucide-react';
import { type ReactNode, useEffect, useId, useRef, useState } from 'react';
import TagInput from '@/components/TagInput';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect, NativeSelectOption } from '@/components/ui/native-select';
import type { PresetFormOptions, PresetTerm, PresetTermType } from '@/contracts/pages';
import {
    asList,
    asNumberText,
    asRecord,
    asText,
    errorFor,
    type FieldErrors,
    type PresetDocument,
    rebalanceWeights,
    toNumber,
} from '@/lib/preset-document';

export type PresetTerms = Partial<Record<PresetTermType, PresetTerm[]>>;

/**
 * The taxonomy terms behind the autocomplete fields. A list that cannot be loaded stays undefined, and its field then
 * takes free text, which the server still checks.
 */
export function usePresetTerms(urls: Record<PresetTermType, string>): PresetTerms {
    const [terms, setTerms] = useState<PresetTerms>({});
    const key = JSON.stringify(urls);

    useEffect(() => {
        const controller = new AbortController();

        Object.entries(JSON.parse(key) as Record<PresetTermType, string>).forEach(([type, url]) => {
            fetch(url, { headers: { Accept: 'application/json' }, signal: controller.signal })
                .then((response) => (response.ok ? (response.json() as Promise<{ terms: PresetTerm[] }>) : Promise.reject(response)))
                .then((body) => setTerms((current) => ({ ...current, [type]: body.terms })))
                .catch(() => undefined);
        });

        return () => controller.abort();
    }, [key]);

    return terms;
}

export type SectionProps = {
    document: PresetDocument;
    update: (patch: PresetDocument) => void;
    errors: FieldErrors;
    options: PresetFormOptions;
    terms: PresetTerms;
};

const WORK_MODE_LABELS: Record<string, string> = { remote: 'Remote', hybrid: 'Hybrid', onsite: 'On site' };
const UNKNOWN_POLICY_LABELS: Record<string, string> = { allow: 'Keep the listing', penalize: 'Keep it, score lower', reject: 'Exclude it' };
const AGENCY_LABELS: Record<string, string> = { allow: 'Treat like any employer', penalize: 'Score lower', reject: 'Exclude' };
const UNKNOWN_FIELD_LABELS: Record<string, string> = { workMode: 'Work mode', officeFrequency: 'Office days a week (hybrid)' };
const TAX_BASIS_LABELS: Record<string, string> = { gross: 'gross', net: 'net', net_plus_vat: 'net + VAT' };
const SALARY_CONVERSION_LABELS: Record<string, string> = {
    none: 'Only pay quoted per the same period',
    period: 'Also convert hourly, daily and yearly pay to monthly',
};

const capitalize = (text: string) => text.charAt(0).toUpperCase() + text.slice(1);

export function Section({ title, description, children }: { title: string; description?: string; children: ReactNode }) {
    const id = useId();

    return (
        <section aria-labelledby={id} className="flex flex-col gap-5 rounded-xl border border-border bg-card p-5 shadow-xs sm:p-6">
            <div className="flex flex-col gap-1">
                <h2 id={id} className="text-lg font-semibold tracking-tight text-foreground">
                    {title}
                </h2>
                {description !== undefined && <p className="text-sm leading-6 text-muted-foreground">{description}</p>}
            </div>
            <div className="grid gap-5 md:grid-cols-2">{children}</div>
        </section>
    );
}

type ControlProps = { id: string; invalid: boolean; describedBy: string | undefined };

/** A labelled control with its hint and the server's message about it. */
export function Field({
    label,
    hint,
    error,
    wide = false,
    children,
}: {
    label: string;
    hint?: string;
    error?: string;
    wide?: boolean;
    children: (control: ControlProps) => ReactNode;
}) {
    const id = useId();
    const describedBy = error !== undefined || hint !== undefined ? `${id}-note` : undefined;

    return (
        <div className={`flex flex-col gap-1.5 ${wide ? 'md:col-span-2' : ''}`}>
            <Label htmlFor={id}>{label}</Label>
            {children({ id, invalid: error !== undefined, describedBy })}
            <Note id={`${id}-note`} hint={hint} error={error} />
        </div>
    );
}

function Note({ id, hint, error }: { id?: string; hint?: string; error?: string }) {
    if (error !== undefined) {
        return (
            <p id={id} role="alert" className="text-xs leading-5 font-medium text-destructive">
                {error}
            </p>
        );
    }

    return hint === undefined ? null : (
        <p id={id} className="text-xs leading-5 text-muted-foreground">
            {hint}
        </p>
    );
}

/** A set of tick boxes for a short, closed list. */
function CheckboxGroup({
    legend,
    hint,
    error,
    choices,
    selected,
    onChange,
}: {
    legend: string;
    hint?: string;
    error?: string;
    choices: { value: string; label: string }[];
    selected: string[];
    onChange: (selected: string[]) => void;
}) {
    const id = useId();
    // A value the list does not know, typed into the JSON, stays visible so it can be unticked.
    const unknown = selected.filter((value) => !choices.some((choice) => choice.value === value));

    return (
        <fieldset className="flex flex-col gap-2">
            <legend className="text-sm font-medium text-foreground">{legend}</legend>
            <div className="flex flex-wrap gap-x-5 gap-y-2.5">
                {[...choices, ...unknown.map((value) => ({ value, label: value }))].map((choice) => (
                    <Label key={choice.value} htmlFor={`${id}-${choice.value}`} className="cursor-pointer font-normal text-foreground-secondary">
                        <Checkbox
                            id={`${id}-${choice.value}`}
                            checked={selected.includes(choice.value)}
                            onCheckedChange={(checked) =>
                                onChange(checked === true ? [...selected, choice.value] : selected.filter((value) => value !== choice.value))
                            }
                        />
                        <span>{choice.label}</span>
                    </Label>
                ))}
            </div>
            <Note hint={hint} error={error} />
        </fieldset>
    );
}

function tagField(
    { document, update, errors }: SectionProps,
    key: string,
    label: string,
    settings: { hint?: string; placeholder?: string; splitOnComma?: boolean; format?: (text: string) => string; options?: PresetTerm[]; wide?: boolean } = {},
) {
    const { hint, wide, ...input } = settings;

    return (
        <Field label={label} hint={hint} wide={wide} error={errorFor(errors, key)}>
            {(control) => <TagInput {...control} {...input} values={asList(document[key])} onChange={(values) => update({ [key]: values })} />}
        </Field>
    );
}

export function SearchSection(props: SectionProps) {
    return (
        <Section title="What to look for" description="A preset needs at least one role, title word or required skill.">
            {tagField(props, 'roles', 'Roles', { options: props.terms.role, placeholder: 'Backend, full stack…', wide: true })}
            {tagField(props, 'titleIncludeAny', 'Title includes any of', { placeholder: 'Laravel Developer', splitOnComma: true, hint: 'Press Enter or comma after each.' })}
            {tagField(props, 'titleExcludeAny', 'Title excludes', { placeholder: 'WordPress', splitOnComma: true, hint: 'A title with any of these is left out.' })}
        </Section>
    );
}

const SKILL_GROUPS = [
    { key: 'requiredAny', label: 'Required: any of', hint: 'A listing needs at least one.' },
    { key: 'requiredAll', label: 'Required: all of', hint: 'A listing needs every one.' },
    { key: 'preferred', label: 'Preferred', hint: 'Raises the score.' },
    { key: 'neutral', label: 'Neutral', hint: 'Neither raises nor lowers the score.' },
    { key: 'excludedRequiredSkills', label: 'Excluded', hint: 'A listing that requires one of these is left out.' },
];

export function SkillsSection({ document, update, errors, terms }: SectionProps) {
    const skills = asRecord(document.skills);

    return (
        <Section title="Skills" description="A skill belongs to one list only.">
            {SKILL_GROUPS.map((group) => (
                <Field key={group.key} label={group.label} hint={group.hint} error={errorFor(errors, `skills.${group.key}`)}>
                    {(control) => (
                        <TagInput
                            {...control}
                            options={terms.technology}
                            unavailable={SKILL_GROUPS.flatMap((other) => asList(skills[other.key]))}
                            placeholder="Type a technology"
                            values={asList(skills[group.key])}
                            onChange={(values) => update({ skills: { ...skills, [group.key]: values } })}
                        />
                    )}
                </Field>
            ))}
        </Section>
    );
}

export function PlaceSection(props: SectionProps) {
    const { document, update, errors, options, terms } = props;

    return (
        <Section title="Level and place">
            {tagField(props, 'seniority', 'Seniority', { options: terms.seniority, placeholder: 'Mid, senior…', hint: 'Empty means any level.' })}
            <CheckboxGroup
                legend="Work modes"
                hint="None ticked means any."
                error={errorFor(errors, 'workModes')}
                choices={options.workModes.map((mode) => ({ value: mode, label: WORK_MODE_LABELS[mode] ?? mode }))}
                selected={asList(document.workModes)}
                onChange={(workModes) => update({ workModes })}
            />
            {tagField(props, 'countries', 'Countries', {
                placeholder: 'PL',
                splitOnComma: true,
                format: (text) => text.toUpperCase(),
                hint: 'Two-letter codes. Empty means anywhere.',
            })}
            <Field label="Most office days a week" hint="0 to 5. Empty means no limit." error={errorFor(errors, 'maxOfficeDaysPerWeek')}>
                {({ id, invalid, describedBy }) => (
                    <Input
                        id={id}
                        type="number"
                        min={0}
                        max={5}
                        aria-invalid={invalid}
                        aria-describedby={describedBy}
                        value={asNumberText(document.maxOfficeDaysPerWeek)}
                        onChange={(event) => update({ maxOfficeDaysPerWeek: toNumber(event.target.value) })}
                    />
                )}
            </Field>
        </Section>
    );
}

export function PaySection(props: SectionProps) {
    const { document, update, errors, options, terms } = props;
    const floors = Array.isArray(document.salaryFloors) ? document.salaryFloors.map(asRecord) : [];
    const contracts = terms.contract ?? [];
    const considerSalary = document.considerSalary !== false;
    const considerSalaryId = useId();

    const changeFloor = (index: number, patch: Record<string, unknown>) =>
        update({ salaryFloors: floors.map((floor, position) => (position === index ? { ...floor, ...patch } : floor)) });

    const addFloor = () =>
        update({
            salaryFloors: [...floors, { amount: null, currency: 'PLN', period: 'month', taxBasis: 'gross', contract: contracts[0]?.code ?? '' }],
        });

    return (
        <Section title="Contract and pay">
            {terms.contract === undefined ? (
                tagField(props, 'contracts', 'Contracts', { wide: true })
            ) : (
                <div className="md:col-span-2">
                    <CheckboxGroup
                        legend="Contracts"
                        hint="None ticked means any."
                        error={errorFor(errors, 'contracts')}
                        choices={contracts.map((term) => ({ value: term.code, label: term.label }))}
                        selected={asList(document.contracts)}
                        onChange={(selected) => update({ contracts: selected })}
                    />
                </div>
            )}

            <div className="flex flex-col gap-1.5 md:col-span-2">
                <Label htmlFor={considerSalaryId} className="cursor-pointer font-normal text-foreground-secondary">
                    <Checkbox
                        id={considerSalaryId}
                        checked={considerSalary}
                        onCheckedChange={(checked) => update({ considerSalary: checked === true })}
                    />
                    <span>Consider salary</span>
                </Label>
                <Note
                    hint="Untick to ignore pay entirely: no listing is excluded or scored lower for its salary, and the salary weight goes to the other parts of the score."
                    error={errorFor(errors, 'considerSalary')}
                />
            </div>

            <Field
                label="Compare pay across periods"
                hint="Converting uses 168 hours, 21 working days or 1/12 of a year per month. Currency, tax basis and contract must still match."
                error={errorFor(errors, 'salaryConversion')}
                wide
            >
                {(control) => (
                    <NativeSelect
                        id={control.id}
                        aria-invalid={control.invalid}
                        aria-describedby={control.describedBy}
                        disabled={!considerSalary}
                        value={asText(document.salaryConversion) || 'none'}
                        onChange={(event) => update({ salaryConversion: event.target.value })}
                    >
                        {options.salaryConversions.map((conversion) => (
                            <NativeSelectOption key={conversion} value={conversion}>
                                {SALARY_CONVERSION_LABELS[conversion] ?? conversion}
                            </NativeSelectOption>
                        ))}
                    </NativeSelect>
                )}
            </Field>

            <fieldset disabled={!considerSalary} className="flex flex-col gap-3 disabled:opacity-60 md:col-span-2">
                <div className="flex flex-col gap-1">
                    <legend className="text-sm font-medium text-foreground">Salary floors</legend>
                    <p className="text-xs leading-5 text-muted-foreground">
                        The least you would accept, for each way of being paid. A floor only compares with pay quoted on the same
                        currency, tax basis and contract, and on the same period unless pay is converted above.
                    </p>
                </div>
                <ul className="flex flex-col gap-3">
                    {floors.map((floor, index) => (
                        <li key={index}>
                            <div className="flex flex-wrap items-center gap-2">
                                <Input
                                    type="number"
                                    min={1}
                                    aria-label={`Floor ${index + 1} amount`}
                                    aria-invalid={errorFor(errors, `salaryFloors.${index}.amount`) !== undefined}
                                    placeholder="Amount"
                                    className="w-32"
                                    value={asNumberText(floor.amount)}
                                    onChange={(event) => changeFloor(index, { amount: toNumber(event.target.value) })}
                                />
                                <Input
                                    aria-label={`Floor ${index + 1} currency`}
                                    aria-invalid={errorFor(errors, `salaryFloors.${index}.currency`) !== undefined}
                                    maxLength={3}
                                    className="w-20 uppercase"
                                    value={asText(floor.currency)}
                                    onChange={(event) => changeFloor(index, { currency: event.target.value.toUpperCase() })}
                                />
                                <NativeSelect
                                    aria-label={`Floor ${index + 1} period`}
                                    value={asText(floor.period)}
                                    onChange={(event) => changeFloor(index, { period: event.target.value })}
                                >
                                    {options.salaryPeriods.map((period) => (
                                        <NativeSelectOption key={period} value={period}>
                                            per {period}
                                        </NativeSelectOption>
                                    ))}
                                </NativeSelect>
                                <NativeSelect
                                    aria-label={`Floor ${index + 1} tax basis`}
                                    value={asText(floor.taxBasis)}
                                    onChange={(event) => changeFloor(index, { taxBasis: event.target.value })}
                                >
                                    {options.taxBases.map((basis) => (
                                        <NativeSelectOption key={basis} value={basis}>
                                            {TAX_BASIS_LABELS[basis] ?? basis}
                                        </NativeSelectOption>
                                    ))}
                                </NativeSelect>
                                <NativeSelect
                                    aria-label={`Floor ${index + 1} contract`}
                                    value={asText(floor.contract)}
                                    onChange={(event) => changeFloor(index, { contract: event.target.value })}
                                >
                                    {!contracts.some((term) => term.code === floor.contract) && (
                                        <NativeSelectOption value={asText(floor.contract)}>{asText(floor.contract) || 'Contract'}</NativeSelectOption>
                                    )}
                                    {contracts.map((term) => (
                                        <NativeSelectOption key={term.code} value={term.code}>
                                            {term.label}
                                        </NativeSelectOption>
                                    ))}
                                </NativeSelect>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon-sm"
                                    aria-label={`Remove floor ${index + 1}`}
                                    onClick={() => update({ salaryFloors: floors.filter((_, position) => position !== index) })}
                                >
                                    <Trash2 aria-hidden="true" />
                                </Button>
                            </div>
                            <Note error={errorFor(errors, `salaryFloors.${index}`)} />
                        </li>
                    ))}
                </ul>
                <Button type="button" variant="outline" size="sm" className="w-fit" onClick={addFloor}>
                    <Plus aria-hidden="true" />
                    Add salary floor
                </Button>
            </fieldset>
        </Section>
    );
}

export function EmployerSection(props: SectionProps) {
    const { document, update, errors, options } = props;

    return (
        <Section title="Employers, language and sources">
            {tagField(props, 'employerAllow', 'Only these employers', { hint: 'Empty means any employer. Press Enter after each.' })}
            {tagField(props, 'employerBlock', 'Never these employers', { hint: 'Press Enter after each.' })}
            <Field label="Recruitment agencies" error={errorFor(errors, 'agencyPolicy')}>
                {({ id }) => (
                    <NativeSelect id={id} className="w-full" value={asText(document.agencyPolicy)} onChange={(event) => update({ agencyPolicy: event.target.value })}>
                        {options.agencyPolicies.map((policy) => (
                            <NativeSelectOption key={policy} value={policy}>
                                {AGENCY_LABELS[policy] ?? policy}
                            </NativeSelectOption>
                        ))}
                    </NativeSelect>
                )}
            </Field>
            <Field label="Oldest listing, in days" hint="1 to 365. Empty means any age." error={errorFor(errors, 'maxListingAgeDays')}>
                {({ id, invalid, describedBy }) => (
                    <Input
                        id={id}
                        type="number"
                        min={1}
                        max={365}
                        aria-invalid={invalid}
                        aria-describedby={describedBy}
                        value={asNumberText(document.maxListingAgeDays)}
                        onChange={(event) => update({ maxListingAgeDays: toNumber(event.target.value) })}
                    />
                )}
            </Field>
            {tagField(props, 'requiredLanguages', 'Required languages', {
                placeholder: 'en',
                splitOnComma: true,
                format: (text) => text.toLowerCase(),
                hint: 'Language codes such as en or pl.',
            })}
            <CheckboxGroup
                legend="Sources"
                hint="None ticked means every source."
                error={errorFor(errors, 'sourceAllowlist')}
                choices={options.sources.map((source) => ({ value: source.code, label: source.name }))}
                selected={asList(document.sourceAllowlist)}
                onChange={(sourceAllowlist) => update({ sourceAllowlist })}
            />
        </Section>
    );
}

export function UnknownSection({ document, update, errors, options }: SectionProps) {
    const policies = asRecord(document.unknownPolicies);

    return (
        <Section title="When a listing does not say" description="What to do when a listing leaves one of these out.">
            {options.unknownFields.map((field) => (
                <Field key={field} label={UNKNOWN_FIELD_LABELS[field] ?? capitalize(field)} error={errorFor(errors, `unknownPolicies.${field}`)}>
                    {({ id }) => (
                        <NativeSelect
                            id={id}
                            className="w-full"
                            value={asText(policies[field])}
                            onChange={(event) => update({ unknownPolicies: { ...policies, [field]: event.target.value } })}
                        >
                            {options.unknownPolicies.map((policy) => (
                                <NativeSelectOption key={policy} value={policy}>
                                    {UNKNOWN_POLICY_LABELS[policy] ?? policy}
                                </NativeSelectOption>
                            ))}
                        </NativeSelect>
                    )}
                </Field>
            ))}
        </Section>
    );
}

export function ScoringSection({ document, update, errors, options }: SectionProps) {
    const keys = options.weightComponents.map((component) => component.key);
    const stored = asRecord(document.weights);
    const weights = Object.fromEntries(
        options.weightComponents.map((component) => {
            const value = stored[component.key];

            return [component.key, typeof value === 'number' ? value : component.defaultWeight];
        }),
    );
    const total = Object.values(weights).reduce((sum, value) => sum + value, 0);
    // The weights as they were when a slider was picked up. Sharing from this, not from the last step, means dragging
    // back and forth does not slowly wear the small weights down to nothing.
    const basis = useRef<Record<string, number> | null>(null);
    const hold = () => {
        basis.current = weights;
    };

    return (
        <Section title="Scoring" description="How much each part counts towards a score out of 100.">
            <fieldset className="flex flex-col gap-3 md:col-span-2">
                <legend className="text-sm font-medium text-foreground">Weights</legend>
                <div className="grid gap-x-8 gap-y-3 md:grid-cols-2">
                    {options.weightComponents.map((component) => (
                        <label key={component.key} className="grid grid-cols-[8rem_1fr_2.5rem] items-center gap-3 text-sm text-foreground-secondary">
                            <span>{capitalize(component.key)}</span>
                            <input
                                type="range"
                                min={0}
                                max={100}
                                value={weights[component.key]}
                                onFocus={hold}
                                onPointerDown={hold}
                                onChange={(event) =>
                                    update({ weights: rebalanceWeights(basis.current ?? weights, keys, component.key, Number(event.target.value)) })
                                }
                                className="h-2 w-full cursor-pointer rounded-full accent-primary"
                            />
                            <span className="text-right font-semibold tabular-nums text-foreground">{weights[component.key]}</span>
                        </label>
                    ))}
                </div>
                <p className="text-xs leading-5 text-muted-foreground">
                    {total === 100
                        ? 'Total 100. Moving one slider shares the rest among the others.'
                        : `These add up to ${total}. They are scaled to 100 when scoring, and moving a slider balances them to 100.`}
                </p>
                <Note error={errorFor(errors, 'weights')} />
            </fieldset>

            <Field label="Show from score" hint="Listings scoring lower are left out of the feed." error={errorFor(errors, 'eligibilityThreshold')}>
                {({ id, invalid, describedBy }) => (
                    <Input
                        id={id}
                        type="number"
                        min={0}
                        max={100}
                        aria-invalid={invalid}
                        aria-describedby={describedBy}
                        value={asNumberText(document.eligibilityThreshold)}
                        onChange={(event) => update({ eligibilityThreshold: toNumber(event.target.value) })}
                    />
                )}
            </Field>
            <Field label="Alert from score" hint="At least the score above." error={errorFor(errors, 'notificationThreshold')}>
                {({ id, invalid, describedBy }) => (
                    <Input
                        id={id}
                        type="number"
                        min={0}
                        max={100}
                        aria-invalid={invalid}
                        aria-describedby={describedBy}
                        value={asNumberText(document.notificationThreshold)}
                        onChange={(event) => update({ notificationThreshold: toNumber(event.target.value) })}
                    />
                )}
            </Field>
        </Section>
    );
}
