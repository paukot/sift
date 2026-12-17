<?php

namespace Tests\Unit\Taxonomy;

use App\Modules\Taxonomy\Application\Data\NormalizationWarning;
use App\Modules\Taxonomy\Application\Data\NormalizedFacets;
use App\Modules\Taxonomy\Application\Data\NormalizedLocation;
use App\Modules\Taxonomy\Application\ListingFacetNormalizer;
use App\Modules\Taxonomy\Domain\LocationKind;
use App\Modules\Taxonomy\Domain\WorkMode;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\TaxonomyFixtures;

class ListingFacetNormalizerTest extends TestCase
{
    /**
     * @param  list<string>  $seniority
     * @param  list<string>  $workMode
     * @param  list<string>  $contract
     * @param  list<string>  $technology
     * @param  list<string>  $location
     */
    private function normalize(
        string $title = 'Developer',
        ?string $category = null,
        array $seniority = [],
        array $workMode = [],
        array $contract = [],
        array $technology = [],
        array $location = [],
    ): NormalizedFacets {
        return TaxonomyFixtures::normalizer()->normalize(
            TaxonomyFixtures::raw($title, $category, $seniority, $workMode, $contract, $technology, $location),
        );
    }

    /**
     * @return list<string>
     */
    private function warningCodes(NormalizedFacets $facets): array
    {
        return $facets->warningCodes();
    }

    // docs/05 section 6, verbatim examples

    /**
     * @return array<string, array{string, string}>
     */
    public static function docsTechnologyExamples(): array
    {
        return [
            'PHP 8' => ['PHP 8', 'php-8'],
            'PHP8' => ['PHP8', 'php-8'],
            'Laravel Framework' => ['Laravel Framework', 'laravel'],
            'Playwright' => ['Playwright', 'playwright'],
            'Playwraith typo' => ['Playwraith', 'playwright'],
            'Type Script' => ['Type Script', 'typescript'],
            'TS in a technology field' => ['TS', 'typescript'],
        ];
    }

    #[DataProvider('docsTechnologyExamples')]
    public function test_docs_technology_examples(string $label, string $expected): void
    {
        $facets = $this->normalize(technology: [$label]);

        $this->assertSame([$expected], $facets->technologyCodes());
        $this->assertSame($label, $facets->technologies[0]->rawLabel);
        $this->assertSame('technology_field', $facets->technologies[0]->sourceField);
    }

    public function test_docs_regular_maps_to_mid(): void
    {
        $facets = $this->normalize(seniority: ['regular']);

        $this->assertSame('mid', $facets->seniority?->code);
        $this->assertSame(95, $facets->confidence['seniority']);
    }

    public function test_docs_warszawa_and_warsaw_are_one_canonical_city(): void
    {
        foreach ([['Warszawa'], ['Warsaw'], ['Warszawa, Warszawa'], ['Warsaw', 'Warszawa']] as $texts) {
            $facets = $this->normalize(location: $texts);

            $this->assertCount(1, $facets->locations, implode(' | ', $texts));
            $this->assertSame('warszawa', $facets->locations[0]->term?->code);
            $this->assertSame(LocationKind::City, $facets->locations[0]->kind);
            $this->assertSame('PL', $facets->locations[0]->country);
        }
    }

    public function test_ts_is_never_expanded_from_free_title_text(): void
    {
        $facets = $this->normalize(title: 'TS Developer');

        $this->assertSame([], $facets->technologyCodes());
        $this->assertContains(NormalizationWarning::AMBIGUOUS_ALIAS_SKIPPED, $this->warningCodes($facets));
    }

    public function test_ambiguous_aliases_are_skipped_with_a_warning_outside_a_technology_field(): void
    {
        foreach (['Go Developer', 'R Analyst', 'C Programmer', 'REST Specialist', 'Node Engineer'] as $title) {
            $facets = $this->normalize(title: $title);

            $this->assertSame([], $facets->technologyCodes(), $title);
            $this->assertContains(NormalizationWarning::AMBIGUOUS_ALIAS_SKIPPED, $this->warningCodes($facets), $title);
        }
    }

    public function test_ambiguous_aliases_apply_in_a_technology_field(): void
    {
        $facets = $this->normalize(technology: ['Go', 'C', 'R', 'REST', 'TS', 'JS', 'Node']);

        $this->assertSame(['go', 'c', 'r', 'rest-api', 'typescript', 'javascript', 'nodejs'], $facets->technologyCodes());
        $this->assertNotContains(NormalizationWarning::AMBIGUOUS_ALIAS_SKIPPED, $this->warningCodes($facets));
    }

    // technologies

