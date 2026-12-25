<?php

namespace Tests\Unit;

use App\Support\SfecRecipient;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Exigences relevées sur l'API (doc/champs-clients-configurables.md § 3). */
class SfecRecipientTest extends TestCase
{
    private const COMPLETE = [
        'name' => 'Client fictif', 'phone' => '066000000', 'email' => 'a@exemple.test', 'niu' => 'M123456789012345',
    ];

    public static function recipients(): array
    {
        return [
            'particulier' => ['individual', []],
            'entreprise' => ['business', ['name', 'phone', 'email', 'niu']],
            'administration' => ['government', ['name', 'phone', 'email']],
            'étranger' => ['foreign', ['name', 'phone', 'email']],
        ];
    }

    #[DataProvider('recipients')]
    public function test_required_information_by_recipient(string $recipient, array $fields): void
    {
        $this->assertSame($fields, array_keys(SfecRecipient::issues($recipient, [])));
        $this->assertSame([], SfecRecipient::issues($recipient, self::COMPLETE));
    }

    public function test_unusable_values_are_reported(): void
    {
        $issues = fn (array $values) => SfecRecipient::issues('business', $values + self::COMPLETE);

        $this->assertSame(['phone' => 'téléphone manquant'], $issues(['phone' => '-']));
        $this->assertSame(['phone' => 'téléphone invalide'], $issues(['phone' => 'inconnu']));
        $this->assertSame(['email' => 'e-mail invalide'], $issues(['email' => 'pas-un-email']));
        $this->assertSame(['email' => 'e-mail invalide'], $issues(['email' => str_repeat('a', 45).'@ex.test']));
        $this->assertSame(['niu' => 'NIU invalide'], $issues(['niu' => 'M12345']));
        $this->assertSame([], $issues(['niu' => 'm1234567890123456']));
    }

    public function test_companies_and_insurers_are_always_billed_as_business(): void
    {
        $this->assertSame('business', SfecRecipient::typeFor('entreprise', 'individual'));
        $this->assertSame('business', SfecRecipient::typeFor('assureur', null));
        $this->assertSame('foreign', SfecRecipient::typeFor('particulier', 'foreign'));
        $this->assertSame('individual', SfecRecipient::typeFor('particulier', null));
    }
}
