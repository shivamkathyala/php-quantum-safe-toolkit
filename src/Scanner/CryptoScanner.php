<?php

declare(strict_types=1);

namespace PqcToolkit\Scanner;

use PhpParser\ParserFactory;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PqcToolkit\Scanner\Visitor\CryptoFunctionVisitor;
use PqcToolkit\Scanner\Symbol\FunctionSymbolTable;
use PqcToolkit\Scanner\Visitor\FunctionDeclarationVisitor;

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

        // Parse PHP source code
        $parser = (new ParserFactory())
            ->createForNewestSupportedVersion();

        $ast = $parser->parse($code) ?? [];

        // Resolve namespaces and aliases
        $nameResolverTraverser = new NodeTraverser();

        $nameResolverTraverser->addVisitor(
            new NameResolver(
                null,
                [
                    'preserveOriginalNames' => true,
                    'replaceNodes' => true,
                ]
            )
        );

        $ast = $nameResolverTraverser->traverse($ast);

        // Collect unconditional function declarations
        $symbolTable = new FunctionSymbolTable();

        $declarationTraverser = new NodeTraverser();

        $declarationTraverser->addVisitor(
            new FunctionDeclarationVisitor($symbolTable)
        );

        $declarationTraverser->traverse($ast);

        // Detect cryptographic calls using symbol information
        $visitor = new CryptoFunctionVisitor($symbolTable);

        $traverser = new NodeTraverser();

        $traverser->addVisitor($visitor);

        $traverser->traverse($ast);

        // Return cryptographic findings
        return $visitor->getFindings();
    }
}