<?php
/**
 * This file is part of the n98-magerun2 project.
 *
 * For the full copyright and license information, please view the MIT-LICENSE.txt
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace N98\Util;

use org\bovigo\vfs\vfsStream;
use PHPUnit\Framework\TestCase;

class ProjectComposerTest extends TestCase
{
    /**
     * @var \N98\Util\ProjectComposer
     */
    private $sut;

    protected function setUp(): void
    {
        $this->sut = new ProjectComposer(__DIR__ . '/_files/sample-project/composer');
    }

    /**
     * @test
     */
    public function isLockFile()
    {
        $this->assertTrue($this->sut->isLockFile());
    }

    /**
     * @test
     */
    public function isComposerJsonFile()
    {
        $this->assertTrue($this->sut->isComposerJsonFile());
    }

    /**
     * @test
     * @throws \JsonException
     */
    public function itShouldReturnAPackageList()
    {
        $returnedPackages = $this->sut->getComposerLockPackages();

        $this->assertCount(44, $returnedPackages);
    }

    /**
     * @test
     */
    public function itShouldReturnEmptyArrayIfLockFileIsMalformed()
    {
        $projectComposer = new ProjectComposer(__DIR__ . '/_files/malformed-project');
        $returnedPackages = $projectComposer->getComposerLockPackages();

        $this->assertIsArray($returnedPackages);
        $this->assertEmpty($returnedPackages);
    }

    /**
     * @test
     */
    public function itShouldReturnEmptyArrayIfLockFileDoesNotExist()
    {
        vfsStream::setup('root');
        $projectComposer = new ProjectComposer(vfsStream::url('root'));
        $returnedPackages = $projectComposer->getComposerLockPackages();

        $this->assertIsArray($returnedPackages);
        $this->assertEmpty($returnedPackages);
    }

    /**
     * @test
     */
    public function itShouldReturnEmptyArrayIfLockFileContainsInvalidJson()
    {
        vfsStream::setup('root', null, ['composer.lock' => '{invalid}']);
        $projectComposer = new ProjectComposer(vfsStream::url('root'));
        $returnedPackages = $projectComposer->getComposerLockPackages();

        $this->assertIsArray($returnedPackages);
        $this->assertEmpty($returnedPackages);
    }

    /**
     * @test
     */
    public function itShouldTreatReplacedPackagesAsInstalled()
    {
        $packages = [
            'mage-os/module-inventory' => [
                'name' => 'mage-os/module-inventory',
                'replace' => ['magento/module-inventory' => '1.2.7'],
            ],
            'mage-os/magento-coding-standard' => [
                'name' => 'mage-os/magento-coding-standard',
                'replace' => ['magento/magento-coding-standard' => '41'],
            ],
            'magento/framework' => [
                'name' => 'magento/framework',
            ],
        ];

        $this->assertSame(
            [
                'mage-os/module-inventory' => 'mage-os/module-inventory',
                'mage-os/magento-coding-standard' => 'mage-os/magento-coding-standard',
                'magento/framework' => 'magento/framework',
                'magento/module-inventory' => 'mage-os/module-inventory',
                'magento/magento-coding-standard' => 'mage-os/magento-coding-standard',
            ],
            ProjectComposer::getInstalledPackageNames($packages)
        );
    }

    /**
     * @test
     */
    public function itShouldPreferAnInstalledPackageOverAReplacement()
    {
        $packages = [
            'vendor/fork' => [
                'name' => 'vendor/fork',
                'replace' => ['vendor/original' => '*'],
            ],
            'vendor/original' => [
                'name' => 'vendor/original',
            ],
        ];

        $names = ProjectComposer::getInstalledPackageNames($packages);

        $this->assertSame('vendor/original', $names['vendor/original']);
    }

    /**
     * @test
     */
    public function itShouldReturnInstalledPackageNamesFromTheLockFile()
    {
        $lock = [
            'packages' => [
                [
                    'name' => 'mage-os/composer-root-update-plugin',
                    'replace' => ['magento/composer-root-update-plugin' => '2.0.6'],
                ],
            ],
            'packages-dev' => [
                [
                    'name' => 'mage-os/magento2-functional-testing-framework',
                    'replace' => ['magento/magento2-functional-testing-framework' => '6.0.1'],
                ],
            ],
        ];
        vfsStream::setup('root', null, ['composer.lock' => json_encode($lock)]);
        $projectComposer = new ProjectComposer(vfsStream::url('root'));

        $names = ProjectComposer::getInstalledPackageNames($projectComposer->getComposerLockPackages());

        $this->assertArrayHasKey('magento/composer-root-update-plugin', $names);
        $this->assertArrayHasKey('magento/magento2-functional-testing-framework', $names);
        $this->assertArrayNotHasKey('magento/module-inventory', $names);
    }

    /**
     * @test
     */
    public function itShouldHandleMissingPackagesKeys()
    {
        vfsStream::setup('root', null, ['composer.lock' => '{}']);
        $projectComposer = new ProjectComposer(vfsStream::url('root'));
        $returnedPackages = $projectComposer->getComposerLockPackages();

        $this->assertIsArray($returnedPackages);
        $this->assertEmpty($returnedPackages);
    }
}
