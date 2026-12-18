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
