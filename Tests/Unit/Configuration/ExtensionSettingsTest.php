<?php

declare(strict_types=1);

/*
 * This file is part of the "typo3_letterbox" TYPO3 CMS extension.
 *
 * (c) 2026 Konrad Michalik <hej@konradmichalik.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace KonradMichalik\Typo3Letterbox\Tests\Unit\Configuration;

use KonradMichalik\Ttt\Attribute\WithExtensionConfiguration;
use KonradMichalik\Typo3Letterbox\Configuration\ExtensionSettings;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Throwable;
use TYPO3\CMS\Core\Configuration\Exception\{ExtensionConfigurationExtensionNotConfiguredException, ExtensionConfigurationPathDoesNotExistException};
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;

/**
 * ExtensionSettingsTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class ExtensionSettingsTest extends TestCase
{
    #[Test]
    #[WithExtensionConfiguration('typo3_letterbox', ['mailsPerPage' => '25'])]
    public function readsTheSettingOfThisExtension(): void
    {
        self::assertSame('25', $this->configured()->get('mailsPerPage', '10'));
    }

    #[Test]
    public function missingPathFallsBackToTheDefault(): void
    {
        $settings = $this->throwing(new ExtensionConfigurationPathDoesNotExistException('missing', 1));

        self::assertSame('1', $settings->get('showToolbarItem', '1'));
        self::assertSame(7, $settings->int('maxAgeDays', 7));
        self::assertNull($settings->raw('unknownSetting'));
    }

    #[Test]
    public function unconfiguredExtensionFallsBackToTheDefault(): void
    {
        self::assertSame('0', $this->throwing(new ExtensionConfigurationExtensionNotConfiguredException('missing', 1))->get('debugMode', '0'));
    }

    #[Test]
    #[WithExtensionConfiguration('typo3_letterbox', ['enableBackendModule' => ['nested' => 'value']])]
    public function nonScalarValueFallsBackToTheDefault(): void
    {
        $settings = $this->configured();

        self::assertSame('1', $settings->get('enableBackendModule', '1'));
        self::assertSame(['nested' => 'value'], $settings->raw('enableBackendModule'));
    }

    #[Test]
    #[WithExtensionConfiguration('typo3_letterbox', ['debugMode' => true, 'mailsPerPage' => 12])]
    public function scalarValuesAreReturnedAsString(): void
    {
        self::assertSame('1', $this->configured()->get('debugMode', '0'));
        self::assertSame('12', $this->configured()->get('mailsPerPage', '10'));
    }

    #[Test]
    #[WithExtensionConfiguration('typo3_letterbox', ['maxAgeDays' => '-3', 'maxMessages' => 'many', 'mailsPerPage' => ''])]
    public function intReadsNumericValuesAndFallsBackOtherwise(): void
    {
        self::assertSame(-3, $this->configured()->int('maxAgeDays', 30));
        self::assertSame(30, $this->configured()->int('maxMessages', 30));
        self::assertSame(30, $this->configured()->int('mailsPerPage', 30));
    }

    private function configured(): ExtensionSettings
    {
        return new ExtensionSettings(new ExtensionConfiguration());
    }

    private function throwing(Throwable $exception): ExtensionSettings
    {
        $configuration = self::createStub(ExtensionConfiguration::class);
        $configuration->method('get')->willThrowException($exception);

        return new ExtensionSettings($configuration);
    }
}
