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

namespace KonradMichalik\Typo3Letterbox\Tests\Unit\Mail;

use KonradMichalik\Ttt\Attribute\WithExtensionConfiguration;
use KonradMichalik\Typo3Letterbox\Configuration\ExtensionSettings;
use KonradMichalik\Typo3Letterbox\Mail\RetentionSettings;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Configuration\Exception\ExtensionConfigurationPathDoesNotExistException;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;

/**
 * RetentionSettingsTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class RetentionSettingsTest extends TestCase
{
    #[Test]
    public function missingSettingsFallBackToDefaults(): void
    {
        $configuration = self::createStub(ExtensionConfiguration::class);
        $configuration->method('get')->willThrowException(new ExtensionConfigurationPathDoesNotExistException('missing', 1));

        $settings = RetentionSettings::fromExtensionSettings(new ExtensionSettings($configuration));

        self::assertSame(500, $settings->maxMessages);
        self::assertSame(30, $settings->maxAgeDays);
        self::assertTrue($settings->isActive());
    }

    #[Test]
    #[WithExtensionConfiguration('typo3_letterbox', ['maxMessages' => '20', 'maxAgeDays' => '-3'])]
    public function configuredValuesWinAndNegativeValuesDisableTheLimit(): void
    {
        $settings = RetentionSettings::fromExtensionSettings(new ExtensionSettings(new ExtensionConfiguration()));

        self::assertSame(20, $settings->maxMessages);
        self::assertSame(0, $settings->maxAgeDays);
        self::assertTrue($settings->isActive());
    }

    #[Test]
    #[WithExtensionConfiguration('typo3_letterbox', ['maxMessages' => '0', 'maxAgeDays' => '0'])]
    public function bothLimitsZeroIsInactive(): void
    {
        self::assertFalse(RetentionSettings::fromExtensionSettings(new ExtensionSettings(new ExtensionConfiguration()))->isActive());
    }
}
