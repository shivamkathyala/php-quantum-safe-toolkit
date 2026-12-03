<?php

declare(strict_types=1);

namespace PqcToolkit\Scanner;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RecursiveCallbackFilterIterator;
use FilesystemIterator;
use SplFileInfo;
use InvalidArgumentException;

class FileScanner
{
    private const EXCLUDED_DIRECTORIES = [
        'vendor',
        'node_modules',
        '.git',
    ];

    public function discover(string $directory): array
    {
        if (!is_dir($directory) || !is_readable($directory)) {
            throw new InvalidArgumentException(
                'Invalid or unreadable directory: ' . $directory
            );
        }

        $directory = realpath($directory);

        if ($directory === false) {
            throw new InvalidArgumentException(
                'Unable to resolve directory path.'
            );
        }

        $directoryIterator = new RecursiveDirectoryIterator(
            $directory,
            FilesystemIterator::SKIP_DOTS
        );

        $filterIterator = new RecursiveCallbackFilterIterator(
            $directoryIterator,
            function (SplFileInfo $file): bool {

                if ($file->isLink()) {
                    return false;
                }

                if ($file->isDir()) {
                    return !in_array(
                        $file->getFilename(),
                        self::EXCLUDED_DIRECTORIES,
                        true
                    );
                }

                return $file->isFile()
                    && strtolower($file->getExtension()) === 'php';
            }
        );

        $iterator = new RecursiveIteratorIterator(
            $filterIterator
        );

        $files = [];

        foreach ($iterator as $file) {
            $files[] = $file->getPathname();
        }

        sort($files, SORT_STRING);

        return $files;
    }
}