<?php

declare(strict_types=1);

namespace App;

use DOMDocument;
use DOMXPath;
use ICal\ICal;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use it\thecsea\simple_caldav_client\SimpleCalDAVClient;
use RuntimeException;

final class CalDav implements CalDavService
{
    private string $url;

    private string $user;

    private string $password;

    private ?SimpleCalDAVClient $client = null;

    /** @var array<int|string, mixed>|null */
    private ?array $calendars = null;

    public function __construct()
    {
        $this->url = (string) config('caldav.url');
        $this->user = (string) config('caldav.user');
        $this->password = (string) config('caldav.password');
    }

    public static function make(): CalDavService
    {
        if (app()->bound(CalDavService::class)) {
            return app(CalDavService::class);
        }

        if (app()->bound(self::class)) {
            return app(self::class);
        }

        return new self;
    }

    private function client(): SimpleCalDAVClient
    {
        if ( ! $this->client instanceof SimpleCalDAVClient) {
            $this->client = new SimpleCalDAVClient;
            $this->client->connect($this->url, $this->user, $this->password);
        }

        return $this->client;
    }

    public function calendars(?string $id = null)
    {
        if ($this->calendars === null) {
            $this->calendars = $this->client()->findCalendars();
        }

        return $id === null ? collect($this->calendars)->values() : $this->calendars[$id];
    }

    public function todos(string $calendarId): Collection
    {
        [$protocol, $rest] = explode('://', $this->url, limit: 2);

        $user = rawurlencode($this->user);
        $password = rawurlencode($this->password);
        $encodedCalendarId = rawurlencode($calendarId);

        $calendar = new ICal("{$protocol}://{$user}:{$password}@{$rest}/{$encodedCalendarId}?export")->cal;
        $todos = $calendar['VTODO'] ?? [];

        return collect(is_array($todos) ? $todos : []);
    }

    public function completeTodo(string $calendarId, string $taskUid): void
    {
        $todo = $this->findTodoResource($calendarId, $taskUid);

        $response = Http::withBasicAuth($this->user, $this->password)
            ->when($this->isStrongEtag($todo['etag']), fn ($request) => $request->withHeaders(['If-Match' => $todo['etag']]))
            ->withBody($this->completeVtodo($todo['data'], $taskUid), 'text/calendar; charset=utf-8')
            ->put($todo['url']);

        if ( ! $response->successful()) {
            throw new RuntimeException(sprintf(
                'Could not complete todo %s in calendar %s: server responded with HTTP %d%s',
                $taskUid,
                $calendarId,
                $response->status(),
                $this->responseDetails($response->body()),
            ));
        }
    }

    /**
     * Look up the exact calendar object and etag for a todo using a REPORT query
     * filtered by UID. This avoids downloading every todo in the calendar and
     * treats 207 Multi-Status as the success status it is.
     */
    private function findTodoResource(string $calendarId, string $taskUid): array
    {
        $calendarUrl = mb_rtrim($this->url, '/') . '/' . rawurlencode($calendarId) . '/';

        $response = Http::withBasicAuth($this->user, $this->password)
            ->withHeaders([
                'Depth' => '1',
                'Content-Type' => 'application/xml; charset=utf-8',
            ])
            ->withBody($this->todoReport($taskUid), 'application/xml; charset=utf-8')
            ->send('REPORT', $calendarUrl);

        if ( ! $response->successful()) {
            throw new RuntimeException(sprintf(
                'Could not look up todo %s in calendar %s: server responded with HTTP %d%s',
                $taskUid,
                $calendarId,
                $response->status(),
                $this->responseDetails($response->body()),
            ));
        }

        $resource = $this->parseTodoReport($response->body(), $calendarUrl, $taskUid);

        if ($resource === null) {
            throw new RuntimeException("Could not find todo {$taskUid} in calendar {$calendarId}.");
        }

        return $resource;
    }

