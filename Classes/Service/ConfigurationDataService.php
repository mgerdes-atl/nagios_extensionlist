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

use Psr\EventDispatcher\EventDispatcherInterface;
use SchamsNet\NagiosExtensionlist\CoreVersion\MajorRelease;
use SchamsNet\NagiosExtensionlist\Domain\Dto\ConfigurationData;
use SchamsNet\NagiosExtensionlist\Event\ConfigurationDataGeneratedEvent;
use SchamsNet\NagiosExtensionlist\Service\Exception\EmptyExtensionlistException;
use SchamsNet\NagiosExtensionlist\Service\Exception\RemoteFetchException;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;

/**
 * Generates the data of the configuration file (insecure TYPO3 Core versions and TYPO3 extensions).
 *
 * The extension list is read with the QueryBuilder (not Extbase), so the service works the same
 * in frontend and CLI context.
 */
class ConfigurationDataService
{
    private const EXTENSION_KEY = 'nagios_extensionlist';
    private const TABLE = 'tx_extensionmanager_domain_model_extension';
    private const REVIEW_STATE_INSECURE = -1;

    public function __construct(
        private readonly ConnectionPool $connectionPool,
        private readonly Typo3CoreVersionService $coreVersionService,
        private readonly ExtensionConfiguration $extensionConfiguration,
        private readonly EventDispatcherInterface $eventDispatcher
    ) {}

    /**
     * @param string $hostName Host name shown in the configuration file
     * @throws EmptyExtensionlistException if the extension list has not been imported
     * @throws RemoteFetchException if the TYPO3 API cannot be reached and no fallback data is available
     */
    public function generate(string $hostName): ConfigurationData
    {
        $latestExtensionUpload = $this->getLatestExtensionUpload();
        if ($latestExtensionUpload === null) {
            throw new EmptyExtensionlistException('The extension list is empty, run "extensionmanager:extension:list:update" first.', 1765280001);
        }

        $insecureExtensionVersions = $this->getInsecureExtensionVersions();
        $insecureExtensions = $this->groupVersionsByExtension($insecureExtensionVersions);

        $configurationData = new ConfigurationData(
            hostName: $hostName,
            generatedAt: new \DateTimeImmutable(),
            identifier: $this->getConfigurationFileId($insecureExtensions),
            latestExtensionUpload: $latestExtensionUpload,
            insecureExtensions: $insecureExtensions,
            insecureExtensionVersionCount: count($insecureExtensionVersions),
            insecureCoreVersions: $this->getInsecureTypo3CoreVersions()
        );

        $this->eventDispatcher->dispatch(new ConfigurationDataGeneratedEvent($configurationData));
        return $configurationData;
    }

    /**
     * Returns an array of (major) TYPO3 Core versions with insecure releases.
     *
     * @return array<string, MajorRelease>
     * @throws RemoteFetchException
     */
    private function getInsecureTypo3CoreVersions(): array
    {
        $insecureMajorReleases = [];
        try {
            $featureEnabled = (string)$this->extensionConfiguration->get(self::EXTENSION_KEY, 'featureTypo3CoreVersions') === '1';
        } catch (\Throwable) {
            $featureEnabled = false;
        }
        if (!$featureEnabled) {
            return $insecureMajorReleases;
        }
        /** @var MajorRelease $version */
        foreach ($this->coreVersionService->getAllMajorReleases() as $version) {
            if ($version->containsInsecureReleases()) {
                $insecureMajorReleases[$version->getVersion()] = $version;
            }
        }
        return $insecureMajorReleases;
    }

    /**
     * Date of the most recent extension upload, or null if the extension list is empty.
     */
    private function getLatestExtensionUpload(): ?\DateTimeImmutable
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::TABLE);
        $lastUpdated = $queryBuilder
            ->select('last_updated')
            ->from(self::TABLE)
            ->orderBy('last_updated', 'DESC')
            ->setMaxResults(1)
            ->executeQuery()
            ->fetchOne();
        if ($lastUpdated === false) {
            return null;
        }
        return (new \DateTimeImmutable())->setTimestamp((int)$lastUpdated);
    }

    /**
     * @return list<array{extension_key: string, title: string, version: string}>
     */
    private function getInsecureExtensionVersions(): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::TABLE);
        return $queryBuilder
            ->select('extension_key', 'title', 'version')
            ->from(self::TABLE)
            ->where(
                $queryBuilder->expr()->eq(
                    'review_state',
                    $queryBuilder->createNamedParameter(self::REVIEW_STATE_INSECURE, Connection::PARAM_INT)
                )
            )
            ->orderBy('extension_key', 'ASC')
            ->addOrderBy('integer_version', 'ASC')
            ->executeQuery()
            ->fetchAllAssociative();
    }

    /**
     * Returns an array of extensions (key) with a comma-separated list of their insecure versions.
     *
     * @return array<string, array{extensionKey: string, title: string, versionList: string}>
     */
    private function groupVersionsByExtension(array $insecureExtensionVersions): array
    {
        $extensionlist = [];
        foreach ($insecureExtensionVersions as $row) {
            $key = (string)$row['extension_key'];
            $versionList = (string)$row['version'];
            if (array_key_exists($key, $extensionlist)) {
                $versionList = $extensionlist[$key]['versionList'] . ',' . $versionList;
            }
            $extensionlist[$key] = [
                'extensionKey' => $key,
                'title' => (string)$row['title'],
                'versionList' => $versionList,
            ];
        }
        return $extensionlist;
    }

    /**
     * Returns a unique identification string based on the current list of insecure extensions.
     * For example: '54391-C872F-E1C8B-4F980'.
     */
    private function getConfigurationFileId(array $insecureExtensions): string
    {
        $identificationArray = str_split(substr(md5(serialize($insecureExtensions)), 0, 20), 5);
        return strtoupper(implode('-', $identificationArray));
    }
}