    /**
     * @return array<string, array{string, string}>
     */
    public static function technologyLabels(): array
    {
        return [
            'node.js' => ['Node.js', 'nodejs'],
            'NodeJS' => ['NodeJS', 'nodejs'],
            'Next.js' => ['Next.js', 'nextjs'],
            'c sharp' => ['C#', 'csharp'],
            'c plus plus' => ['C++', 'cpp'],
            '.NET' => ['.NET', 'dotnet'],
            'ASP.NET Core' => ['ASP.NET Core', 'dotnet'],
            'CI/CD' => ['CI/CD', 'cicd'],
            'REST API' => ['REST API', 'rest-api'],
            'PostgreSQL' => ['PostgreSQL', 'postgresql'],
            'Postgres' => ['Postgres', 'postgresql'],
            'k8s' => ['k8s', 'kubernetes'],
            'mixed case' => ['pLaYwRiGhT', 'playwright'],
            'Java Script' => ['Java Script', 'javascript'],
            'Java is not JavaScript' => ['Java', 'java'],
            'PHPUnit is not PHP' => ['PHPUnit', 'phpunit'],
            'Vue.js' => ['Vue.js', 'vue'],
            'Tailwind CSS' => ['Tailwind CSS', 'tailwind'],
            'Elasticsearch' => ['Elastic Search', 'elasticsearch'],
            'golang' => ['Golang', 'go'],
            'AWS' => ['Amazon Web Services', 'aws'],
        ];
    }

