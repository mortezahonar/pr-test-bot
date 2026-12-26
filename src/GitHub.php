<?php

declare(strict_types=1);

final class GitHub
{
    private const API = 'https://api.github.com';
    private const REPO = 'joomla/joomla-cms';

    public function __construct(private string $token = '')
    {
    }

    /**
     * GET a path with automatic pagination. Returns the decoded array.
     */
    public function paginate(string $path): array
    {
        $items = [];
        $page = 1;
        $separator = str_contains($path, '?') ? '&' : '?';

        while (true) {
            $url = self::API . $path . $separator . 'per_page=100&page=' . $page;
            $res = $this->request('GET', $url);

            if (!is_array($res['json'])) {
                throw new RuntimeException('GitHub invalid JSON for ' . $url);
            }

            if ($res['json'] === [] || array_is_list($res['json']) === false) {
                // Single object response (not paginated).
                return $res['json'];
            }

            $items = array_merge($items, $res['json']);

            if (count($res['json']) < 100) {
                break;
            }

            $page++;

            if ($page > 20) {
                break;
            }
        }

        return $items;
    }

    public function pull(int $number): array
    {
        return $this->paginate('/repos/' . self::REPO . '/pulls/' . $number);
    }

    /** @return array{type:string,number:int,url:string,key:string}|null */
    public static function parseTargetUrl(string $url): ?array
    {
        $parts = parse_url(trim($url));

        if (($parts['scheme'] ?? '') !== 'https' || strtolower((string) ($parts['host'] ?? '')) !== 'github.com') {
            return null;
        }

        $segments = explode('/', trim((string) ($parts['path'] ?? ''), '/'));

        if (count($segments) !== 4 || strtolower($segments[0]) !== 'joomla' || strtolower($segments[1]) !== 'joomla-cms') {
            return null;
        }

        $type = match (strtolower($segments[2])) {
            'pull' => 'pr',
            'issues' => 'issue',
            'discussions' => 'discussion',
            default => null,
        };
        $number = ctype_digit($segments[3]) ? (int) $segments[3] : 0;

        if ($type === null || $number < 1 || $number > 99999999) {
            return null;
        }

        return [
            'type'   => $type,
            'number' => $number,
            'url'    => 'https://github.com/joomla/joomla-cms/' . $segments[2] . '/' . $number,
            'key'    => $type . '-' . $number,
        ];
    }

    public function issue(int $number): array
    {
        return $this->paginate('/repos/' . self::REPO . '/issues/' . $number);
    }

    public function discussion(int $number): array
    {
        $query = <<<'GRAPHQL'
query ($number: Int!) {
  repository(owner: "joomla", name: "joomla-cms") {
    discussion(number: $number) {
      number
      url
      title
      body
      createdAt
      closed
      author { login }
      comments(first: 100) {
        nodes {
          body
          createdAt
          author { login }
          authorAssociation
          url
        }
      }
    }
  }
}
GRAPHQL;

        $json = $this->graphql($query, ['number' => $number]);
        $discussion = $json['data']['repository']['discussion'] ?? null;

        if (!is_array($discussion)) {
            throw new RuntimeException('GitHub discussion #' . $number . ' not found.');
        }

        return $discussion;
    }

    /**
     * Resolve a numeric GitHub reference to its canonical issue or PR URL.
     */
    public function referenceUrl(int $number): string
    {
        $item = $this->paginate('/repos/' . self::REPO . '/issues/' . $number);

        return isset($item['pull_request'])
            ? 'https://github.com/' . self::REPO . '/pull/' . $number
            : 'https://github.com/' . self::REPO . '/issues/' . $number;
    }

    public function issueComments(int $number): array
    {
        $all = $this->paginate('/repos/' . self::REPO . '/issues/' . $number . '/comments');

        return is_array($all) ? $all : [];
    }

    public function reviewComments(int $number): array
    {
        $all = $this->paginate('/repos/' . self::REPO . '/pulls/' . $number . '/comments');

        return is_array($all) ? $all : [];
    }

    public function timeline(int $number): array
    {
        $all = $this->paginate('/repos/' . self::REPO . '/issues/' . $number . '/timeline');

        return is_array($all) ? $all : [];
    }

    public function reviews(int $number): array
    {
        $all = $this->paginate('/repos/' . self::REPO . '/pulls/' . $number . '/reviews');

        return is_array($all) ? $all : [];
    }

    public function user(string $login): array
    {
        return $this->paginate('/users/' . rawurlencode($login));
    }

    private function request(string $method, string $url): array
    {
        $headers = [
            'Accept'               => 'application/vnd.github+json',
            'X-GitHub-Api-Version' => '2022-11-28',
            'User-Agent'           => 'joomla-pr-test-bot',
        ];

        if ($this->token !== '') {
            $headers['Authorization'] = 'Bearer ' . $this->token;
        }

        $res = Http::json($method, $url, $headers);

        if ($res['status'] === 403 || $res['status'] === 429) {
            throw new RuntimeException('GitHub rate limit or forbidden (HTTP ' . $res['status'] . '): ' . $res['raw']);
        }

        if ($res['status'] >= 400) {
            throw new RuntimeException('GitHub HTTP ' . $res['status'] . ': ' . $res['raw']);
        }

        return $res;
    }

    private function graphql(string $query, array $variables): array
    {
        $headers = [
            'Accept'               => 'application/vnd.github+json',
            'Content-Type'         => 'application/json',
            'X-GitHub-Api-Version' => '2022-11-28',
            'User-Agent'           => 'joomla-pr-test-bot',
        ];

        if ($this->token !== '') {
            $headers['Authorization'] = 'Bearer ' . $this->token;
        }

        $res = Http::json('POST', 'https://api.github.com/graphql', $headers, [
            'query'     => $query,
            'variables' => $variables,
        ]);

        if ($res['status'] >= 400 || !is_array($res['json']) || isset($res['json']['errors'])) {
            throw new RuntimeException('GitHub Discussions API request failed.');
        }

        return $res['json'];
    }
}
