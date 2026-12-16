<?php

declare(strict_types=1);

namespace Tests\Feature\Support;

use App\Support\PhoneNumber;
use InvalidArgumentException;
use Tests\TestCase;

class PhoneNumberTest extends TestCase
{
    public function test_normalize_keeps_only_the_digits(): void
    {
        $this->assertSame('5547999999999', PhoneNumber::normalize('+55 (47) 99999-9999'));
        $this->assertSame('5547999999999', PhoneNumber::normalize('5547999999999@s.whatsapp.net'));
    }

    public function test_normalize_returns_null_without_digits(): void
    {
        $this->assertNull(PhoneNumber::normalize(null));
        $this->assertNull(PhoneNumber::normalize(''));
        $this->assertNull(PhoneNumber::normalize('   '));
        $this->assertNull(PhoneNumber::normalize('sem número'));
    }

    public function test_to_jid_appends_the_whatsapp_suffix(): void
    {
        $this->assertSame('5547999999999@s.whatsapp.net', PhoneNumber::toJid('+55 (47) 99999-9999'));
        $this->assertSame('5547999999999@s.whatsapp.net', PhoneNumber::toJid('5547999999999'));
    }

    public function test_to_jid_rejects_a_number_without_digits(): void
    {
        $this->expectException(InvalidArgumentException::class);

        PhoneNumber::toJid('   ');
    }

    public function test_matches_numbers_written_in_different_formats(): void
    {
        $this->assertTrue(PhoneNumber::matches('+55 (47) 99999-9999', '5547999999999'));
        $this->assertTrue(PhoneNumber::matches('5547999999999@s.whatsapp.net', '+55 47 99999-9999'));
    }

    public function test_matches_tolerates_missing_country_code(): void
    {
        // Celular: DDI + DDD + 9 dígitos vs DDD + 9 dígitos.
        $this->assertTrue(PhoneNumber::matches('5547999999999', '47999999999'));

        // Fixo: DDI + DDD + 8 dígitos vs DDD + 8 dígitos.
        $this->assertTrue(PhoneNumber::matches('554733330000', '4733330000'));
    }

    public function test_matches_rejects_different_numbers(): void
    {
        $this->assertFalse(PhoneNumber::matches('5547999999999', '5547999999998'));
        $this->assertFalse(PhoneNumber::matches('5547999999999', '4733330000'));
    }

    public function test_matches_returns_false_when_either_number_is_missing(): void
    {
        $this->assertFalse(PhoneNumber::matches(null, '5547999999999'));
        $this->assertFalse(PhoneNumber::matches('5547999999999', ''));
        $this->assertFalse(PhoneNumber::matches(null, null));
    }
}
