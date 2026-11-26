<?php

declare(strict_types=1);

namespace SchamsNet\NagiosExtensionlist\Command;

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

use Psr\EventDispatcher\EventDispatcherInterface;
use SchamsNet\NagiosExtensionlist\Event\ConfigurationFileRenderedEvent;
use SchamsNet\NagiosExtensionlist\Service\ConfigurationDataService;
use SchamsNet\NagiosExtensionlist\Service\ConfigurationFileRenderer;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Site\SiteFinder;

/**
 * Generates and renders the configuration file without a HTTP request and dispatches the
 * ConfigurationFileRenderedEvent. By default, the WriteConfigurationFileListener stores it as static file,
 * e.g. fileadmin/nagios/check_typo3.cfg. If the generation fails, no event is dispatched, so an existing
 * file is kept.
 */
class WriteConfigurationFileCommand extends Command
{
    private const EXTENSION_KEY = 'nagios_extensionlist';

    public function __construct(
        private readonly ConfigurationDataService $configurationDataService,
        private readonly ConfigurationFileRenderer $configurationFileRenderer,
        private readonly EventDispatcherInterface $eventDispatcher,
        private readonly SiteFinder $siteFinder,
        private readonly ExtensionConfiguration $extensionConfiguration
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption(
                'host',
                null,
                InputOption::VALUE_REQUIRED,
                'Host name shown in the configuration file (default: host of the configured site, or the server host name)'
            )
            ->addOption(
                'force',
                'f',
                InputOption::VALUE_NONE,
                'Always write the output, even if the configuration did not change'
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        try {
            $hostName = (string)($input->getOption('host') ?: $this->getDefaultHostName());
            $configurationData = $this->configurationDataService->generate($hostName);
            $content = $this->configurationFileRenderer->render($configurationData);
        } catch (\Throwable $e) {
            $io->error('Generating the configuration failed, existing output is kept: ' . $e->getMessage());
            return Command::FAILURE;
        }

        $event = new ConfigurationFileRenderedEvent(
            $configurationData,
            $content,
            ConfigurationFileRenderedEvent::CONTEXT_CLI,
            (bool)$input->getOption('force')
        );
        try {
            $this->eventDispatcher->dispatch($event);
        } catch (\Throwable $e) {
            foreach ($event->getMessages() as $message) {
                $io->writeln($message);
            }
            $io->error($e->getMessage());
            return Command::FAILURE;
        }

        foreach ($event->getMessages() as $message) {
            $io->writeln($message);
        }
        $io->success(sprintf(
            'Configuration %s generated (latest extension upload %s).',
            $configurationData->identifier,
            $configurationData->latestExtensionUpload->format('Y-m-d H:i')
        ));
        return Command::SUCCESS;
    }

    /**
     * Host of the configured site (first site, if none is configured), or the host name of the server
     * if the site base contains no host.
     */
    private function getDefaultHostName(): string
    {
        try {
            $siteIdentifier = trim((string)$this->extensionConfiguration->get(self::EXTENSION_KEY, 'siteIdentifier'));
        } catch (\Throwable) {
            $siteIdentifier = '';
        }
        if ($siteIdentifier !== '') {
            $site = $this->siteFinder->getSiteByIdentifier($siteIdentifier);
        } else {
            $sites = $this->siteFinder->getAllSites();
            $site = reset($sites) ?: null;
        }
        $host = $site?->getBase()->getHost() ?? '';
        return $host !== '' ? $host : (string)gethostname();
    }
}
