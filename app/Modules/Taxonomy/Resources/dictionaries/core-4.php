<?php

/**
 * Taxonomy dictionary "core-3": the single source of truth for canonical terms
 * and the aliases that map Polish and English listing text to them
 * (docs/05, section 6). `php artisan taxonomy:sync` materialises it into the
 * taxonomy tables.
 *
 * Shape: terms[<type>][<code>] = [name, parent?, meta?, aliases[<pl|en|any>][]].
 * An alias is a string (exact phrase, no context) or [text, options...] with
 * options mode (exact_phrase|token), context (a MatchContext value, the alias
 * applies only to labels of that field), scope (a source code) and confidence
 * (1-100). Aliases are written in natural spelling; matching folds case and
 * Polish diacritics, turns "-" and "/" into word breaks, so one spelling of a
 * normalized form is enough.
 *
 * ANY EDIT to this file changes the content hash, which makes the dictionary
 * version stale: bump `version` (and rename the file) in the same change and
 * update the pinned hash in the DictionaryIntegrityTest. Ambiguous aliases
 * ("ts", "go", "c", "r", "rest", "js", "node", "pest", "spring", "express",
 * "swift", "dart", "manager", "architect") carry a context and are never
 * applied to free text such as a title.
 */

/**
 * core-2 (changes from core-1): adds `php-8` (child of `php`, takes over the
 * "php 8" spellings so a listing can say which generation it needs) and
 * `testing` (unit, integration and automated testing practices). A consumer
 * that needs "PHP" must therefore accept `php-8` as covering `php`: coverage
 * walks from a term up its parent chain.
 */

/**
 * core-3 (changes from core-2), from the gaps seen in real board data: the
 * Bulldogjob level "medium" (mid); the work-mode labels boards send as codes
 * or phrases ("home office", "full office", "remote work", "praca
 * stacjonarna"); the NFJ category "Sys. Administrator" (devops); cities that
 * boards listed and Sift did not know (Cieszyn, Koszalin, Sosnowiec, Kostrzyn)
 * and foreign cities that Polish boards advertise (Berlin, London, Madrid,
 * Milan, Iași, Yerevan), each with its own country.
 */

/**
 * core-4 (changes from core-3), from the unmapped labels in real snapshots on
 * 2026-12-17: technology terms for testing and QA tools (Jira, Confluence,
 * Postman, SoapUI, Xray, Zephyr, TestRail, qTest, JUnit, TestNG, NUnit, xUnit,
 * MSTest, Mockito, Cucumber, Appium, Gatling, JMeter, k6, Katalon, ISTQB),
 * CI and code quality (GitLab, Bitbucket, SonarQube), the JVM (Maven, Gradle,
 * Hibernate, JPA), observability and platforms (Grafana, Datadog, OpenShift,
 * Helm), APIs (OpenAPI with Swagger, OAuth, JWT), frontend, mobile, .NET and
 * data (NgRx, RxJS, Vitest, Android, Blazor, EF Core, SAP, SAP HANA, Amazon
 * RDS), shells (Bash, PowerShell), pytest, and AI (LangChain, RAG). "Test
 * automation" now also names the `testing` technology. The contract "umowa na
 * zastępstwo" (a fixed-term employment contract), the JJIT category
 * "artificialIntelligence" (ai-ml), and Polish towns boards listed (Jelenia
 * Góra, Pszczyna, Środa Wielkopolska, Zielonka) plus the larger Polish cities
 * Sift did not know yet.
 *
 * Deliberately left unmapped, because they name no single technology: "API",
 * "AI", "UI", "Cloud", "Storage", "Agile", "Scrum", "UTP", "containers",
 * "Security", "Quality assurance", and the region "Trójmiasto".
 */

