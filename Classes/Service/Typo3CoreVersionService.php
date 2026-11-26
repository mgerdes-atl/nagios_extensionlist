<?php

declare(strict_types=1);

namespace SchamsNet\NagiosExtensionlist\Service;

/*
 * This file is part of the TYPO3 Extension "Nagios Extensionlist"
 *
 * Based on the work contributed by atlantis dx GmbH <info@atlantisdx.de>.
 * @see \TYPO3\CMS\Install\Service\TYPO3CoreVersionService
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 *
 * For the full copyright and license information, please see
 * https://www.gnu.org/licenses/gpl.html
 */

use SchamsNet\NagiosExtensionlist\CoreVersion\CoreRelease;
use SchamsNet\NagiosExtensionlist\CoreVersion\MajorRelease;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerAwareTrait;
use SchamsNet\NagiosExtensionlist\Service\Exception\RemoteFetchException;
use TYPO3\CMS\Core\Cache\Frontend\FrontendInterface;
use TYPO3\CMS\Core\Http\RequestFactory;
use TYPO3\CMS\Core\Registry;

class Typo3CoreVersionService implements LoggerAwareInterface
{
    use LoggerAwareTrait;

    /**
     * Registry namespace of the last successful response of each API URL. The registry (sys_registry)
     * is used instead of the cache, so the fallback data survives cache flushes and deployments.
     */
    private const REGISTRY_NAMESPACE = 'nagios_extensionlist.typo3_api';

    /**
     * Cache lifetime (seconds) of fallback data, so the API is retried soon but not on every request
     */
    private const FALLBACK_CACHE_LIFETIME = 900;

    /**
     * Timeout (seconds) of a single request to the TYPO3 API
     */
    private const REQUEST_TIMEOUT = 10;

    /**
     * Base URI of the TYPO3 version REST API
     */
    protected string $apiBaseUrl = 'https://get.typo3.org/api/v1/';

    /**
     * Support type of the TYPO3 major release. Valid options are:
     * 'community' (standard maintenance), 'elts' (ELTS maintenance), 'outdated' (unsupported)
     */
    private array $availableMajorReleases = [];

    /**
     * Contract for a Cache (frontend)
     */
    private FrontendInterface $cache;

    /**
     * List of releases retrieved from the TYPO3 API
     */
    private array $releases = [];

    /**
     * Constructor
     */
    public function __construct(
        FrontendInterface $cache,
        private readonly RequestFactory $requestFactory,
        private readonly Registry $registry
    ) {
        $this->cache = $cache;
    }

    /**
     * Fetch data from TYPO3 API or return data from cache if available.
     * If the API cannot be reached, the last successful response is used (if any).
     * @throws RemoteFetchException
     */
    protected function fetchFromRemote(string $url): array
    {
        $cacheHash = md5($url);
        $releases = $this->cache->get($cacheHash);
        if (is_array($releases) && array_key_exists($url, $releases)) {
            // Use data from cache
            $this->releases = $releases;
            return $this->releases[$url];
        }

        $cacheLifetime = null;
        try {
            // Retrieve data from TYPO3 API
            $data = $this->requestFromApi($url);
            $this->registry->set(self::REGISTRY_NAMESPACE, $url, ['timestamp' => time(), 'data' => $data]);
        } catch (RemoteFetchException $exception) {
            $fallback = $this->registry->get(self::REGISTRY_NAMESPACE, $url);
            if (!is_array($fallback) || !is_array($fallback['data'] ?? null)) {
                $this->logger?->error($exception->getMessage() . ' No fallback data available.');
                throw $exception;
            }
            $this->logger?->warning(
                $exception->getMessage() . ' Using last successful response from ' .
                date('Y-m-d H:i:s', (int)($fallback['timestamp'] ?? 0)) . '.'
            );
            $data = $fallback['data'];
            $cacheLifetime = self::FALLBACK_CACHE_LIFETIME;
        }

        $this->releases[$url] = $data;
        $this->cache->set($cacheHash, $this->releases, [], $cacheLifetime);
        return $data;
    }