    #[DataProvider('technologyLabels')]
    public function test_technology_labels(string $label, string $expected): void
    {
        $this->assertSame([$expected], $this->normalize(technology: [$label])->technologyCodes());
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function core2Additions(): array
    {
        return [
            'PHP 8.3' => ['PHP 8.3', 'php-8'],
            'php 8.x' => ['php 8.x', 'php-8'],
            'PHP 7 stays plain PHP' => ['PHP 7', 'php'],
            'unit testing' => ['Unit testing', 'testing'],
            'TDD' => ['TDD', 'testing'],
            'automated tests' => ['Automated tests', 'testing'],
            'testing in a technology field' => ['Testing', 'testing'],
        ];
    }

    #[DataProvider('core2Additions')]
    public function test_the_terms_added_in_core_2_resolve(string $label, string $expected): void
    {
        $this->assertSame([$expected], $this->normalize(technology: [$label])->technologyCodes());
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function core4Additions(): array
    {
        return [
            'Jira' => ['Jira', 'jira'],
            'JIRA in capitals' => ['JIRA', 'jira'],
            'Xray sits under Jira' => ['Xray', 'xray'],
            'Postman' => ['Postman', 'postman'],
            'SoapUI' => ['SoapUI', 'soapui'],
            'JUnit' => ['JUnit', 'junit'],
            'NUnit' => ['NUnit', 'nunit'],
            'ISTQB' => ['ISTQB', 'istqb'],
            'ISTQB Advanced Test Manager' => ['ISTQB Advanced Test Manager', 'istqb'],
            'ISEB/ISTQB' => ['ISEB/ISTQB', 'istqb'],
            'GitLab' => ['GitLab', 'gitlab'],
            'GitLab CI stays CI' => ['GitLab CI', 'gitlab-ci'],
            'Swagger is OpenAPI' => ['Swagger', 'openapi'],
            'Cucumber.js' => ['Cucumber.js', 'cucumber'],
            'EF Core' => ['EF Core', 'ef-core'],
            'SAP HANA' => ['SAP HANA', 'sap-hana'],
            'Amazon RDS' => ['Amazon RDS', 'amazon-rds'],
            'NgRx' => ['NgRx', 'ngrx'],
            'k6' => ['k6', 'k6'],
            'RAG' => ['RAG', 'rag'],
            'Test automation' => ['Test automation', 'testing'],
        ];
    }

    #[DataProvider('core4Additions')]
    public function test_the_terms_added_in_core_4_resolve(string $label, string $expected): void
    {
        $this->assertSame([$expected], $this->normalize(technology: [$label])->technologyCodes());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function labelsThatNameNoSingleTechnology(): array
    {
        return array_map(static fn (string $label): array => [$label], array_combine(
            ['API', 'AI', 'UI', 'Cloud', 'Storage', 'Agile', 'Scrum', 'UTP', 'containers'],
            ['API', 'AI', 'UI', 'Cloud', 'Storage', 'Agile', 'Scrum', 'UTP', 'containers'],
        ));
    }

    #[DataProvider('labelsThatNameNoSingleTechnology')]
    public function test_labels_that_name_no_single_technology_stay_unmapped(string $label): void
    {
        $facets = $this->normalize(technology: [$label]);

        $this->assertSame([], $facets->technologyCodes());
        $this->assertContains(NormalizationWarning::UNMAPPED_LABEL, $this->warningCodes($facets));
    }

    public function test_field_only_aliases_added_in_core_4_are_not_read_from_a_title(): void
    {
        $facets = $this->normalize(title: 'Hana Rag, Data Analyst');

        $this->assertSame([], array_values(array_intersect(['sap-hana', 'rag'], $facets->technologyCodes())));
    }

    public function test_testing_is_not_inferred_from_free_text_in_a_title(): void
    {
        $facets = $this->normalize(technology: [], title: 'Senior Developer, testing new ideas');

        $this->assertNotContains('testing', $facets->technologyCodes());
    }

    public function test_technologies_keep_first_appearance_order_without_duplicates(): void
    {
        $facets = $this->normalize(technology: ['Laravel', 'PHP 8', 'PHP8', 'Docker', 'TypeScript', 'TS']);

        $this->assertSame(['laravel', 'php-8', 'docker', 'typescript'], $facets->technologyCodes());
        $this->assertSame('PHP 8', $facets->technologies[1]->rawLabel);
    }

    public function test_an_unknown_technology_label_gives_a_warning_and_no_term(): void
    {
        $facets = $this->normalize(technology: ['Zorblax', 'PHP']);

        $this->assertSame(['php'], $facets->technologyCodes());
        $this->assertEquals(
            [new NormalizationWarning(NormalizationWarning::UNMAPPED_LABEL, 'technology', 'Zorblax')],
            array_values(array_filter($facets->warnings, fn (NormalizationWarning $warning): bool => $warning->field === 'technology')),
        );
    }

    public function test_technologies_found_only_in_the_title_have_lower_confidence_and_say_so(): void
    {
        $facets = $this->normalize(title: 'Senior PHP Developer (k/m)', technology: ['Laravel']);

        $this->assertSame(['laravel', 'php'], $facets->technologyCodes());
        $this->assertSame('title', $facets->technologies[1]->sourceField);
        $this->assertSame(60, $facets->technologies[1]->confidence);
        $this->assertSame(60, $facets->confidence['technology']);
    }

    // seniority

    /**
     * @return array<string, array{string, string}>
     */
    public static function seniorityLabels(): array
    {
        return [
            'intern' => ['Intern', 'intern'],
            'trainee' => ['Trainee', 'intern'],
            'stazysta with diacritics' => ['Stażysta', 'intern'],
            'praktykant' => ['praktykant', 'intern'],
            'junior' => ['Junior', 'junior'],
            'mlodszy with diacritics' => ['Młodszy', 'junior'],
            'mid' => ['Mid', 'mid'],
            'regular' => ['Regular', 'mid'],
            'regularny' => ['Regularny', 'mid'],
            'sredni with diacritics' => ['Średni', 'mid'],
            'senior' => ['SENIOR', 'senior'],
            'starszy' => ['Starszy', 'senior'],
            'lead' => ['Lead', 'lead'],
            'team lead' => ['Team Lead', 'lead'],
            'manager as a label' => ['Manager', 'lead'],
            'kierownik as a label' => ['Kierownik', 'lead'],
            'expert' => ['Expert', 'expert'],
            'ekspert' => ['Ekspert', 'expert'],
            'principal' => ['Principal', 'expert'],
            'architect as a label' => ['Architect', 'expert'],
            'NBSP around the label' => ["\u{00A0}Senior\u{00A0}", 'senior'],
        ];
    }

    #[DataProvider('seniorityLabels')]
    public function test_seniority_labels(string $label, string $expected): void
    {
        $facets = $this->normalize(seniority: [$label]);

        $this->assertSame($expected, $facets->seniority?->code);
        $this->assertSame(95, $facets->confidence['seniority']);
    }

    public function test_a_range_label_keeps_every_level_with_the_lowest_as_primary(): void
    {
        $facets = $this->normalize(seniority: ['Mid/Senior']);

        $this->assertSame('mid', $facets->seniority?->code);
        $this->assertSame(['mid', 'senior'], $facets->seniorityCodes());
        $this->assertCount(2, $facets->evidence['seniority']);
        $this->assertSame(['role_not_found'], $this->warningCodes($facets));
    }

    public function test_levels_given_as_separate_labels_are_ordered_by_rank(): void
    {
        $facets = $this->normalize(seniority: ['Lead', 'Senior']);

        $this->assertSame('senior', $facets->seniority?->code);
        $this->assertSame(['senior', 'lead'], $facets->seniorityCodes());
        $this->assertSame(95, $facets->confidence['seniority']);
    }

    public function test_the_bulldogjob_level_medium_is_mid(): void
    {
        $facets = $this->normalize(seniority: ['medium']);

        $this->assertSame(['mid'], $facets->seniorityCodes());
    }

    public function test_seniority_falls_back_to_the_title_at_lower_confidence(): void
    {
        $facets = $this->normalize(title: 'Senior PHP Developer (k/m)');

        $this->assertSame('senior', $facets->seniority?->code);
        $this->assertSame(70, $facets->confidence['seniority']);
        $this->assertSame('title', $facets->evidence['seniority'][0]->sourceField);
    }

    public function test_an_explicit_label_wins_over_the_title(): void
    {
        $facets = $this->normalize(title: 'Junior Developer', seniority: ['Senior']);

        $this->assertSame('senior', $facets->seniority?->code);
    }

    public function test_an_unknown_seniority_label_warns_and_the_title_is_used(): void
    {
        $facets = $this->normalize(title: 'Młodszy Programista PHP', seniority: ['Wizard']);

        $this->assertSame('junior', $facets->seniority?->code);
        $this->assertContains(NormalizationWarning::UNMAPPED_LABEL, $this->warningCodes($facets));
    }

    public function test_no_seniority_anywhere_gives_null_and_a_warning(): void
    {
        $facets = $this->normalize(title: 'PHP Developer');

        $this->assertNull($facets->seniority);
        $this->assertSame(0, $facets->confidence['seniority']);
        $this->assertContains(NormalizationWarning::SENIORITY_NOT_FOUND, $this->warningCodes($facets));
    }

    public function test_manager_in_a_title_is_not_a_seniority(): void
    {
        $facets = $this->normalize(title: 'Product Manager');

        $this->assertNull($facets->seniority);
        $this->assertContains(NormalizationWarning::AMBIGUOUS_ALIAS_SKIPPED, $this->warningCodes($facets));
    }

    // work mode

    /**
     * @return array<string, array{string, WorkMode}>
     */
    public static function workModeLabels(): array
    {
        return [
            'Zdalnie' => ['Zdalnie', WorkMode::Remote],
            'zdalna' => ['Praca zdalna', WorkMode::Remote],
            'Remote' => ['Remote', WorkMode::Remote],
            'Full remote' => ['Full remote', WorkMode::Remote],
            'telecommute' => ['TELECOMMUTE', WorkMode::Remote],
            'Hybrydowo' => ['Hybrydowo', WorkMode::Hybrid],
            'Hybrid' => ['Hybrid', WorkMode::Hybrid],
            'partially remote' => ['Partially remote', WorkMode::Hybrid],
            'Stacjonarnie' => ['Stacjonarnie', WorkMode::Onsite],
            'Office' => ['Office', WorkMode::Onsite],
            'on-site' => ['On-site', WorkMode::Onsite],
            'w biurze' => ['W biurze', WorkMode::Onsite],
        ];
    }

    #[DataProvider('workModeLabels')]
    public function test_work_mode_labels(string $label, WorkMode $expected): void
    {
        $facets = $this->normalize(workMode: [$label]);

        $this->assertSame($expected, $facets->workMode);
        $this->assertGreaterThan(0, $facets->confidence['work_mode']);
    }

    public function test_several_work_modes_are_all_kept_with_the_most_remote_as_primary(): void
    {
        $facets = $this->normalize(workMode: ['Stacjonarnie', 'Hybrid', 'Remote']);

        $this->assertSame(WorkMode::Remote, $facets->workMode);
        $this->assertSame([WorkMode::Remote, WorkMode::Hybrid, WorkMode::Onsite], $facets->workModes);
        $this->assertGreaterThan(0, $facets->confidence['work_mode']);
        $this->assertNotContains('work_mode_conflict', $this->warningCodes($facets));
    }

    public function test_the_same_work_mode_twice_is_kept_once(): void
    {
        $facets = $this->normalize(workMode: ['Zdalnie', 'Remote']);

        $this->assertSame(WorkMode::Remote, $facets->workMode);
        $this->assertSame([WorkMode::Remote], $facets->workModes);
    }

    public function test_work_mode_is_read_from_location_texts(): void
    {
        $facets = $this->normalize(location: ['Warszawa', 'Hybrydowo']);

        $this->assertSame(WorkMode::Hybrid, $facets->workMode);
        $this->assertSame('location_text', $facets->evidence['work_mode'][0]->sourceField);
        $this->assertSame(['warszawa'], array_map(fn (NormalizedLocation $location): string => (string) $location->term?->code, $facets->locations));
    }

    public function test_an_unknown_work_mode_label_warns(): void
    {
        $facets = $this->normalize(workMode: ['Sometimes']);

        $this->assertNull($facets->workMode);
        $this->assertContains(NormalizationWarning::UNMAPPED_LABEL, $this->warningCodes($facets));
    }

    // contracts

    /**
     * @return array<string, array{list<string>, list<string>}>
     */
    public static function contractLabels(): array
    {
        return [
            'B2B' => [['B2B'], ['b2b']],
            'Kontrakt B2B' => [['Kontrakt B2B'], ['b2b']],
            'contractor' => [['Contractor'], ['b2b']],
            'contract' => [['Contract'], ['b2b']],
            'UoP' => [['UoP'], ['employment']],
            'Umowa o pracę' => [['Umowa o pracę'], ['employment']],
            'Umowa o prace without diacritics' => [['umowa o prace'], ['employment']],
            'Permanent' => [['Permanent'], ['employment']],
            'Permanent contract is not b2b' => [['Permanent contract'], ['employment']],
            'Employment contract is not b2b' => [['Employment contract'], ['employment']],
            'Full-time employment' => [['Full-time employment'], ['employment']],
            'UZ' => [['UZ'], ['mandate']],
            'Umowa zlecenie' => [['Umowa zlecenie'], ['mandate']],
            'Mandate' => [['Mandate'], ['mandate']],
            'UoD' => [['UoD'], ['specific_work']],
            'Umowa o dzieło' => [['Umowa o dzieło'], ['specific_work']],
            'Specific-task' => [['Specific-task'], ['specific_work']],
            'Other' => [['Other'], ['other']],
            'two labels' => [['B2B', 'UoP'], ['b2b', 'employment']],
            'one label with a separator' => [['B2B / UoP'], ['b2b', 'employment']],
            'same contract twice' => [['B2B', 'Kontrakt B2B'], ['b2b']],
            'polish list' => [['UoP, UZ, B2B'], ['employment', 'mandate', 'b2b']],
            'substitution contract' => [['Umowa na zastępstwo'], ['employment']],
        ];
    }

    /**
     * @param  list<string>  $labels
     * @param  list<string>  $expected
     */
    #[DataProvider('contractLabels')]
    public function test_contract_labels(array $labels, array $expected): void
    {
        $this->assertSame($expected, $this->normalize(contract: $labels)->contractCodes());
    }

    public function test_an_unknown_contract_label_warns(): void
    {
        $facets = $this->normalize(contract: ['Volunteering']);

        $this->assertSame([], $facets->contractCodes());
        $this->assertSame(0, $facets->confidence['contract']);
        $this->assertEquals(
            [new NormalizationWarning(NormalizationWarning::UNMAPPED_LABEL, 'contract', 'Volunteering')],
            array_values(array_filter($facets->warnings, fn (NormalizationWarning $warning): bool => $warning->field === 'contract')),
        );
    }

    public function test_the_bare_word_contract_is_trusted_less(): void
    {
        $this->assertSame(60, $this->normalize(contract: ['Contract'])->confidence['contract']);
        $this->assertSame(95, $this->normalize(contract: ['B2B'])->confidence['contract']);
    }

    // role

    /**
     * @return array<string, array{string, ?string, string}>
     */
    public static function roles(): array
    {
        return [
            'nfj backend category' => ['PHP Developer', 'Backend', 'backend'],
            'nfj fullstack category' => ['Developer', 'Fullstack', 'fullstack'],
            'nfj testing category' => ['Developer', 'Testing', 'qa'],
            'jji devops category' => ['Engineer', 'DevOps', 'devops'],
            'jji ai category' => ['Engineer', 'AI', 'ai-ml'],
            'jji data category' => ['Engineer', 'Data', 'data'],
            'jji architecture category' => ['Engineer', 'Architecture', 'architecture'],
            'jji pm category' => ['Engineer', 'PM', 'pm'],
            'language category hints at backend' => ['Developer', 'PHP', 'backend'],
            'jji admin category' => ['Specialist', 'Admin', 'devops'],
            'jji crm category is scoped to the board' => ['Specialist', 'CRM', 'erp'],
            'title frontend' => ['Frontend Developer', null, 'frontend'],
            'title front-end' => ['Front-End Developer (m/f/d)', null, 'frontend'],
            'title fullstack' => ['Full Stack Developer', null, 'fullstack'],
            'title devops' => ['DevOps Engineer', null, 'devops'],
            'title qa' => ['QA Automation Engineer', null, 'qa'],
            'title tester polish' => ['Tester Oprogramowania', null, 'qa'],
            'title analityk' => ['Analityk Biznesowy', null, 'analytics'],
            'title data engineer' => ['Data Engineer', null, 'data'],
            'title project manager' => ['Project Manager', null, 'pm'],
            'title architect' => ['Software Architect', null, 'architecture'],
            'title language hint' => ['Senior PHP Developer', null, 'backend'],
            'title framework hint' => ['React Developer (She/He/They)', null, 'frontend'],
            'title android' => ['Android Developer', null, 'mobile'],
            'title security' => ['Security Engineer', null, 'security'],
        ];
    }

    #[DataProvider('roles')]
    public function test_roles(string $title, ?string $category, string $expected): void
    {
        $facets = $this->normalize(title: $title, category: $category);

        $this->assertSame($expected, $facets->role?->code);
        $this->assertGreaterThan(0, $facets->confidence['role']);
    }

    public function test_the_crm_category_alias_is_scoped_to_just_join_it(): void
    {
        $facets = TaxonomyFixtures::normalizer()->normalize(TaxonomyFixtures::raw('Specialist', 'CRM', source: 'bulldogjob'));

        $this->assertNull($facets->role);
        $this->assertContains(NormalizationWarning::UNMAPPED_LABEL, $this->warningCodes($facets));
    }

    public function test_an_explicit_category_wins_over_a_conflicting_title_with_a_warning(): void
    {
        $facets = $this->normalize(title: 'Frontend Developer', category: 'Backend');

        $this->assertSame('backend', $facets->role?->code);
        $this->assertContains(NormalizationWarning::ROLE_CATEGORY_TITLE_CONFLICT, $this->warningCodes($facets));
    }

    public function test_a_language_category_only_hints_so_a_clear_title_wins(): void
    {
        $facets = $this->normalize(title: 'Fullstack Developer', category: 'PHP');

        $this->assertSame('fullstack', $facets->role?->code);
        $this->assertSame(70, $facets->confidence['role']);
    }

    public function test_an_unmapped_category_falls_back_to_the_title(): void
    {
        $facets = $this->normalize(title: 'Frontend Developer', category: 'Origami');

        $this->assertSame('frontend', $facets->role?->code);
        $this->assertContains(NormalizationWarning::UNMAPPED_LABEL, $this->warningCodes($facets));
    }

    public function test_a_technology_category_without_a_role_hint_is_not_an_unmapped_label(): void
    {
        $facets = $this->normalize(title: 'Frontend Developer', category: 'JavaScript');

        $this->assertSame('frontend', $facets->role?->code);
        $this->assertNotContains(NormalizationWarning::UNMAPPED_LABEL, $this->warningCodes($facets));
    }

    public function test_two_equally_strong_roles_in_a_title_give_the_leftmost_with_a_warning(): void
    {
        $facets = $this->normalize(title: 'Backend/Frontend Developer');

        $this->assertSame('backend', $facets->role?->code);
        $this->assertSame(40, $facets->confidence['role']);
        $this->assertContains(NormalizationWarning::ROLE_AMBIGUOUS, $this->warningCodes($facets));
    }

    public function test_no_role_gives_null_and_a_warning(): void
    {
        $facets = $this->normalize(title: 'Developer');

        $this->assertNull($facets->role);
        $this->assertSame(0, $facets->confidence['role']);
        $this->assertContains(NormalizationWarning::ROLE_NOT_FOUND, $this->warningCodes($facets));
    }

    // locations

    public function test_remote_is_a_pseudo_location(): void
    {
        $facets = $this->normalize(location: ['Zdalnie']);

        $this->assertSame(WorkMode::Remote, $facets->workMode);
        $this->assertCount(1, $facets->locations);
        $this->assertSame(LocationKind::Remote, $facets->locations[0]->kind);
        $this->assertTrue($facets->locations[0]->isRemote);
        $this->assertSame('remote', $facets->locations[0]->term?->code);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function cities(): array
    {
        return [
            'Kraków' => ['Kraków', 'krakow'],
            'Krakow' => ['Krakow', 'krakow'],
            'Cracow' => ['Cracow', 'krakow'],
            'Wrocław' => ['Wrocław', 'wroclaw'],
            'Gdańsk' => ['Gdańsk', 'gdansk'],
            'Gdansk' => ['Gdansk', 'gdansk'],
            'Gdynia' => ['Gdynia', 'gdynia'],
            'Sopot' => ['Sopot', 'sopot'],
            'Poznań' => ['Poznań', 'poznan'],
            'Łódź' => ['Łódź', 'lodz'],
            'lodz lower no diacritics' => ['lodz', 'lodz'],
            'Białystok' => ['Białystok', 'bialystok'],
            'Rzeszów' => ['Rzeszów', 'rzeszow'],
            'Toruń' => ['Toruń', 'torun'],
            'Katowice' => ['Katowice', 'katowice'],
            'Szczecin' => ['SZCZECIN', 'szczecin'],
            'with a district' => ['Warszawa Mokotów', 'warszawa'],
            'Jelenia Góra' => ['Jelenia Góra', 'jelenia-gora'],
            'Środa Wielkopolska' => ['Środa Wielkopolska', 'sroda-wielkopolska'],
            'Pszczyna' => ['Pszczyna', 'pszczyna'],
            'Zielonka' => ['Zielonka', 'zielonka'],
            'Gorzów Wielkopolski' => ['Gorzów Wielkopolski', 'gorzow-wielkopolski'],
        ];
    }

    #[DataProvider('cities')]
    public function test_cities(string $text, string $expected): void
    {
        $facets = $this->normalize(location: [$text]);

        $this->assertSame($expected, $facets->locations[0]->term?->code);
        $this->assertSame([], array_values(array_diff($this->warningCodes($facets), [NormalizationWarning::ROLE_NOT_FOUND, NormalizationWarning::SENIORITY_NOT_FOUND])));
    }

    public function test_an_unknown_city_keeps_its_raw_text_and_is_never_guessed(): void
    {
        $facets = $this->normalize(location: ['Atlantis']);

        $this->assertCount(1, $facets->locations);
        $this->assertSame(LocationKind::Unknown, $facets->locations[0]->kind);
        $this->assertNull($facets->locations[0]->term);
        $this->assertNull($facets->locations[0]->country);
        $this->assertSame('Atlantis', $facets->locations[0]->rawText);
        $this->assertContains(NormalizationWarning::UNKNOWN_CITY, $this->warningCodes($facets));
        $this->assertSame(0, $facets->confidence['location']);
    }

    public function test_known_and_unknown_places_in_one_text(): void
    {
        $facets = $this->normalize(location: ['Warszawa, Atlantis']);

        $this->assertSame(['warszawa', null], array_map(fn (NormalizedLocation $location): ?string => $location->term?->code, $facets->locations));
        $this->assertSame(95, $facets->confidence['location']);
    }

    public function test_extra_location_markers_are_reported(): void
    {
        $facets = $this->normalize(location: ['-, Warszawa +1 Location', 'Gdynia +2']);

        $this->assertSame(['warszawa', 'gdynia'], array_map(fn (NormalizedLocation $location): ?string => $location->term?->code, $facets->locations));
        $hidden = array_values(array_filter($facets->warnings, fn (NormalizationWarning $warning): bool => $warning->code === NormalizationWarning::ADDITIONAL_LOCATIONS_HIDDEN));
        $this->assertCount(2, $hidden);
        $this->assertSame('+1 in "-, Warszawa +1 Location"', $hidden[0]->detail);
    }

    public function test_country_only_text_is_a_country_not_a_city(): void
    {
        $facets = $this->normalize(location: ['Polska']);

        $this->assertSame(LocationKind::Country, $facets->locations[0]->kind);
        $this->assertSame('PL', $facets->locations[0]->country);
        $this->assertSame([], array_filter($facets->warnings, fn (NormalizationWarning $warning): bool => $warning->field === 'location'));
    }

    public function test_a_city_with_a_work_mode_marker_in_the_same_text(): void
    {
        $facets = $this->normalize(location: ['Gdańsk (hybrydowo)']);

        $this->assertSame('gdansk', $facets->locations[0]->term?->code);
        $this->assertSame(WorkMode::Hybrid, $facets->workMode);
    }

    public function test_location_array_shape_for_snapshots(): void
    {
        $facets = $this->normalize(location: ['Warsaw', 'Zdalnie']);

        $this->assertSame(
            [
                ['kind' => 'city', 'raw' => 'Warsaw', 'city' => 'warszawa', 'country' => 'PL', 'remote' => false],
                ['kind' => 'remote', 'raw' => 'Zdalnie', 'city' => null, 'country' => null, 'remote' => true],
            ],
            array_map(fn (NormalizedLocation $location): array => $location->toArray(), $facets->locations),
        );
    }

    // title, versions, evidence, determinism

    public function test_normalized_title_drops_gender_noise_and_folds_diacritics(): void
    {
        $this->assertSame('senior php developer', $this->normalize(title: 'Senior PHP Developer (k/m)')->normalizedTitle);
        $this->assertSame('react developer', $this->normalize(title: 'React Developer (She/He/They)')->normalizedTitle);
        $this->assertSame('mlodszy programista', $this->normalize(title: "Młodszy\u{00A0}Programista (m/f/d)")->normalizedTitle);
    }

    public function test_output_carries_the_dictionary_and_normalizer_versions(): void
    {
        $facets = $this->normalize();

        $this->assertSame('core-4', $facets->dictionaryVersion);
        $this->assertSame(ListingFacetNormalizer::NORMALIZER_VERSION, $facets->normalizerVersion);
        $this->assertSame('facets-2', $facets->normalizerVersion);
    }

    public function test_every_field_has_a_confidence_and_an_evidence_entry(): void
    {
        $facets = $this->normalize();
        $fields = ['role', 'seniority', 'work_mode', 'contract', 'technology', 'location'];

        $this->assertEqualsCanonicalizing($fields, array_keys($facets->confidence));
        $this->assertEqualsCanonicalizing($fields, array_keys($facets->evidence));

        foreach ($facets->confidence as $confidence) {
            $this->assertSame(0, $confidence);
        }
    }

    public function test_evidence_names_the_alias_and_the_field_it_came_from(): void
    {
        $facets = $this->normalize(contract: ['Umowa o pracę'], technology: ['Type Script']);

        $contract = $facets->evidence['contract'][0];
        $this->assertSame('employment', $contract->termCode);
        $this->assertSame('contract_label', $contract->sourceField);
        $this->assertSame('Umowa o pracę', $contract->rawLabel);
        $this->assertSame('umowa o prace', $contract->alias);
        $this->assertSame('exact_phrase', $contract->matchMode);

        $technology = $facets->evidence['technology'][0];
        $this->assertSame('typescript', $technology->termCode);
        $this->assertSame('type script', $technology->alias);
        $this->assertSame('technology_field', $technology->sourceField);
    }

    public function test_a_label_that_is_only_part_of_a_longer_text_is_trusted_less(): void
    {
        $this->assertSame(95, $this->normalize(seniority: ['Senior'])->confidence['seniority']);
        $this->assertSame(85, $this->normalize(seniority: ['Senior, 5 years'])->confidence['seniority']);
    }

    public function test_the_same_input_gives_equal_output(): void
    {
        $arguments = [
            'title' => 'Senior PHP Developer (k/m)',
            'category' => 'Backend',
            'seniority' => ['Mid/Senior'],
            'workMode' => ['Hybrydowo'],
            'contract' => ['B2B', 'UoP'],
            'technology' => ['PHP 8', 'Laravel', 'TS', 'Unknown thing'],
            'location' => ['Warszawa +1', 'Atlantis'],
        ];

        $first = $this->normalize(...$arguments);
        $second = $this->normalize(...$arguments);

        $this->assertEquals($first, $second);
        $this->assertSame(serialize($first), serialize($second));
    }

    public function test_the_dictionary_is_built_once_per_source(): void
    {
        $normalizer = TaxonomyFixtures::normalizer();
        $raw = TaxonomyFixtures::raw('PHP Developer', technology: ['PHP']);

        $this->assertEquals($normalizer->normalize($raw), $normalizer->normalize($raw));
    }

    public function test_a_realistic_just_join_it_listing(): void
    {
        $facets = $this->normalize(
            title: 'Drupal Software Engineer (She/He/They)',
            category: 'PHP',
            seniority: ['Mid'],
            workMode: ['Remote'],
            contract: ['B2B'],
            technology: ['Drupal', 'PHP', 'Docker'],
            location: ['-, Warszawa +1 Location'],
        );

        $this->assertSame('drupal software engineer', $facets->normalizedTitle);
        $this->assertSame('backend', $facets->role?->code);
        $this->assertSame('mid', $facets->seniority?->code);
        $this->assertSame(WorkMode::Remote, $facets->workMode);
        $this->assertSame(['b2b'], $facets->contractCodes());
        $this->assertSame(['drupal', 'php', 'docker'], $facets->technologyCodes());
        $this->assertSame('warszawa', $facets->locations[0]->term?->code);
    }

    public function test_a_realistic_no_fluff_jobs_card(): void
    {
        $facets = $this->normalize(
            title: 'Senior PHP Developer',
            category: 'Backend',
            contract: ['B2B'],
            technology: ['PHP', 'Symfony'],
            location: ['Szczecin', 'Hybrydowo'],
        );

        $this->assertSame('senior', $facets->seniority?->code);
        $this->assertSame(70, $facets->confidence['seniority']);
        $this->assertSame(WorkMode::Hybrid, $facets->workMode);
        $this->assertSame('szczecin', $facets->locations[0]->term?->code);
    }

    public function test_a_realistic_bulldogjob_row(): void
    {
        $facets = TaxonomyFixtures::normalizer()->normalize(TaxonomyFixtures::raw(
            title: 'PHP Developer',
            seniority: ['mid'],
            workMode: ['remote'],
            contract: ['B2B', 'Employment'],
            technology: ['PHP', 'Laravel', 'MySQL', 'Docker'],
            location: ['Gdansk'],
            source: 'bulldogjob',
        ));

        $this->assertSame('mid', $facets->seniority?->code);
        $this->assertSame(['b2b', 'employment'], $facets->contractCodes());
        $this->assertSame('gdansk', $facets->locations[0]->term?->code);
        $this->assertSame('Gdansk', $facets->locations[0]->rawText);
    }
}
