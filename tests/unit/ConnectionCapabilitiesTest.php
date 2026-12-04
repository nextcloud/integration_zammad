<?php

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Zammad\Tests;

use OCA\Zammad\ConnectionCapabilities;
use OCA\Zammad\Service\ZammadAPIService;
use OCP\Capabilities\IInitialStateExcludedCapability;
use OCP\Config\IUserConfig;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ConnectionCapabilitiesTest extends TestCase {

	public static function connectionCases(): array {
		return [
			'url and token' => ['https://zammad.example.com', 'secret', true],
			'no token' => ['https://zammad.example.com', '', false],
			'no url' => ['', 'secret', false],
		];
	}

	#[DataProvider('connectionCases')]
	public function testReportsWhetherTheUserIsConnected(string $url, string $token, bool $connected): void {
		$user = $this->createStub(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$session = $this->createStub(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$api = $this->createMock(ZammadAPIService::class);
		$api->method('getZammadUrl')->with('alice')->willReturn($url);
		$config = $this->createMock(IUserConfig::class);
		$config->method('getValueString')->with('alice', 'integration_zammad', 'token', '', true)->willReturn($token);

		$capability = new ConnectionCapabilities($session, $config, $api);

		$this->assertSame(['integration_zammad' => ['connected' => $connected]], $capability->getCapabilities());
	}

	public function testNotConnectedWithoutUser(): void {
		$session = $this->createStub(IUserSession::class);
		$session->method('getUser')->willReturn(null);
		$config = $this->createMock(IUserConfig::class);
		$config->expects($this->never())->method('getValueString');

		$capability = new ConnectionCapabilities($session, $config, $this->createStub(ZammadAPIService::class));

		$this->assertSame(['integration_zammad' => ['connected' => false]], $capability->getCapabilities());
	}

	public function testLeftOutOfThePageInitialState(): void {
		// the token read can cost a query, so it must not run on every page load
		$this->assertTrue(is_subclass_of(ConnectionCapabilities::class, IInitialStateExcludedCapability::class));
	}
}
