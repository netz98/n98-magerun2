<?php
/**
 * This file is part of the n98-magerun2 project.
 *
 * For the full copyright and license information, please view the MIT-LICENSE.txt
 * file that was distributed with this source code.
 */

namespace N98\Magento\Command\System;

use N98\Magento\Command\TestCase;

class CheckCommandTest extends TestCase
{
    public function testExecute()
    {
        $this->assertDisplayContains('sys:check', 'SETTINGS');
        $this->assertDisplayContains('sys:check', 'FILESYSTEM');
        $this->assertDisplayContains('sys:check', 'PHP');
        $this->assertDisplayContains('sys:check', 'MYSQL');
        $this->assertDisplayContains('sys:check', 'CACHE');
        $this->assertExecute('sys:check');
    }

    /**
     * Magento 2.4.9 and 2.4.8-p5 no longer write the deprecated "SET NAMES utf8;" init statement,
     * so env.php has no initStatements key.
     */
    public function testInitStatementsKeyIsOptional()
    {
        $this->assertDisplayNotContains('sys:check', 'db.connection.default.initStatements');
    }
}
