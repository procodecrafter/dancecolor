<?php

declare(strict_types=1);

namespace App\Repository;

use RuntimeException;

abstract class JsonRepository
{
    public function __construct(
        protected readonly string $dataDir,
    ) {
    }

    /**
     * @return array<int|string, mixed>
     */
    protected function readJsonFile(string $filename): array
    {
        $path = rtrim($this->dataDir, '/') . '/' . ltrim($filename, '/');

        if (!is_file($path)) {
            throw new RuntimeException(sprintf('Data file not found: %s', $path));
        }

        $contents = file_get_contents($path);
        if ($contents === false) {
            throw new RuntimeException(sprintf('Unable to read data file: %s', $path));
        }

        $data = json_decode($contents, true);
        if (!is_array($data)) {
            throw new RuntimeException(sprintf('Invalid JSON in data file: %s', $path));
        }

        return $data;
    }
}
