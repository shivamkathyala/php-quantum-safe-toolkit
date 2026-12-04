<?php

declare(strict_types=1);

namespace PqcToolkit\Scanner\Visitor;

use PhpParser\Node;
use PhpParser\NodeVisitorAbstract;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Name;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Scalar\String_;
use PqcToolkit\Scanner\Symbol\FunctionSymbolTable;

class CryptoFunctionVisitor extends NodeVisitorAbstract
{
    private const CRYPTO_FUNCTIONS = [
        'openssl_public_encrypt',
        'openssl_private_decrypt',
        'openssl_private_encrypt',
        'openssl_public_decrypt',
        'openssl_sign',
        'openssl_verify',
        'openssl_encrypt',
        'openssl_decrypt',
        'openssl_pkey_new',
        'sodium_crypto_box',
        'sodium_crypto_sign',
        'hash',
        'hash_hmac',
        'password_hash',
    ];

    private const INDIRECT_FUNCTIONS = [
        'call_user_func',
        'call_user_func_array',
    ];

    private array $findings = [];

    public function __construct(
        private readonly FunctionSymbolTable $symbolTable
    ) {
    }

    public function enterNode(Node $node): null
    {
        if (!$node instanceof FuncCall) {
            return null;
        }

        if ($node->isFirstClassCallable()) {
            return null;
        }

        if (!$node->name instanceof Name) {
            return null;
        }

        if ($this->isShadowed($node->name)) {
            return null;
        }

        $functionName = strtolower(
            $node->name->toString()
        );

        if (in_array(
            $functionName,
            self::INDIRECT_FUNCTIONS,
            true
        )) {
            $functionName = $this->resolveCallbackName($node);

            if ($functionName === null) {
                return null;
            }
        }

        if (!in_array(
            $functionName,
            self::CRYPTO_FUNCTIONS,
            true
        )) {
            return null;
        }

        $this->findings[] = [
            'function' => $functionName,
            'line' => $node->getStartLine(),
        ];

        return null;
    }

    private function isShadowed(Name $name): bool
    {
        if ($name instanceof FullyQualified) {
            return false;
        }

        $namespacedName = $name->getAttribute(
            'namespacedName'
        );

        return $namespacedName instanceof Name
            && $this->symbolTable->has(
                $namespacedName->toString()
            );
    }

    private function resolveCallbackName(
        FuncCall $node
    ): ?string {
        $callback = $node->args[0] ?? null;

        if (!$callback instanceof Arg) {
            return null;
        }

        if ($callback->unpack) {
            return null;
        }

        if (
            $callback->name !== null
            && $callback->name->toString() !== 'callback'
        ) {
            return null;
        }

        if (!$callback->value instanceof String_) {
            return null;
        }

        return strtolower(
            ltrim($callback->value->value, '\\')
        );
    }

    public function getFindings(): array
    {
        return $this->findings;
    }
}