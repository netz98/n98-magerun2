<?php
/**
 * This file is part of the n98-magerun2 project.
 *
 * For the full copyright and license information, please view the MIT-LICENSE.txt
 * file that was distributed with this source code.
 */

namespace N98\Magento\Command\Developer\Module\Observer;

use Magento\Framework\Event\Config\Reader;
use Magento\Framework\ObjectManagerInterface;
use N98\Magento\Command\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

class ListCommandTest extends TestCase
{
    const GLOBAL_EVENT_NAME = 'customer_address_save_before';
    const CRONTAB_OBSERVER_NAME = 'cron_observer';

    public function testGlobalList()
    {
        $this->assertDisplayContains(
            ['command' => 'dev:module:observer:list', 'area' => 'global'],
            self::GLOBAL_EVENT_NAME
        );
    }

    public function testCrontabList()
    {
        $this->assertDisplayContains(
            ['command' => 'dev:module:observer:list', 'area' => 'crontab'],
            self::CRONTAB_OBSERVER_NAME
        );
    }

    public function testAreaOverridesGlobalObservers(): void
    {
        $application = $this->getApplication();
        $reader = $this->createMock(Reader::class);
        $reader->method('read')->willReturnMap([
            ['global', [
                'example_event' => [
                    'inherited' => ['name' => 'inherited', 'instance' => 'Example\InheritedObserver'],
                    'overridden' => ['name' => 'overridden', 'instance' => 'Example\OverriddenObserver'],
                ],
            ]],
            ['frontend', [
                'example_event' => [
                    'overridden' => ['name' => 'overridden', 'disabled' => true],
                    'area_only' => ['name' => 'area_only', 'instance' => 'Example\AreaObserver', 'disabled' => true],
                ],
            ]],
        ]);
        $objectManager = $this->createMock(ObjectManagerInterface::class);
        $objectManager->expects($this->once())->method('get')->with(Reader::class)->willReturn($reader);

        $command = $this->getMockBuilder(ListCommand::class)
            ->onlyMethods(['getObjectManager'])
            ->getMock();
        $command->method('getObjectManager')->willReturn($objectManager);
        $command->setApplication($application);

        $tester = new CommandTester($command);
        $tester->execute(['event' => 'example_event', 'area' => 'frontend', '--format' => 'csv']);

        $tester->assertCommandIsSuccessful();
        self::assertSame(
            "Event,\"Observer name\",Fires,Disabled\n"
            . "example_event,inherited,Example\\InheritedObserver,No\n"
            . "example_event,overridden,Example\\OverriddenObserver,Yes\n"
            . "example_event,area_only,Example\\AreaObserver,Yes\n",
            $tester->getDisplay(true)
        );
    }
}
