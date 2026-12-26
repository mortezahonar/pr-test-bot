<?php

declare(strict_types=1);

final class Store
{
    private string $topicsDir;
    private string $pendingDir;
    private string $awaitingDir;

    public function __construct(private string $dir)
    {
        $this->topicsDir = $dir . '/topics';
        $this->pendingDir = $dir . '/pending';
        $this->awaitingDir = $dir . '/awaiting';

        foreach ([$dir, $this->topicsDir, $this->pendingDir, $this->awaitingDir] as $path) {
            if (!is_dir($path)) {
                mkdir($path, 0775, true);
            }
        }

        $this->migrateTopicFiles();
    }

    /**
     * Migrate flat topic files into subdirectories by first 3 chars.
     * This prevents GitHub from truncating directory listings.
     */
    private function migrateTopicFiles(): void
    {
        foreach (glob($this->topicsDir . '/*.json') ?: [] as $path) {
            $base = basename($path, '.json');

            // Determine subdirectory
            $subdir = substr($base, 0, 3);
            if ($subdir === '' || $subdir === false) {
                continue;
            }

            $targetDir = $this->topicsDir . '/' . $subdir;
            if (!is_dir($targetDir)) {
                mkdir($targetDir, 0775, true);
            }

            $target = $targetDir . '/' . basename($path);
            if (!is_file($target)) {
                rename($path, $target);
            }
        }

        // Also migrate .bak files
        foreach (glob($this->topicsDir . '/*.bak.*') ?: [] as $path) {
            $base = basename($path);
            // Extract the json filename part (before .bak.)
            if (preg_match('/^(.+?)\.bak\./', $base, $m)) {
                $jsonBase = $m[1];
                $subdir = substr($jsonBase, 0, 3);
                if ($subdir === '' || $subdir === false) {
                    continue;
                }
                $targetDir = $this->topicsDir . '/' . $subdir;
                if (!is_dir($targetDir)) {
                    mkdir($targetDir, 0775, true);
                }
                $target = $targetDir . '/' . basename($path);
                if (!is_file($target)) {
                    rename($path, $target);
                }
            }
        }
    }

    public function topicPath(int $pr): string
    {
        $base = (string) $pr;
        $subdir = substr($base, 0, 3);
        return $this->topicsDir . '/' . $subdir . '/' . $base . '.json';
    }

    public function typedTopicPath(string $key): string
    {
        if (!preg_match('#^[a-z]+-[0-9]+$#', $key)) {
            throw new InvalidArgumentException('Invalid topic key.');
        }

        $subdir = substr($key, 0, 3);
        return $this->topicsDir . '/' . $subdir . '/' . $key . '.json';
    }

    public function topicExists(int $pr): bool
    {
        return is_file($this->topicPath($pr));
    }

    /**
     * topics/<PR>.json holds a single key: the PR number.
     * Returns the inner array or null.
     */
    public function loadTopic(int $pr): ?array
    {
        $path = $this->topicPath($pr);

        if (!is_file($path)) {
            return null;
        }

        $data = $this->readJson($path);

        if (!is_array($data) || !isset($data[(string) $pr]) || !is_array($data[(string) $pr])) {
            return null;
        }

        return $data[(string) $pr];
    }

    /**
     * Backup the existing mapping, then write the nested structure.
     */
    public function saveTopic(int $pr, array $topic): void
    {
        $path = $this->topicPath($pr);
        $dir = dirname($path);
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        $this->writeJson($path, [(string) $pr => $topic]);
    }

    public function saveTypedTopic(string $key, array $topic): void
    {
        $path = $this->typedTopicPath($key);
        $dir = dirname($path);
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $this->writeJson($path, [$key => $topic]);
    }

    public function loadTypedTopic(string $key): ?array
    {
        $path = $this->typedTopicPath($key);

        if (!is_file($path)) {
            return null;
        }

        $data = $this->readJson($path);

        return is_array($data) && isset($data[$key]) && is_array($data[$key])
            ? $data[$key]
            : null;
    }

    public function updateTypedTopic(string $key, callable $update): void
    {
        $topic = $this->loadTypedTopic($key);

        if ($topic === null) {
            return;
        }

        $updated = $update($topic);
        $this->saveTypedTopic($key, is_array($updated) ? $updated : $topic);
    }

