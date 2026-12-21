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
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use WpOrg\Requests\Exception;
use WpOrg\Requests\Response;

class PullRequestCommandTest extends TestCase
{
    private const DIFF = "diff --git a/src/A.php b/src/A.php\nold mode 100644\nnew mode 100755\n";

    private const MODULE_DIFF = "diff --git a/Service/Handler.php b/Service/Handler.php\nold mode 100644\nnew mode 100755\n";

    private const MODULE_TEST_DIFF = "diff --git a/Test/Unit/HandlerTest.php b/Test/Unit/HandlerTest.php\nold mode 100644\nnew mode 100755\n";

    private const MAGENTO_DIFF = "diff --git a/app/code/Magento/Catalog/Model/A.php b/app/code/Magento/Catalog/Model/A.php\nold mode 100644\nnew mode 100755\n";

    private string $cwd;
    private string $dir;

    protected function setUp(): void
    {
        $this->cwd = getcwd();
        $this->dir = sys_get_temp_dir() . '/n98-pr-' . bin2hex(random_bytes(6));
        mkdir($this->dir);
        chdir($this->dir);
    }

    protected function tearDown(): void
    {
        chdir($this->cwd);
        array_map('unlink', glob($this->dir . '/patches/*') ?: []);
        if (is_dir($this->dir . '/patches')) {
            rmdir($this->dir . '/patches');
        }
        array_map('unlink', glob($this->dir . '/*'));
        rmdir($this->dir);
    }

    public function testRetryThenFilterValidDiff(): void
    {
        $command = new TestPullRequestCommand();
        $limited = $this->response(429);
        $limited->headers['Retry-After'] = '3';
        $command->responses = [
            new Exception('Connection failed', 'test'),
            $limited,
            $this->response(503, 'Service Unavailable'),
            $this->response(200, self::DIFF . "diff --git a/Test/B.php b/Test/B.php\nold mode 100644\nnew mode 100755\n"),
        ];
        $output = new BufferedOutput();
        $filename = $command->writePatch($output);

        self::assertSame([1, 3, 4], $command->delays);
        self::assertSame(self::DIFF, file_get_contents($filename));
        self::assertStringContainsString('Skipped test file: Test/B.php', $output->fetch());
    }

    /**
     * @dataProvider invalidDownloads
     */
    public function testFailedDownloadPreservesExistingPatch(int $status, string $body, array $delays, ?string $retryAfter = null): void
    {
        $filename = 'PR-1-magento-magento2.patch';
        file_put_contents($filename, 'existing patch');
        $command = new TestPullRequestCommand();
        $response = $this->response($status, $body);
        if ($retryAfter !== null) {
            $response->headers['Retry-After'] = $retryAfter;
        }
        $command->responses = array_fill(0, 4, $response);
        $output = new BufferedOutput();
        try {
            $command->writePatch($output);
            self::fail('Expected download failure');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('HTTP ' . $status, $e->getMessage());
        }
        self::assertSame($delays, $command->delays);
        self::assertSame('existing patch', file_get_contents($filename));
        self::assertSame('', $output->fetch());
    }

    public function testComposerPatchForModuleRepositoryUsesItsComposerName(): void
    {
        $command = new TestPullRequestCommand();
        $command->composerJson = $this->response(200, '{"name": "tig/postnl-magento2"}');
        $command->responses = [$this->response(200, self::MODULE_DIFF)];
        $output = new BufferedOutput();

        self::assertSame(0, $command->writeComposerPatches($output, 'postnl/postnl-magento2'));

        self::assertSame(
            ['https://api.github.com/repos/postnl/postnl-magento2/contents/composer.json?ref=abc123'],
            $command->composerJsonUrls
        );
        self::assertSame(self::MODULE_DIFF, file_get_contents('patches/PR-1-tig-postnl-magento2.patch'));
        self::assertSame(
            ['tig/postnl-magento2' => ['postnl/postnl-magento2#1: Fix it' => 'patches/PR-1-tig-postnl-magento2.patch']],
            json_decode(file_get_contents('composer.json'), true)['extra']['patches']
        );
    }

    public function testComposerPatchUsesPackageOptionWithoutLookup(): void
    {
        $command = new TestPullRequestCommand();
        $command->responses = [$this->response(200, self::MODULE_DIFF)];
        $output = new BufferedOutput();

        self::assertSame(0, $command->writeComposerPatches($output, 'postnl/postnl-magento2', ['--package' => 'acme/module-postnl']));

        self::assertSame([], $command->composerJsonUrls);
        self::assertSame(self::MODULE_DIFF, file_get_contents('patches/PR-1-acme-module-postnl.patch'));
    }