    /**
     * Requests an URL of the TYPO3 API and returns the decoded JSON response
     * @throws RemoteFetchException
     */
    private function requestFromApi(string $url): array
    {
        try {
            $response = $this->requestFactory->request($this->apiBaseUrl . $url, 'GET', [
                'http_errors' => false,
                'timeout' => self::REQUEST_TIMEOUT,
                'headers' => ['Accept' => 'application/json'],
            ]);
        } catch (\Throwable $exception) {
            $this->throwFetchException($url, $exception->getMessage(), $exception);
        }

        if ($response->getStatusCode() !== 200) {
            $this->throwFetchException($url, 'HTTP status ' . $response->getStatusCode());
        }

        try {
            $data = json_decode((string)$response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            $this->throwFetchException($url, 'Invalid JSON: ' . $exception->getMessage(), $exception);
        }
        if (!is_array($data)) {
            $this->throwFetchException($url, 'Unexpected response');
        }
        return $data;
    }

    /**
     * Helper method to throw same exception in multiple places
     * @throws RemoteFetchException
     */
    protected function throwFetchException(string $url, string $reason = '', ?\Throwable $previous = null): never
    {
        throw new RemoteFetchException(
            'Fetching ' .
            $url .
            ' failed' . ($reason !== '' ? ' (' . $reason . ')' : '') .
            '. Check if the instance can establish a connection to the TYPO3 API.',
            1380897593,
            $previous
        );
    }

    /**
     * Returns all TYPO3 versions grouped by maintenance state
     * @throws RemoteFetchException
     */
    private function getAvailableMajorReleases(): array
    {
        if (empty($this->availableMajorReleases)) {
            $url = 'major';
            $result = $this->fetchFromRemote($url);

            $this->availableMajorReleases = [
                'community' => [],
                'elts' => [],
                'outdated' => [],
            ];

            foreach ($result as $release) {
                $majorRelease = MajorRelease::fromApiResponse($release);
                if ($majorRelease->getMaintenanceType() !== MajorRelease::RELEASE_MAINTENANCE_OUTDATED) {
                    $majorRelease->setCoreReleases($this->getCoreReleasesByMajorRelease($majorRelease));
                    $majorRelease->setLatestSecurityPatchRelease(
                        $this->getLatestSecurityRelevantVersionForMajor($majorRelease)
                    );
                }
                $this->availableMajorReleases[$majorRelease->getMaintenanceType()][$majorRelease->getVersion()] = $majorRelease;
            }
        }
        return $this->availableMajorReleases;
    }

    /**
     * Returns all major TYPO3 releases, including supported/maintained and unsupported versions
     */
    public function getAllMajorReleases(): array
    {
        $majorVersions = $this->getAvailableMajorReleases();
        return array_merge(
            $majorVersions[MajorRelease::RELEASE_MAINTENANCE_COMMUNITY],
            $majorVersions[MajorRelease::RELEASE_MAINTENANCE_ELTS],
            $majorVersions[MajorRelease::RELEASE_MAINTENANCE_OUTDATED]
        );
    }

    /**
     * Returns all currently supported/maintained major TYPO3 releases (these are typically community and ELTS releases)
     */
    public function getSupportedMajorReleases(): array
    {
        $majorVersions = $this->getAvailableMajorReleases();
        return array_merge(
            $majorVersions[MajorRelease::RELEASE_MAINTENANCE_COMMUNITY],
            $majorVersions[MajorRelease::RELEASE_MAINTENANCE_ELTS]
        );
    }

    /**
     * Returns all unsupported/unmaintained ("outdated") TYPO3 releases
     */
    public function getOutdatedMajorVersions(): array
    {
        $availableMajorVersions = $this->getAvailableMajorReleases();
        return $availableMajorVersions[MajorRelease::RELEASE_MAINTENANCE_OUTDATED];
    }

    /**
     * Returns all TYPO3 Core releases of a specific version
     * @throws RemoteFetchException
     */
    private function getCoreReleasesByMajorRelease(MajorRelease $majorRelease): array
    {
        $majorReleaseVersion = $majorRelease->getVersion();
        if (!array_key_exists($majorReleaseVersion, $this->releases)) {
            $url = 'major/' . $majorReleaseVersion . '/release';
            $result = $this->fetchFromRemote($url);
            $this->releases[$majorReleaseVersion] = [];
            foreach ($result as $release) {
                if (!empty($release)) {
                    $this->releases[$majorReleaseVersion][] =
                        CoreRelease::fromApiResponse($release);
                }
            }
        }
        return $this->releases[$majorReleaseVersion];
    }

    /**
     * Returns true if the release is outdated, otherwise false
     */
    private function isOutdatedMajorRelease(MajorRelease $majorVersion): bool
    {
        $availableMajorVersions = $this->getAvailableMajorReleases();
        return array_key_exists($majorVersion->getVersion(), $availableMajorVersions['outdated']);
    }

    /**
     * Returns the latest security patch release for a specific major version
     */
    private function getLatestSecurityRelevantVersionForMajor(MajorRelease $majorVersion): ?CoreRelease
    {
        $url = 'major/' . $majorVersion->getVersion() . '/release/latest/security';
        $result = $this->fetchFromRemote($url);
        return $result ? CoreRelease::fromApiResponse($result) : null;
    }
}