return [
    'bundle' => 'core',
    'version' => 'core-4',
    'terms' => [
        'seniority' => [
            'intern' => ['name' => 'Intern', 'meta' => ['rank' => 1], 'aliases' => [
                'en' => ['intern', 'trainee', 'internship'],
                'pl' => ['stażysta', 'praktykant', 'staż', 'praktyki'],
            ]],
            'junior' => ['name' => 'Junior', 'meta' => ['rank' => 2], 'aliases' => [
                'en' => ['junior', ['entry level', 'confidence' => 80]],
                'pl' => ['młodszy'],
            ]],
            'mid' => ['name' => 'Mid', 'meta' => ['rank' => 3], 'aliases' => [
                'en' => ['mid', 'regular', 'middle', 'mid level', 'intermediate', ['medium', 'context' => 'seniority_label']],
                'pl' => ['regularny', 'średni', 'średniozaawansowany'],
            ]],
            'senior' => ['name' => 'Senior', 'meta' => ['rank' => 4], 'aliases' => [
                'en' => ['senior'],
                'pl' => ['starszy'],
            ]],
            'lead' => ['name' => 'Lead', 'meta' => ['rank' => 5], 'aliases' => [
                'en' => ['lead', 'leader', 'team lead', 'tech lead', 'technical lead', ['manager', 'context' => 'seniority_label']],
                'pl' => ['lider', ['kierownik', 'context' => 'seniority_label']],
            ]],
            'expert' => ['name' => 'Expert', 'meta' => ['rank' => 6], 'aliases' => [
                'en' => ['expert', 'principal', ['architect', 'context' => 'seniority_label']],
                'pl' => ['ekspert'],
            ]],
        ],

        'work_mode' => [
            'remote' => ['name' => 'Remote', 'aliases' => [
                'en' => ['remote', 'full remote', 'fully remote', '100% remote', 'remote work', 'telecommute', 'telework', 'work from home', 'wfh', ['home office', 'context' => 'work_mode_label']],
                'pl' => ['zdalnie', 'zdalna', 'zdalny', 'całkowicie zdalnie', ['praca zdalna', 'mode' => 'token']],
            ]],
            'hybrid' => ['name' => 'Hybrid', 'aliases' => [
                'en' => ['hybrid', 'partially remote', 'hybrid work'],
                'pl' => ['hybrydowo', 'hybrydowa', 'hybrydowy', 'częściowo zdalnie', ['praca hybrydowa', 'mode' => 'token']],
            ]],
            'onsite' => ['name' => 'On-site', 'aliases' => [
                'en' => ['onsite', 'on-site', 'office', 'in office', 'work from office', 'full office', 'office work'],
                'pl' => ['stacjonarnie', 'stacjonarna', 'stacjonarny', 'praca stacjonarna', 'w biurze', 'biuro', 'praca w biurze'],
            ]],
        ],

        'contract' => [
            'b2b' => ['name' => 'B2B', 'aliases' => [
                'en' => ['b2b', 'b2b contract', 'contractor', ['contract', 'context' => 'contract_label', 'confidence' => 60], ['self-employed', 'confidence' => 80]],
                'pl' => ['kontrakt b2b', ['samozatrudnienie', 'confidence' => 80]],
            ]],
            'employment' => ['name' => 'Employment contract', 'aliases' => [
                'en' => ['permanent', 'permanent contract', 'employment', 'employment contract', 'contract of employment', 'full-time employment', 'fixed-term'],
                'pl' => ['uop', 'umowa o pracę', 'umowa o pracę na czas nieokreślony', 'umowa o pracę na czas określony', 'umowa na czas nieokreślony', 'umowa na zastępstwo'],
            ]],
            'mandate' => ['name' => 'Mandate contract', 'aliases' => [
                'en' => ['mandate', 'mandate contract', 'contract of mandate'],
                'pl' => ['uz', 'umowa zlecenie', 'umowa o zlecenie', ['zlecenie', 'confidence' => 80]],
            ]],
            'specific_work' => ['name' => 'Specific-task contract', 'aliases' => [
                'en' => ['specific task', 'specific work', 'contract for specific work', 'specific-task contract'],
                'pl' => ['uod', 'umowa o dzieło', ['dzieło', 'confidence' => 80]],
            ]],
            'other' => ['name' => 'Other contract', 'aliases' => [
                'en' => [['other', 'context' => 'contract_label']],
                'pl' => [['inna', 'context' => 'contract_label'], ['inne', 'context' => 'contract_label']],
            ]],
        ],

        'role' => [
            'backend' => ['name' => 'Backend', 'aliases' => [
                'any' => [
                    'backend', 'back end',
                    ['php', 'context' => 'board_category', 'confidence' => 60],
                    ['java', 'context' => 'board_category', 'confidence' => 60],
                    ['python', 'context' => 'board_category', 'confidence' => 60],
                    ['.net', 'context' => 'board_category', 'confidence' => 60],
                    ['net', 'context' => 'board_category', 'confidence' => 60],
                    ['go', 'context' => 'board_category', 'confidence' => 60],
                    ['ruby', 'context' => 'board_category', 'confidence' => 60],
                    ['scala', 'context' => 'board_category', 'confidence' => 60],
                    ['php', 'context' => 'title', 'confidence' => 50],
                    ['java', 'context' => 'title', 'confidence' => 50],
                    ['python', 'context' => 'title', 'confidence' => 50],
                    ['.net', 'context' => 'title', 'confidence' => 50],
                    ['c#', 'context' => 'title', 'confidence' => 50],
                    ['golang', 'context' => 'title', 'confidence' => 50],
                    ['ruby', 'context' => 'title', 'confidence' => 50],
                    ['scala', 'context' => 'title', 'confidence' => 50],
                    ['node.js', 'context' => 'title', 'confidence' => 50],
                    ['laravel', 'context' => 'title', 'confidence' => 50],
                    ['symfony', 'context' => 'title', 'confidence' => 50],
                ],
            ]],
            'frontend' => ['name' => 'Frontend', 'aliases' => [
                'any' => [
                    'frontend', 'front end',
                    ['react', 'context' => 'title', 'confidence' => 50],
                    ['angular', 'context' => 'title', 'confidence' => 50],
                    ['vue', 'context' => 'title', 'confidence' => 50],
                ],
            ]],
            'fullstack' => ['name' => 'Full-stack', 'aliases' => [
                'any' => ['fullstack', 'full stack'],
            ]],
            'devops' => ['name' => 'DevOps', 'aliases' => [
                'any' => [
                    'devops', 'dev ops', 'devsecops', 'sre', 'site reliability', 'platform engineer', 'cloud engineer',
                    'sysadmin', 'system administrator', 'infrastructure engineer',
                    ['administrator systemów', 'confidence' => 80],
                    ['sys. administrator', 'context' => 'board_category'],
                    ['admin', 'context' => 'board_category', 'scope' => 'just_join_it', 'confidence' => 60],
                ],
            ]],
            'qa' => ['name' => 'QA / Testing', 'aliases' => [
                'any' => [
                    'qa', 'quality assurance', 'quality engineer', 'tester', 'testing', 'test engineer', 'test automation',
                    'sdet', 'automation tester', 'tester oprogramowania', 'testowanie', 'inżynier testów',
                ],
            ]],
            'data' => ['name' => 'Data', 'aliases' => [
                'any' => [
                    ['data', 'context' => 'board_category', 'confidence' => 90],
                    'data engineer', 'data engineering', 'data scientist', 'data science', 'big data', 'etl', 'bi developer',
                    'business intelligence', 'inżynier danych',
                ],
            ]],
            'mobile' => ['name' => 'Mobile', 'aliases' => [
                'any' => [
                    'mobile', 'android', 'ios', 'mobilny', 'mobilne',
                    ['flutter', 'context' => 'title', 'confidence' => 60],
                    ['react native', 'context' => 'title', 'confidence' => 60],
                ],
            ]],
            'pm' => ['name' => 'Project / Product management', 'aliases' => [
                'any' => [
                    'pm', 'project manager', 'product manager', 'product owner', 'scrum master', 'delivery manager',
                    'program manager', 'project management', 'kierownik projektu', 'menedżer projektu', 'manager projektu',
                    'zarządzanie projektami',
                ],
            ]],
            'architecture' => ['name' => 'Architecture', 'aliases' => [
                'any' => [
                    'architecture', 'architect', 'architekt', 'architektura', 'solution architect', 'software architect',
                    'enterprise architect',
                ],
            ]],
            'security' => ['name' => 'Security', 'aliases' => [
                'any' => [
                    'security', 'cybersecurity', 'cyber security', 'bezpieczeństwo', 'pentester', 'penetration tester',
                    'infosec', 'secops',
                ],
            ]],
            'ai-ml' => ['name' => 'AI / Machine learning', 'aliases' => [
                'any' => [
                    'ai', 'ml', 'ai/ml', 'machine learning', 'artificial intelligence', 'sztuczna inteligencja', 'deep learning',
                    'nlp', 'llm', 'mlops',
                    ['artificialintelligence', 'context' => 'board_category', 'scope' => 'just_join_it'],
                ],
            ]],
            'analytics' => ['name' => 'Analytics', 'aliases' => [
                'any' => [
                    'analytics', 'analyst', 'analityk', 'analityka', 'business analyst', 'data analyst', 'system analyst',
                    'bi analyst', 'analityk biznesowy', 'analityk systemowy',
                ],
            ]],
            'support' => ['name' => 'Support', 'aliases' => [
                'any' => [
                    'support', 'helpdesk', 'help desk', 'service desk', 'technical support', 'it support', 'wsparcie',
                    'wsparcie techniczne',
                ],
            ]],
            'ux' => ['name' => 'UX / UI', 'aliases' => [
                'any' => ['ux', 'ui', 'ux/ui', 'ux designer', 'ui designer', 'product designer', 'designer'],
            ]],
            'erp' => ['name' => 'ERP', 'aliases' => [
                'any' => [
                    'erp', 'sap', 'abap', 'dynamics 365', 'navision',
                    ['crm', 'context' => 'board_category', 'scope' => 'just_join_it', 'confidence' => 60],
                ],
            ]],
            'game' => ['name' => 'Game development', 'aliases' => [
                'any' => ['game', 'games', 'gamedev', 'game developer', 'game dev', 'unity', 'unreal', 'unreal engine', 'gry'],
            ]],
            'other' => ['name' => 'Other', 'aliases' => [
                'any' => [
                    ['other', 'context' => 'board_category', 'confidence' => 60],
                    ['inne', 'context' => 'board_category', 'confidence' => 60],
                    ['inny', 'context' => 'board_category', 'confidence' => 60],
                ],
            ]],
        ],

        'location' => [
            'remote' => ['name' => 'Remote', 'meta' => ['kind' => 'remote'], 'aliases' => [
                'en' => ['remote'],
                'pl' => ['zdalnie', 'zdalna', 'zdalny'],
            ]],
            'poland' => ['name' => 'Poland', 'meta' => ['kind' => 'country', 'country' => 'PL'], 'aliases' => [
                'en' => ['poland'],
                'pl' => ['polska', 'cała polska'],
            ]],
            'warszawa' => ['name' => 'Warszawa', 'meta' => ['kind' => 'city', 'country' => 'PL'], 'aliases' => ['pl' => ['Warszawa'], 'en' => ['Warsaw']]],
            'krakow' => ['name' => 'Kraków', 'meta' => ['kind' => 'city', 'country' => 'PL'], 'aliases' => ['pl' => ['Kraków'], 'en' => ['Cracow']]],
            'wroclaw' => ['name' => 'Wrocław', 'meta' => ['kind' => 'city', 'country' => 'PL'], 'aliases' => ['pl' => ['Wrocław']]],
            'gdansk' => ['name' => 'Gdańsk', 'meta' => ['kind' => 'city', 'country' => 'PL'], 'aliases' => ['pl' => ['Gdańsk']]],
            'gdynia' => ['name' => 'Gdynia', 'meta' => ['kind' => 'city', 'country' => 'PL'], 'aliases' => ['pl' => ['Gdynia']]],
            'sopot' => ['name' => 'Sopot', 'meta' => ['kind' => 'city', 'country' => 'PL'], 'aliases' => ['pl' => ['Sopot']]],
            'poznan' => ['name' => 'Poznań', 'meta' => ['kind' => 'city', 'country' => 'PL'], 'aliases' => ['pl' => ['Poznań']]],
            'lodz' => ['name' => 'Łódź', 'meta' => ['kind' => 'city', 'country' => 'PL'], 'aliases' => ['pl' => ['Łódź']]],
            'katowice' => ['name' => 'Katowice', 'meta' => ['kind' => 'city', 'country' => 'PL'], 'aliases' => ['pl' => ['Katowice']]],
            'szczecin' => ['name' => 'Szczecin', 'meta' => ['kind' => 'city', 'country' => 'PL'], 'aliases' => ['pl' => ['Szczecin']]],
            'lublin' => ['name' => 'Lublin', 'meta' => ['kind' => 'city', 'country' => 'PL'], 'aliases' => ['pl' => ['Lublin']]],
            'bialystok' => ['name' => 'Białystok', 'meta' => ['kind' => 'city', 'country' => 'PL'], 'aliases' => ['pl' => ['Białystok']]],
            'bydgoszcz' => ['name' => 'Bydgoszcz', 'meta' => ['kind' => 'city', 'country' => 'PL'], 'aliases' => ['pl' => ['Bydgoszcz']]],
            'rzeszow' => ['name' => 'Rzeszów', 'meta' => ['kind' => 'city', 'country' => 'PL'], 'aliases' => ['pl' => ['Rzeszów']]],
            'zabrze' => ['name' => 'Zabrze', 'meta' => ['kind' => 'city', 'country' => 'PL'], 'aliases' => ['pl' => ['Zabrze']]],
            'gliwice' => ['name' => 'Gliwice', 'meta' => ['kind' => 'city', 'country' => 'PL'], 'aliases' => ['pl' => ['Gliwice']]],
            'opole' => ['name' => 'Opole', 'meta' => ['kind' => 'city', 'country' => 'PL'], 'aliases' => ['pl' => ['Opole']]],
            'torun' => ['name' => 'Toruń', 'meta' => ['kind' => 'city', 'country' => 'PL'], 'aliases' => ['pl' => ['Toruń']]],
            'kielce' => ['name' => 'Kielce', 'meta' => ['kind' => 'city', 'country' => 'PL'], 'aliases' => ['pl' => ['Kielce']]],
            'olsztyn' => ['name' => 'Olsztyn', 'meta' => ['kind' => 'city', 'country' => 'PL'], 'aliases' => ['pl' => ['Olsztyn']]],
            'czestochowa' => ['name' => 'Częstochowa', 'meta' => ['kind' => 'city', 'country' => 'PL'], 'aliases' => ['pl' => ['Częstochowa']]],
            'radom' => ['name' => 'Radom', 'meta' => ['kind' => 'city', 'country' => 'PL'], 'aliases' => ['pl' => ['Radom']]],
            'zielona-gora' => ['name' => 'Zielona Góra', 'meta' => ['kind' => 'city', 'country' => 'PL'], 'aliases' => ['pl' => ['Zielona Góra']]],
            'bielsko-biala' => ['name' => 'Bielsko-Biała', 'meta' => ['kind' => 'city', 'country' => 'PL'], 'aliases' => ['pl' => ['Bielsko-Biała']]],
            'plock' => ['name' => 'Płock', 'meta' => ['kind' => 'city', 'country' => 'PL'], 'aliases' => ['pl' => ['Płock']]],
            'tychy' => ['name' => 'Tychy', 'meta' => ['kind' => 'city', 'country' => 'PL'], 'aliases' => ['pl' => ['Tychy']]],
            'cieszyn' => ['name' => 'Cieszyn', 'meta' => ['kind' => 'city', 'country' => 'PL'], 'aliases' => ['pl' => ['Cieszyn']]],
            'koszalin' => ['name' => 'Koszalin', 'meta' => ['kind' => 'city', 'country' => 'PL'], 'aliases' => ['pl' => ['Koszalin']]],
            'sosnowiec' => ['name' => 'Sosnowiec', 'meta' => ['kind' => 'city', 'country' => 'PL'], 'aliases' => ['pl' => ['Sosnowiec']]],
            'kostrzyn' => ['name' => 'Kostrzyn', 'meta' => ['kind' => 'city', 'country' => 'PL'], 'aliases' => ['pl' => ['Kostrzyn']]],
            'jelenia-gora' => ['name' => 'Jelenia Góra', 'meta' => ['kind' => 'city', 'country' => 'PL'], 'aliases' => ['pl' => ['Jelenia Góra']]],
            'pszczyna' => ['name' => 'Pszczyna', 'meta' => ['kind' => 'city', 'country' => 'PL'], 'aliases' => ['pl' => ['Pszczyna']]],
            'sroda-wielkopolska' => ['name' => 'Środa Wielkopolska', 'meta' => ['kind' => 'city', 'country' => 'PL'], 'aliases' => ['pl' => ['Środa Wielkopolska']]],
            'zielonka' => ['name' => 'Zielonka', 'meta' => ['kind' => 'city', 'country' => 'PL'], 'aliases' => ['pl' => ['Zielonka']]],
            'gorzow-wielkopolski' => ['name' => 'Gorzów Wielkopolski', 'meta' => ['kind' => 'city', 'country' => 'PL'], 'aliases' => ['pl' => ['Gorzów Wielkopolski']]],
            'elblag' => ['name' => 'Elbląg', 'meta' => ['kind' => 'city', 'country' => 'PL'], 'aliases' => ['pl' => ['Elbląg']]],
            'walbrzych' => ['name' => 'Wałbrzych', 'meta' => ['kind' => 'city', 'country' => 'PL'], 'aliases' => ['pl' => ['Wałbrzych']]],
            'tarnow' => ['name' => 'Tarnów', 'meta' => ['kind' => 'city', 'country' => 'PL'], 'aliases' => ['pl' => ['Tarnów']]],
            'chorzow' => ['name' => 'Chorzów', 'meta' => ['kind' => 'city', 'country' => 'PL'], 'aliases' => ['pl' => ['Chorzów']]],
            'kalisz' => ['name' => 'Kalisz', 'meta' => ['kind' => 'city', 'country' => 'PL'], 'aliases' => ['pl' => ['Kalisz']]],
            'legnica' => ['name' => 'Legnica', 'meta' => ['kind' => 'city', 'country' => 'PL'], 'aliases' => ['pl' => ['Legnica']]],
            'rybnik' => ['name' => 'Rybnik', 'meta' => ['kind' => 'city', 'country' => 'PL'], 'aliases' => ['pl' => ['Rybnik']]],
            'ruda-slaska' => ['name' => 'Ruda Śląska', 'meta' => ['kind' => 'city', 'country' => 'PL'], 'aliases' => ['pl' => ['Ruda Śląska']]],
            'bytom' => ['name' => 'Bytom', 'meta' => ['kind' => 'city', 'country' => 'PL'], 'aliases' => ['pl' => ['Bytom']]],
            'dabrowa-gornicza' => ['name' => 'Dąbrowa Górnicza', 'meta' => ['kind' => 'city', 'country' => 'PL'], 'aliases' => ['pl' => ['Dąbrowa Górnicza']]],
            'nowy-sacz' => ['name' => 'Nowy Sącz', 'meta' => ['kind' => 'city', 'country' => 'PL'], 'aliases' => ['pl' => ['Nowy Sącz']]],
            'slupsk' => ['name' => 'Słupsk', 'meta' => ['kind' => 'city', 'country' => 'PL'], 'aliases' => ['pl' => ['Słupsk']]],
            'siedlce' => ['name' => 'Siedlce', 'meta' => ['kind' => 'city', 'country' => 'PL'], 'aliases' => ['pl' => ['Siedlce']]],
            'berlin' => ['name' => 'Berlin', 'meta' => ['kind' => 'city', 'country' => 'DE'], 'aliases' => ['any' => ['Berlin']]],
            'london' => ['name' => 'London', 'meta' => ['kind' => 'city', 'country' => 'GB'], 'aliases' => ['en' => ['London'], 'pl' => ['Londyn']]],
            'madrid' => ['name' => 'Madrid', 'meta' => ['kind' => 'city', 'country' => 'ES'], 'aliases' => ['en' => ['Madrid'], 'pl' => ['Madryt']]],
            'milan' => ['name' => 'Milan', 'meta' => ['kind' => 'city', 'country' => 'IT'], 'aliases' => ['en' => ['Milan'], 'pl' => ['Mediolan'], 'any' => ['Milano']]],
            'iasi' => ['name' => 'Iași', 'meta' => ['kind' => 'city', 'country' => 'RO'], 'aliases' => ['any' => ['Iași', 'Iasi']]],
            'yerevan' => ['name' => 'Yerevan', 'meta' => ['kind' => 'city', 'country' => 'AM'], 'aliases' => ['en' => ['Yerevan'], 'pl' => ['Erywań']]],
        ],

        'technology' => [
            'php' => ['name' => 'PHP', 'aliases' => ['any' => ['php', 'php7', 'php 7']]],
            'php-8' => ['name' => 'PHP 8', 'parent' => 'php', 'aliases' => ['any' => ['php8', 'php 8', 'php 8.0', 'php 8.1', 'php 8.2', 'php 8.3', 'php 8.4', 'php 8.5', 'php 8.x']]],
            'laravel' => ['name' => 'Laravel', 'parent' => 'php', 'aliases' => ['any' => ['laravel', 'laravel framework']]],
            'symfony' => ['name' => 'Symfony', 'parent' => 'php', 'aliases' => ['any' => ['symfony']]],
            'drupal' => ['name' => 'Drupal', 'parent' => 'php', 'aliases' => ['any' => ['drupal']]],
            'wordpress' => ['name' => 'WordPress', 'parent' => 'php', 'aliases' => ['any' => ['wordpress']]],
            'woocommerce' => ['name' => 'WooCommerce', 'parent' => 'wordpress', 'aliases' => ['any' => ['woocommerce']]],
            'magento' => ['name' => 'Magento', 'parent' => 'php', 'aliases' => ['any' => ['magento', 'adobe commerce']]],
            'doctrine' => ['name' => 'Doctrine', 'parent' => 'php', 'aliases' => ['any' => ['doctrine']]],
            'livewire' => ['name' => 'Livewire', 'parent' => 'laravel', 'aliases' => ['any' => ['livewire']]],
            'inertia' => ['name' => 'Inertia.js', 'aliases' => ['any' => ['inertia', 'inertia.js', 'inertiajs']]],
            'filament' => ['name' => 'Filament', 'parent' => 'laravel', 'aliases' => ['any' => ['filament']]],
            'yii' => ['name' => 'Yii', 'parent' => 'php', 'aliases' => ['any' => ['yii']]],
            'codeigniter' => ['name' => 'CodeIgniter', 'parent' => 'php', 'aliases' => ['any' => ['codeigniter']]],
            'laminas' => ['name' => 'Laminas', 'parent' => 'php', 'aliases' => ['any' => ['laminas']]],
            'typescript' => ['name' => 'TypeScript', 'aliases' => ['any' => ['typescript', 'type script', ['ts', 'context' => 'technology_field']]]],
            'javascript' => ['name' => 'JavaScript', 'aliases' => ['any' => ['javascript', 'java script', 'ecmascript', 'es6', ['js', 'context' => 'technology_field']]]],
            'nodejs' => ['name' => 'Node.js', 'aliases' => ['any' => ['node.js', 'nodejs', 'node js', ['node', 'context' => 'technology_field']]]],
            'react' => ['name' => 'React', 'aliases' => ['any' => ['react', 'react.js', 'reactjs', 'react js']]],
            'react-native' => ['name' => 'React Native', 'parent' => 'react', 'aliases' => ['any' => ['react native']]],
            'redux' => ['name' => 'Redux', 'parent' => 'react', 'aliases' => ['any' => ['redux']]],
            'vue' => ['name' => 'Vue.js', 'aliases' => ['any' => ['vue', 'vue.js', 'vuejs', 'vue js']]],
            'nuxt' => ['name' => 'Nuxt', 'parent' => 'vue', 'aliases' => ['any' => ['nuxt', 'nuxt.js']]],
            'angular' => ['name' => 'Angular', 'aliases' => ['any' => ['angular', 'angularjs', 'angular js']]],
            'nextjs' => ['name' => 'Next.js', 'parent' => 'react', 'aliases' => ['any' => ['next.js', 'nextjs', 'next js']]],
            'nestjs' => ['name' => 'NestJS', 'parent' => 'nodejs', 'aliases' => ['any' => ['nestjs', 'nest.js', 'nest js']]],
            'express' => ['name' => 'Express', 'parent' => 'nodejs', 'aliases' => ['any' => ['express.js', 'expressjs', 'express js', ['express', 'context' => 'technology_field']]]],
            'jquery' => ['name' => 'jQuery', 'aliases' => ['any' => ['jquery']]],
            'html' => ['name' => 'HTML', 'aliases' => ['any' => ['html', 'html5']]],
            'css' => ['name' => 'CSS', 'aliases' => ['any' => ['css', 'css3']]],
            'sass' => ['name' => 'Sass', 'aliases' => ['any' => ['sass', 'scss']]],
            'tailwind' => ['name' => 'Tailwind CSS', 'aliases' => ['any' => ['tailwind', 'tailwindcss', 'tailwind css']]],
            'bootstrap' => ['name' => 'Bootstrap', 'aliases' => ['any' => ['bootstrap']]],
            'webpack' => ['name' => 'Webpack', 'aliases' => ['any' => ['webpack']]],
            'vite' => ['name' => 'Vite', 'aliases' => ['any' => ['vite']]],
            'playwright' => ['name' => 'Playwright', 'aliases' => ['any' => ['playwright', 'playwraith']]],
            'cypress' => ['name' => 'Cypress', 'aliases' => ['any' => ['cypress']]],
            'selenium' => ['name' => 'Selenium', 'aliases' => ['any' => ['selenium']]],
            'jest' => ['name' => 'Jest', 'aliases' => ['any' => ['jest']]],
            'phpunit' => ['name' => 'PHPUnit', 'parent' => 'php', 'aliases' => ['any' => ['phpunit']]],
            'pest' => ['name' => 'Pest', 'parent' => 'php', 'aliases' => ['any' => [['pest', 'context' => 'technology_field'], 'pestphp']]],
            'behat' => ['name' => 'Behat', 'parent' => 'php', 'aliases' => ['any' => ['behat']]],
            'codeception' => ['name' => 'Codeception', 'parent' => 'php', 'aliases' => ['any' => ['codeception']]],
            'python' => ['name' => 'Python', 'aliases' => ['any' => ['python', 'python3', 'python 3']]],
            'django' => ['name' => 'Django', 'parent' => 'python', 'aliases' => ['any' => ['django']]],
            'flask' => ['name' => 'Flask', 'parent' => 'python', 'aliases' => ['any' => ['flask']]],
            'fastapi' => ['name' => 'FastAPI', 'parent' => 'python', 'aliases' => ['any' => ['fastapi']]],
            'java' => ['name' => 'Java', 'aliases' => ['any' => ['java']]],
            'spring' => ['name' => 'Spring', 'parent' => 'java', 'aliases' => ['any' => ['spring boot', ['spring', 'context' => 'technology_field']]]],
            'kotlin' => ['name' => 'Kotlin', 'aliases' => ['any' => ['kotlin']]],
            'swift' => ['name' => 'Swift', 'aliases' => ['any' => [['swift', 'context' => 'technology_field']]]],
            'flutter' => ['name' => 'Flutter', 'aliases' => ['any' => ['flutter']]],
            'dart' => ['name' => 'Dart', 'aliases' => ['any' => [['dart', 'context' => 'technology_field']]]],
            'csharp' => ['name' => 'C#', 'aliases' => ['any' => ['c#', 'csharp', 'c sharp']]],
            'dotnet' => ['name' => '.NET', 'aliases' => ['any' => ['.net', 'dotnet', '.net core', 'asp.net', 'asp.net core']]],
            'cpp' => ['name' => 'C++', 'aliases' => ['any' => ['c++', 'cpp']]],
            'c' => ['name' => 'C', 'aliases' => ['any' => [['c', 'context' => 'technology_field']]]],
            'go' => ['name' => 'Go', 'aliases' => ['any' => ['golang', ['go', 'context' => 'technology_field']]]],
            'rust' => ['name' => 'Rust', 'aliases' => ['any' => ['rust']]],
            'ruby' => ['name' => 'Ruby', 'aliases' => ['any' => ['ruby']]],
            'rails' => ['name' => 'Ruby on Rails', 'parent' => 'ruby', 'aliases' => ['any' => ['rails', 'ruby on rails', 'ror']]],
            'scala' => ['name' => 'Scala', 'aliases' => ['any' => ['scala']]],
            'r' => ['name' => 'R', 'aliases' => ['any' => [['r', 'context' => 'technology_field']]]],
            'sql' => ['name' => 'SQL', 'aliases' => ['any' => ['sql']]],
            'postgresql' => ['name' => 'PostgreSQL', 'aliases' => ['any' => ['postgresql', 'postgres', 'postgre sql', 'psql']]],
            'mysql' => ['name' => 'MySQL', 'aliases' => ['any' => ['mysql']]],
            'mariadb' => ['name' => 'MariaDB', 'aliases' => ['any' => ['mariadb']]],
            'mssql' => ['name' => 'SQL Server', 'aliases' => ['any' => ['mssql', 'sql server', 'microsoft sql server', 'ms sql']]],
            'oracle' => ['name' => 'Oracle Database', 'aliases' => ['any' => ['oracle', 'oracle db', 'oracle database']]],
            'sqlite' => ['name' => 'SQLite', 'aliases' => ['any' => ['sqlite']]],
            'mongodb' => ['name' => 'MongoDB', 'aliases' => ['any' => ['mongodb', 'mongo', 'mongo db']]],
            'redis' => ['name' => 'Redis', 'aliases' => ['any' => ['redis']]],
            'elasticsearch' => ['name' => 'Elasticsearch', 'aliases' => ['any' => ['elasticsearch', 'elastic search', 'elastic']]],
            'rabbitmq' => ['name' => 'RabbitMQ', 'aliases' => ['any' => ['rabbitmq', 'rabbit mq', 'rabbit']]],
            'kafka' => ['name' => 'Kafka', 'aliases' => ['any' => ['kafka', 'apache kafka']]],
            'docker' => ['name' => 'Docker', 'aliases' => ['any' => ['docker', 'docker compose', 'dockerfile']]],
            'kubernetes' => ['name' => 'Kubernetes', 'aliases' => ['any' => ['kubernetes', 'k8s', 'kube']]],
            'aws' => ['name' => 'AWS', 'aliases' => ['any' => ['aws', 'amazon web services']]],
            'azure' => ['name' => 'Azure', 'aliases' => ['any' => ['azure', 'microsoft azure']]],
            'gcp' => ['name' => 'Google Cloud', 'aliases' => ['any' => ['gcp', 'google cloud', 'google cloud platform']]],
            'terraform' => ['name' => 'Terraform', 'aliases' => ['any' => ['terraform']]],
            'ansible' => ['name' => 'Ansible', 'aliases' => ['any' => ['ansible']]],
            'git' => ['name' => 'Git', 'aliases' => ['any' => ['git']]],
            'github-actions' => ['name' => 'GitHub Actions', 'aliases' => ['any' => ['github actions']]],
            'gitlab-ci' => ['name' => 'GitLab CI', 'aliases' => ['any' => ['gitlab ci', 'gitlab ci/cd']]],
            'jenkins' => ['name' => 'Jenkins', 'aliases' => ['any' => ['jenkins']]],
            'cicd' => ['name' => 'CI/CD', 'aliases' => ['any' => ['ci/cd', 'cicd', 'continuous integration']]],
            'linux' => ['name' => 'Linux', 'aliases' => ['any' => ['linux']]],
            'nginx' => ['name' => 'Nginx', 'aliases' => ['any' => ['nginx']]],
            'graphql' => ['name' => 'GraphQL', 'aliases' => ['any' => ['graphql', 'graph ql']]],
            'rest-api' => ['name' => 'REST API', 'aliases' => ['any' => ['rest api', 'rest apis', 'restful', 'restful api', ['rest', 'context' => 'technology_field']]]],
            'testing' => ['name' => 'Software testing', 'aliases' => ['any' => ['test automation', 'unit testing', 'unit tests', 'integration testing', 'integration tests', 'automated testing', 'automated tests', 'tdd', 'test driven development', ['testing', 'context' => 'technology_field']]]],
            'grpc' => ['name' => 'gRPC', 'aliases' => ['any' => ['grpc']]],
            'jira' => ['name' => 'Jira', 'aliases' => ['any' => ['jira', 'atlassian jira']]],
            'confluence' => ['name' => 'Confluence', 'aliases' => ['any' => ['confluence']]],
            'postman' => ['name' => 'Postman', 'aliases' => ['any' => ['postman']]],
            'soapui' => ['name' => 'SoapUI', 'aliases' => ['any' => ['soapui', 'soap ui', 'readyapi']]],
            'xray' => ['name' => 'Xray', 'parent' => 'jira', 'aliases' => ['any' => ['xray', 'xray for jira']]],
            'zephyr' => ['name' => 'Zephyr', 'parent' => 'jira', 'aliases' => ['any' => ['zephyr', 'zephyr scale']]],
            'testrail' => ['name' => 'TestRail', 'aliases' => ['any' => ['testrail', 'test rail']]],
            'qtest' => ['name' => 'qTest', 'aliases' => ['any' => ['qtest']]],
            'junit' => ['name' => 'JUnit', 'parent' => 'java', 'aliases' => ['any' => ['junit', 'junit5', 'junit 5']]],
            'testng' => ['name' => 'TestNG', 'parent' => 'java', 'aliases' => ['any' => ['testng']]],
            'mockito' => ['name' => 'Mockito', 'parent' => 'java', 'aliases' => ['any' => ['mockito']]],
            'nunit' => ['name' => 'NUnit', 'parent' => 'dotnet', 'aliases' => ['any' => ['nunit']]],
            'xunit' => ['name' => 'xUnit.net', 'parent' => 'dotnet', 'aliases' => ['any' => ['xunit', 'xunit.net']]],
            'mstest' => ['name' => 'MSTest', 'parent' => 'dotnet', 'aliases' => ['any' => ['mstest']]],
            'cucumber' => ['name' => 'Cucumber', 'aliases' => ['any' => ['cucumber', 'cucumber.js', 'cucumberjs']]],
            'appium' => ['name' => 'Appium', 'aliases' => ['any' => ['appium']]],
            'gatling' => ['name' => 'Gatling', 'aliases' => ['any' => ['gatling']]],
            'jmeter' => ['name' => 'JMeter', 'aliases' => ['any' => ['jmeter', 'apache jmeter']]],
            'k6' => ['name' => 'k6', 'aliases' => ['any' => ['k6', 'grafana k6']]],
            'katalon' => ['name' => 'Katalon', 'aliases' => ['any' => ['katalon', 'katalon studio']]],
            'istqb' => ['name' => 'ISTQB', 'aliases' => ['any' => [['istqb', 'mode' => 'token']]]],
            'pytest' => ['name' => 'pytest', 'parent' => 'python', 'aliases' => ['any' => ['pytest']]],
            'vitest' => ['name' => 'Vitest', 'aliases' => ['any' => ['vitest']]],
            'gitlab' => ['name' => 'GitLab', 'aliases' => ['any' => ['gitlab']]],
            'bitbucket' => ['name' => 'Bitbucket', 'aliases' => ['any' => ['bitbucket']]],
            'sonarqube' => ['name' => 'SonarQube', 'aliases' => ['any' => ['sonarqube', 'sonar qube', 'sonarcloud']]],
            'maven' => ['name' => 'Maven', 'parent' => 'java', 'aliases' => ['any' => ['maven', 'apache maven']]],
            'gradle' => ['name' => 'Gradle', 'aliases' => ['any' => ['gradle']]],
            'hibernate' => ['name' => 'Hibernate', 'parent' => 'java', 'aliases' => ['any' => ['hibernate']]],
            'jpa' => ['name' => 'JPA', 'parent' => 'java', 'aliases' => ['any' => ['jpa', 'java persistence api', 'spring data jpa']]],
            'grafana' => ['name' => 'Grafana', 'aliases' => ['any' => ['grafana']]],
            'datadog' => ['name' => 'Datadog', 'aliases' => ['any' => ['datadog']]],
            'openshift' => ['name' => 'OpenShift', 'aliases' => ['any' => ['openshift', 'red hat openshift']]],
            'helm' => ['name' => 'Helm', 'parent' => 'kubernetes', 'aliases' => ['any' => ['helm', 'helm charts']]],
            'openapi' => ['name' => 'OpenAPI', 'aliases' => ['any' => ['openapi', 'open api', 'swagger']]],
            'oauth' => ['name' => 'OAuth', 'aliases' => ['any' => ['oauth', 'oauth2', 'oauth 2.0']]],
            'jwt' => ['name' => 'JWT', 'aliases' => ['any' => ['jwt', 'json web token']]],
            'ngrx' => ['name' => 'NgRx', 'parent' => 'angular', 'aliases' => ['any' => ['ngrx']]],
            'rxjs' => ['name' => 'RxJS', 'aliases' => ['any' => ['rxjs']]],
            'android' => ['name' => 'Android', 'aliases' => ['any' => ['android', 'android sdk']]],
            'blazor' => ['name' => 'Blazor', 'parent' => 'dotnet', 'aliases' => ['any' => ['blazor']]],
            'ef-core' => ['name' => 'Entity Framework Core', 'parent' => 'dotnet', 'aliases' => ['any' => ['ef core', 'entity framework core', 'entity framework']]],
            'sap' => ['name' => 'SAP', 'aliases' => ['any' => ['sap']]],
            'sap-hana' => ['name' => 'SAP HANA', 'parent' => 'sap', 'aliases' => ['any' => ['sap hana', ['hana', 'context' => 'technology_field']]]],
            'amazon-rds' => ['name' => 'Amazon RDS', 'parent' => 'aws', 'aliases' => ['any' => ['amazon rds', 'aws rds']]],
            'bash' => ['name' => 'Bash', 'aliases' => ['any' => ['bash', 'shell scripting']]],
            'powershell' => ['name' => 'PowerShell', 'aliases' => ['any' => ['powershell']]],
            'langchain' => ['name' => 'LangChain', 'aliases' => ['any' => ['langchain']]],
            'rag' => ['name' => 'RAG', 'aliases' => ['any' => [['rag', 'context' => 'technology_field'], 'retrieval augmented generation']]],
        ],
    ],
];