    public function testComposerPatchForModuleRepositorySkipsTests(): void
    {
        $command = new TestPullRequestCommand();
        $command->composerJson = $this->response(200, '{"name": "tig/postnl-magento2"}');
        $command->responses = [$this->response(200, self::MODULE_DIFF . self::MODULE_TEST_DIFF)];
        $output = new BufferedOutput();

        $command->writeComposerPatches($output, 'postnl/postnl-magento2', ['--skip-tests' => true]);

        self::assertSame(self::MODULE_DIFF, file_get_contents('patches/PR-1-tig-postnl-magento2.patch'));
        self::assertStringContainsString('Skipped test file: Test/Unit/HandlerTest.php', $output->fetch());
    }

    /**
     * @dataProvider unreadableComposerJson
     */
    public function testComposerPatchFailsWithoutPackageName(int $status, string $body): void
    {
        $command = new TestPullRequestCommand();
        $command->composerJson = $this->response($status, $body);
        $command->responses = [$this->response(200, self::MODULE_DIFF)];

        try {
            $command->writeComposerPatches(new BufferedOutput(), 'acme/module');
            self::fail('Expected a missing package name to fail');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('Set it with --package', $e->getMessage());
        }
        self::assertDirectoryDoesNotExist('patches');
        self::assertCount(1, $command->responses, 'The diff must not be downloaded');
    }

    public static function unreadableComposerJson(): array
    {
        return [
            'no composer.json' => [404, '{"message": "Not Found"}'],
            'no name' => [200, '{"type": "magento2-module"}'],
            'invalid name' => [200, '{"name": "Not A Package"}'],
        ];
    }

    public function testComposerPatchForMagentoForkKeepsSplittingPerPackage(): void
    {
        $command = new TestPullRequestCommand();
        $command->composerJson = $this->response(200, '{"name": "magento/magento2ce"}');
        $command->responses = [$this->response(200, self::MAGENTO_DIFF)];
        $output = new BufferedOutput();

        self::assertSame(0, $command->writeComposerPatches($output, 'acme/magento2'));

        self::assertFileExists('patches/PR-1-magento-module-catalog.patch');
    }

    public function testComposerPatchForMagentoRepositoryNeedsNoLookup(): void
    {
        $command = new TestPullRequestCommand();
        $command->responses = [$this->response(200, self::MAGENTO_DIFF)];
        $output = new BufferedOutput();

        self::assertSame(0, $command->writeComposerPatches($output, 'magento/magento2'));

        self::assertSame([], $command->composerJsonUrls);
        self::assertFileExists('patches/PR-1-magento-module-catalog.patch');
    }

    public static function invalidDownloads(): array
    {
        return [
            'outage' => [503, 'Service Unavailable', [1, 2, 4]],
            'permanent error' => [404, self::DIFF, []],
            'long rate limit' => [429, '', [], '60'],
            'empty' => [200, '', [1, 2, 4]],
            'HTML' => [200, '<html>Unavailable</html>', [1, 2, 4]],
            'header only' => [200, "diff --git a/a b/a\n", [1, 2, 4]],
        ];
    }

    private function response(int $status, string $body = ''): Response
    {
        $response = new Response();
        $response->status_code = $status;
        $response->body = $body;

        return $response;
    }
}

class TestPullRequestCommand extends PullRequestCommand
{
    public array $responses = [];
    public array $delays = [];
    public ?Response $composerJson = null;
    public array $composerJsonUrls = [];

    public function writeComposerPatches(BufferedOutput $output, string $repository, array $options = []): int
    {
        file_put_contents('composer.json', '{}');
        $input = new ArrayInput(['number' => 1] + $options, $this->getDefinition());
        $pr = [
            'number' => 1,
            'title' => 'Fix it',
            'diff_url' => 'https://example.org/1.diff',
            'base' => ['sha' => 'abc123', 'repo' => ['full_name' => $repository]],
        ];

        return $this->composerPatches($pr, 'magento', $output, $input);
    }

    protected function requestComposerJson(string $url, array $headers): Response
    {
        $this->composerJsonUrls[] = $url;

        return $this->composerJson;
    }

    public function writePatch(BufferedOutput $output): string
    {
        $input = new ArrayInput(['number' => 1, '--skip-tests' => true], $this->getDefinition());
        $pr = ['number' => 1, 'diff_url' => 'https://example.org/1.diff', 'base' => ['repo' => ['full_name' => 'magento/magento2']]];

        return $this->patchFile($pr, 'magento', $output, $input);
    }

    protected function requestDiff(string $url, array $headers): Response
    {
        $response = array_shift($this->responses);
        if ($response instanceof Exception) {
            throw $response;
        }

        return $response;
    }

    protected function waitForDiffRetry(int $seconds): void
    {
        $this->delays[] = $seconds;
    }
}
