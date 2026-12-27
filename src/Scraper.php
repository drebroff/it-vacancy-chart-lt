<?php

declare(strict_types=1);

namespace CvbankasChart;

use Closure;
use RuntimeException;

final class Scraper
{
    public const SOURCE = 'https://en.cvbankas.lt/';

    public function __construct(
        private readonly HtmlFetcher $fetcher,
        private readonly ListingParser $parser,
        private readonly ?JobDetailParser $detailParser = null
    ) {
    }

    public static function url(int $page): string
    {
        return self::SOURCE.'?'.http_build_query([
            'padalinys' => [76], 'page' => $page, 'save_locale' => 1, 'translate_ads' => 1,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    public function collect(?Closure $progress = null): array
    {
        $jobs = [];
        $maxPage = 1;
        $fingerprints = [];
        for ($page = 1; $page <= $maxPage; ++$page) {
            try {
                $html = $this->fetcher->fetch(self::url($page));
            } catch (HttpStatusException $error) {
                if ($page > 1 && $this->isPaginationEndRedirect($error, $page)) {
                    $maxPage = $page - 1;
                    break;
                }
                throw $error;
            }
            $result = $this->parser->parse($html, $page);
            $ids = array_keys($result['jobs']);
            sort($ids);
            $fingerprint = hash('sha256', implode(',', $ids));
            if (isset($fingerprints[$fingerprint])) {
                throw new RuntimeException('A complete page of jobs repeated; refusing an incomplete snapshot.');
            }
            $fingerprints[$fingerprint] = true;
            $maxPage = max($maxPage, $result['maxPage']);
            $jobs += $result['jobs'];
            $progress?->__invoke($page, $maxPage, count($jobs));
        }
        return ['jobs' => $jobs, 'pages' => $maxPage];
    }

    private function isPaginationEndRedirect(HttpStatusException $error, int $page): bool
    {
        if ($error->statusCode !== 301 && $error->statusCode !== 302) {
            return false;
        }
        if ($error->location === '') {
            return false;
        }
        $parts = parse_url($error->location);
        if (!is_array($parts)) {
            return false;
        }
        if (isset($parts['host']) && $parts['host'] !== 'en.cvbankas.lt') {
            return false;
        }
        $path = $parts['path'] ?? '/';
        if ($path !== '' && $path !== '/') {
            return false;
        }
        parse_str($parts['query'] ?? '', $query);
        if (($query['padalinys'][0] ?? null) !== '76') {
            return false;
        }
        if (!isset($query['page'])) {
            return true;
        }

        return is_scalar($query['page'])
            && ctype_digit((string) $query['page'])
            && (int) $query['page'] < $page;
    }

    /**
     * Enriches jobs with vacancy page descriptions.
     * Reuses cached descriptions when vacancy ID and title match.
     *
     * @param array<int|string, array{id: int|string, url: string, title: string, date?: string, description?: string}> $jobs
     * @param array<string, array{title: string, description: string}> $cachedJobs
     * @param (Closure(int $current, int $total, int $cacheHits, int $newFetches): void)|null $progress
     */
    public function fetchJobDetails(array &$jobs, array $cachedJobs = [], ?Closure $progress = null): void
    {
        $parser = $this->detailParser ?? new JobDetailParser();
        $total = count($jobs);
        $current = 0;
        $cacheHits = 0;
        $newFetches = 0;

        foreach ($jobs as $id => &$job) {
            ++$current;
            $strId = (string) $id;

            // Check cache: ID and title must match and description must be non-empty
            if (isset($cachedJobs[$strId])
                && $cachedJobs[$strId]['title'] === $job['title']
                && trim($cachedJobs[$strId]['description']) !== ''
            ) {
                $job['description'] = $cachedJobs[$strId]['description'];
                ++$cacheHits;
                $progress?->__invoke($current, $total, $cacheHits, $newFetches);
                continue;
            }

            // Fetch detail page
            try {
                $html = $this->fetcher->fetch($job['url']);
                $job['description'] = $parser->parse($html);
            } catch (\Throwable) {
                $job['description'] = '';
            }

            ++$newFetches;
            $progress?->__invoke($current, $total, $cacheHits, $newFetches);

            // Short polite delay between detail requests
            usleep(150000);
        }
        unset($job);
    }
}
