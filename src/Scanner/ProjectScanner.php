<?php

declare(strict_types=1);

namespace PqcToolkit\Scanner;

use InvalidArgumentException;
use PhpParser\Error;
use RuntimeException;

class ProjectScanner
{
    public function __construct(
        private readonly FileScanner $fileScanner,
        private readonly CryptoScanner $cryptoScanner
    ) {
    }

    public function scan(string $path): array
    {
        if (is_file($path)) {
            $files = [$path];
        } elseif (is_dir($path)) {
            $files = $this->fileScanner->discover($path);
        } else {
            throw new InvalidArgumentException(
                'Invalid scan path: ' . $path
            );
        }

        $findings = [];
        $errors = [];
        $filesScanned = 0;

        foreach ($files as $file) {
            try {
                $fileFindings = $this->cryptoScanner->scan($file);

                foreach ($fileFindings as $finding) {
                    $findings[] = [
                        'file' => $file,
                        'function' => $finding['function'],
                        'line' => $finding['line'],
                    ];
                }

                $filesScanned++;

            } catch (Error | RuntimeException $exception) {
                $errors[] = [
                    'file' => $file,
                    'message' => $exception->getMessage(),
                ];
            }
        }

        return [
            'files_discovered' => count($files),
            'files_scanned' => $filesScanned,
            'files_failed' => count($errors),
            'findings' => $findings,
            'errors' => $errors,
        ];
    }
}