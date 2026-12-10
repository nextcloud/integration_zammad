<?php

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Zammad\Tests\AuditLog;

use OCA\Zammad\AuditLog\Operation;
use OCA\Zammad\ContextChat\TicketImportService;
use OCA\Zammad\Controller\ConfigController;
use OCA\Zammad\Reference\ZammadReferenceProvider;
use OCA\Zammad\Service\ZammadAPIService;
use OCP\Config\IUserConfig;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\Log\Audit\CriticalActionPerformedEvent;
use OCP\Security\ICrypto;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class AuditLoggingTest extends TestCase {

	private const ZAMMAD = 'https://zammad.example.com';

	private ZammadAPIService&MockObject $api;
	private IUserConfig&MockObject $userConfig;
	private IAppConfig&MockObject $appConfig;
	/** @var list<CriticalActionPerformedEvent> */
	private array $events = [];
	private ConfigController $controller;

	protected function setUp(): void {
		parent::setUp();
		$this->api = $this->createMock(ZammadAPIService::class);
		$this->api->method('getZammadUrl')->willReturn(self::ZAMMAD);
		$this->userConfig = $this->createMock(IUserConfig::class);
		$this->appConfig = $this->createMock(IAppConfig::class);
		$eventDispatcher = $this->createMock(IEventDispatcher::class);
		$eventDispatcher->method('dispatchTyped')
			->willReturnCallback(function (object $event): void {
				$this->assertInstanceOf(CriticalActionPerformedEvent::class, $event);
				$this->events[] = $event;
			});
		$this->controller = new ConfigController(
			'integration_zammad',
			$this->createMock(IRequest::class),
			$this->userConfig,
			$this->appConfig,
			$this->createMock(IURLGenerator::class),
			$this->createMock(IL10N::class),
			$this->createMock(ICrypto::class),
			$this->api,
			$this->createMock(ZammadReferenceProvider::class),
			$this->createMock(TicketImportService::class),
			$this->createMock(LoggerInterface::class),
			'alice',
			$eventDispatcher,
		);
	}

	public function testTokenConnectLogsAccountConnected(): void {
		$this->userConfig->method('getValueString')->willReturn(self::ZAMMAD);
		$this->api->method('request')->willReturn(['firstname' => 'Alice', 'lastname' => 'A', 'id' => 7]);

		$this->controller->setSensitiveConfig(['token' => 'secret-token']);

		$this->assertCount(1, $this->events);
		$this->assertSame(['userId' => 'alice', 'zammadUrl' => self::ZAMMAD], $this->events[0]->getParameters());
		$this->assertOperation(Operation::AccountConnected, $this->events[0]);
	}

	public function testRejectedTokenLogsNothing(): void {
		$this->userConfig->method('getValueString')->willReturn(self::ZAMMAD);
		$this->api->method('request')->willReturn(['error' => 'Unauthorized']);

		$this->controller->setSensitiveConfig(['token' => 'secret-token']);

		$this->assertCount(0, $this->events);
	}

	public function testTokenRemovalLogsAccountDisconnected(): void {
		$this->controller->setSensitiveConfig(['token' => '']);

		$this->assertCount(1, $this->events);
		$this->assertSame(['userId' => 'alice', 'zammadUrl' => self::ZAMMAD], $this->events[0]->getParameters());
		$this->assertOperation(Operation::AccountDisconnected, $this->events[0]);
	}

	public function testUrlOnlyChangeLogsNothing(): void {
		$this->controller->setSensitiveConfig(['url' => self::ZAMMAD]);

		$this->assertCount(0, $this->events);
	}

	public function testOauthRedirectLogsAccountConnected(): void {
		$this->userConfig->method('getValueString')->willReturnCallback(
			static fn (string $userId, string $app, string $key): string => $key === 'oauth_state' ? 'state' : self::ZAMMAD,
		);
		$this->appConfig->method('getValueString')->willReturn('client');
		$this->api->method('requestOAuthAccessToken')->willReturn(['access_token' => 'access', 'refresh_token' => 'refresh']);
		$this->api->method('request')->willReturn(['firstname' => 'Alice', 'lastname' => 'A', 'id' => 7]);

		$this->controller->oauthRedirect('code', 'state');

		$this->assertCount(1, $this->events);
		$this->assertSame(['userId' => 'alice', 'zammadUrl' => self::ZAMMAD], $this->events[0]->getParameters());
		$this->assertOperation(Operation::AccountConnected, $this->events[0]);
	}

	public function testOauthClientChangeLogsKeyNamesOnly(): void {
		$this->controller->setSensitiveAdminConfig(['client_id' => 'id', 'client_secret' => 'secret']);

		$this->assertCount(1, $this->events);
		$this->assertSame(['changedKeys' => 'client_id, client_secret'], $this->events[0]->getParameters());
		$this->assertOperation(Operation::OauthClientUpdated, $this->events[0]);
	}

	private function assertOperation(Operation $operation, CriticalActionPerformedEvent $event): void {
		if (method_exists($event, 'getOperation')) {
			$this->assertSame($operation->value, $event->getOperation());
		}
	}
}
