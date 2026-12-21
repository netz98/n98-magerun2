<?php
/**
 * This file is part of the n98-magerun2 project.
 *
 * For the full copyright and license information, please view the MIT-LICENSE.txt
 * file that was distributed with this source code.
 */

namespace N98\Magento\Command\Github;

use N98\Magento\Command\AbstractMagentoCommand;
use N98\Magento\Command\Github\PatchFileContent\Creator as PatchFileContentCreator;
use N98\Magento\Command\Github\PatchFileContent\PackageSplitter;
use N98\Magento\Command\Github\PatchFileContent\TestFileFilter;
use N98\Util\OperatingSystem;
use RuntimeException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Process\Process;
use WpOrg\Requests\Requests;
use WpOrg\Requests\Response;

class PullRequestCommand extends AbstractMagentoCommand
{
    private const MAX_DIFF_RETRIES = 3;

    private const MONOREPOSITORIES = ['magento/magento2', 'mage-os/mageos-magento2'];

    private const PACKAGE_NAME_PATTERN = '#^[a-z0-9]([_.-]?[a-z0-9]+)*/[a-z0-9](([_.]|-{1,2})?[a-z0-9]+)*$#';

    private string $repository = '';

    protected function configure()
    {
        $this->setName('github:pr')
            ->addArgument(
                'number',
                InputArgument::REQUIRED,
                'Pull Request Number'
            )
            ->addOption('repository', 'r', InputOption::VALUE_OPTIONAL, 'Repository to fetch from', 'magento/magento2')
            ->addOption('mage-os', null, InputOption::VALUE_NONE, 'Shortcut option to use the mage-os/mageos-magento2 repository.')
            ->addOption('patch', 'd', InputOption::VALUE_NONE, 'Download patch and prepare it for applying')
            ->addOption('apply', 'a', InputOption::VALUE_NONE, 'Apply patch to current working directory')
            ->addOption(
                'composer',
                null,
                InputOption::VALUE_NONE,
                'Write one patch per Composer package and register them in composer.json for cweagans/composer-patches'
            )
            ->addOption('patch-dir', null, InputOption::VALUE_REQUIRED, 'Directory for the patch files written by --composer', 'patches')
            ->addOption(
                'package',
                null,
                InputOption::VALUE_REQUIRED,
                'Composer package that --composer patches for a repository outside the Magento monorepo [default: name in the repository\'s composer.json]'
            )
            ->addOption('skip-tests', null, InputOption::VALUE_NONE, 'Remove test files (Test/ and dev/tests/ directories) from the patch')
            ->addOption('diff', null, InputOption::VALUE_NONE, 'Raw diff download')
            ->addOption('json', null, InputOption::VALUE_NONE, 'Show pull request data as json')
            ->addOption(
                'github-token',
                null,
                InputOption::VALUE_OPTIONAL,
                'Github API token to avoid rate limits (can also be set via ENV variable GITHUB_TOKEN)'
            )
            ->setDescription('Download patch from github merge request <comment>(experimental)</comment>');
    }

    protected function execute(InputInterface $input, OutputInterface $output)
    {
        $this->repository = $input->getOption('repository');
        if ($input->getOption('mage-os')) {
            $this->repository = 'mage-os/mageos-magento2';
        }

        $pullRequestDataResponse = $this->getPullRequestInfoByApi($input, $output);

        if ($input->getOption('json')) {
            $output->writeln($pullRequestDataResponse->body);

            return Command::SUCCESS;
        }

        $prData = $pullRequestDataResponse->decode_body(true);

        if (!isset($prData['id'])) {
            $output->writeln('<error>Could not fetch pull request data</error>');

            return Command::FAILURE;
        }

        $table = PullRequestInfoTable::create($output, $prData);

        /**
         * Show only diff
         */
        if ($input->getOption('diff')) {
            $output->write($this->fetchDiffContent($prData['diff_url'], $input));

            return Command::SUCCESS;
        }

        // Show infos as fallback
        $table->render();

        $replaceVendor = $input->getOption('mage-os') ? 'mage-os' : 'magento';

        if ($input->getOption('composer')) {
            if ($input->getOption('apply')) {
                $output->writeln('<error>--composer cannot be combined with --apply; run composer install to apply the patches</error>');

                return Command::FAILURE;
            }

            return $this->composerPatches($prData, $replaceVendor, $output, $input);
        }

        if ($input->getOption('patch')) {
            $patchFilename = $this->patchFile($prData, $replaceVendor, $output, $input);

            if ($input->getOption('apply')) {
                $this->applyPatch($output, $patchFilename);
            }
        }

        if (!$input->getOption('patch') && !$input->getOption('diff')) {
            $output->writeln('Use <comment>--patch</comment> to download the patch as ready to apply patch file');
            $output->writeln('Use <comment>--patch --apply</comment> to download the patch and directly apply it');
            $output->writeln('Use <comment>--composer</comment> to write one patch per Composer package and register them in composer.json');
            $output->writeln('Use <comment>--diff</comment> to see the raw diff');
        }

        return Command::SUCCESS;
    }

