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

    // namespace resolution test
    public function testDetectsFullyQualifiedCryptoFunctions(): void
    {
        $code = <<<'PHP'
        <?php
        namespace App\Security;

        \openssl_sign($data, $signature, $key);
        \hash('sha256', $data);
        PHP;

        $file = $this->createPhpFile($code);

        $findings = $this->scanner->scan($file);

        $this->assertSame(
            [
                [
                    'function' => 'openssl_sign',
                    'line' => 4,
                ],
                [
                    'function' => 'hash',
                    'line' => 5,
                ],
            ],
            $findings
        );
    }

    public function testDetectsImportedFunctionAlias(): void
    {
        $code = <<<'PHP'
        <?php
        namespace App\Security;

        use function openssl_sign as sign;

        sign($data, $signature, $key);
        PHP;

        $file = $this->createPhpFile($code);

        $findings = $this->scanner->scan($file);

        $this->assertSame(
            [
                [
                    'function' => 'openssl_sign',
                    'line' => 6,
                ],
            ],
            $findings
        );
    }

    public function testDetectsMultipleFunctionAliases(): void
    {
        $code = <<<'PHP'
        <?php
        namespace App\Security;

        use function openssl_sign as sign;
        use function hash as calculateHash;

        sign($data, $signature, $key);
        calculateHash('sha256', $data);
        PHP;

        $file = $this->createPhpFile($code);

        $findings = $this->scanner->scan($file);

        $this->assertSame(
            [
                [
                    'function' => 'openssl_sign',
                    'line' => 7,
                ],
                [
                    'function' => 'hash',
                    'line' => 8,
                ],
            ],
            $findings
        );
    }

    public function testIgnoresNonCryptoFunctionAliasedAsCryptoFunction(): void
    {
        $code = <<<'PHP'
        <?php
        namespace App\Security;

        use function strlen as hash;

        hash('hello');
        PHP;

        $file = $this->createPhpFile($code);

        $findings = $this->scanner->scan($file);

        $this->assertSame([], $findings);
    }

    public function testDetectsPotentialGlobalCryptoFunctionInNamespace(): void
    {
        $code = <<<'PHP'
        <?php
        namespace App\Security;

        openssl_sign($data, $signature, $key);
        PHP;

        $file = $this->createPhpFile($code);

        $findings = $this->scanner->scan($file);

        $this->assertSame(
            [
                [
                    'function' => 'openssl_sign',
                    'line' => 4,
                ],
            ],
            $findings
        );
    }

    public function testIgnoresQualifiedCustomFunctions(): void
    {
        $code = <<<'PHP'
        <?php
        namespace App;

        Security\hash($data);
        \App\Crypto\openssl_sign($data);
        namespace\hash($data);
        PHP;

        $file = $this->createPhpFile($code);

        $findings = $this->scanner->scan($file);

        $this->assertSame([], $findings);
    }

    public function testIgnoresLocallyDeclaredCryptoNamedFunction(): void
    {
        $code = <<<'PHP'
        <?php
        namespace App\Security;

        function hash($value)
        {
            return strtoupper($value);
        }

        hash('hello');
        PHP;

        $file = $this->createPhpFile($code);

        $findings = $this->scanner->scan($file);

        $this->assertSame([], $findings);
    }

    public function testDetectsExplicitGlobalFunctionDespiteShadowing(): void
    {
        $code = <<<'PHP'
        <?php
        namespace App\Security;

        function hash($value)
        {
            return strtoupper($value);
        }

        hash('hello');
        \hash('sha256', $data);
        PHP;

        $file = $this->createPhpFile($code);

        $findings = $this->scanner->scan($file);

        $this->assertSame(
            [
                [
                    'function' => 'hash',
                    'line' => 10,
                ],
            ],
            $findings
        );
    }

    public function testDetectsShadowingFromLaterDeclaration(): void
    {
        $code = <<<'PHP'
        <?php
        namespace App\Security;

        hash('hello');

        function hash($value)
        {
            return strtoupper($value);
        }
        PHP;

        $file = $this->createPhpFile($code);

        $findings = $this->scanner->scan($file);

        $this->assertSame([], $findings);
    }

    public function testHandlesCaseInsensitiveFunctionShadowing(): void
    {
        $code = <<<'PHP'
        <?php
        namespace App\Security;

        function HASH($value)
        {
            return strtoupper($value);
        }

        hash('hello');
        PHP;

        $file = $this->createPhpFile($code);

        $findings = $this->scanner->scan($file);

        $this->assertSame([], $findings);
    }

    public function testDoesNotSuppressFunctionsInOtherNamespaces(): void
    {
        $code = <<<'PHP'
        <?php
        namespace App\Custom;

        function hash($value)
        {
            return strtoupper($value);
        }

        namespace App\Security;

        hash('sha256', $data);
        PHP;

        $file = $this->createPhpFile($code);

        $findings = $this->scanner->scan($file);

        $this->assertSame(
            [
                [
                    'function' => 'hash',
                    'line' => 11,
                ],
            ],
            $findings
        );
    }

    public function testRetainsPotentialCryptoCallWithConditionalDeclaration(): void
    {
        $code = <<<'PHP'
        <?php
        namespace App\Security;

        if ($condition) {
            function hash($value)
            {
                return strtoupper($value);
            }
        }

        hash('sha256', $data);
        PHP;

        $file = $this->createPhpFile($code);

        $findings = $this->scanner->scan($file);

        $this->assertSame(
            [
                [
                    'function' => 'hash',
                    'line' => 11,
                ],
            ],
            $findings
        );
    }

    public function testIgnoresFirstClassCallableCreation(): void
    {
        $code = <<<'PHP'
        <?php

        $sign = openssl_sign(...);
        PHP;

        $file = $this->createPhpFile($code);

        $findings = $this->scanner->scan($file);

        $this->assertSame([], $findings);
    }

    public function testDetectsCryptoCallWithArgumentUnpacking(): void
    {
        $code = <<<'PHP'
        <?php

        openssl_sign(...$arguments);
        PHP;

        $file = $this->createPhpFile($code);

        $findings = $this->scanner->scan($file);

        $this->assertSame(
            [
                [
                    'function' => 'openssl_sign',
                    'line' => 3,
                ],
            ],
            $findings
        );
    }

    public function testIgnoresFirstClassCallableAliasCreation(): void
    {
        $code = <<<'PHP'
        <?php
        namespace App\Security;

        use function openssl_sign as sign;

        $callback = sign(...);
        PHP;

        $file = $this->createPhpFile($code);

        $findings = $this->scanner->scan($file);

        $this->assertSame([], $findings);
    }

    public function testDetectsCryptoCallThroughCallUserFunc(): void
    {
        $code = <<<'PHP'
        <?php

        call_user_func(
            'openssl_sign',
            $data,
            $signature,
            $key
        );
        PHP;

        $file = $this->createPhpFile($code);

        $findings = $this->scanner->scan($file);

        $this->assertSame(
            [
                [
                    'function' => 'openssl_sign',
                    'line' => 3,
                ],
            ],
            $findings
        );
    }

    public function testDetectsCryptoCallThroughCallUserFuncArray(): void
    {
        $code = <<<'PHP'
        <?php

        call_user_func_array('hash', ['sha256', $data]);
        PHP;

        $file = $this->createPhpFile($code);

        $findings = $this->scanner->scan($file);

        $this->assertSame(
            [
                [
                    'function' => 'hash',
                    'line' => 3,
                ],
            ],
            $findings
        );
    }

    public function testIgnoresNonCryptoCallback(): void
    {
        $code = <<<'PHP'
        <?php

        call_user_func('strlen', 'hello');
        PHP;

        $file = $this->createPhpFile($code);

        $this->assertSame(
            [],
            $this->scanner->scan($file)
        );
    }

    public function testIgnoresUnresolvedDynamicCallback(): void
    {
        $code = <<<'PHP'
        <?php

        call_user_func($callback, $data);
        PHP;

        $file = $this->createPhpFile($code);

        $this->assertSame(
            [],
            $this->scanner->scan($file)
        );
    }

    public function testIgnoresCustomNamespacedCallback(): void
    {
        $code = <<<'PHP'
        <?php

        call_user_func('App\Security\hash', $data);
        PHP;

        $file = $this->createPhpFile($code);

        $this->assertSame(
            [],
            $this->scanner->scan($file)
        );
    }

    public function testDetectsCaseInsensitiveCallback(): void
    {
        $code = <<<'PHP'
        <?php

        call_user_func('OPENSSL_SIGN', $data, $signature, $key);
        PHP;

        $file = $this->createPhpFile($code);

        $findings = $this->scanner->scan($file);

        $this->assertSame(
            [
                [
                    'function' => 'openssl_sign',
                    'line' => 3,
                ],
            ],
            $findings
        );
    }

    public function testIgnoresShadowedCallUserFunc(): void
    {
        $code = <<<'PHP'
        <?php
        namespace App\Security;

        function call_user_func($callback, ...$args)
        {
            return null;
        }

        call_user_func('openssl_sign', $data);
        PHP;

        $file = $this->createPhpFile($code);

        $this->assertSame(
            [],
            $this->scanner->scan($file)
        );
    }

    public function testHandlesMissingCallbackArgument(): void
    {
        $file = $this->createPhpFile(
            '<?php call_user_func();'
        );

        $this->assertSame(
            [],
            $this->scanner->scan($file)
        );
    }

    public function testIgnoresUnpackedCallbackArguments(): void
    {
        $file = $this->createPhpFile(
            '<?php call_user_func(...$arguments);'
        );

        $this->assertSame(
            [],
            $this->scanner->scan($file)
        );
    }

    public function testDetectsGlobalDispatcherDespiteShadowing(): void
    {
        $code = <<<'PHP'
        <?php
        namespace App\Security;

        function call_user_func($callback, ...$args)
        {
            return null;
        }

        \call_user_func('openssl_sign', $data);
        PHP;

        $file = $this->createPhpFile($code);

        $this->assertSame(
            [
                [
                    'function' => 'openssl_sign',
                    'line' => 9,
                ],
            ],
            $this->scanner->scan($file)
        );
    }

    public function testDoesNotRetainSymbolsBetweenScans(): void
    {
        $firstCode = <<<'PHP'
        <?php
        namespace App\Security;

        function hash($value)
        {
            return strtoupper($value);
        }

        hash('hello');
        PHP;

            $secondCode = <<<'PHP'
        <?php
        namespace App\Security;

        hash('sha256', $data);
        PHP;

        $firstFile = $this->createPhpFile($firstCode);
        $secondFile = $this->createPhpFile($secondCode);

        $this->assertSame(
            [],
            $this->scanner->scan($firstFile)
        );

        $this->assertSame(
            [
                [
                    'function' => 'hash',
                    'line' => 4,
                ],
            ],
            $this->scanner->scan($secondFile)
        );
    }
}