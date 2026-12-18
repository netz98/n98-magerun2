<?php
/**
 * This file is part of the n98-magerun2 project.
 *
 * For the full copyright and license information, please view the MIT-LICENSE.txt
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace N98\Util;

/**
 * ProjectComposer is a util class to access information of project composer packages
 */
class ProjectComposer
{
    /**
     * @var string
     */
    private $magentoRootFolder;

    /**
     * @param string $magentoRootFolder
     */
    public function __construct(string $magentoRootFolder)
    {
        $this->magentoRootFolder = $magentoRootFolder;
    }

    /**
     * @return bool
     */
    public function isLockFile()
    {
        $composerJson = $this->getComposerLockPath();

        return file_exists($composerJson);
    }

    public function isComposerJsonFile()
    {
        $composerJson = $this->magentoRootFolder . '/composer.json';

        return file_exists($composerJson);
    }

    /**
     * Returns an array with all composer packages
     * @return array
     * @throws \JsonException
     */
    public function getComposerLockPackages()
    {
        $lockFilePath = $this->getComposerLockPath();
        if (!file_exists($lockFilePath)) {
            return [];
        }

        try {
            $composerLockContent = json_decode(
                file_get_contents($lockFilePath),
                true,
                512,
                JSON_THROW_ON_ERROR
            );
        } catch (\JsonException $e) {
            return [];
        }

        $requiredPackages = [];
        $requiredDevPackages = [];

        if (isset($composerLockContent['packages'])) {
            $packageNames = array_column($composerLockContent['packages'], 'name');

            $requiredPackages = array_combine($packageNames, $composerLockContent['packages']);
        }

        if (isset($composerLockContent['packages-dev'])) {
            $packageNames = array_column($composerLockContent['packages-dev'], 'name');

            $requiredDevPackages = array_combine($packageNames, $composerLockContent['packages-dev']);
        }

        return array_merge($requiredPackages, $requiredDevPackages);
    }

    /**
     * Returns the names of the given packages and of the packages they replace.
     *
     * Distributions such as Mage-OS publish Magento packages under their own vendor name and list the
     * original name in "replace", e.g. "mage-os/module-inventory" replaces "magento/module-inventory".
     * Like Composer, treat a replaced package as installed.
     *
     * @param array $packages packages keyed by name, as returned by getComposerLockPackages()
     * @return array<string, string> installed package name => name of the package that provides it
     */
    public static function getInstalledPackageNames(array $packages): array
    {
        $names = [];

        foreach ($packages as $packageName => $package) {
            $names[$packageName] = $packageName;
        }

        foreach ($packages as $packageName => $package) {
            if (!isset($package['replace']) || !is_array($package['replace'])) {
                continue;
            }

            foreach (array_keys($package['replace']) as $replacedName) {
                $names[$replacedName] ??= $packageName;
            }
        }

        return $names;
    }

    /**
     * @return string
     */
    private function getComposerLockPath(): string
    {
        return $this->magentoRootFolder . '/composer.lock';
    }
}
