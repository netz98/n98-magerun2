<?php
/**
 * This file is part of the n98-magerun2 project.
 *
 * For the full copyright and license information, please view the MIT-LICENSE.txt
 * file that was distributed with this source code.
 */

namespace N98\Magento\Command\Developer\Log;

use N98\Magento\Command\AbstractMagentoStoreConfigCommand;

/**
 * Toggles Magento's development log setting.
 */
class LogCommand extends AbstractMagentoStoreConfigCommand
{
    /**
     * @var string
     */
    protected $commandName = 'dev:log';

    /**
     * @var string
     */
    protected $commandDescription = 'Toggle development log (system.log, exception.log)';

    /**
     * @var string
     */
    protected $toggleComment = 'Development Log';

    /**
     * @var string
     */
    protected $configPath = 'dev/log/active';

    /**
     * @var string
     */
    protected $scope = self::SCOPE_STORE_VIEW_GLOBAL;
}
