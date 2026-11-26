<?php

declare(strict_types=1);

namespace SchamsNet\NagiosExtensionlist\Domain\Dto;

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

use SchamsNet\NagiosExtensionlist\CoreVersion\MajorRelease;

/**
 * Data of the Nagios configuration file, independent of any output format/template.
 */
final class ConfigurationData
{
    /**
     * @param array<string, array{extensionKey: string, title: string, versionList: string}> $insecureExtensions
     * @param array<string, MajorRelease> $insecureCoreVersions
     */
    public function __construct(
        public readonly string $hostName,
        public readonly \DateTimeImmutable $generatedAt,
        public readonly string $identifier,
        public readonly \DateTimeImmutable $latestExtensionUpload,
        public readonly array $insecureExtensions,
        public readonly int $insecureExtensionVersionCount,
        public readonly array $insecureCoreVersions
    ) {}

    /**
     * Hash of the data which is relevant for monitoring. Unlike the rendered content, it does not
     * change with the generation date or the host name, so it can be used to detect changes.
     */
    public function getFingerprint(): string
    {
        $coreVersions = array_map(
            static fn(MajorRelease $release): string => $release->getNagiosString(),
            $this->insecureCoreVersions
        );
        return md5(serialize([
            $this->identifier,
            $this->latestExtensionUpload->getTimestamp(),
            $this->insecureExtensionVersionCount,
            $coreVersions,
        ]));
    }

    /**
     * Variables used by the Fluid template (Resources/Private/Templates/Extensionlist/GenerateResponse.html)
     */
    public function toTemplateVariables(): array
    {
        return [
            'configurationError' => false,
            'configurationFileHostName' => $this->hostName,
            'configurationFileDate' => $this->generatedAt->format('Ymd'),
            'configurationFileDateHumanReadable' => $this->generatedAt->format('d/M/Y'),
            'configurationFileDateTimestamp' => $this->generatedAt->getTimestamp(),
            'configurationFileIdentifier' => $this->identifier,
            'extensionCountLastUpdated' => $this->latestExtensionUpload,
            'extensionCountInsecureExtensions' => count($this->insecureExtensions),
            'extensionCountInsecureVersions' => $this->insecureExtensionVersionCount,
            'extensionlist' => $this->insecureExtensions,
            'insecureCoreVersions' => $this->insecureCoreVersions,
        ];
    }
}
