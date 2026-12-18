<?php
/**
 * This file is part of the n98-magerun2 project.
 *
 * For the full copyright and license information, please view the MIT-LICENSE.txt
 * file that was distributed with this source code.
 */

namespace N98\Magento\Command\Developer\Module\Observer;

use Exception;
use function Laravel\Prompts\select;
use Magento\Framework\Event\Config\Reader;
use N98\Magento\Command\AbstractMagentoCommand;
use N98\Util\Console\Interaction;
use Symfony\Component\Console\Exception\InvalidArgumentException;
use Symfony\Component\Console\Helper\TableSeparator;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Class ListCommand
 * @package N98\Magento\Command\Developer\Module\Observer
 */
class ListCommand extends AbstractMagentoCommand
{
    const SORT_WARNING_MESSAGE = '<warning>Sorting observers is a bad idea, call-order is important.</warning>';

    protected $areas = [
        'global',
        'adminhtml',
        'frontend',
        'crontab',
        'webapi_rest',
        'webapi_soap',
        'graphql',
        'doc',

        // 'admin' has been declared deprecated since 5448233
        // https://github.com/magento/magento2/commit/5448233#diff-5bc6336cfbfd5aeb18404416f508b6c4
        'admin',
    ];

    protected function configure()
    {
        $this
            ->setName('dev:module:observer:list')
            ->setDescription('Lists all registered observers')
            ->addArgument(
                'event',
                InputArgument::OPTIONAL,
                'Filter observers for specific event.'
            )
            ->addArgument(
                'area',
                InputArgument::OPTIONAL,
                'Filter observers in specific area. One of [' . implode(',', $this->areas) . ']'
            )
            ->addFormatOption()
            ->addOption(
                'sort',
                null,
                InputOption::VALUE_NONE,
                'Sort output ascending by event name'
            );
    }

    /**
     * {@inheritdoc}
     * @throws Exception
     */
    protected function execute(InputInterface $input, OutputInterface $output)
    {
        $area = $input->getArgument('area');
        $eventFilter = $input->getArgument('event');

        if (!in_array($area, $this->areas, true)) {
            if (!Interaction::isPromptable($input, $output)) {
                throw new InvalidArgumentException('Pass an area: ' . implode(', ', $this->areas) . '.');
            }

            $area = select('Please select an area:', array_combine($this->areas, $this->areas));
        }

        $this->detectMagento($output);
        $this->initMagento();

        if ($input->getOption('format') === null) {
            $sectionHeader = 'Observers in [' . $area . '] area';

            if ($eventFilter !== null) {
                $sectionHeader .= ' registered for [' . $eventFilter . '] event';
            }

            $this->writeSection($output, $sectionHeader);
        }

        $reader = $this->getObjectManager()->get(Reader::class);
        $observerConfig = $reader->read('global');
        if ($area !== 'global') {
            $observerConfig = array_replace_recursive($observerConfig, $reader->read($area));
        }

        if (true === $input->getOption('sort')) {
            /**
             * n98-magerun comment:
             *  sorting for Observers is a bad idea because the order in which observers will be called is important.
             */
            if ($input->getOption('format') === null) {
                $output->writeln(self::SORT_WARNING_MESSAGE);
            }

            ksort($observerConfig);
        }

        $table = [];
        $isFirstEvent = true;
        $format = $input->getOption('format');

        foreach ($observerConfig as $eventName => $observers) {
            if ($eventFilter !== null && $eventName !== $eventFilter) {
                continue;
            }

            if (!$isFirstEvent && $format === null) {
                $table[] = new TableSeparator();
            }

            $isFirstEvent = false;

            foreach ($observers as $observerName => $observerData) {
                $disabled = !empty($observerData['disabled']);
                if (!isset($observerData['instance']) && !$disabled) {
                    continue;
                }

                $table[] = [
                    $eventName,
                    $observerName,
                    $observerData['instance'] ?? '',
                    $disabled ? 'Yes' : 'No',
                ];
            }
        }

        $this->getHelper('table')
             ->setHeaders(['Event', 'Observer name', 'Fires', 'Disabled'])
            ->setRows($table)
            ->renderByFormat($output, $table, $format);

        return 0;
    }
}
