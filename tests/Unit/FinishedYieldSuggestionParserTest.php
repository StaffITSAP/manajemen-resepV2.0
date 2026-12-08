<?php

namespace Tests\Unit;

use App\Services\JobCosting\FinishedYieldSuggestionParser;
use PHPUnit\Framework\TestCase;

class FinishedYieldSuggestionParserTest extends TestCase
{
    public function test_it_parses_simple_equals_and_hyphen_descriptions_with_case_variations(): void
    {
        $parser = new FinishedYieldSuggestionParser;

        $equals = $parser->parse('  1   Resep = 950 ml  ');
        $hyphen = $parser->parse('1 resep - 300 grm');

        self::assertSame('950', $equals[0]['quantity']);
        self::assertSame('ml', $equals[0]['unit']);
        self::assertSame('simple_quantity', $equals[0]['type']);
        self::assertSame('300', $hyphen[0]['quantity']);
        self::assertSame('grm', $hyphen[0]['unit']);
    }

    public function test_it_uses_indonesian_thousands_and_decimal_notation_explicitly(): void
    {
        $parser = new FinishedYieldSuggestionParser;

        self::assertSame('1250', $parser->parse('1 Resep = 1.250 ml')[0]['quantity']);
        self::assertSame('1250,5', str_replace('.', ',', $parser->parse('1 Resep = 1.250,50 ml')[0]['quantity']));
        self::assertSame('1.25', $parser->parse('1 Resep = 1,25 ml')[0]['quantity']);
        self::assertSame([], $parser->parse('1 Resep = 1.25 ml'));
        self::assertSame([], $parser->parse('1 Resep = 1,250 ml'));
    }

    public function test_package_expression_returns_alternative_count_and_total_weight_suggestions(): void
    {
        $suggestions = (new FinishedYieldSuggestionParser)->parse('1 Resep = 10 Pack @450 grm');

        self::assertCount(2, $suggestions);
        self::assertSame(['10', '4500.00'], array_column($suggestions, 'quantity'));
        self::assertSame(['pck', 'grm'], array_column($suggestions, 'unit'));
        self::assertSame(['package_count', 'package_total_weight'], array_column($suggestions, 'type'));
        self::assertSame($suggestions[0]['provenance'], $suggestions[1]['provenance']);
    }

    public function test_parenthetical_or_unrelated_quantities_and_unsupported_units_are_not_parsed(): void
    {
        $parser = new FinishedYieldSuggestionParser;

        self::assertSame([], $parser->parse('1 resep = 50 porsi (@170 grm)'));
        self::assertSame([], $parser->parse('Hasil 10 pcs; timbang 450 grm'));
        self::assertSame([], $parser->parse('1 resep = 10 pack (75 grm)'));
        self::assertSame([], $parser->parse('1 resep = 10 galon'));
        self::assertSame([], $parser->parse('1 resep = 0 pcs'));
        self::assertSame([], $parser->parse('1 resep = -2 pcs'));
        self::assertSame([], $parser->parse(str_repeat('1 resep = 10 pcs ', 80)));
    }

    public function test_audited_recipe_examples_and_ambiguous_or_missing_descriptions(): void
    {
        $parser = new FinishedYieldSuggestionParser;

        self::assertSame(['10', 'pcs'], [$parser->parse('1 resep = 10 pcs')[0]['quantity'], $parser->parse('1 resep = 10 pcs')[0]['unit']]);
        self::assertSame(['300', 'grm'], [$parser->parse('1 resep - 300 grm')[0]['quantity'], $parser->parse('1 resep - 300 grm')[0]['unit']]);
        self::assertSame(['10080', 'grm'], [$parser->parse('1 resep = 10080 grm')[0]['quantity'], $parser->parse('1 resep = 10080 grm')[0]['unit']]);
        self::assertSame(['10', 'pck'], [$parser->parse('1 Resep = 10 Pack @450 grm')[0]['quantity'], $parser->parse('1 Resep = 10 Pack @450 grm')[0]['unit']]);
        self::assertSame([], $parser->parse('1 resep = 25 pack (75 grm)'));
        self::assertSame([], $parser->parse('1 resep - 300 grm additional 2 pcs'));
        self::assertSame([], $parser->parse(null));
        self::assertSame([], $parser->parse(''));
    }
}
