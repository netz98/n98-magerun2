<?php
/**
 * This file is part of the n98-magerun2 project.
 *
 * For the full copyright and license information, please view the MIT-LICENSE.txt
 * file that was distributed with this source code.
 */

namespace N98\Magento\Command\Cache;

use N98\Magento\Command\TestCase;

class FlushCommandTest extends TestCase
{
    use RecordsDispatchedEventsTrait;

    public function testExecute()
    {
        $this->assertDisplayContains('cache:flush', 'cache flushed');
    }

    /**
     * Flushing other cache types must not flush the full page cache (with Varnish: PURGE ".*").
     *
     * @dataProvider typesWithoutFullPageProvider
     */
    public function testItDoesNotFlushTheFullPageCacheForOtherTypes(array $types)
    {
        $this->assertNoFullPageCacheFlush($this->runAndRecordDispatchedEvents(FlushCommand::class, $types));
    }

    public function typesWithoutFullPageProvider()
    {
        return [
            'config' => [['config']],
            'config and layout' => [['config', 'layout']],
        ];
    }

    /**
     * Same as bin/magento cache:flush (Magento 2.4.7+): adminhtml_cache_flush_all when no type is given
     * or full_page is one of the types.
     *
     * @dataProvider typesWithFullPageProvider
     */
    public function testItFlushesTheFullPageCacheForFullPageOrAllTypes(array $types)
    {
        $this->assertSame(
            ['adminhtml_cache_flush_all'],
            $this->runAndRecordDispatchedEvents(FlushCommand::class, $types)
        );
    }

    public function typesWithFullPageProvider()
    {
        return [
            'all types' => [[]],
            'full_page' => [['full_page']],
            'config and full_page' => [['config', 'full_page']],
        ];
    }
}
