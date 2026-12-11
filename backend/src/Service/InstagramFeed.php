<?php

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Read-only Instagram feed. Never send the token to the browser or follow API-provided URLs.
 */
final class InstagramFeed
{
    private string $path;

    public function __construct(
        private readonly HttpClientInterface $http,
        #[Autowire('%kernel.project_dir%')] string $projectDir,
        #[Autowire('%env(default::INSTAGRAM_ACCESS_TOKEN)%')] private readonly ?string $token,
        #[Autowire('%env(default::INSTAGRAM_ACCOUNT_ID)%')] private readonly ?string $accountId,
        #[Autowire('%env(default::INSTAGRAM_API_VERSION)%')] private readonly ?string $version,
        #[Autowire('%env(default::INSTAGRAM_FEED_PUBLIC)%')] private readonly ?string $publicEnabled
    ) {
        $this->path = $projectDir.'/var/instagram/feed.json';
    }

    public function configured(): bool
    {
        return $this->token !== null && $this->token !== ''
            && preg_match('/^\d{1,32}$/D', $this->accountId ?? '') === 1
            && preg_match('/^v\d{1,3}\.\d{1,2}$/D', $this->version ?? '') === 1;
    }

    public function sync(bool $onlyWhenDue = false): int
    {
        if (!$this->configured()) {
            throw new \RuntimeException('Connexion Instagram non configurée.');
        }

        return $this->withLock(function () use ($onlyWhenDue): int {
            $snapshot = $this->snapshot();
            if ($onlyWhenDue && $snapshot['syncedAt'] !== null && $snapshot['syncedAt'] > time() - 3600) {
                return count($snapshot['items']);
            }

            return $this->fetchAndStore();
        });
    }