    /**
     * @param string $diffUrl
     * @param InputInterface $input
     * @return string
     */
    protected function fetchDiffContent(string $diffUrl, InputInterface $input): string
    {
        $headers = $this->getGithubApiHeaders($input);
        for ($attempt = 0; ; $attempt++) {
            $delay = 2 ** $attempt;
            try {
                $response = $this->requestDiff($diffUrl, $headers);
                $status = $response->status_code;
                if ($status === 200) {
                    // GitHub can return an error page instead of the requested diff.
                    if (preg_match('~\Adiff --git "?a/[^\r\n]+ "?b/[^\r\n]+\r?\n[^\r\n]+~', $response->body)) {
                        return $response->body;
                    }
                    $error = new RuntimeException('GitHub returned an empty or invalid pull request diff (HTTP 200).');
                } else {
                    $error = new RuntimeException(sprintf('Could not download GitHub pull request diff (HTTP %d).', $status));
                    if (!in_array($status, [408, 429, 500, 502, 503, 504], true)) {
                        throw $error;
                    }
                    $delay = max($delay, $this->retryAfterSeconds($response));
                }
            } catch (\WpOrg\Requests\Exception $e) {
                $error = new RuntimeException('Network error downloading GitHub pull request diff.', 0, $e);
            }

            if ($attempt >= self::MAX_DIFF_RETRIES || $delay > 10) {
                throw $error;
            }
            $this->waitForDiffRetry($delay);
        }
    }

    private function retryAfterSeconds(Response $response): int
    {
        $value = $response->headers['Retry-After'] ?? null;
        if ($value === null) {
            return 0;
        }

        return is_numeric($value) ? (int) $value : max(0, strtotime($value) - time());
    }

    protected function requestDiff(string $url, array $headers): Response
    {
        return Requests::get($url, $headers, ['verify' => true]);
    }

    protected function waitForDiffRetry(int $seconds): void
    {
        sleep($seconds);
    }

    /**
     * @param array $prData
     * @param string $replaceVendor
     * @param OutputInterface $output
     * @param InputInterface $input
     * @return string Patch file name
     */
    protected function patchFile(array $prData, string $replaceVendor, OutputInterface $output, InputInterface $input): string
    {
        $diffContent = $this->fetchFilteredDiffContent($prData['diff_url'], $input, $output);

        $patchFileContent = PatchFileContentCreator::create($diffContent, $replaceVendor);

        $filename = sprintf(
            'PR-%d-%s.patch',
            $prData['number'],
            str_replace('/', '-', $prData['base']['repo']['full_name'])
        );

        chdir(OperatingSystem::getCwd());
        if (file_put_contents($filename, $patchFileContent) === false) {
            throw new RuntimeException('Could not write patch file');
        }

        $output->writeln(sprintf('<info>Patch file created:</info> <comment>%s</comment>', $filename));

        return $filename;
    }

