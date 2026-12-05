<?php

namespace Tests\Unit;

use App\Modules\Catalog\Enums\Unit;
use App\Modules\Orders\Import\ColumnMapper;
use App\Shared\Support\Format;
use App\Shared\Support\NumberParser;
use PHPUnit\Framework\TestCase;

class ParsingTest extends TestCase
{
    public function test_number_parser_handles_romanian_and_english_formats(): void
    {
        $this->assertSame(100.0, NumberParser::parse('100'));
        $this->assertSame(12.5, NumberParser::parse('12,5'));
        $this->assertSame(12.5, NumberParser::parse('12.5'));
        $this->assertSame(1234.5, NumberParser::parse('1.234,50'));
        $this->assertSame(1234.5, NumberParser::parse('1,234.50'));
        $this->assertSame(1234567.0, NumberParser::parse('1.234.567'));
        $this->assertSame(100.0, NumberParser::parse('100 buc'));
        $this->assertSame(7.0, NumberParser::parse(7));
        $this->assertNull(NumberParser::parse(''));
        $this->assertNull(NumberParser::parse('abc'));
    }

    public function test_unit_is_recognized_from_text(): void
    {
        $this->assertSame(Unit::Piece, Unit::fromText('BUC.'));
        $this->assertSame(Unit::Bag, Unit::fromText('Saci'));
        $this->assertSame(Unit::SquareMeter, Unit::fromText('m2'));
        $this->assertSame(Unit::SquareMeter, Unit::fromText('MP'));
        $this->assertSame(Unit::Meter, Unit::fromText('ml'));
        $this->assertSame(Unit::Board, Unit::fromText('plăci'));
        $this->assertNull(Unit::fromText('xyz'));
        $this->assertNull(Unit::fromText(''));
    }

    public function test_column_mapper_guesses_common_headers(): void
    {
        $mapping = (new ColumnMapper)->guess(['Nr. crt', 'Cod produs', 'Denumire', 'U.M.', 'Cantitate', 'Preț unitar', 'Termen']);

        $this->assertSame(1, $mapping['code']);
        $this->assertSame(2, $mapping['name']);
        $this->assertSame(3, $mapping['unit']);
        $this->assertSame(4, $mapping['quantity']);
        $this->assertSame(5, $mapping['unit_price']);
        $this->assertSame(6, $mapping['needed_by']);
    }

    public function test_column_mapper_guesses_confirmation_headers(): void
    {
        $mapping = (new ColumnMapper)->guess(['Cod articol', 'EAN', 'Descriere', 'Cant. confirmata', 'UM', 'Termen livrare'], ColumnMapper::CONFIRMATION_KEYWORDS);

        $this->assertSame(0, $mapping['code']);
        $this->assertSame(1, $mapping['ean']);
        $this->assertSame(2, $mapping['name']);
        $this->assertSame(3, $mapping['quantity']);
        $this->assertSame(4, $mapping['unit']);
        $this->assertSame(5, $mapping['delivery_date']);
    }

    public function test_format_helpers(): void
    {
        $this->assertSame('100', Format::qty('100.000'));
        $this->assertSame('12,5', Format::qty(12.5));
        $this->assertSame('1.234,75', Format::qty(1234.75));
        $this->assertSame('35.200,00 lei', Format::money(35200));
    }
}