    private function todoReport(string $taskUid): string
    {
        $uid = htmlspecialchars($taskUid, ENT_XML1 | ENT_QUOTES, 'UTF-8');

        return <<<XML
            <?xml version="1.0" encoding="utf-8" ?>
            <C:calendar-query xmlns:D="DAV:" xmlns:C="urn:ietf:params:xml:ns:caldav">
            <D:prop>
                <D:getetag/>
                <C:calendar-data/>
            </D:prop>
            <C:filter>
                <C:comp-filter name="VCALENDAR">
                <C:comp-filter name="VTODO">
                    <C:prop-filter name="UID">
                    <C:text-match collation="i;octet">{$uid}</C:text-match>
                    </C:prop-filter>
                </C:comp-filter>
                </C:comp-filter>
            </C:filter>
            </C:calendar-query>
            XML;
    }

    private function parseTodoReport(string $body, string $calendarUrl, string $taskUid): ?array
    {
        $document = new DOMDocument;

        if ( ! @$document->loadXML($body)) {
            throw new RuntimeException('Received an invalid CalDAV response while looking up the todo.');
        }

        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('d', 'DAV:');
        $xpath->registerNamespace('c', 'urn:ietf:params:xml:ns:caldav');

        foreach ($xpath->query('//d:response') as $node) {
            $data = $this->firstText($xpath, 'd:propstat/d:prop/c:calendar-data', $node);

            if ( ! $this->todoHasUid($data, $taskUid)) {
                continue;
            }

            return [
                'url' => $this->resolveResourceUrl($this->firstText($xpath, 'd:href', $node), $calendarUrl),
                'etag' => $this->firstText($xpath, 'd:propstat/d:prop/d:getetag', $node),
                'data' => $data,
            ];
        }

        return null;
    }

    private function firstText(DOMXPath $xpath, string $query, $context): string
    {
        foreach ($xpath->query($query, $context) as $node) {
            if (mb_trim($node->textContent) !== '') {
                return mb_trim($node->textContent);
            }
        }

        return '';
    }

    private function resolveResourceUrl(string $href, string $calendarUrl): string
    {
        if (preg_match('#^https?://#i', $href)) {
            return $href;
        }

        if (str_starts_with($href, '/')) {
            $parts = parse_url($this->url);

            return $parts['scheme'] . '://' . $parts['host']
                . (isset($parts['port']) ? ':' . $parts['port'] : '')
                . $href;
        }

        return $calendarUrl . mb_ltrim($href, '/');
    }

    private function isStrongEtag(string $etag): bool
    {
        return (bool) preg_match('/^"[^"]*"$/', $etag);
    }

    private function responseDetails(string $body): string
    {
        $body = mb_trim($body);

        return $body === '' ? '' : ': ' . Str::limit($body, 500);
    }

    private function todoHasUid(string $data, string $uid): bool
    {
        return (bool) preg_match('/^UID(?:;[^:]*)?:[ \t]*' . preg_quote($uid, '/') . '[ \t]*\r?$/m', $data);
    }

    private function completeVtodo(string $data, string $taskUid): string
    {
        $data = preg_replace('/\r\n|\r|\n/', "\r\n", $data) ?? $data;
        $eol = "\r\n";
        $timestamp = now()->utc()->format('Ymd\THis\Z');

        return preg_replace_callback(
            '/BEGIN:VTODO\b.*?END:VTODO/s',
            function (array $matches) use ($taskUid, $timestamp, $eol): string {
                if ( ! $this->todoHasUid($matches[0], $taskUid)) {
                    return $matches[0];
                }

                $block = $this->setVtodoProperty($matches[0], 'STATUS', 'COMPLETED', $eol);
                $block = $this->setVtodoProperty($block, 'COMPLETED', $timestamp, $eol);
                $block = $this->setVtodoProperty($block, 'PERCENT-COMPLETE', '100', $eol);
                $block = $this->setVtodoProperty($block, 'LAST-MODIFIED', $timestamp, $eol);

                return $this->setVtodoProperty($block, 'DTSTAMP', $timestamp, $eol);
            },
            $data,
        ) ?? $data;
    }

    private function setVtodoProperty(string $block, string $name, string $value, string $eol): string
    {
        $pattern = '/^' . preg_quote($name, '/') . '(?:;[^:]*)?:[^\r\n]*/m';

        if (preg_match($pattern, $block)) {
            return preg_replace($pattern, $name . ':' . $value, $block, 1) ?? $block;
        }

        return preg_replace('/^END:VTODO/m', $name . ':' . $value . $eol . 'END:VTODO', $block, 1) ?? $block;
    }
}
