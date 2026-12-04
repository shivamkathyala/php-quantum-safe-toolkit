<?php

declare(strict_types=1);

namespace PqcToolkit\Scanner\Symbol;

class FunctionSymbolTable
{
    private array $functions = [];

    public function register(string $functionName): void
    {
        $normalizedName = $this->normalize($functionName);

        $this->functions[$normalizedName] = true;
    }

    public function has(string $functionName): bool
    {
        $normalizedName = $this->normalize($functionName);

        return isset($this->functions[$normalizedName]);
    }

    public function getFunctions(): array
    {
        return array_keys($this->functions);
    }

    private function normalize(string $functionName): string
    {
        return strtolower(
            ltrim($functionName, '\\')
        );
    }
}