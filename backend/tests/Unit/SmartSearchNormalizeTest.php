<?php

namespace Tests\Unit;

use App\Services\SmartSearchService;
use PHPUnit\Framework\TestCase;

class SmartSearchNormalizeTest extends TestCase
{
    public function test_english_case_punctuation_and_spaces(): void
    {
        $this->assertSame(
            'dil ka doctor in peshawar',
            SmartSearchService::normalize('  Dil   ka  DOCTOR, in Peshawar! ')
        );
        $this->assertSame('x ray', SmartSearchService::normalize('X-Ray'));
    }

    public function test_urdu_digits_become_english_digits(): void
    {
        $this->assertSame('fee 1000', SmartSearchService::normalize('Fee ۱۰۰۰'));
        $this->assertSame('123', SmartSearchService::normalize('١٢٣'));
    }

    public function test_arabic_and_urdu_letter_variants_match(): void
    {
        // Arabic yeh/kaf/heh wali likhai Urdu wali ke barabar ho.
        $arabic = SmartSearchService::normalize('دل كا ڈاكٹر');
        $urdu = SmartSearchService::normalize('دل کا ڈاکٹر');
        $this->assertSame($urdu, $arabic);

        // Harakat (zabar waghera) aur tatweel farq na dalein.
        $this->assertSame(
            SmartSearchService::normalize('دل'),
            SmartSearchService::normalize('دِلـ')
        );
    }
}
