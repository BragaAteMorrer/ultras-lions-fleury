<?php

namespace App\Tests\Service;

use App\Service\InstagramFeed;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class InstagramFeedTest extends TestCase
{
    public function testDisabledFeedMakesNoRequestsAndEnabledFeedKeepsSafeDeduplicatedCache(): void
    {
        $dir = sys_get_temp_dir().'/instagram-test-'.bin2hex(random_bytes(8));
        try {
            $offline = new InstagramFeed(new MockHttpClient(), $dir, null, null, null, null);
            self::assertFalse($offline->configured());
            self::assertSame([], $offline->publicItems());
            $valid = ['id' => '12345', 'caption' => '<script>alert(1)</script>', 'media_type' => 'IMAGE',
                'permalink' => 'https://www.instagram.com/p/ABC_123/', 'timestamp' => '2025-01-01T10:00:00+00:00'];
            $invalid = array_replace($valid, ['id' => '999', 'permalink' => 'https://evil.example/']);
            $http = new MockHttpClient([
                new MockResponse(json_encode(['data' => [$valid, $valid, $invalid]], JSON_THROW_ON_ERROR)),
                new MockResponse('{"error":"unavailable"}', ['http_code' => 500]),
            ]);
            $feed = new InstagramFeed($http, $dir, 'fake-test-token', '123', 'v25.0', '1');
            self::assertSame(1, $feed->sync());
            self::assertCount(1, $feed->publicItems());
            self::assertStringNotContainsString('fake-test-token', file_get_contents($dir.'/var/instagram/feed.json'));
            $hidden = new InstagramFeed(new MockHttpClient(), $dir, 'fake-test-token', '123', 'v25.0', null);
            self::assertSame([], $hidden->publicItems());
            $other = new InstagramFeed(new MockHttpClient(), $dir, 'fake-test-token', '456', 'v25.0', '1');
            self::assertSame([], $other->publicItems());
            try { $feed->sync(); self::fail('Expected failure'); } catch (\RuntimeException) {}
            self::assertCount(1, $feed->publicItems());
        } finally { (new Filesystem())->remove($dir); }
    }
    public function testModerationSurvivesRefreshAndDueSyncDoesNotContactApi(): void
    {
        $dir = sys_get_temp_dir().'/instagram-test-'.bin2hex(random_bytes(8));
        try {
            $first = ['id' => '101', 'caption' => 'First', 'media_type' => 'IMAGE', 'permalink' => 'https://www.instagram.com/p/ABC/', 'timestamp' => '2025-01-02T10:00:00+00:00'];
            $second = array_replace($first, ['id' => '102', 'caption' => 'Second', 'permalink' => 'https://www.instagram.com/p/DEF/', 'timestamp' => '2025-01-01T10:00:00+00:00']);
            $response = json_encode(['data' => [$first, $second]], JSON_THROW_ON_ERROR);
            $http = new MockHttpClient([new MockResponse($response), new MockResponse($response)]);
            $feed = new InstagramFeed($http, $dir, 'fake', '123', 'v25.0', '1');
            self::assertSame(2, $feed->sync());
            $feed->moderate('102', 'pin');
            self::assertSame(['102', '101'], array_column($feed->publicItems(), 'id'));
            $feed->moderate('101', 'hide');
            self::assertSame(['102'], array_column($feed->publicItems(), 'id'));
            self::assertSame(2, $feed->sync(true));
            self::assertSame(1, $http->getRequestsCount());
            $feed->sync();
            self::assertSame(2, $http->getRequestsCount());
            self::assertSame(['102'], array_column($feed->publicItems(), 'id'));
            $feed->moderate('101', 'show');
            $feed->moderate('102', 'unpin');
            self::assertSame(['101', '102'], array_column($feed->publicItems(), 'id'));
            file_put_contents($dir.'/var/instagram/moderation.json', '{invalid');
            self::assertSame([], $feed->publicItems());
        } finally { (new Filesystem())->remove($dir); }
    }
}
