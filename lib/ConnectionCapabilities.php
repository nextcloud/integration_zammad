<?php

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Zammad;

use OCA\Zammad\AppInfo\Application;
use OCA\Zammad\Service\ZammadAPIService;
use OCP\Capabilities\ICapability;
use OCP\Capabilities\IInitialStateExcludedCapability;
use OCP\Config\IUserConfig;
use OCP\IUserSession;

/**
 * Whether the current user is connected to Zammad, so that API clients such as
 * the Assistant only offer their Zammad features to users who can use them.
 *
 * The token is a lazy config value, so reading it can cost a query. Left out of
 * the capabilities put into every page; computed only when a client asks the
 * capabilities endpoint.
 */
class ConnectionCapabilities implements ICapability, IInitialStateExcludedCapability {

	public function __construct(
		private IUserSession $userSession,
		private IUserConfig $userConfig,
		private ZammadAPIService $zammadAPIService,
	) {
	}

	/**
	 * @return array{integration_zammad: array{connected: bool}}
	 */
	public function getCapabilities(): array {
		$user = $this->userSession->getUser();
		$connected = false;
		if ($user !== null) {
			$userId = $user->getUID();
			// the same check as the ticket API's not_connected answer
			$connected = trim($this->zammadAPIService->getZammadUrl($userId)) !== ''
				&& $this->userConfig->getValueString($userId, Application::APP_ID, 'token', lazy: true) !== '';
		}
		return [
			Application::APP_ID => [
				'connected' => $connected,
			],
		];
	}
}
