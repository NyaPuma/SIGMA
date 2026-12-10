<?php

namespace Tests\Unit\Enums;

use App\Enums\PublicTicketProblemTypeEnum;
use App\Enums\TicketPriorityEnum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PublicTicketProblemTypeEnumTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
    }

    #[Test]
    public function it_has_correct_values(): void
    {
        $this->assertEquals('breakdown', PublicTicketProblemTypeEnum::Breakdown->value);
        $this->assertEquals('preventive_maintenance', PublicTicketProblemTypeEnum::Preventive->value);
        $this->assertEquals('missing_consumables', PublicTicketProblemTypeEnum::Consumables->value);
        $this->assertEquals('other', PublicTicketProblemTypeEnum::Other->value);
    }

    #[Test]
    public function it_has_all_cases_and_values(): void
    {
        $this->assertCount(4, PublicTicketProblemTypeEnum::cases());

        $values = PublicTicketProblemTypeEnum::values();
        $this->assertCount(4, $values);
        $this->assertContains('breakdown', $values);
        $this->assertContains('other', $values);
    }

    #[Test]
    public function it_returns_correct_labels(): void
    {
        $this->assertEquals('Breakdown', PublicTicketProblemTypeEnum::Breakdown->label());
        $this->assertEquals('Preventive maintenance', PublicTicketProblemTypeEnum::Preventive->label());
        $this->assertEquals('Lack of Consumables', PublicTicketProblemTypeEnum::Consumables->label());
        $this->assertEquals('Other', PublicTicketProblemTypeEnum::Other->label());
    }

    #[Test]
    public function it_maps_priorities(): void
    {
        $this->assertSame(TicketPriorityEnum::High, PublicTicketProblemTypeEnum::Breakdown->priority());
        $this->assertSame(TicketPriorityEnum::Low, PublicTicketProblemTypeEnum::Preventive->priority());
        $this->assertSame(TicketPriorityEnum::Medium, PublicTicketProblemTypeEnum::Consumables->priority());
        $this->assertSame(TicketPriorityEnum::Medium, PublicTicketProblemTypeEnum::Other->priority());
    }

    #[Test]
    public function it_returns_icons(): void
    {
        $this->assertEquals('heroicon-o-wrench-screwdriver', PublicTicketProblemTypeEnum::Breakdown->icon());
        $this->assertEquals('heroicon-o-shield-check', PublicTicketProblemTypeEnum::Preventive->icon());
        $this->assertEquals('heroicon-o-shopping-cart', PublicTicketProblemTypeEnum::Consumables->icon());
        $this->assertEquals('heroicon-o-document-text', PublicTicketProblemTypeEnum::Other->icon());
    }

    #[Test]
    public function it_normalizes_aliases(): void
    {
        $this->assertSame(PublicTicketProblemTypeEnum::Breakdown, PublicTicketProblemTypeEnum::normalize('breakdown'));
        $this->assertSame(PublicTicketProblemTypeEnum::Breakdown, PublicTicketProblemTypeEnum::normalize('BREAKDOWN'));
        $this->assertNull(PublicTicketProblemTypeEnum::normalize('AVARIA'));
        $this->assertNull(PublicTicketProblemTypeEnum::normalize('preventive maintenance'));
        $this->assertSame(PublicTicketProblemTypeEnum::Preventive, PublicTicketProblemTypeEnum::normalize('preventive'));
        $this->assertSame(PublicTicketProblemTypeEnum::Consumables, PublicTicketProblemTypeEnum::normalize('missing_consumables'));
        $this->assertSame(PublicTicketProblemTypeEnum::Other, PublicTicketProblemTypeEnum::normalize('other'));
        $this->assertSame(PublicTicketProblemTypeEnum::Other, PublicTicketProblemTypeEnum::normalize(PublicTicketProblemTypeEnum::Other));
    }

    #[Test]
    public function it_normalizes_invalid_input_to_null(): void
    {
        $this->assertNull(PublicTicketProblemTypeEnum::normalize('unknown'));
        $this->assertNull(PublicTicketProblemTypeEnum::normalize(null));
        $this->assertNull(PublicTicketProblemTypeEnum::normalize(123));
    }
}
