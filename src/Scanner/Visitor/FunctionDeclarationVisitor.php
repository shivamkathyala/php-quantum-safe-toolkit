<?php

declare(strict_types=1);

namespace PqcToolkit\Scanner\Visitor;

use PhpParser\Node;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\Function_;
use PhpParser\Node\Stmt\Namespace_;
use PhpParser\NodeVisitorAbstract;
use PqcToolkit\Scanner\Symbol\FunctionSymbolTable;

class FunctionDeclarationVisitor extends NodeVisitorAbstract
{
    private int $depth = 0;

    private bool $insideNamespace = false;

    public function __construct(
        private readonly FunctionSymbolTable $symbolTable
    ) {
    }

    public function beforeTraverse(array $nodes): null
    {
        $this->depth = 0;
        $this->insideNamespace = false;

        return null;
    }

    public function enterNode(Node $node): null
    {
        $this->depth++;

        if ($node instanceof Namespace_) {
            $this->insideNamespace = true;
        }

        if (!$node instanceof Function_) {
            return null;
        }

        $expectedDepth = $this->insideNamespace ? 2 : 1;

        if ($this->depth !== $expectedDepth) {
            return null;
        }

        $name = $node->namespacedName ?? null;

        if ($name instanceof Name) {
            $this->symbolTable->register(
                $name->toString()
            );
        }

        return null;
    }

    public function leaveNode(Node $node): null
    {
        if ($node instanceof Namespace_) {
            $this->insideNamespace = false;
        }

        $this->depth--;

        return null;
    }
}