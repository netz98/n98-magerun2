<?php
/**
 * This file is part of the n98-magerun2 project.
 *
 * For the full copyright and license information, please view the MIT-LICENSE.txt
 * file that was distributed with this source code.
 */

namespace N98\Magento\Command\Cache;

use N98\Magento\Command\TestCase;

class CleanCommandTest extends TestCase
{
    use RecordsDispatchedEventsTrait;

    public function testExecute()
    {
        $this->assertDisplayContains('cache:clean', 'config cache cleaned');
    }

    public function testItCanCleanMultipleCaches()
    {
        $input = [
            'command' => 'cache:clean',
            'type'    => ['config', 'layout'],

        ];
        $this->assertDisplayContains($input, 'config cache cleaned');
        $this->assertDisplayContains($input, 'layout cache cleaned');
    }

    public function testItSkipsUnknownCacheType()
    {
        $input = [
            'command' => 'cache:clean',
            'type'    => ['block_html,full_page', 'config'],
        ];
        $this->assertDisplayContains($input, '"block_html,full_page" skipped');
        $this->assertDisplayContains($input, 'config cache cleaned');
    }

    public function testItAvoidsUnintentionalCleaningOfAllCaches()
    {
        $input = [
            'command' => 'cache:clean',
            'type'    => ['block_html,full_page'],
        ];
        $this->assertDisplayContains($input, '"block_html,full_page" skipped');
        $this->assertDisplayContains($input, 'Aborting clean');
    }

    /**
     * Cleaning other cache types must not flush the full page cache (with Varnish: PURGE ".*").
     *
     * @dataProvider typesWithoutFullPageProvider
     */
    public function testItDoesNotFlushTheFullPageCacheForOtherTypes(array $types)
    {
        $this->assertNoFullPageCacheFlush($this->runAndRecordDispatchedEvents(CleanCommand::class, $types));
    }

    public function typesWithoutFullPageProvider()
    {
        return [
            'config' => [['config']],
            'layout' => [['layout']],
            'config and layout' => [['config', 'layout']],
        ];
    }

    /**
     * Same as bin/magento cache:clean (Magento 2.4.7+): adminhtml_cache_flush_system when no type is given
     * or full_page is one of the types.
     *
     * @dataProvider typesWithFullPageProvider
     */
    public function testItFlushesTheFullPageCacheForFullPageOrAllTypes(array $types)
    {
        $this->assertSame(
            ['adminhtml_cache_flush_system'],
            $this->runAndRecordDispatchedEvents(CleanCommand::class, $types)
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
