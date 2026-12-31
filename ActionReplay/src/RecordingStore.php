<?php declare(strict_types=1);

namespace Modules\ActionReplay;

use Silent\Core\Project;

/**
 * Recordings on disk: <project>/var/action-replay/<name>.json (ActionReplay::varDir()), or the directory
 * in SILENT_ACTION_REPLAY_DIR.
 * A recording is named by its file name; a path to any .json file works too.
 */
final class RecordingStore
{
    public function __construct(private readonly string $dir) {}

    public static function default(): self
    {
        // one directory named for the project would be that of every space
        return new self((Project::space() === null ? getenv('SILENT_ACTION_REPLAY_DIR') : false) ?: ActionReplay::varDir());
    }

    public function dir(): string
    {
        return $this->dir;
    }

    public function path(string $nameOrPath): string
    {
        if (str_contains($nameOrPath, '/') || str_ends_with($nameOrPath, '.json')) {
            // of a space only its own: a path would lead to the recordings of another
            if (Project::space() !== null && (dirname($nameOrPath) !== $this->dir || is_link($nameOrPath))) {
                throw new \InvalidArgumentException('Give the name of a recording, not a path');
            }

            return $nameOrPath;
        }

        return $this->dir . '/' . $nameOrPath . '.json';
    }

    public function exists(string $nameOrPath): bool
    {
        return is_file($this->path($nameOrPath));
    }

    public function load(string $nameOrPath): Recording
    {
        $path = $this->path($nameOrPath);
        if (!is_file($path)) {
            throw new \InvalidArgumentException(sprintf('No recording "%s" (%s)', $nameOrPath, $path));
        }

        $data = json_decode((string) file_get_contents($path), true);
        if (!is_array($data)) {
            throw new \InvalidArgumentException("$path is not valid JSON");
        }

        return Recording::fromArray($data, basename($path, '.json'));
    }

    public function save(Recording $recording, ?string $nameOrPath = null): string
    {
        $path = $this->path($nameOrPath ?? $recording->name);
        $dir = dirname($path);
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new \RuntimeException("Unable to create $dir");
        }

        $json = json_encode($recording->toArray(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        // one event per line keeps long recordings readable and diffable
        $json = preg_replace_callback('/\n {8}\{\n(.*?)\n {8}\}/s', static fn (array $m): string => "\n        {" . preg_replace('/\n\s+/', ' ', ' ' . trim($m[1])) . ' }', $json);
        file_put_contents($path, $json . "\n");

        return $path;
    }

    /** @return list<Recording> */
    public function all(): array
    {
        $recordings = [];
        foreach (glob($this->dir . '/*.json') ?: [] as $file) {
            try {
                $recordings[] = $this->load($file);
            } catch (\InvalidArgumentException) {
                // not a recording
            }
        }

        return $recordings;
    }

    /** @return list<string> the files of the recordings, newest first */
    public function files(): array
    {
        $files = glob($this->dir . '/*.json') ?: [];
        usort($files, static fn (string $a, string $b): int => [filemtime($b), $a] <=> [filemtime($a), $b]);

        return $files;
    }

    /** A name for a recording: letters, digits, "-", "_", "." */
    public static function checkName(string $name): string
    {
        if (!preg_match('/^[\w.-]+$/', $name) || str_ends_with($name, '.json')) {
            throw new \InvalidArgumentException(sprintf('"%s": a name of letters, digits, "-", "_" or "."', $name));
        }

        return $name;
    }

    /** Copies a recording under another name (its name inside too): the new path */
    public function copy(string $from, string $to, bool $overwrite = false): string
    {
        self::checkName($to);
        if (!$overwrite && $this->exists($to)) {
            throw new \RuntimeException(sprintf('A recording "%s" exists already', $to));
        }
        $recording = $this->load($from);
        $recording->name = $to;

        return $this->save($recording, $to);
    }

    /** Renames a recording (its file and its name inside): the new path */
    public function rename(string $from, string $to, bool $overwrite = false): string
    {
        if ($from === $to) {
            return $this->path($from);
        }
        $path = $this->copy($from, $to, $overwrite);
        unlink($this->path($from));

        return $path;
    }

    public function delete(string $name): void
    {
        $path = $this->path($name);
        if (!is_file($path)) {
            throw new \InvalidArgumentException(sprintf('No recording "%s"', $name));
        }
        unlink($path);
    }

    /**
     * Deletes the oldest recordings beyond $keep (null: none), never $except
     *
     * @return list<string> the names deleted
     */
    public function prune(?int $keep, ?string $except = null): array
    {
        if ($keep === null) {
            return [];
        }
        $deleted = [];
        foreach (array_slice($this->files(), max(0, $keep)) as $file) {
            if ($except !== null && realpath($file) === realpath($except)) {
                continue;
            }
            unlink($file);
            $deleted[] = basename($file, '.json');
        }

        return $deleted;
    }
}
