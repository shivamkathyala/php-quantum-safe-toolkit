<?php

declare(strict_types=1);

namespace PqcToolkit\Tests\Scanner;

use PHPUnit\Framework\TestCase;
use PqcToolkit\Scanner\FileScanner;
use PqcToolkit\Scanner\CryptoScanner;
use PqcToolkit\Scanner\ProjectScanner;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use FilesystemIterator;
use InvalidArgumentException;
use RuntimeException;

class ProjectScannerTest extends TestCase
{
    private ProjectScanner $scanner;

    private string $temporaryDirectory;

    protected function setUp(): void
    {
        $this->scanner = new ProjectScanner(
            new FileScanner(),
            new CryptoScanner()
        );

        $this->temporaryDirectory =
            sys_get_temp_dir()
            . DIRECTORY_SEPARATOR
            . 'pqc_project_test_'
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

    public function testScansSinglePhpFile(): void
    {
        // Arrange
        $file = $this->createFile(
            'Encryption.php',
            '<?php openssl_sign($data, $signature, $key);'
        );

        // Act
        $result = $this->scanner->scan($file);

        // Assert
        $this->assertSame(1, $result['files_discovered']);

        $this->assertSame(1, $result['files_scanned']);

        $this->assertSame(0, $result['files_failed']);

        $this->assertSame([], $result['errors']);

        $this->assertSame(
            [
                [
                    'file' => $file,
                    'function' => 'openssl_sign',
                    'line' => 1,
                ],
            ],
            $result['findings']
        );
    }

    public function testScansMultiplePhpFiles(): void
    {
        $firstFile = $this->createFile(
            'Authentication.php',
            '<?php password_hash($password, PASSWORD_DEFAULT);'
        );

        $secondFile = $this->createFile(
            'Encryption.php',
            '<?php openssl_encrypt($data, $cipher, $key);'
        );

        $result = $this->scanner->scan(
            $this->temporaryDirectory
        );

        $this->assertSame(2, $result['files_discovered']);
        $this->assertSame(2, $result['files_scanned']);
        $this->assertSame(0, $result['files_failed']);

        $this->assertSame(
            [
                [
                    'file' => $firstFile,
                    'function' => 'password_hash',
                    'line' => 1,
                ],
                [
                    'file' => $secondFile,
                    'function' => 'openssl_encrypt',
                    'line' => 1,
                ],
            ],
            $result['findings']
        );

        $this->assertSame([], $result['errors']);
    }

    public function testScansNestedPhpFiles(): void
    {
        $file = $this->createFile(
            'src/Security/Encryption.php',
            '<?php hash("sha256", $data);'
        );

        $result = $this->scanner->scan(
            $this->temporaryDirectory
        );

        $this->assertSame(1, $result['files_discovered']);
        $this->assertSame(1, $result['files_scanned']);
        $this->assertSame(0, $result['files_failed']);

        $this->assertSame(
            [
                [
                    'file' => $file,
                    'function' => 'hash',
                    'line' => 1,
                ],
            ],
            $result['findings']
        );
    }

    public function testHandlesEmptyDirectory(): void
    {
        $result = $this->scanner->scan(
            $this->temporaryDirectory
        );

        $this->assertSame(
            [
                'files_discovered' => 0,
                'files_scanned' => 0,
                'files_failed' => 0,
                'findings' => [],
                'errors' => [],
            ],
            $result
        );
    }

    public function testScansFilesWithoutCryptoFunctions(): void
    {
        $this->createFile(
            'Helper.php',
            '<?php strlen("hello");'
        );

        $this->createFile(
            'Calculator.php',
            '<?php $result = 2 + 2;'
        );

        $result = $this->scanner->scan(
            $this->temporaryDirectory
        );

        $this->assertSame(2, $result['files_discovered']);
        $this->assertSame(2, $result['files_scanned']);
        $this->assertSame(0, $result['files_failed']);

        $this->assertSame([], $result['findings']);
        $this->assertSame([], $result['errors']);
    }

    public function testIgnoresExcludedDirectories(): void
    {
        $file = $this->createFile(
            'index.php',
            '<?php hash("sha256", $data);'
        );

        $this->createFile(
            'vendor/package/Encryption.php',
            '<?php openssl_sign($data, $signature, $key);'
        );

        $this->createFile(
            'node_modules/package/test.php',
            '<?php hash("sha256", $data);'
        );

        $this->createFile(
            '.git/hooks/test.php',
            '<?php openssl_encrypt($data, $cipher, $key);'
        );

        $result = $this->scanner->scan(
            $this->temporaryDirectory
        );

        $this->assertSame(1, $result['files_discovered']);
        $this->assertSame(1, $result['files_scanned']);
        $this->assertSame(0, $result['files_failed']);

        $this->assertSame(
            [
                [
                    'file' => $file,
                    'function' => 'hash',
                    'line' => 1,
                ],
            ],
            $result['findings']
        );
    }

    public function testRecordsMalformedPhpFileError(): void
    {
        $file = $this->createFile(
            'Broken.php',
            '<?php function broken( {'
        );

        $result = $this->scanner->scan($file);

        $this->assertSame(1, $result['files_discovered']);
        $this->assertSame(0, $result['files_scanned']);
        $this->assertSame(1, $result['files_failed']);

        $this->assertSame([], $result['findings']);

        $this->assertCount(1, $result['errors']);

        $this->assertSame(
            $file,
            $result['errors'][0]['file']
        );

        $this->assertNotEmpty(
            $result['errors'][0]['message']
        );
    }

    public function testContinuesScanningAfterFileFailure(): void
    {
        $firstFile = $this->createFile(
            'A_Authentication.php',
            '<?php password_hash($password, PASSWORD_DEFAULT);'
        );

        $brokenFile = $this->createFile(
            'B_Broken.php',
            '<?php function broken( {'
        );

        $thirdFile = $this->createFile(
            'C_Encryption.php',
            '<?php openssl_sign($data, $signature, $key);'
        );

        $result = $this->scanner->scan(
            $this->temporaryDirectory
        );

        $this->assertSame(3, $result['files_discovered']);
        $this->assertSame(2, $result['files_scanned']);
        $this->assertSame(1, $result['files_failed']);

        $this->assertSame(
            [
                [
                    'file' => $firstFile,
                    'function' => 'password_hash',
                    'line' => 1,
                ],
                [
                    'file' => $thirdFile,
                    'function' => 'openssl_sign',
                    'line' => 1,
                ],
            ],
            $result['findings']
        );

        $this->assertCount(1, $result['errors']);

        $this->assertSame(
            $brokenFile,
            $result['errors'][0]['file']
        );

        $this->assertNotEmpty(
            $result['errors'][0]['message']
        );
    }

    public function testThrowsExceptionForInvalidPath(): void
    {
        $invalidPath = $this->temporaryDirectory
            . DIRECTORY_SEPARATOR
            . 'nonexistent';

        $this->expectException(
            InvalidArgumentException::class
        );

        $this->expectExceptionMessage(
            'Invalid scan path:'
        );

        $this->scanner->scan($invalidPath);
    }

    public function testDoesNotRetainResultsBetweenScans(): void
    {
        $firstFile = $this->createFile(
            'Encryption.php',
            '<?php openssl_sign($data, $signature, $key);'
        );

        $brokenFile = $this->createFile(
            'Broken.php',
            '<?php function broken( {'
        );

        $cleanFile = $this->createFile(
            'Helper.php',
            '<?php strlen("hello");'
        );

        $firstResult = $this->scanner->scan($firstFile);

        $secondResult = $this->scanner->scan($brokenFile);

        $thirdResult = $this->scanner->scan($cleanFile);

        $this->assertCount(1, $firstResult['findings']);
        $this->assertSame(0, $firstResult['files_failed']);

        $this->assertSame([], $secondResult['findings']);
        $this->assertSame(1, $secondResult['files_failed']);
        $this->assertCount(1, $secondResult['errors']);

        $this->assertSame(
            [
                'files_discovered' => 1,
                'files_scanned' => 1,
                'files_failed' => 0,
                'findings' => [],
                'errors' => [],
            ],
            $thirdResult
        );
    }
}