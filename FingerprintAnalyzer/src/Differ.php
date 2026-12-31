<?php declare(strict_types=1);

namespace Modules\FingerprintAnalyzer;

/**
 * Flattens both fingerprints to dot paths and compares them.
 * Lists of scalars are compared as sets (missing / extra items), everything else by value.
 */
final class Differ
{
    /**
     * @param array<string, mixed> $real
     * @param array<string, mixed> $webdriver
     * @return list<array{path: string, real: mixed, webdriver: mixed, missing?: list<mixed>, extra?: list<mixed>}>
     */
    public function diff(array $real, array $webdriver): array
    {
        $a = $this->flatten($real);
        $b = $this->flatten($webdriver);
        $paths = array_unique([...array_keys($a), ...array_keys($b)]);
        sort($paths);

        $diff = [];
        foreach ($paths as $path) {
            $hasA = array_key_exists($path, $a);
            $hasB = array_key_exists($path, $b);
            $va = $hasA ? $a[$path] : null;
            $vb = $hasB ? $b[$path] : null;

            if ($hasA && $hasB && $this->isScalarList($va) && $this->isScalarList($vb)) {
                $missing = array_values(array_diff($va, $vb));
                $extra = array_values(array_diff($vb, $va));
                if ($missing !== [] || $extra !== []) {
                    $diff[] = ['path' => $path, 'real' => $va, 'webdriver' => $vb, 'missing' => $missing, 'extra' => $extra];
                }
                continue;
            }

            if (!$hasA || !$hasB || $va !== $vb) {
                $diff[] = ['path' => $path, 'real' => $va, 'webdriver' => $vb];
            }
        }

        return $diff;
    }

    /** @return array<string, mixed> */
    public function flatten(array $data, string $prefix = ''): array
    {
        $out = [];

        foreach ($data as $key => $value) {
            $path = $prefix === '' ? (string) $key : $prefix . '.' . $key;

            if (is_array($value) && $value !== [] && !array_is_list($value)) {
                $out += $this->flatten($value, $path);
                continue;
            }

            $out[$path] = $value;
        }

        return $out;
    }

    private function isScalarList(mixed $value): bool
    {
        if (!is_array($value) || !array_is_list($value)) {
            return false;
        }

        foreach ($value as $item) {
            if (!is_scalar($item)) {
                return false;
            }
        }

        return true;
    }
}
