<?php
/**
 * This file is part of the n98-magerun2 project.
 *
 * For the full copyright and license information, please view the MIT-LICENSE.txt
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace N98\Magento\Command\Github;

use RuntimeException;
use stdClass;

/**
 * Registers patches in the format of cweagans/composer-patches: in "extra.patches"
 * of composer.json, or in the patches file configured by "extra.patches-file"
 * (version 1) or "extra.composer-patches.patches-file" (version 2).
 */
class ComposerPatchesConfig
{
    private string $composerJsonPath;

    public function __construct(string $composerJsonPath)
    {
        $this->composerJsonPath = $composerJsonPath;
    }

    public function hasComposerPatchesPlugin(): bool
    {
        $composerJson = $this->read($this->composerJsonPath);

        return isset($composerJson->require->{'cweagans/composer-patches'})
            || isset($composerJson->{'require-dev'}->{'cweagans/composer-patches'});
    }

    /**
     * @param array<string, array<string, string>> $patches patch path by description, by package name
     * @return string the file the patches were written to
     */
    public function addPatches(array $patches): string
    {
        $composerJson = $this->read($this->composerJsonPath);
        $patchesFile = $composerJson->extra->{'patches-file'}
            ?? $composerJson->extra->{'composer-patches'}->{'patches-file'}
            ?? null;

        if (is_string($patchesFile) && $patchesFile !== '') {
            $targetPath = dirname($this->composerJsonPath) . '/' . $patchesFile;
            $target = is_file($targetPath) ? $this->read($targetPath) : new stdClass();
            $target->patches = $this->merge($target->patches ?? new stdClass(), $patches);
        } else {
            $targetPath = $this->composerJsonPath;
            $target = $composerJson;
            if (!isset($target->extra) || !$target->extra instanceof stdClass) {
                $target->extra = new stdClass();
            }
            $target->extra->patches = $this->merge($target->extra->patches ?? new stdClass(), $patches);
        }

        $json = json_encode($target, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($json === false || file_put_contents($targetPath, $json . "\n") === false) {
            throw new RuntimeException(sprintf('Could not write %s', $targetPath));
        }

        return $targetPath;
    }

    /**
     * @param array<string, array<string, string>> $patches
     */
    private function merge(mixed $existing, array $patches): stdClass
    {
        if ($existing === []) {
            $existing = new stdClass();
        }
        if (!$existing instanceof stdClass) {
            throw new RuntimeException('"patches" must be a JSON object keyed by package name');
        }

        foreach ($patches as $package => $packagePatches) {
            $current = $existing->{$package} ?? new stdClass();
            foreach ($packagePatches as $description => $path) {
                $current = $this->addPatch($current, $package, $description, $path);
            }
            $existing->{$package} = $current;
        }

        return $existing;
    }

    /**
     * Supports both the compact form {"description": "path"} and the
     * expanded form [{"description": "...", "url": "..."}] of composer-patches 2.
     */
    private function addPatch(mixed $current, string $package, string $description, string $path): stdClass|array
    {
        if ($current instanceof stdClass) {
            $current->{$description} = $path;

            return $current;
        }

        if (is_array($current)) {
            foreach ($current as $patch) {
                if (($patch->url ?? null) === $path) {
                    return $current;
                }
            }
            $current[] = (object) ['description' => $description, 'url' => $path];

            return $current;
        }

        throw new RuntimeException(sprintf('Unsupported patches entry for %s', $package));
    }

    private function read(string $path): stdClass
    {
        $content = @file_get_contents($path);
        if ($content === false) {
            throw new RuntimeException(sprintf('Could not read %s', $path));
        }

        $data = json_decode($content);
        if (!$data instanceof stdClass) {
            throw new RuntimeException(sprintf('%s does not contain a JSON object', $path));
        }

        return $data;
    }
}