    private function fetchAndStore(): int
    {
        if (!$this->configured()) {
            throw new \RuntimeException('Connexion Instagram non configurée.');
        }
        try {
            $response = $this->http->request('GET', 'https://graph.instagram.com/'.$this->version.'/'.$this->accountId.'/media', [
                'auth_bearer' => $this->token,
                'query' => ['fields' => 'id,caption,media_type,media_product_type,permalink,timestamp', 'limit' => 25],
                'max_redirects' => 0,
                'timeout' => 10,
                'max_duration' => 15,
            ]);
            $data = $response->toArray();
            if (!isset($data['data']) || !is_array($data['data']) || !array_is_list($data['data'])) {
                throw new \RuntimeException('Réponse inattendue.');
            }
            $items = $this->normalize($data['data']);
            if ($data['data'] !== [] && $items === []) {
                throw new \RuntimeException('Aucune publication valide.');
            }
        } catch (\Throwable) {
            // HTTP exceptions can include request details. Never expose them to the UI/CLI.
            throw new \RuntimeException('Synchronisation Instagram impossible. Vérifier le jeton et les droits Meta.');
        }
        $fs = new Filesystem();
        $fs->mkdir(dirname($this->path), 0700);
        $fs->dumpFile($this->path, json_encode([
            'account' => $this->accountId, 'syncedAt' => time(), 'items' => $items,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        $fs->chmod($this->path, 0600);
        return count($items);
    }

    public function snapshot(): array
    {
        if (!$this->configured() || !is_file($this->path)) {
            return ['syncedAt' => null, 'items' => []];
        }
        try {
            $data = json_decode((string) file_get_contents($this->path), true, 32, JSON_THROW_ON_ERROR);
            if (!is_array($data) || ($data['account'] ?? null) !== $this->accountId) {
                return ['syncedAt' => null, 'items' => []];
            }
            return [
                'syncedAt' => is_int($data['syncedAt'] ?? null) ? $data['syncedAt'] : null,
                'items' => $this->normalize(is_array($data['items'] ?? null) ? $data['items'] : []),
            ];
        } catch (\Throwable) {
            return ['syncedAt' => null, 'items' => []];
        }
    }

    public function publicItems(): array
    {
        if ($this->publicEnabled !== '1') { return []; }
        $snapshot = $this->snapshot();
        if (!$snapshot['syncedAt'] || $snapshot['syncedAt'] < time() - 172800) { return []; }
        try { $preferences = $this->moderation(); } catch (\RuntimeException) { return []; }
        $items = array_values(array_filter($snapshot['items'], static fn (array $item): bool => !in_array($item['id'], $preferences['hidden'], true)));
        // Stable ordering: pinned items first, then the original chronological order.
        $pinned = array_values(array_filter($items, static fn (array $item): bool => in_array($item['id'], $preferences['pinned'], true)));
        $ordinary = array_values(array_filter($items, static fn (array $item): bool => !in_array($item['id'], $preferences['pinned'], true)));
        return array_slice(array_merge($pinned, $ordinary), 0, 6);
    }

    /** @return array{hidden: list<string>, pinned: list<string>} */
    public function moderation(): array
    {
        $empty = ['hidden' => [], 'pinned' => []];
        $path = dirname($this->path).'/moderation.json';
        if (!$this->configured() || !is_file($path)) { return $empty; }
        try {
            $data = json_decode((string) file_get_contents($path), true, 16, JSON_THROW_ON_ERROR);
            if (!is_array($data) || !is_string($data['account'] ?? null)) {
                throw new \RuntimeException('Préférences invalides.');
            }
            if ($data['account'] !== $this->accountId) { return $empty; }
            foreach (['hidden', 'pinned'] as $key) {
                $values = $data[$key] ?? null;
                if (!is_array($values) || !array_is_list($values)) {
                    throw new \RuntimeException('Préférences invalides.');
                }
                foreach ($values as $value) {
                    if (!is_string($value) || preg_match('/^\d{1,32}$/D', $value) !== 1) {
                        throw new \RuntimeException('Identifiant de modération invalide.');
                    }
                }
                $empty[$key] = array_values(array_unique($values));
            }
            return $empty;
        } catch (\Throwable) {
            // A corrupted moderation file must not cause previously hidden content to reappear.
            throw new \RuntimeException('Préférences de modération illisibles.');
        }
    }

    public function moderate(string $id, string $action): void
    {
        if (!$this->configured() || !in_array($action, ['hide', 'show', 'pin', 'unpin'], true)) {
            throw new \InvalidArgumentException('Action invalide.');
        }
        $this->withLock(function () use ($id, $action): void {
            if (!in_array($id, array_column($this->snapshot()['items'], 'id'), true)) {
                throw new \InvalidArgumentException('Publication introuvable.');
            }
            $preferences = $this->moderation();
            if ($action === 'hide') {
                $preferences['hidden'][] = $id;
                $preferences['pinned'] = array_values(array_diff($preferences['pinned'], [$id]));
            } elseif ($action === 'show') {
                $preferences['hidden'] = array_values(array_diff($preferences['hidden'], [$id]));
            } elseif ($action === 'pin') {
                if (in_array($id, $preferences['hidden'], true)) { throw new \InvalidArgumentException('Publication masquée.'); }
                $preferences['pinned'][] = $id;
            } else {
                $preferences['pinned'] = array_values(array_diff($preferences['pinned'], [$id]));
            }
            foreach (['hidden', 'pinned'] as $key) {
                $preferences[$key] = array_values(array_unique($preferences[$key]));
            }
            $fs = new Filesystem();
            $path = dirname($this->path).'/moderation.json';
            $fs->dumpFile($path, json_encode(['account' => $this->accountId] + $preferences, JSON_THROW_ON_ERROR));
            $fs->chmod($path, 0600);
        });
    }

    private function withLock(callable $operation): mixed
    {
        $fs = new Filesystem();
        $fs->mkdir(dirname($this->path), 0700);
        $lock = fopen(dirname($this->path).'/sync.lock', 'c');
        if ($lock === false) { throw new \RuntimeException('Verrou indisponible.'); }
        try {
            if (!flock($lock, LOCK_EX | LOCK_NB)) {
                throw new \RuntimeException('Une opération Instagram est déjà en cours.');
            }
            return $operation();
        } finally {
            fclose($lock);
        }
    }

    private function normalize(array $rows): array
    {
        $items = [];
        foreach (array_slice($rows, 0, 25) as $row) {
            if (!is_array($row) || !is_string($row['id'] ?? null) || !preg_match('/^\d{1,32}$/D', $row['id'])) { continue; }
            $url = $row['permalink'] ?? null;
            if (!is_string($url) || !preg_match('~^https://(?:www\.)?instagram\.com/(?:p|reel|tv)/[A-Za-z0-9_-]+/?$~D', $url)) { continue; }
            $type = $row['media_type'] ?? '';
            if (!in_array($type, ['IMAGE', 'VIDEO', 'CAROUSEL_ALBUM'], true)) { continue; }
            $timestamp = $row['timestamp'] ?? null;
            if (!is_string($timestamp) || !preg_match('/^\d{4}-\d{2}-\d{2}T/', $timestamp)) { continue; }
            try { $date = new \DateTimeImmutable($timestamp); } catch (\Throwable) { continue; }
            if ($date->getTimestamp() > time() + 300) { continue; }
            $items[$row['id']] = [
                'id' => $row['id'],
                'caption' => mb_substr(is_string($row['caption'] ?? null) ? $row['caption'] : '', 0, 2200),
                'permalink' => $url,
                'media_type' => $type,
                'media_product_type' => ($row['media_product_type'] ?? '') === 'REELS' ? 'REELS' : '',
                'timestamp' => $date->format(\DateTimeInterface::ATOM),
            ];
        }
        uasort($items, static fn (array $a, array $b): int => strtotime($b['timestamp']) <=> strtotime($a['timestamp']));
        return array_values($items);
    }
}
