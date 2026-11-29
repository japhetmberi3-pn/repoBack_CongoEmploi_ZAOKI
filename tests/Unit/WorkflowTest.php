<?php

namespace Tests\Unit;

use App\Enums\ApplicationStatus;
use App\Enums\JobOfferStatus;
use PHPUnit\Framework\TestCase;

class WorkflowTest extends TestCase
{
    public function test_job_offer_transitions(): void
    {
        $this->assertTrue(JobOfferStatus::Draft->canTransitionTo(JobOfferStatus::Pending));
        $this->assertFalse(JobOfferStatus::Draft->canTransitionTo(JobOfferStatus::Published));
        $this->assertTrue(JobOfferStatus::Pending->canTransitionTo(JobOfferStatus::Published));
        $this->assertSame([], JobOfferStatus::Closed->allowedTransitions());
        $this->assertFalse(JobOfferStatus::Published->isEditable());
    }

    public function test_application_transitions_and_final_states(): void
    {
        $this->assertTrue(ApplicationStatus::Received->canTransitionTo(ApplicationStatus::Reviewing));
        $this->assertFalse(ApplicationStatus::Accepted->canTransitionTo(ApplicationStatus::Rejected));
        $this->assertFalse(ApplicationStatus::Received->canTransitionTo(ApplicationStatus::Withdrawn));

        foreach ([ApplicationStatus::Accepted, ApplicationStatus::Rejected, ApplicationStatus::Withdrawn] as $final) {
            $this->assertTrue($final->isFinal());
        }
    }
}