    /**
     * Return registered topics without exposing or logging their contents.
     * @return list<array{key:string,type:string,number:int,topic:array}>
     */
    public function allTopics(): array
    {
        $topics = [];

        foreach (glob($this->topicsDir . '/*/*.json') ?: [] as $path) {
            $base = basename($path, '.json');

            if (preg_match('/^[0-9]+$/', $base) === 1) {
                $number = (int) $base;
                $topic = $this->loadTopic($number);

                if ($topic !== null) {
                    $topics[] = ['key' => 'pr-' . $number, 'type' => 'pr', 'number' => $number, 'topic' => $topic];
                }

                continue;
            }

            if (preg_match('/^(issue|discussion)-([0-9]+)$/', $base, $m) !== 1) {
                continue;
            }

            $key = $m[1] . '-' . $m[2];
            $topic = $this->loadTypedTopic($key);

            if ($topic !== null) {
                $topics[] = ['key' => $key, 'type' => $m[1], 'number' => (int) $m[2], 'topic' => $topic];
            }
        }

        return $topics;
    }

    public function updateLastItemAt(string $key, string $iso): void
    {
        $this->updateTypedTopic($key, static function (array $topic) use ($iso): array {
            $topic['last_item_at'] = $iso;

            return $topic;
        });
    }

    public function updateLastCommentAt(int $pr, string $iso): void
    {
        $topic = $this->loadTopic($pr);

        if ($topic === null) {
            return;
        }

        $topic['last_comment_at'] = $iso;
        $this->saveTopic($pr, $topic);
    }

    public function getOffset(): int
    {
        $path = $this->dir . '/offset.json';
        $data = is_file($path) ? $this->readJson($path) : null;

        return is_array($data) ? (int) ($data['offset'] ?? 0) : 0;
    }

    public function setOffset(int $offset): void
    {
        $this->writeJson($this->dir . '/offset.json', ['offset' => $offset]);
    }

    public function savePending(string $id, array $job): void
    {
        $this->writeJson($this->pendingDir . '/' . $id . '.json', $job);
    }

    public function loadPending(string $id): ?array
    {
        $path = $this->pendingDir . '/' . $id . '.json';

        if (!preg_match('#^[a-zA-Z0-9_-]+$#', $id) || !is_file($path)) {
            return null;
        }

        $data = $this->readJson($path);

        return is_array($data) ? $data : null;
    }

    public function deletePending(string $id): void
    {
        $path = $this->pendingDir . '/' . $id . '.json';

        if (is_file($path)) {
            unlink($path);
        }
    }

    /**
     * Remember that we asked this user a question and are waiting for the answer.
     */
    public function setAwaiting(string $userId, string $command): void
    {
        $this->writeJson(
            $this->awaitingPath($userId),
            ['command' => $command, 'at' => gmdate('c')]
        );
    }

    /**
     * The command we are waiting for a number for, or null.
     */
    public function getAwaiting(string $userId): ?string
    {
        $path = $this->awaitingPath($userId);

        if (!is_file($path)) {
            return null;
        }

        $data = $this->readJson($path);

        if (!is_array($data)) {
            return null;
        }

        // An old question must not swallow today's message.
        $at = strtotime((string) ($data['at'] ?? ''));

        if ($at === false || time() - $at > 1800) {
            $this->clearAwaiting($userId);

            return null;
        }

        $command = (string) ($data['command'] ?? '');

        return $command === '' ? null : $command;
    }

    public function clearAwaiting(string $userId): void
    {
        $path = $this->awaitingPath($userId);

        if (is_file($path)) {
            unlink($path);
        }
    }

    private function awaitingPath(string $userId): string
    {
        return $this->awaitingDir . '/' . preg_replace('#[^0-9]#', '', $userId) . '.json';
    }

    private function readJson(string $path): mixed
    {
        $raw = file_get_contents($path);

        if ($raw === false) {
            return null;
        }

        return json_decode($raw, true);
    }

    private function writeJson(string $path, array $data): void
    {
        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if ($json === false) {
            throw new RuntimeException('Failed to encode JSON for ' . $path);
        }

        $dir = dirname($path);
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        // Atomic write: write to temp file, then rename.
        // This prevents file corruption if the write is interrupted.
        $tmpFile = $path . '.tmp.' . getmypid();
        file_put_contents($tmpFile, $json . "\n", LOCK_EX);
        rename($tmpFile, $path);
    }
}
