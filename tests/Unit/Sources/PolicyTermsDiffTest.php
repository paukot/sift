<?php

namespace Tests\Unit\Sources;

use App\Modules\Sources\Domain\AllowedPath;
use App\Modules\Sources\Domain\PolicyTermsDiff;
use App\Modules\Sources\Domain\PollingWindow;
use App\Modules\Sources\Domain\SourcePolicyStatus;
use PHPUnit\Framework\TestCase;
use Tests\Support\PolicyFixtures;

class PolicyTermsDiffTest extends TestCase
{
    public function test_equal_terms_have_no_difference(): void
    {
        $this->assertSame([], PolicyTermsDiff::between(PolicyFixtures::terms(), PolicyFixtures::terms()));
    }

    public function test_a_first_version_is_described_as_such(): void
    {
        $changes = PolicyTermsDiff::between(null, PolicyFixtures::terms(pollingWindow: PollingWindow::workingHours()));

        $this->assertCount(1, $changes);
        $this->assertStringContainsString('first version: status APPROVED, polling window Mon-Fri 08:00-18:00 Europe/Warsaw, 2 requests per minute, 1 allowed paths', $changes[0]);
    }

    public function test_it_lists_the_decisive_changes(): void
    {
        $changes = PolicyTermsDiff::between(
            PolicyFixtures::terms(),
            PolicyFixtures::terms(
                status: SourcePolicyStatus::Restricted,
                allowedPaths: [new AllowedPath('fake-source.test', '/sitemap.xml')],
                requestsPerMinute: 5,
                pollingWindow: PollingWindow::workingHours(),
            ),
        );

        $this->assertSame([
            'status APPROVED -> RESTRICTED',
            'polling window none -> Mon-Fri 08:00-18:00 Europe/Warsaw',
            'rate 2 -> 5 requests per minute',
            'allowed path added: fake-source.test /sitemap.xml',
            'allowed path removed: fake-source.test /jobs/*',
        ], $changes);
    }

    public function test_a_difference_outside_the_listed_fields_is_still_reported(): void
    {
        $changes = PolicyTermsDiff::between(PolicyFixtures::terms(), PolicyFixtures::terms(decisionNotes: 'reviewed'));

        $this->assertSame(['other terms changed (permissions, retention, review dates, reviewer or notes)'], $changes);
    }
}
