<?php
/**
 * This file is part of the n98-magerun2 project.
 *
 * For the full copyright and license information, please view the MIT-LICENSE.txt
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace N98\Magento\Command\Github;

use PHPUnit\Framework\TestCase;
use RuntimeException;

class ComposerPatchesConfigTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/n98-composer-patches-' . bin2hex(random_bytes(4));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir . '/*'));
        rmdir($this->dir);
    }

    public function testAddPatchesToComposerJson(): void
    {
        $this->writeJson('composer.json', '{"name":"acme/shop","require":{"cweagans/composer-patches":"^1.7"},"autoload":{}}');
        $config = new ComposerPatchesConfig($this->dir . '/composer.json');

        $target = $config->addPatches([
            'magento/module-quote' => ['magento/magento2#1: Fix' => 'patches/PR-1-magento-module-quote.patch'],
        ]);

        $this->assertSame($this->dir . '/composer.json', $target);
        $this->assertSame(
            <<<'JSON'
{
    "name": "acme/shop",
    "require": {
        "cweagans/composer-patches": "^1.7"
    },
    "autoload": {},
    "extra": {
        "patches": {
            "magento/module-quote": {
                "magento/magento2#1: Fix": "patches/PR-1-magento-module-quote.patch"
            }
        }
    }
}

JSON,
            file_get_contents($target)
        );
        $this->assertTrue($config->hasComposerPatchesPlugin());
    }

    public function testAddPatchesKeepsExistingPatches(): void
    {
        $this->writeJson('composer.json', '{"extra":{"patches":{"magento/module-quote":{"Existing":"patches/existing.patch"}}}}');

        (new ComposerPatchesConfig($this->dir . '/composer.json'))->addPatches([
            'magento/module-quote' => ['New' => 'patches/new.patch'],
            'magento/framework' => ['New' => 'patches/framework.patch'],
        ]);

        $patches = json_decode(file_get_contents($this->dir . '/composer.json'), true)['extra']['patches'];
        $this->assertSame(
            [
                'magento/module-quote' => ['Existing' => 'patches/existing.patch', 'New' => 'patches/new.patch'],
                'magento/framework' => ['New' => 'patches/framework.patch'],
            ],
            $patches
        );
    }

    public function testAddPatchesToTheExpandedFormat(): void
    {
        $this->writeJson(
            'composer.json',
            '{"extra":{"patches":{"magento/module-quote":[{"description":"Existing","url":"patches/existing.patch"}]}}}'
        );
        $config = new ComposerPatchesConfig($this->dir . '/composer.json');

        $config->addPatches(['magento/module-quote' => ['New' => 'patches/new.patch']]);
        $config->addPatches(['magento/module-quote' => ['New' => 'patches/new.patch']]);

        $patches = json_decode(file_get_contents($this->dir . '/composer.json'), true)['extra']['patches'];
        $this->assertSame(
            [
                ['description' => 'Existing', 'url' => 'patches/existing.patch'],
                ['description' => 'New', 'url' => 'patches/new.patch'],
            ],
            $patches['magento/module-quote']
        );
    }

    /**
     * @dataProvider patchesFileProvider
     */
    public function testAddPatchesToThePatchesFile(string $composerJson): void
    {
        $this->writeJson('composer.json', $composerJson);
        $this->writeJson('patches.json', '{"patches":{"magento/framework":{"Existing":"patches/existing.patch"}}}');

        $target = (new ComposerPatchesConfig($this->dir . '/composer.json'))->addPatches([
            'magento/module-quote' => ['New' => 'patches/new.patch'],
        ]);

        $this->assertSame($this->dir . '/patches.json', $target);
        $this->assertSame($composerJson, file_get_contents($this->dir . '/composer.json'));
        $this->assertSame(
            [
                'magento/framework' => ['Existing' => 'patches/existing.patch'],
                'magento/module-quote' => ['New' => 'patches/new.patch'],
            ],
            json_decode(file_get_contents($target), true)['patches']
        );
    }

    public static function patchesFileProvider(): array
    {
        return [
            'composer-patches 1' => ['{"extra":{"patches-file":"patches.json"}}'],
            'composer-patches 2' => ['{"extra":{"composer-patches":{"patches-file":"patches.json"}}}'],
        ];
    }

    public function testHasComposerPatchesPluginInRequireDev(): void
    {
        $this->writeJson('composer.json', '{"require-dev":{"cweagans/composer-patches":"^2.0"}}');

        $this->assertTrue((new ComposerPatchesConfig($this->dir . '/composer.json'))->hasComposerPatchesPlugin());
    }

    public function testHasComposerPatchesPluginMissing(): void
    {
        $this->writeJson('composer.json', '{"require":{"magento/product-community-edition":"2.4.8"}}');

        $this->assertFalse((new ComposerPatchesConfig($this->dir . '/composer.json'))->hasComposerPatchesPlugin());
    }

    public function testInvalidComposerJson(): void
    {
        $this->writeJson('composer.json', 'not json');

        $this->expectException(RuntimeException::class);
        (new ComposerPatchesConfig($this->dir . '/composer.json'))->addPatches(['magento/framework' => ['A' => 'a.patch']]);
    }

    private function writeJson(string $file, string $content): void
    {
        file_put_contents($this->dir . '/' . $file, $content);
    }
}
