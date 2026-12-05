<?php

namespace Tests\Unit;

use App\Models\Student\AcademicDeliberation;
use App\Models\Student\AcademicOfficialResult;
use App\Modules\Results\Application\StudentResultPeriods;
use PHPUnit\Framework\TestCase;

final class StudentResultOutcomeTest extends TestCase
{
    private function edition(array $statuses, ?string $progression): AcademicOfficialResult
    {
        $edition = new AcademicOfficialResult;
        $edition->snapshot = ['units' => array_map(fn ($status, $id) => ['id' => $id, 'status' => $status], $statuses, array_keys($statuses))];
        $edition->decision = 'jury';
        $run = new AcademicDeliberation;
        $run->context = ['decisions' => ['jury' => ['progression' => $progression]]];

        return $edition->setRelation('run', $run);
    }

    public function test_the_published_decision_tells_success_conditional_progression_and_failure_apart(): void
    {
        $this->assertSame('passed', StudentResultPeriods::outcome($this->edition(['passed', 'compensated'], 'same')));
        $this->assertSame('passed', StudentResultPeriods::outcome($this->edition(['passed', 'failed'], 'next')));
        $this->assertSame('conditional', StudentResultPeriods::outcome($this->edition(['passed', 'failed'], 'conditional')));
        $this->assertSame('failed', StudentResultPeriods::outcome($this->edition(['passed', 'failed'], 'same')));
        $this->assertSame('failed', StudentResultPeriods::outcome($this->edition([], null)));
        // A semester only reads its own units.
        $this->assertSame('passed', StudentResultPeriods::outcome($this->edition(['passed', 'failed'], 'same'), [0]));
    }
}
