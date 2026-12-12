<?php
/**
 * This file is part of the n98-magerun2 project.
 *
 * For the full copyright and license information, please view the MIT-LICENSE.txt
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace N98\Magento\Command\Github\PatchFileContent;

use PHPUnit\Framework\TestCase;

class TestFileFilterTest extends TestCase
{
    private const DIFF = <<<'DIFF'
diff --git a/app/code/Magento/Quote/Model/QuoteManagement.php b/app/code/Magento/Quote/Model/QuoteManagement.php
index 1111111..2222222 100644
--- a/app/code/Magento/Quote/Model/QuoteManagement.php
+++ b/app/code/Magento/Quote/Model/QuoteManagement.php
@@ -1,3 +1,3 @@
-old line
+new line
 context
diff --git a/app/code/Magento/Quote/Test/Unit/Model/QuoteManagementTest.php b/app/code/Magento/Quote/Test/Unit/Model/QuoteManagementTest.php
index 3333333..4444444 100644
--- a/app/code/Magento/Quote/Test/Unit/Model/QuoteManagementTest.php
+++ b/app/code/Magento/Quote/Test/Unit/Model/QuoteManagementTest.php
@@ -1,2 +1,2 @@
-old test
+new test
diff --git a/dev/tests/integration/testsuite/Magento/Quote/Fixture.php b/dev/tests/integration/testsuite/Magento/Quote/Fixture.php
new file mode 100644
index 0000000..5555555
--- /dev/null
+++ b/dev/tests/integration/testsuite/Magento/Quote/Fixture.php
@@ -0,0 +1 @@
+<?php
diff --git a/lib/internal/Magento/Framework/App/Request/Http.php b/lib/internal/Magento/Framework/App/Request/Http.php
index 6666666..7777777 100644
--- a/lib/internal/Magento/Framework/App/Request/Http.php
+++ b/lib/internal/Magento/Framework/App/Request/Http.php
@@ -1 +1 @@
-a
+b

DIFF;

    public function testFilterRemovesTestFiles(): void
    {
        $filter = new TestFileFilter();

        $result = $filter->filter(self::DIFF);

        $this->assertStringContainsString('b/app/code/Magento/Quote/Model/QuoteManagement.php', $result);
        $this->assertStringContainsString('b/lib/internal/Magento/Framework/App/Request/Http.php', $result);
        $this->assertStringNotContainsString('QuoteManagementTest.php', $result);
        $this->assertStringNotContainsString('dev/tests/', $result);
        $this->assertStringNotContainsString('new test', $result);
        $this->assertSame(
            [
                'app/code/Magento/Quote/Test/Unit/Model/QuoteManagementTest.php',
                'dev/tests/integration/testsuite/Magento/Quote/Fixture.php',
            ],
            $filter->getSkippedFiles()
        );
    }

    public function testFilterKeepsHunksOfRemainingFilesIntact(): void
    {
        $filter = new TestFileFilter();

        $result = $filter->filter(self::DIFF);

        $this->assertStringContainsString("-old line\n+new line\n context\n", $result);
        $this->assertStringEndsWith("-a\n+b\n", $result);
    }

    public function testFilterWithoutTestFilesReturnsDiffUnchanged(): void
    {
        $diff = "diff --git a/app/code/Magento/Quote/Model/A.php b/app/code/Magento/Quote/Model/A.php\n"
            . "--- a/app/code/Magento/Quote/Model/A.php\n"
            . "+++ b/app/code/Magento/Quote/Model/A.php\n"
            . "@@ -1 +1 @@\n-a\n+b\n";
        $filter = new TestFileFilter();

        $this->assertSame($diff, $filter->filter($diff));
        $this->assertSame([], $filter->getSkippedFiles());
    }

    /**
     * @dataProvider pathProvider
     */
    public function testIsTestPath(string $path, bool $expected): void
    {
        $this->assertSame($expected, (new TestFileFilter())->isTestPath($path));
    }

    public static function pathProvider(): array
    {
        return [
            ['app/code/Magento/Catalog/Test/Unit/Model/ProductTest.php', true],
            ['app/code/Magento/Catalog/Test/Mftf/Test/AdminTest.xml', true],
            ['lib/internal/Magento/Framework/Test/Unit/ObjectTest.php', true],
            ['dev/tests/integration/testsuite/Magento/Catalog/ProductTest.php', true],
            ['app/code/Magento/Catalog/Model/Product.php', false],
            ['app/code/Magento/TestModuleSample/Model/Sample.php', false],
            ['app/code/Magento/Catalog/Model/ProductTest.php', false],
        ];
    }
}
