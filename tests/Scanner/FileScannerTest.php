<?php

declare(strict_types=1);

namespace PqcToolkit\Tests\Scanner;

use PHPUnit\Framework\TestCase;
use PqcToolkit\Scanner\FileScanner;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use FilesystemIterator;
use InvalidArgumentException;
use RuntimeException;

class FileScannerTest extends TestCase
{
    private FileScanner $scanner;

    private string $temporaryDirectory;

    protected function setUp(): void
    {
        $this->scanner = new FileScanner();

        $this->temporaryDirectory =
            sys_get_temp_dir()
            . DIRECTORY_SEPARATOR
            . 'pqc_test_'
            . bin2hex(random_bytes(8));

        if (!mkdir($this->temporaryDirectory)) {
            throw new RuntimeException(
                'Unable to create temporary directory.'
            );
        }
    }

    protected function tearDown(): void
    {
        if (!isset($this->temporaryDirectory)
            || !is_dir($this->temporaryDirectory)) {
            return;
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator(
                $this->temporaryDirectory,
                FilesystemIterator::SKIP_DOTS
            ),
            RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($iterator as $file) {
            if ($file->isDir() && !$file->isLink()) {
                rmdir($file->getPathname());
            } else {
                unlink($file->getPathname());
            }
        }

        rmdir($this->temporaryDirectory);
    }

    private function createFile(
        string $relativePath,
        string $content = '<?php'
    ): string {
        $path = $this->temporaryDirectory
            . DIRECTORY_SEPARATOR
            . $relativePath;

        $directory = dirname($path);

        if (!is_dir($directory)) {
            if (!mkdir($directory, 0777, true)) {
                throw new RuntimeException(
                    'Unable to create fixture directory.'
                );
            }
        }

        if (file_put_contents($path, $content) === false) {
            throw new RuntimeException(
                'Unable to create fixture file.'
            );
        }

        $resolvedPath = realpath($path);

        if ($resolvedPath === false) {
            throw new RuntimeException(
                'Unable to resolve fixture path.'
            );
        }

        return $resolvedPath;
    }

    public function testDiscoversPhpFiles(): void
    {
        // Arrange
        $file = $this->createFile('index.php');

        // Act
        $files = $this->scanner->discover(
            $this->temporaryDirectory
        );

        // Assert
        $this->assertSame([$file], $files);
    }

    public function testDiscoversNestedPhpFiles(): void
    {
        $file = $this->createFile(
            'src/Security/Encryption.php'
        );

        $files = $this->scanner->discover(
            $this->temporaryDirectory
        );

        $this->assertSame([$file], $files);
    }

    public function testIgnoresNonPhpFiles(): void
    {
        $phpFile = $this->createFile('index.php');

        $this->createFile('README.md', '# Example');
        $this->createFile('style.css', 'body {}');
        $this->createFile('script.js', 'console.log("test");');
        $this->createFile('composer.json', '{}');

        $files = $this->scanner->discover(
            $this->temporaryDirectory
        );

        $this->assertSame([$phpFile], $files);
    }

    public function testDiscoversUppercasePhpExtensions(): void
    {
        $file = $this->createFile('Encryption.PHP');

        $files = $this->scanner->discover(
            $this->temporaryDirectory
        );

        $this->assertSame([$file], $files);
    }

    public function testExcludesVendorDirectory(): void
    {
        $file = $this->createFile('index.php');

        $this->createFile('vendor/package/Library.php');

        $files = $this->scanner->discover(
            $this->temporaryDirectory
        );

        $this->assertSame([$file], $files);
    }

    public function testExcludesNodeModulesDirectory(): void
    {
        $file = $this->createFile('index.php');

        $this->createFile('node_modules/package/test.php');

        $files = $this->scanner->discover(
            $this->temporaryDirectory
        );

        $this->assertSame([$file], $files);
    }

    public function testExcludesGitDirectory(): void
    {
        $file = $this->createFile('index.php');

        $this->createFile('.git/hooks/test.php');

        $files = $this->scanner->discover(
            $this->temporaryDirectory
        );

        $this->assertSame([$file], $files);
    }

    public function testHandlesEmptyDirectory(): void
    {
        $files = $this->scanner->discover(
            $this->temporaryDirectory
        );

        $this->assertSame([], $files);
    }

    public function testThrowsExceptionForInvalidDirectory(): void
    {
        $invalidDirectory = $this->temporaryDirectory
            . DIRECTORY_SEPARATOR
            . 'nonexistent';

        $this->expectException(
            InvalidArgumentException::class
        );

        $this->expectExceptionMessage(
            'Invalid or unreadable directory:'
        );

        $this->scanner->discover($invalidDirectory);
    }

    public function testReturnsFilesInSortedOrder(): void
    {
        $fileZ = $this->createFile('Zebra.php');
        $fileA = $this->createFile('Authentication.php');
        $fileM = $this->createFile('Middleware.php');

        $files = $this->scanner->discover(
            $this->temporaryDirectory
        );

        $this->assertSame(
            [
                $fileA,
                $fileM,
                $fileZ,
            ],
            $files
        );
    }
}