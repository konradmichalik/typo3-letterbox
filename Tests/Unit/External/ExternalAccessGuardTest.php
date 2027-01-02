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

namespace KonradMichalik\Typo3Letterbox\Tests\Unit\External;

use KonradMichalik\Ttt\Attribute\{InApplicationContext, Typo3ConfVarsSentinel, WithEnvironment, WithExtensionConfiguration, WithTypo3ConfVars};
use KonradMichalik\Typo3Letterbox\External\{EnvironmentVariables, ExternalAccessGuard, ExternalAccessState};
use KonradMichalik\Typo3Letterbox\Mail\LetterboxTransport;
use PHPUnit\Framework\Attributes\{Test, TestWith};
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Http\{NormalizedParams, ServerRequestFactory};

/**
 * ExternalAccessGuardTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[WithEnvironment(context: 'Production/Staging')]
#[WithExtensionConfiguration('typo3_letterbox', ['externalAccess' => '1'])]
#[WithTypo3ConfVars(['MAIL' => ['transport' => LetterboxTransport::class, 'transport_mbox_file' => '/tmp/m.mbox']])]
final class ExternalAccessGuardTest extends TestCase
{
    private const string TOKEN = 'example-access-token-0123456789abcdef';

    #[Test]
    public function activeWithMatchingContextAndToken(): void
    {
        $guard = $this->guard(['LETTERBOX_EXTERNAL_ACCESS' => 'Production/Staging', 'LETTERBOX_ACCESS_TOKEN' => self::TOKEN]);

        self::assertTrue($guard->evaluate($this->request())->active);
        self::assertSame(self::TOKEN, $guard->token());
        self::assertSame(hash_hmac('sha256', 'tester-link', self::TOKEN), $guard->testerLinkSecret());
    }

    #[Test]
    #[TestWith([new WithExtensionConfiguration('typo3_letterbox', ['externalAccess' => '0'])], 'zero')]
    #[TestWith([new WithExtensionConfiguration('typo3_letterbox', ['externalAccess' => ''])], 'empty')]
    #[TestWith([new WithExtensionConfiguration('typo3_letterbox', ['externalAccess' => 'on'])], 'on')]
    #[TestWith([new WithExtensionConfiguration('typo3_letterbox', ['externalAccess' => Typo3ConfVarsSentinel::Unset])], 'missing')]
    public function untickedSettingKeepsEverythingOff(WithExtensionConfiguration $setting): void
    {
        $guard = $this->guard(['LETTERBOX_EXTERNAL_ACCESS' => 'Production/Staging', 'LETTERBOX_ACCESS_TOKEN' => self::TOKEN]);

        self::assertSame([ExternalAccessState::SETTING_OFF], $guard->status()->reasons);
    }

    #[Test]
    public function inactiveWithoutEnv(): void
    {
        $state = $this->guard(['LETTERBOX_ACCESS_TOKEN' => self::TOKEN])->evaluate($this->request());

        self::assertFalse($state->active);
        self::assertSame([ExternalAccessState::ENV_MISSING], $state->reasons);
    }

    #[Test]
    #[InApplicationContext('Production/Staging/Second')]
    public function inactiveWhenEnvNamesAnotherContext(): void
    {
        $state = $this->guard(['LETTERBOX_EXTERNAL_ACCESS' => 'Production/Staging', 'LETTERBOX_ACCESS_TOKEN' => self::TOKEN])->evaluate($this->request());

        self::assertFalse($state->active);
        self::assertSame([ExternalAccessState::ENV_CONTEXT_MISMATCH], $state->reasons);
    }

    #[Test]
    #[WithTypo3ConfVars(['MAIL' => ['transport' => 'smtp']])]
    public function inactiveWithoutLetterboxTransport(): void
    {
        $state = $this->guard(['LETTERBOX_EXTERNAL_ACCESS' => 'Production/Staging', 'LETTERBOX_ACCESS_TOKEN' => self::TOKEN])->evaluate($this->request());

        self::assertFalse($state->active);
        self::assertSame([ExternalAccessState::TRANSPORT_NOT_LETTERBOX], $state->reasons);
    }

    #[Test]
    #[InApplicationContext('Production')]
    public function rootProductionIsAlwaysOff(): void
    {
        $env = ['LETTERBOX_EXTERNAL_ACCESS' => 'Production', 'LETTERBOX_ACCESS_TOKEN' => self::TOKEN];

        $state = $this->guard($env)->evaluate($this->request());

        self::assertFalse($state->active);
        self::assertSame([ExternalAccessState::PRODUCTION], $state->reasons);
    }

    #[Test]
    public function missingOrShortTokenKeepsEverythingOff(): void
    {
        foreach (['', '   ', substr(self::TOKEN, 0, 31)] as $token) {
            $guard = $this->guard(['LETTERBOX_EXTERNAL_ACCESS' => 'Production/Staging', 'LETTERBOX_ACCESS_TOKEN' => $token]);

            self::assertFalse($guard->status()->active, $token);
            self::assertSame([ExternalAccessState::TOKEN_MISSING], $guard->evaluate($this->request())->reasons, $token);
            self::assertSame('', $guard->token(), $token);
            self::assertSame('', $guard->testerLinkSecret(), $token);
        }
    }

    #[Test]
    public function testerLinkKeyReplacesTheTokenForTheLinkAndTheSession(): void
    {
        $key = 'example-tester-link-key-0123456789abcdef';
        $guard = $this->guard(['LETTERBOX_EXTERNAL_ACCESS' => 'Production/Staging', 'LETTERBOX_ACCESS_TOKEN' => self::TOKEN, 'LETTERBOX_TESTER_LINK_KEY' => $key]);

        self::assertSame(hash_hmac('sha256', 'tester-link', $key), $guard->testerLinkSecret());
        self::assertSame($key, $guard->testerSessionKey());
        self::assertSame(self::TOKEN, $guard->token());
        self::assertTrue($guard->status()->active);
    }

    #[Test]
    public function withoutTesterLinkKeyTheTokenKeepsKeyingTheLinkAndTheSession(): void
    {
        $guard = $this->guard(['LETTERBOX_EXTERNAL_ACCESS' => 'Production/Staging', 'LETTERBOX_ACCESS_TOKEN' => self::TOKEN, 'LETTERBOX_TESTER_LINK_KEY' => '  ']);

        self::assertSame(hash_hmac('sha256', 'tester-link', self::TOKEN), $guard->testerLinkSecret());
        self::assertSame(self::TOKEN, $guard->testerSessionKey());
    }

    #[Test]
    public function shortTesterLinkKeyClosesTheTesterInboxInsteadOfFallingBackToTheToken(): void
    {
        $guard = $this->guard(['LETTERBOX_EXTERNAL_ACCESS' => 'Production/Staging', 'LETTERBOX_ACCESS_TOKEN' => self::TOKEN, 'LETTERBOX_TESTER_LINK_KEY' => substr(self::TOKEN, 0, 31)]);

        self::assertSame('', $guard->testerLinkSecret());
        self::assertSame('', $guard->testerSessionKey());
        self::assertSame(self::TOKEN, $guard->token());
    }

    #[Test]
    public function httpIsRefused(): void
    {
        $guard = $this->guard(['LETTERBOX_EXTERNAL_ACCESS' => 'Production/Staging', 'LETTERBOX_ACCESS_TOKEN' => self::TOKEN]);

        self::assertSame([ExternalAccessState::HTTPS_REQUIRED], $guard->evaluate($this->request(false))->reasons);
        self::assertSame([ExternalAccessState::HTTPS_REQUIRED], $guard->evaluate((new ServerRequestFactory())->createServerRequest('GET', 'https://example.org/'))->reasons);
        self::assertTrue($guard->status()->active);
    }

    #[Test]
    #[InApplicationContext('Production')]
    #[WithTypo3ConfVars(['MAIL' => ['transport' => 'sendmail']])]
    public function statusCollectsEveryReason(): void
    {
        $state = $this->guard([])->status();

        self::assertSame([
            ExternalAccessState::ENV_MISSING,
            ExternalAccessState::PRODUCTION,
            ExternalAccessState::TRANSPORT_NOT_LETTERBOX,
            ExternalAccessState::TOKEN_MISSING,
        ], $state->reasons);
    }

    /**
     * @param array<string, string> $env
     */
    private function guard(array $env): ExternalAccessGuard
    {
        return new ExternalAccessGuard(new EnvironmentVariables($env));
    }

    private function request(bool $https = true): ServerRequestInterface
    {
        $server = ['REMOTE_ADDR' => '10.1.2.3', 'HTTP_HOST' => 'stage.example.org', 'SCRIPT_NAME' => '/index.php'];
        if ($https) {
            $server['HTTPS'] = 'on';
        }
        $params = new NormalizedParams($server, ['reverseProxyIP' => '', 'reverseProxyHeaderMultiValue' => 'none', 'reverseProxyPrefix' => '', 'reverseProxySSL' => '', 'reverseProxyPrefixSSL' => ''], '/project/public/index.php', '/project/public/');

        return (new ServerRequestFactory())->createServerRequest('GET', ($https ? 'https' : 'http').'://stage.example.org/', $server)->withAttribute('normalizedParams', $params);
    }
}
