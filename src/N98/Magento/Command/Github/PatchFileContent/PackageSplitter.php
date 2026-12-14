<?php
/**
 * This file is part of the n98-magerun2 project.
 *
 * For the full copyright and license information, please view the MIT-LICENSE.txt
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace N98\Magento\Command\Github\PatchFileContent;

/**
 * Splits a pull request diff into one patch per Composer package, with paths
 * relative to the package root as cweagans/composer-patches expects them.
 */
class PackageSplitter
{
    private const DIFF_HEADER_PATTERN = '#^diff --git a/(\S+) b/(\S+)#';

    private const PATH_LINE_PATTERN = '#^(--- a/|\+\+\+ b/|rename from |rename to |copy from |copy to )(.+?)(\r?\n)?$#';

    /**
     * @var string[]
     */
    private array $skippedFiles = [];

    /**
     * @return array<string, string> patch content by package name
     */
    public function split(string $diffContent, string $replaceVendor): array
    {
        $this->skippedFiles = [];
        $patches = [];

        foreach ($this->fileBlocks($diffContent) as [$fromPath, $toPath, $lines]) {
            $to = $this->locate($toPath, $replaceVendor);
            $from = $this->locate($fromPath, $replaceVendor);
            if ($to === null || $from === null || $from[0] !== $to[0]) {
                $this->skippedFiles[] = $toPath;
                continue;
            }

            $package = $to[0];
            $patches[$package] = ($patches[$package] ?? '')
                . $this->rewriteBlock($lines, $replaceVendor, $package);
        }

        return $patches;
    }

    /**
     * Files that belong to no Composer package, e.g. dev/tests/ or setup/.
     *
     * @return string[]
     */
    public function getSkippedFiles(): array
    {
        return $this->skippedFiles;
    }

    /**
     * @return array<int, array{0: string, 1: string, 2: string[]}>
     */
    private function fileBlocks(string $diffContent): array
    {
        $blocks = [];
        $current = null;

        foreach (preg_split('/(?<=\n)/', $diffContent) as $line) {
            if (preg_match(self::DIFF_HEADER_PATTERN, $line, $matches)) {
                if ($current !== null) {
                    $blocks[] = $current;
                }
                $current = [$matches[1], $matches[2], [$line]];
                continue;
            }

            if ($current !== null && $line !== '') {
                $current[2][] = $line;
            }
        }

        if ($current !== null) {
            $blocks[] = $current;
        }

        return $blocks;
    }

    /**
     * @return array{0: string, 1: string}|null package name and path inside the package
     */
    private function locate(string $path, string $replaceVendor): ?array
    {
        $vendorPath = Creator::create($path, $replaceVendor);
        if (!preg_match('#^vendor/([^/]+/[^/]+)/(.+)$#', $vendorPath, $matches)) {
            return null;
        }

        return [$matches[1], $matches[2]];
    }

    /**
     * Only header lines are rewritten; hunk content stays untouched.
     *
     * @param string[] $lines
     */
    private function rewriteBlock(array $lines, string $replaceVendor, string $package): string
    {
        $relative = function (string $path) use ($replaceVendor, $package): string {
            $location = $this->locate($path, $replaceVendor);

            return $location !== null && $location[0] === $package ? $location[1] : $path;
        };

        $result = '';
        $inHunk = false;
        foreach ($lines as $index => $line) {
            if ($index === 0) {
                preg_match(self::DIFF_HEADER_PATTERN, $line, $matches);
                $result .= sprintf("diff --git a/%s b/%s\n", $relative($matches[1]), $relative($matches[2]));
                continue;
            }

            if (str_starts_with($line, '@@')) {
                $inHunk = true;
            }

            if (!$inHunk && preg_match(self::PATH_LINE_PATTERN, $line, $matches)) {
                $line = $matches[1] . $relative($matches[2]) . ($matches[3] ?? '');
            }

            $result .= $line;
        }

        return $result;
    }
}
