<?php
/**
 * This file is part of the n98-magerun2 project.
 *
 * For the full copyright and license information, please view the MIT-LICENSE.txt
 * file that was distributed with this source code.
 */

namespace N98\Magento\Command\Cache;

use Magento\Framework\Event\ManagerInterface as EventManagerInterface;
use Magento\Framework\ObjectManagerInterface;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Runs a cache command against the test Magento installation and records the events the command
 * dispatches itself. The cache types are cleaned for real; only the command's event manager is replaced.
 */
trait RecordsDispatchedEventsTrait
{
    /**
     * Events that make Magento flush the whole full page cache: the built-in cache through
     * Magento\PageCache\Observer\FlushAllCache and Varnish (PURGE ".*") through
     * Magento\CacheInvalidate\Observer\FlushAllCacheObserver.
     *
     * @var string[]
     */
    private $fullPageCacheFlushEvents = [
        'adminhtml_cache_flush_all',
        'adminhtml_cache_flush_system',
        'adminhtml_cache_refresh_type',
    ];

    /**
     * @param string $commandClass
     * @param string[] $types
     * @return string[] names of the events the command dispatched, in order
     */
    private function runAndRecordDispatchedEvents($commandClass, array $types)
    {
        $application = $this->getApplication();

        $eventManager = new class() implements EventManagerInterface {
            public $eventNames = [];

            public function dispatch($eventName, array $data = [])
            {
                $this->eventNames[] = $eventName;
            }
        };

        $objectManager = new class($application->getObjectManager(), $eventManager) implements ObjectManagerInterface {
            private $objectManager;
            private $eventManager;

            public function __construct(ObjectManagerInterface $objectManager, EventManagerInterface $eventManager)
            {
                $this->objectManager = $objectManager;
                $this->eventManager = $eventManager;
            }

            public function create($type, array $arguments = [])
            {
                return $this->objectManager->create($type, $arguments);
            }

            public function get($type)
            {
                if (ltrim($type, '\\') === EventManagerInterface::class) {
                    return $this->eventManager;
                }

                return $this->objectManager->get($type);
            }

            public function configure(array $configuration)
            {
                $this->objectManager->configure($configuration);
            }
        };

        $command = $this->getMockBuilder($commandClass)
            ->onlyMethods(['getObjectManager'])
            ->getMock();
        $command->method('getObjectManager')->willReturn($objectManager);
        $command->setApplication($application);

        $commandTester = new CommandTester($command);
        $commandTester->execute(['type' => $types]);
        $this->assertSame(0, $commandTester->getStatusCode(), $commandTester->getDisplay());

        return $eventManager->eventNames;
    }

    /**
     * @param string[] $dispatchedEvents
     * @param string $message
     */
    private function assertNoFullPageCacheFlush(array $dispatchedEvents, $message = '')
    {
        $this->assertSame(
            [],
            array_values(array_intersect($dispatchedEvents, $this->fullPageCacheFlushEvents)),
            $message
        );
    }
}
