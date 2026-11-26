<?php

declare(strict_types=1);

namespace SchamsNet\NagiosExtensionlist\Event;

/*
 * This file is part of the TYPO3 Extension "Nagios Extensionlist"
 *
 * Author: Michael Schams <schams.net>
 * Website: https://schams.net
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 *
 * For the full copyright and license information, please see
 * https://www.gnu.org/licenses/gpl.html
 */

use SchamsNet\NagiosExtensionlist\Domain\Dto\ConfigurationData;

/**
 * Dispatched after the data of the configuration file has been generated - in frontend and CLI context.
 * Listeners receive the plain data (without template), e.g. to send it as JSON to a third-party system.
 */
final class ConfigurationDataGeneratedEvent
{
    public function __construct(
        private readonly ConfigurationData $configurationData
    ) {}

    public function getConfigurationData(): ConfigurationData
    {
        return $this->configurationData;
    }
}
