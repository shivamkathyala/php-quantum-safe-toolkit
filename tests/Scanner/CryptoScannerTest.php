<?php

declare(strict_types=1);

namespace PqcToolkit\Tests\Scanner;

use PHPUnit\Framework\TestCase;
use PqcToolkit\Scanner\CryptoScanner;
use RuntimeException;
use PhpParser\Error;

class CryptoScannerTest extends TestCase
{
    private CryptoScanner $scanner;

    private array $temporaryFiles = [];

    protected function setUp(): void
    {
        $this->scanner = new CryptoScanner();
    }

    protected function tearDown(): void
    {
        foreach ($this->temporaryFiles as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }

        $this->temporaryFiles = [];
    }

    private function createPhpFile(string $code): string
    {
        $file = tempnam(
            sys_get_temp_dir(),
            'pqc_test_'
        );

        if ($file === false) {
            throw new RuntimeException(
                'Unable to create temporary test file.'
            );
        }

        $this->temporaryFiles[] = $file;

        if (file_put_contents($file, $code) === false) {
            throw new RuntimeException(
                'Unable to write temporary test file.'
            );
        }

        return $file;
    }

    public function testDetectsSingleCryptoFunction(): void
    {
        // Arrange
        $file = $this->createPhpFile(
            '<?php openssl_sign($data, $signature, $key);'
        );

        // Act
        $findings = $this->scanner->scan($file);

        // Assert
        $this->assertCount(1, $findings);

        $this->assertSame(
            'openssl_sign',
            $findings[0]['function']
        );

        $this->assertSame(
            1,
            $findings[0]['line']
        );
    }

    public function testDetectsMultipleCryptoFunctions(): void
    {
        // Arrange
        $code = <<<'PHP'
        <?php
        openssl_public_encrypt($data, $encrypted, $key);
        openssl_sign($data, $signature, $key);
        hash('sha256', $data);
        PHP;

        $file = $this->createPhpFile($code);

        // Act
        $findings = $this->scanner->scan($file);

        // Assert
        $this->assertSame(
            [
                [
                    'function' => 'openssl_public_encrypt',
                    'line' => 2,
                ],
                [
                    'function' => 'openssl_sign',
                    'line' => 3,
                ],
                [
                    'function' => 'hash',
                    'line' => 4,
                ],
            ],
            $findings
        );
    }

    public function testIgnoresNonCryptoFunctions(): void
    {
        $code = <<<'PHP'
    <?php
    strlen('hello');
    count([1, 2, 3]);
    strtolower('HELLO');
    PHP;

        $file = $this->createPhpFile($code);

        $findings = $this->scanner->scan($file);

        $this->assertSame([], $findings);
    }

    public function testIgnoresCryptoFunctionNamesInStrings(): void
    {
        $code = <<<'PHP'
    <?php
    $message = 'openssl_sign($data, $signature, $key)';
    $function = 'hash';
    PHP;

        $file = $this->createPhpFile($code);

        $findings = $this->scanner->scan($file);

        $this->assertSame([], $findings);
    }

    public function testIgnoresCryptoFunctionNamesInComments(): void
    {
        $code = <<<'PHP'
    <?php

    // openssl_sign($data, $signature, $key);

    /*
        hash('sha256', $data);
    */
    PHP;

        $file = $this->createPhpFile($code);

        $findings = $this->scanner->scan($file);

        $this->assertSame([], $findings);
    }

    public function testDetectsUppercaseCryptoFunctions(): void
    {
        $code = <<<'PHP'
    <?php
    OPENSSL_SIGN($data, $signature, $key);
    HASH('sha256', $data);
    PHP;

        $file = $this->createPhpFile($code);

        $findings = $this->scanner->scan($file);

        $this->assertSame(
            [
                [
                    'function' => 'openssl_sign',
                    'line' => 2,
                ],
                [
                    'function' => 'hash',
                    'line' => 3,
                ],
            ],
            $findings
        );
    }

    public function testHandlesEmptyPhpFile(): void
    {
        $file = $this->createPhpFile('<?php');

        $findings = $this->scanner->scan($file);

        $this->assertSame([], $findings);
    }

    public function testThrowsExceptionForInvalidPhpSyntax(): void
    {
        $file = $this->createPhpFile(
            '<?php function broken( {'
        );

        $this->expectException(Error::class);

        $this->scanner->scan($file);
    }

    public function testThrowsExceptionForNonexistentFile(): void
    {
        $file = $this->createPhpFile('<?php');

        unlink($file);

        $this->expectException(RuntimeException::class);

        $this->expectExceptionMessage(
            'Invalid or unreadable file:'
        );

        $this->scanner->scan($file);
    }

    public function testDoesNotRetainFindingsBetweenScans(): void
    {
        $firstFile = $this->createPhpFile(
            '<?php openssl_sign($data, $signature, $key);'
        );

        $secondFile = $this->createPhpFile(
            '<?php hash("sha256", $data);'
        );

        $thirdFile = $this->createPhpFile(
            '<?php strlen("hello");'
        );

        $firstFindings = $this->scanner->scan($firstFile);

        $secondFindings = $this->scanner->scan($secondFile);

        $thirdFindings = $this->scanner->scan($thirdFile);

        $this->assertSame(
            [
                [
                    'function' => 'openssl_sign',
                    'line' => 1,
                ],
            ],
            $firstFindings
        );

        $this->assertSame(
            [
                [
                    'function' => 'hash',
                    'line' => 1,
                ],
            ],
            $secondFindings
        );

        $this->assertSame([], $thirdFindings);
    }
}