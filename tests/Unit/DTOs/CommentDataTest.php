<?php

namespace Tests\Unit\DTOs;

use App\DTOs\CommentData;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CommentDataTest extends TestCase
{
    #[Test]
    public function it_creates_dto_from_constructor(): void
    {
        $dto = new CommentData(content: 'Test comment');

        $this->assertEquals('Test comment', $dto->content);
    }

    #[Test]
    public function it_creates_dto_from_request_and_trims_content(): void
    {
        $dto = CommentData::fromRequest(['content' => '  text with spaces  ']);

        $this->assertEquals('text with spaces', $dto->content);
    }

    #[Test]
    public function it_converts_to_array(): void
    {
        $dto = CommentData::fromRequest(['content' => 'content']);

        $this->assertEquals(['content' => 'content'], $dto->toArray());
    }

    #[Test]
    public function it_rejects_blank_content(): void
    {
        $this->expectException(InvalidArgumentException::class);

        CommentData::fromRequest(['content' => '   ']);
    }
}
