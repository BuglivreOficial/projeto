<?php
namespace Tests\Support;

use Core\Support\Str;
use PHPUnit\Framework\TestCase;

final class StrTest extends TestCase
{
    public function testSlugLowercasesAndJoinsWordsWithHyphens(): void
    {
        $this->assertSame('manga-acao', Str::slug('Mangá Ação!'));
    }

    public function testSlugTransliteratesAccents(): void
    {
        $this->assertSame('acao', Str::slug('AÇÃO'));
        $this->assertSame('cafe', Str::slug('Café'));
    }

    public function testSlugCollapsesAndTrimsSeparators(): void
    {
        $this->assertSame('one-piece', Str::slug('  One   Piece  '));
    }

    public function testSlugReturnsEmptyWhenThereIsNothingToSlug(): void
    {
        $this->assertSame('', Str::slug('???'));
    }
}
