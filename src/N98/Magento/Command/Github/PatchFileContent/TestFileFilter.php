<?php
/**
 * This file is part of the n98-magerun2 project.
 *
 * For the full copyright and license information, please view the MIT-LICENSE.txt
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace N98\Magento\Command\Github\PatchFileContent;

class TestFileFilter
{
    private const DIFF_HEADER_PATTERN = '#^diff --git a/(\S+) b/(\S+)#';

    private const TEST_PATH_PATTERN = '#(^|/)(Test|dev/tests)/#';

    /**
     * @var string[]
     */
    private array $skippedFiles = [];

    public function filter(string $diffContent): string
    {
        $this->skippedFiles = [];
        $kept = [];
        $keep = true;

        foreach (preg_split('/(?<=\n)/', $diffContent) as $line) {
            if (preg_match(self::DIFF_HEADER_PATTERN, $line, $matches)) {
                $keep = !$this->isTestPath($matches[1]) && !$this->isTestPath($matches[2]);
                if (!$keep) {
                    $this->skippedFiles[] = $matches[2];
                }
            }

            if ($keep) {
                $kept[] = $line;
            }
        }

        return implode('', $kept);
    }

    /**
     * @return string[]
     */
    public function getSkippedFiles(): array
    {
        return $this->skippedFiles;
    }

    public function isTestPath(string $path): bool
    {
        return (bool) preg_match(self::TEST_PATH_PATTERN, $path);
    }
}
