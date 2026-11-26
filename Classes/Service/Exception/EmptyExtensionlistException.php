<?php

declare(strict_types=1);

namespace SchamsNet\NagiosExtensionlist\Service\Exception;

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

use TYPO3\CMS\Core\Exception as CoreException;

/**
 * An exception thrown if the extension list has not been imported (yet), e.g. the scheduler task
 * "extensionmanager:extension:list:update" has never run.
 */
class EmptyExtensionlistException extends CoreException {}
