<?php

namespace App\Modules\Sources\Presentation\Console;

use App\Modules\Sources\Application\Data\ListingCandidate;
use App\Modules\Sources\Application\Data\ProbeResult;
use App\Modules\Sources\Application\Data\SalaryOffer;
use App\Modules\Sources\Application\ProbeSource;
use Illuminate\Console\Command;

/**
 * Policy-gated dry run for inspecting discovery + fetch + normalization of
 * any registered source adapter without touching listing tables.
 */
final class ProbeSourceCommand extends Command
{
    private const MAX_LIMIT = 20;

    protected $signature = 'sources:probe
        {source : The source code, for example just_join_it}
        {--limit=1 : Maximum number of in-scope listings to fetch and normalize}
        {--dump-dir= : Optional directory for raw bodies (dumps may contain third-party text; keep out of git)}';

    protected $description = 'Dry-run a source adapter through the policy gate without storing any listings';

    public function handle(ProbeSource $probe): int
    {
        $sourceCode = (string) $this->argument('source');

        if (preg_match('/^[a-z0-9_]{1,64}$/', $sourceCode) !== 1) {
            $this->components->error('A source code has lowercase letters, digits and underscores only.');

            return self::INVALID;
        }

        $limitOption = (string) $this->option('limit');

        if (! ctype_digit($limitOption) || (int) $limitOption < 1 || (int) $limitOption > self::MAX_LIMIT) {
            $this->components->error('--limit must be an integer between 1 and '.self::MAX_LIMIT.'.');

            return self::INVALID;
        }

        $dumpDirRaw = $this->option('dump-dir');
        $dumpDir = is_string($dumpDirRaw) && trim($dumpDirRaw) !== '' ? trim($dumpDirRaw) : null;

        if ($dumpDir !== null) {
            $this->components->warn('Dumping raw bodies to disk: files may contain third-party text and must not be committed.');
        }

        $result = $probe($sourceCode, (int) $limitOption, $dumpDir);

        $this->components->twoColumnDetail('Source', $result->sourceCode);
        $this->components->twoColumnDetail('Policy version', $result->policyVersion === null ? 'none' : (string) $result->policyVersion);
        $this->components->twoColumnDetail('Requests / bytes', $result->requests.' / '.$result->bytes);
        $this->components->twoColumnDetail('Discovered / in-scope', $result->discoveredCount.' / '.$result->inScopeCount);

        if ($result->refusalReason !== null) {
            $this->components->error('Refused ('.$result->refusalReason.'): '.($result->refusalDetail ?? ''));

            return self::FAILURE;
        }

        $this->renderItems($result);

        if ($result->failureCategory !== null) {
            $this->components->error('Stopped ('.$result->failureCategory.'): '.($result->failureDetail ?? ''));

            return self::FAILURE;
        }

        $hasErrors = false;

        foreach ($result->items as $item) {
            if ($item->errorCode !== null) {
                $hasErrors = true;
                $this->components->warn($item->reference->externalId.': ['.$item->errorCode.'] '.$item->errorMessage);
            }
        }

        if (! $hasErrors) {
            $this->components->info('Probe finished without writing to listing tables.');
        }

        return $hasErrors ? self::FAILURE : self::SUCCESS;
    }

    private function renderItems(ProbeResult $result): void
    {
        $rows = [];

        foreach ($result->items as $item) {
            $candidate = $item->candidate;

            if ($candidate === null) {
                $rows[] = [
                    $item->reference->externalId,
                    'ERROR: '.($item->errorCode ?? 'unknown'),
                    '-',
                    '-',
                    '-',
                    '-',
                    '-',
                    '-',
                    '-',
                    '-',
                    $item->errorMessage ?? '-',
                ];

                continue;
            }

            $rows[] = [
                $candidate->externalId,
                $candidate->title,
                $candidate->companyName,
                implode('; ', $candidate->locationTexts) ?: '-',
                implode(', ', $candidate->workModeLabels) ?: '-',
                implode(', ', $candidate->seniorityLabels) ?: '-',
                implode(', ', $candidate->contractLabels) ?: '-',
                $this->formatSalaries($candidate),
                implode(', ', $candidate->technologies) ?: '-',
                $candidate->publishedAt?->format('Y-m-d') ?? '-',
                implode(', ', $candidate->warnings) ?: '-',
            ];

            if ($item->dumpedTo !== null) {
                $this->components->twoColumnDetail('Dumped body', $item->dumpedTo);
            }
        }

        if ($rows !== []) {
            $this->table(
                ['External ID', 'Title', 'Company', 'Location', 'Work mode', 'Seniority', 'Contract', 'Salary', 'Technologies', 'Published', 'Warnings'],
                $rows,
            );
        }
    }

    private function formatSalaries(ListingCandidate $candidate): string
    {
        if ($candidate->salaries === []) {
            return '-';
        }

        return implode('; ', array_map(
            static function (SalaryOffer $offer): string {
                $min = $offer->minMinor === null ? '?' : number_format($offer->minMinor / 100, 0, '.', ' ');
                $max = $offer->maxMinor === null ? '?' : number_format($offer->maxMinor / 100, 0, '.', ' ');
                $range = $offer->minMinor === $offer->maxMinor ? $min : $min.'-'.$max;
                $basis = $offer->taxBasis.($offer->explicit ? '' : ' (inferred)');
                $contract = $offer->contractLabel === null ? '' : ' ['.$offer->contractLabel.']';

                return trim($range.' '.$offer->currency.'/'.$offer->period.' '.$basis.$contract);
            },
            $candidate->salaries,
        ));
    }
}
