<?php

declare(strict_types=1);

namespace PqcToolkit\Scanner\Visitor;

use PhpParser\Node;
use PhpParser\NodeVisitorAbstract;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Name;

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

    private array $findings = [];

    public function enterNode(Node $node): null
    {
        if (!$node instanceof FuncCall) {
            return null;
        }

        if (!$node->name instanceof Name) {
            return null;
        }

        $functionName = strtolower(
            $node->name->toString()
        );

        if (in_array(
            $functionName,
            self::CRYPTO_FUNCTIONS,
            true
        )) {
            $this->findings[] = [
                'function' => $functionName,
                'line' => $node->getStartLine(),
            ];
        }

        return null;
    }

    public function getFindings(): array
    {
        return $this->findings;
    }
}