    protected function composerPatches(array $prData, string $replaceVendor, OutputInterface $output, InputInterface $input): int
    {
        $projectDir = OperatingSystem::getCwd();
        $composerJsonPath = $projectDir . '/composer.json';
        if (!is_file($composerJsonPath)) {
            $output->writeln(sprintf('<error>No composer.json found in %s</error>', $projectDir));

            return Command::FAILURE;
        }

        $package = $this->resolveRepositoryPackage($prData, $input);
        $diffContent = $this->fetchFilteredDiffContent($prData['diff_url'], $input, $output);

        if ($package !== null) {
            // A module repository is the package itself, so its paths are already relative to the package root.
            $packagePatches = [$package => $diffContent];
        } else {
            $splitter = new PackageSplitter();
            $packagePatches = $splitter->split($diffContent, $replaceVendor);
            foreach ($splitter->getSkippedFiles() as $skippedFile) {
                $output->writeln(sprintf('<comment>Skipped file outside a Composer package:</comment> %s', $skippedFile));
            }
        }

        if ($packagePatches === []) {
            $output->writeln('<error>The pull request changes no file inside a Composer package</error>');

            return Command::FAILURE;
        }

        $patchDir = rtrim((string) $input->getOption('patch-dir'), '/');
        if (!is_dir($projectDir . '/' . $patchDir) && !mkdir($projectDir . '/' . $patchDir, 0777, true)) {
            throw new RuntimeException(sprintf('Could not create directory %s', $patchDir));
        }

        $description = sprintf('%s#%d: %s', $prData['base']['repo']['full_name'], $prData['number'], $prData['title']);
        $config = [];
        foreach ($packagePatches as $package => $patchContent) {
            $patchPath = sprintf('%s/PR-%d-%s.patch', $patchDir, $prData['number'], str_replace('/', '-', $package));
            if (file_put_contents($projectDir . '/' . $patchPath, $patchContent) === false) {
                throw new RuntimeException(sprintf('Could not write patch file %s', $patchPath));
            }
            $output->writeln(sprintf('<info>Patch file created:</info> <comment>%s</comment> (%s)', $patchPath, $package));
            $config[$package] = [$description => $patchPath];
        }

        $composerPatchesConfig = new ComposerPatchesConfig($composerJsonPath);
        $configFile = $composerPatchesConfig->addPatches($config);
        $output->writeln(sprintf('<info>Patches registered in</info> <comment>%s</comment>', basename($configFile)));

        if (!$composerPatchesConfig->hasComposerPatchesPlugin()) {
            $output->writeln('<warning>cweagans/composer-patches is not required in composer.json. Run: composer require cweagans/composer-patches</warning>');
        }

        $output->writeln('Run <comment>composer install</comment> to apply the patches.');

        return Command::SUCCESS;
    }

    /**
     * Downloads the pull request diff and removes test files when --skip-tests is set.
     *
     * @param string $diffUrl
     * @param InputInterface $input
     * @param OutputInterface $output
     * @return string
     */
    private function fetchFilteredDiffContent(string $diffUrl, InputInterface $input, OutputInterface $output): string
    {
        $diffContent = $this->fetchDiffContent($diffUrl, $input);
        if (!$input->getOption('skip-tests')) {
            return $diffContent;
        }

        $testFileFilter = new TestFileFilter();
        $diffContent = $testFileFilter->filter($diffContent);
        foreach ($testFileFilter->getSkippedFiles() as $skippedFile) {
            $output->writeln(sprintf('<comment>Skipped test file:</comment> %s', $skippedFile));
        }

        return $diffContent;
    }

    /**
     * Finds the Composer package a pull request outside the Magento monorepo belongs to.
     *
     * @param array $prData
     * @param InputInterface $input
     * @return string|null package name, or null when the diff must be split per Magento package
     */
    private function resolveRepositoryPackage(array $prData, InputInterface $input): ?string
    {
        $package = $input->getOption('package');
        if ($package !== null) {
            if (!preg_match(self::PACKAGE_NAME_PATTERN, $package)) {
                throw new RuntimeException(sprintf('"%s" is not a valid Composer package name', $package));
            }

            return $package;
        }

        $repository = $prData['base']['repo']['full_name'];
        if (in_array(strtolower($repository), self::MONOREPOSITORIES, true)) {
            return null;
        }

        $url = sprintf('https://api.github.com/repos/%s/contents/composer.json?ref=%s', $repository, $prData['base']['sha']);
        $headers = $this->getGithubApiHeaders($input) + ['Accept' => 'application/vnd.github.raw+json'];
        $response = $this->requestComposerJson($url, $headers);
        $name = $response->status_code === 200 ? (json_decode($response->body, true)['name'] ?? null) : null;

        if (!is_string($name) || !preg_match(self::PACKAGE_NAME_PATTERN, $name)) {
            throw new RuntimeException(
                sprintf('Could not read the Composer package name from composer.json in %s. Set it with --package.', $repository)
            );
        }

        // Forks of the Magento and Mage-OS monorepos keep the monorepo layout.
        return str_ends_with($name, '/magento2ce') ? null : $name;
    }

