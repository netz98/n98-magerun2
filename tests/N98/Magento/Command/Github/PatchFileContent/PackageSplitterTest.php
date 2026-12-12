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

class PackageSplitterTest extends TestCase
{
    private const DIFF = <<<'DIFF'
diff --git a/app/code/Magento/Quote/Model/QuoteManagement.php b/app/code/Magento/Quote/Model/QuoteManagement.php
index 1111111..2222222 100644
--- a/app/code/Magento/Quote/Model/QuoteManagement.php
+++ b/app/code/Magento/Quote/Model/QuoteManagement.php
@@ -1,3 +1,3 @@
-// see app/code/Magento/Quote/Model/Old.php
+// see app/code/Magento/Quote/Model/New.php
 context
diff --git a/app/code/Magento/CatalogUrlRewrite/Model/Map.php b/app/code/Magento/CatalogUrlRewrite/Model/Map.php
new file mode 100644
index 0000000..3333333
--- /dev/null
+++ b/app/code/Magento/CatalogUrlRewrite/Model/Map.php
@@ -0,0 +1 @@
+<?php
diff --git a/app/code/Magento/Quote/etc/di.xml b/app/code/Magento/Quote/etc/di.xml
index 4444444..5555555 100644
--- a/app/code/Magento/Quote/etc/di.xml
+++ b/app/code/Magento/Quote/etc/di.xml
@@ -1 +1 @@
-<config/>
+<config></config>
diff --git a/lib/internal/Magento/Framework/App/Http.php b/lib/internal/Magento/Framework/App/Http.php
index 6666666..7777777 100644
--- a/lib/internal/Magento/Framework/App/Http.php
+++ b/lib/internal/Magento/Framework/App/Http.php
@@ -1 +1 @@
-a
+b
diff --git a/dev/tests/integration/testsuite/Magento/Quote/QuoteTest.php b/dev/tests/integration/testsuite/Magento/Quote/QuoteTest.php
index 8888888..9999999 100644
--- a/dev/tests/integration/testsuite/Magento/Quote/QuoteTest.php
+++ b/dev/tests/integration/testsuite/Magento/Quote/QuoteTest.php
@@ -1 +1 @@
-c
+d
diff --git a/app/code/Magento/Quote/Model/OldName.php b/app/code/Magento/Quote/Model/NewName.php
similarity index 100%
rename from app/code/Magento/Quote/Model/OldName.php
rename to app/code/Magento/Quote/Model/NewName.php

DIFF;

    public function testSplitGroupsFilesByPackage(): void
    {
        $patches = (new PackageSplitter())->split(self::DIFF, 'magento');

        $this->assertSame(
            ['magento/module-quote', 'magento/module-catalog-url-rewrite', 'magento/framework'],
            array_keys($patches)
        );
    }

    public function testSplitWritesPathsRelativeToThePackageRoot(): void
    {
        $patches = (new PackageSplitter())->split(self::DIFF, 'magento');

        $this->assertSame(
            <<<'PATCH'
diff --git a/Model/QuoteManagement.php b/Model/QuoteManagement.php
index 1111111..2222222 100644
--- a/Model/QuoteManagement.php
+++ b/Model/QuoteManagement.php
@@ -1,3 +1,3 @@
-// see app/code/Magento/Quote/Model/Old.php
+// see app/code/Magento/Quote/Model/New.php
 context
diff --git a/etc/di.xml b/etc/di.xml
index 4444444..5555555 100644
--- a/etc/di.xml
+++ b/etc/di.xml
@@ -1 +1 @@
-<config/>
+<config></config>
diff --git a/Model/OldName.php b/Model/NewName.php
similarity index 100%
rename from Model/OldName.php
rename to Model/NewName.php

PATCH,
            $patches['magento/module-quote']
        );
        $this->assertStringContainsString("--- /dev/null\n+++ b/Model/Map.php\n", $patches['magento/module-catalog-url-rewrite']);
        $this->assertStringContainsString("diff --git a/App/Http.php b/App/Http.php\n", $patches['magento/framework']);
    }

    public function testSplitSkipsFilesOutsideAPackage(): void
    {
        $splitter = new PackageSplitter();
        $patches = $splitter->split(self::DIFF, 'magento');

        $this->assertSame(['dev/tests/integration/testsuite/Magento/Quote/QuoteTest.php'], $splitter->getSkippedFiles());
        $this->assertStringNotContainsString('QuoteTest.php', implode('', $patches));
    }

    public function testSplitUsesTheMageOsVendor(): void
    {
        $patches = (new PackageSplitter())->split(self::DIFF, 'mage-os');

        $this->assertArrayHasKey('mage-os/module-quote', $patches);
        $this->assertArrayHasKey('mage-os/framework', $patches);
    }

    public function testSplitSkipsARenameAcrossPackages(): void
    {
        $diff = "diff --git a/app/code/Magento/Quote/Model/A.php b/app/code/Magento/Sales/Model/A.php\n"
            . "similarity index 100%\n"
            . "rename from app/code/Magento/Quote/Model/A.php\n"
            . "rename to app/code/Magento/Sales/Model/A.php\n";
        $splitter = new PackageSplitter();

        $this->assertSame([], $splitter->split($diff, 'magento'));
        $this->assertSame(['app/code/Magento/Sales/Model/A.php'], $splitter->getSkippedFiles());
    }
}
