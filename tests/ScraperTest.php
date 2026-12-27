<?php

declare(strict_types=1);

namespace CvbankasChart\Tests;

use CvbankasChart\HtmlFetcher;
use CvbankasChart\HttpStatusException;
use CvbankasChart\ListingParser;
use CvbankasChart\Scraper;
use PHPUnit\Framework\TestCase;

final class ScraperTest extends TestCase
{
    public function testStopsCleanlyWhenTrailingPageRedirectsToBaseListing(): void
    {
        $fetcher = new class implements HtmlFetcher {
            public function fetch(string $url): string
            {
                if (str_contains($url, 'page=1')) {
                    return ScraperTest::listingHtml(1, 2, '1001', 'PHP Developer');
                }
                throw new HttpStatusException(302, $url, 'https://en.cvbankas.lt/?padalinys%5B0%5D=76');
            }
        };

        $scraper = new Scraper($fetcher, new ListingParser());
        $result = $scraper->collect();

        $this->assertSame(1, $result['pages']);
        $this->assertCount(1, $result['jobs']);
        $this->assertArrayHasKey('1001', $result['jobs']);
    }

    public function testThrowsWhenPageOneRedirects(): void
    {
        $fetcher = new class implements HtmlFetcher {
            public function fetch(string $url): string
            {
                throw new HttpStatusException(302, $url, 'https://en.cvbankas.lt/?padalinys%5B0%5D=76');
            }
        };

        $scraper = new Scraper($fetcher, new ListingParser());

        $this->expectException(HttpStatusException::class);
        $this->expectExceptionMessage('HTTP 302 while fetching');
        $scraper->collect();
    }

    public function testThrowsWhenTrailingPageRedirectsToUnexpectedLocation(): void
    {
        $fetcher = new class implements HtmlFetcher {
            public function fetch(string $url): string
            {
                if (str_contains($url, 'page=1')) {
                    return ScraperTest::listingHtml(1, 2, '1001', 'PHP Developer');
                }
                throw new HttpStatusException(302, $url, 'https://www.cvbankas.lt/login');
            }
        };

        $scraper = new Scraper($fetcher, new ListingParser());

        $this->expectException(HttpStatusException::class);
        $this->expectExceptionMessage('HTTP 302 while fetching');
        $scraper->collect();
    }

    public static function listingHtml(int $currentPage, int $maxPage, string $jobId, string $title): string
    {
        $pages = '';
        for ($i = 1; $i <= $maxPage; ++$i) {
            $class = $i === $currentPage ? ' class="current"' : '';
            $pages .= '<li><a'.$class.' href="?page='.$i.'">'.$i.'</a></li>';
        }

        return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head><title>IT Jobs</title></head>
<body>
    <select name="padalinys">
        <option value="76" selected>IT</option>
    </select>
    <div id="js_id_id_job_ad_list">
        <article class="list_article" id="job_ad_{$jobId}">
            <a class="list_a" href="https://en.cvbankas.lt/job-slug/1-{$jobId}">
                <h3 class="list_h3" lang="en">{$title}</h3>
                <span class="txt_list_2">1 day ago</span>
            </a>
        </article>
    </div>
    <ul class="pages_ul">{$pages}</ul>
</body>
</html>
HTML;
    }
}