    protected function requestComposerJson(string $url, array $headers): Response
    {
        return Requests::get($url, $headers, ['verify' => true]);
    }

    protected function getPullRequestInfoByApi(InputInterface $input, OutputInterface $output, int $maxRetries = 5, int $baseDelaySeconds = 2): Response
    {
        $headers = $this->getGithubApiHeaders($input);
        $url = sprintf(
            'https://api.github.com/repos/%s/pulls/%d',
            $this->repository,
            $input->getArgument('number')
        );
        $retryCount = 0;

        while (true) {
            try {
                $response = Requests::get($url, $headers, ['verify' => true]);

                if ($response->status_code >= 200 && $response->status_code < 300) {
                    return $response;
                }

                if ($response->status_code === 403 && isset($response->headers['X-RateLimit-Remaining']) && $response->headers['X-RateLimit-Remaining'] === '0') {
                    $retryCount++;
                    if ($retryCount > $maxRetries) {
                        throw new RuntimeException(
                            sprintf('GitHub API rate limit exceeded (403) after %d retries. Last response: %s', $maxRetries, $response->body)
                        );
                    }
                    $resetTimestamp = $response->headers['X-RateLimit-Reset'] ?? time() + $baseDelaySeconds * (2 ** ($retryCount - 1));
                    $waitTime = (int) ($resetTimestamp - time());
                    if ($waitTime < 1) {
                        $waitTime = $baseDelaySeconds * (2 ** ($retryCount - 1));
                    }
                    $output->writeln(
                        sprintf('<warning>GitHub API rate limit hit (403). Waiting for %d seconds before retrying...</warning>', $waitTime)
                    );
                    sleep($waitTime);
                    continue;
                }

                if ($response->status_code === 429) {
                    $retryCount++;
                    if ($retryCount > $maxRetries) {
                        throw new RuntimeException(
                            sprintf('GitHub API secondary rate limit exceeded (429) after %d retries. Last response: %s', $maxRetries, $response->body)
                        );
                    }
                    $retryAfter = $response->headers['Retry-After'] ?? $baseDelaySeconds * (2 ** ($retryCount - 1));
                    $output->writeln(
                        sprintf('<warning>GitHub API secondary rate limit hit (429). Retrying in %d seconds...</warning>', $retryAfter)
                    );
                    sleep((int) $retryAfter);
                    continue;
                }

                // Other errors, don't retry immediately
                throw new RuntimeException(
                    sprintf('Error fetching pull request info. Status code: %d, Response: %s', $response->status_code, $response->body)
                );

            } catch (\WpOrg\Requests\Exception $e) {
                $retryCount++;
                if ($retryCount > $maxRetries) {
                    throw new RuntimeException(
                        sprintf('Network error during GitHub API request after %d retries: %s', $maxRetries, $e->getMessage())
                    );
                }
                $waitTime = $baseDelaySeconds * (2 ** ($retryCount - 1));
                $output->writeln(
                    sprintf('<warning>Network error during GitHub API request. Retrying in %d seconds...</warning>', $waitTime)
                );
                sleep($waitTime);
            }
        }
    }

    /**
     * @param InputInterface $input
     * @return array
     */
    private function getGithubApiHeaders(InputInterface $input): array
    {
        $headers = [];
        $token = $input->getOption('github-token') ?: getenv('GITHUB_TOKEN');
        if ($token) {
            $headers['Authorization'] = 'token ' . $token;
        }
        return $headers;
    }

    /**
     * @param \Symfony\Component\Console\Output\OutputInterface $output
     * @param string $patchFilename
     * @return void
     */
    protected function applyPatch(OutputInterface $output, string $patchFilename): void
    {
        $output->writeln('<info>Applying patch...</info>');

        $process = new Process(['patch', '-p1']);
        $process->setInput(file_get_contents($patchFilename));
        $process->setTimeout(3600);
        $process->setWorkingDirectory(OperatingSystem::getCwd());
        $process->start();
        $process->wait(function ($type, $buffer) use ($output) {
            $output->write('<info>patch > </info><comment>' . $buffer . '</comment>', false);
        });
    }
}
