<?php

declare(strict_types=1);

namespace PqcToolkit\Scanner;

use PhpParser\ParserFactory;

class CryptoScanner
{
    public function scan(string $filePath): array
    {
        $code = file_get_contents($filePath);

        if ($code === false) {
            throw new \RuntimeException(
                'Unable to read file: ' . $filePath
            );
        }

        $parser = (new ParserFactory())
            ->createForNewestSupportedVersion();

        $ast = $parser->parse($code);

        return $ast ?? [];
    }
}