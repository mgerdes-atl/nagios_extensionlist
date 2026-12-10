<?php

declare(strict_types=1);

namespace SchamsNet\NagiosExtensionlist\Service;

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
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\View\ViewFactoryData;
use TYPO3\CMS\Core\View\ViewFactoryInterface;

/**
 * Renders the configuration file outside of the frontend plugin (e.g. in CLI context), using the same
 * Fluid template as the plugin. Additional template paths can be configured in the extension configuration
 * (templateRootPath, partialRootPath, layoutRootPath); they take precedence over the default paths.
 */
class ConfigurationFileRenderer
{
    private const EXTENSION_KEY = 'nagios_extensionlist';
    private const TEMPLATE = 'Extensionlist/GenerateResponse';
    private const DEFAULT_PATHS = [
        'templateRootPath' => 'EXT:nagios_extensionlist/Resources/Private/Templates/',
        'partialRootPath' => 'EXT:nagios_extensionlist/Resources/Private/Partials/',
        'layoutRootPath' => 'EXT:nagios_extensionlist/Resources/Private/Layouts/',
    ];

    public function __construct(
        private readonly ExtensionConfiguration $extensionConfiguration,
        private readonly ViewFactoryInterface $viewFactory
    ) {}

    public function render(ConfigurationData $configurationData): string
    {
        $view = $this->viewFactory->create(new ViewFactoryData(
            templateRootPaths: $this->getPaths('templateRootPath'),
            partialRootPaths: $this->getPaths('partialRootPath'),
            layoutRootPaths: $this->getPaths('layoutRootPath'),
            format: 'html'
        ));
        $view->assignMultiple($configurationData->toTemplateVariables());
        return $view->render(self::TEMPLATE);
    }

    /**
     * Default path (index 0) and configured path (index 10), like TypoScript view paths
     */
    private function getPaths(string $name): array
    {
        $paths = [0 => self::DEFAULT_PATHS[$name]];
        try {
            $configuredPath = trim((string)$this->extensionConfiguration->get(self::EXTENSION_KEY, $name));
        } catch (\Throwable) {
            $configuredPath = '';
        }
        if ($configuredPath !== '') {
            $paths[10] = rtrim($configuredPath, '/') . '/';
        }
        return $paths;
    }
}
