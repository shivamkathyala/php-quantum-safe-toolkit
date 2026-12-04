<?php

declare(strict_types=1);

namespace PqcToolkit\Scanner;

use PhpParser\ParserFactory;
use PhpParser\NodeTraverser;
use PqcToolkit\Scanner\Visitor\CryptoFunctionVisitor;

class CryptoScanner
{
    public function scan(string $filePath): array
    {
        if (!is_file($filePath) || !is_readable($filePath)) {
            throw new \RuntimeException(
                'Invalid or unreadable file: ' . $filePath
            );
        }

        $code = file_get_contents($filePath);

        if ($code === false) {
            throw new \RuntimeException(
                'Unable to read file: ' . $filePath
            );
        }

        $parser = (new ParserFactory())
            ->createForNewestSupportedVersion();

        $ast = $parser->parse($code) ?? [];

        $visitor = new CryptoFunctionVisitor();

        $traverser = new NodeTraverser();

        $traverser->addVisitor($visitor);

        $traverser->traverse($ast);

        return $visitor->getFindings();
    }
}