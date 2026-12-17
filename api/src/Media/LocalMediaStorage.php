<?php

namespace App\Media;

/** Filesystem storage. Keys are prefixed with incoming/, public/ or private/. */
final class LocalMediaStorage
{
    private readonly string $root;

    public function __construct(string $storageRoot)
    {
        $this->root = rtrim($storageRoot, '/');
    }

    private function path(string $key): string
    {
        if ('' === $key || str_contains($key, '..') || str_starts_with($key, '/')) {
            throw new \InvalidArgumentException('Invalid storage key');
        }

        return $this->root.'/'.$key;
    }

    public function put(string $key, string $data): void
    {
        $target = $this->path($key);
        $dir = \dirname($target);
        if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new \RuntimeException('Cannot create '.$dir);
        }
        $tmp = tempnam($dir, '.up');
        if (false === $tmp || false === file_put_contents($tmp, $data) || !rename($tmp, $target)) {
            throw new \RuntimeException('Could not store media');
        }
        chmod($target, 0640);
    }

    public function get(string $key): string
    {
        $data = @file_get_contents($this->path($key));

        return false === $data ? throw new \RuntimeException('Missing media '.$key) : $data;
    }

    /** Best effort: orphaned files are harmless and never served. */
    public function delete(string $key): void
    {
        @unlink($this->path($key));
    }
}
