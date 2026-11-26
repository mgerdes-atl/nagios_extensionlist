<?php

declare(strict_types=1);

namespace SchamsNet\NagiosExtensionlist\EventListener;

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

use SchamsNet\NagiosExtensionlist\Event\ConfigurationFileRenderedEvent;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Registry;
use TYPO3\CMS\Core\Resource\StorageRepository;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Stores the rendered configuration as a static file in a local file storage (sys_file_storage),
 * e.g. fileadmin/nagios/check_typo3.cfg. The web server can then deliver the file without TYPO3 -
 * even if TYPO3 is currently broken.
 *
 * The file is written directly (not via FAL), as FAL may reject the file extension ".cfg"
 * (see $GLOBALS['TYPO3_CONF_VARS']['SYS']['features']['security.system.enforceAllowedFileExtensions']).
 *
 * The file is only rewritten if the data changed (see ConfigurationData::getFingerprint()),
 * if it is older than the configured maximum age, or if the event is forced.
 */
final class WriteConfigurationFileListener
{
    private const EXTENSION_KEY = 'nagios_extensionlist';
    private const REGISTRY_NAMESPACE = 'nagios_extensionlist.configuration_file';
    private const DEFAULT_TARGET_FILE = 'nagios/check_typo3.cfg';
    private const DEFAULT_MAX_AGE_HOURS = 24;

    public function __construct(
        private readonly StorageRepository $storageRepository,
        private readonly ExtensionConfiguration $extensionConfiguration,
        private readonly Registry $registry
    ) {}

    public function __invoke(ConfigurationFileRenderedEvent $event): void
    {
        if ($event->getContext() === ConfigurationFileRenderedEvent::CONTEXT_FRONTEND
            && $this->getSetting('writeFileInFrontend') !== '1'
        ) {
            return;
        }

        $targetFile = $this->getTargetFile();
        $fingerprint = $event->getConfigurationData()->getFingerprint();

        if (!$event->isForced() && is_file($targetFile)) {
            $maxAgeHours = (int)$this->getSetting('maxAge');
            if ($maxAgeHours < 1) {
                $maxAgeHours = self::DEFAULT_MAX_AGE_HOURS;
            }
            $age = time() - (int)filemtime($targetFile);
            if ($this->registry->get(self::REGISTRY_NAMESPACE, $targetFile) === $fingerprint
                && $age < $maxAgeHours * 3600
            ) {
                $event->addMessage(sprintf(
                    'Configuration unchanged, %s is %d minutes old - not rewritten.',
                    $targetFile,
                    intdiv($age, 60)
                ));
                return;
            }
        }

        $this->writeFileAtomically($targetFile, $event->getContent());
        $this->registry->set(self::REGISTRY_NAMESPACE, $targetFile, $fingerprint);
        $event->addMessage('Written ' . $targetFile . '.');
    }

    /**
     * Absolute path of the target file: base path of the configured local storage
     * (default storage, if none is configured) + configured path/filename within this storage.
     */
    private function getTargetFile(): string
    {
        $storageUid = (int)$this->getSetting('storageUid');
        $storage = $storageUid > 0
            ? $this->storageRepository->findByUid($storageUid)
            : $this->storageRepository->getDefaultStorage();
        if ($storage === null) {
            throw new \RuntimeException(
                $storageUid > 0 ? 'File storage ' . $storageUid . ' not found.' : 'No default file storage configured.',
                1764150004
            );
        }
        if ($storage->getDriverType() !== 'Local') {
            throw new \RuntimeException(
                'File storage ' . $storage->getUid() . ' ("' . $storage->getName() . '") is no local storage.',
                1764150005
            );
        }

        $storageConfiguration = $storage->getConfiguration();
        $basePath = rtrim((string)($storageConfiguration['basePath'] ?? ''), '/');
        if ($basePath === '') {
            throw new \RuntimeException('File storage ' . $storage->getUid() . ' has no base path.', 1764150006);
        }
        if (($storageConfiguration['pathType'] ?? '') === 'relative') {
            $basePath = Environment::getPublicPath() . '/' . $basePath;
        }
        if (!is_dir($basePath)) {
            throw new \RuntimeException('Base path "' . $basePath . '" of file storage ' . $storage->getUid() . ' does not exist.', 1764150007);
        }

        $filePath = trim($this->getSetting('configurationFile'), " \t\n\r\0\x0B/");
        if ($filePath === '') {
            $filePath = self::DEFAULT_TARGET_FILE;
        }
        if (!GeneralUtility::validPathStr($filePath)) {
            throw new \InvalidArgumentException('Invalid target path "' . $filePath . '"', 1764150001);
        }
        return $basePath . '/' . $filePath;
    }

    private function getSetting(string $name): string
    {
        try {
            return trim((string)$this->extensionConfiguration->get(self::EXTENSION_KEY, $name));
        } catch (\Throwable) {
            return '';
        }
    }

    /**
     * Writes to a temporary file in the target directory and renames it, so the web server
     * never delivers a partially written file.
     */
    private function writeFileAtomically(string $targetFile, string $content): void
    {
        $directory = dirname($targetFile);
        if (!is_dir($directory)) {
            GeneralUtility::mkdir_deep($directory);
        }
        $tempFile = $directory . '/.' . basename($targetFile) . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (file_put_contents($tempFile, $content) !== strlen($content)) {
            @unlink($tempFile);
            throw new \RuntimeException('Could not write temporary file ' . $tempFile, 1764150002);
        }
        GeneralUtility::fixPermissions($tempFile);
        if (!rename($tempFile, $targetFile)) {
            @unlink($tempFile);
            throw new \RuntimeException('Could not move temporary file to ' . $targetFile, 1764150003);
        }
    }
}
