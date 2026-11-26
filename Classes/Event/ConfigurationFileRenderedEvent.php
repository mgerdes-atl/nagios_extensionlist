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
 * Dispatched after the configuration file has been rendered - by the frontend plugin and by the console command.
 * Listeners receive the final content, e.g. to store it as static file or upload it to an external storage.
 *
 * Listeners should throw an exception if they fail: The console command then fails, whereas the frontend
 * plugin logs the error and still delivers the configuration.
 */
final class ConfigurationFileRenderedEvent
{
    public const CONTEXT_FRONTEND = 'frontend';
    public const CONTEXT_CLI = 'cli';

    /**
     * @var string[]
     */
    private array $messages = [];

    public function __construct(
        private readonly ConfigurationData $configurationData,
        private readonly string $content,
        private readonly string $context,
        private readonly bool $force = false
    ) {}

    public function getConfigurationData(): ConfigurationData
    {
        return $this->configurationData;
    }

    public function getContent(): string
    {
        return $this->content;
    }

    /**
     * One of the CONTEXT_* constants
     */
    public function getContext(): string
    {
        return $this->context;
    }

    /**
     * True, if the output should be written/sent even if the data did not change
     */
    public function isForced(): bool
    {
        return $this->force;
    }

    /**
     * Adds a message about the result of a listener (e.g. shown by the console command)
     */
    public function addMessage(string $message): void
    {
        $this->messages[] = $message;
    }

    /**
     * @return string[]
     */
    public function getMessages(): array
    {
        return $this->messages;
    }
}
