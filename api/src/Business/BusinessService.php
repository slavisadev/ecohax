<?php

namespace App\Business;

use App\Business\Input\PilotRequestInput;
use App\Shared\ApiException;
use App\Shared\Cursor;
use App\Shared\Time;
use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;

/**
 * The company offer: the public switch and price, pilot requests from the form on /business, and the
 * funnel counts. Nothing here reads or writes player data.
 */
final class BusinessService
{
    /** What the pages may report. pilot_request is written here when a request is saved, never by the browser. */
    public const array PAGE_EVENTS = ['business_view', 'demo_start', 'demo_forest_change', 'demo_report_preview', 'pilot_cta'];
    private const int PILOT_DAYS = 30;
    private const int PILOT_SEATS = 50;

    public function __construct(
        private readonly Connection $db,
        #[Autowire('%env(bool:BUSINESS_PAGES)%')] private readonly bool $enabled,
        #[Autowire('%env(int:BUSINESS_PILOT_PRICE_EUR)%')] private readonly int $priceEur,
        #[Autowire('%kernel.secret%')] private readonly string $secret,
    ) {
    }

    public function enabled(): bool
    {
        return $this->enabled;
    }

    /** What the pages need to know. The offer is left out while the switch is off. */
    public function config(): array
    {
        if (!$this->enabled) {
            return ['enabled' => false];
        }

        return ['enabled' => true, 'pilot' => ['price' => $this->priceEur, 'currency' => 'EUR', 'days' => self::PILOT_DAYS, 'seats' => self::PILOT_SEATS]];
    }

    /** Saves a pilot request once per request key. A repeat with the same key changes nothing. */
    public function request(PilotRequestInput $in, Request $http): void
    {
        $this->mustBeOpen();
        $start = $in->preferredStart;
        // One day of slack: the visitor's "today" can be ahead of or behind the server's.
        if (null !== $start && $start < gmdate('Y-m-d', time() - 86400)) {
            throw new ApiException(400, 'validation_failed', 'The start date is in the past');
        }
        $this->db->executeStatement(
            'insert into business_pilot_requests (request_key, name, email, company, team_size, preferred_start)
             values (:key, :name, :email, :company, :size, :start) on conflict (request_key) do nothing',
            ['key' => $in->requestKey, 'name' => trim($in->name), 'email' => mb_strtolower(trim($in->email)), 'company' => trim($in->company),
                'size' => $in->teamSize, 'start' => '' === (string) $start ? null : $start],
        );
        $this->record('pilot_request', $http);
    }

    /** Counts one funnel step for today's visitor. */
    public function track(string $event, Request $http): void
    {
        $this->mustBeOpen();
        if (!\in_array($event, self::PAGE_EVENTS, true)) {
            throw new ApiException(400, 'validation_failed', 'Unknown event');
        }
        $this->record($event, $http);
    }

    /** @return array{items: list<array<string, mixed>>, nextCursor: int|null} */
    public function adminRequests(int $before, int $limit): array
    {
        $rows = $this->db->fetchAllAssociative(
            'select id, name, email, company, team_size, preferred_start, created_at from business_pilot_requests
             where id < :before order by id desc limit :limit',
            ['before' => $before, 'limit' => $limit + 1],
        );
        $page = Cursor::page($rows, $limit);
        $page['items'] = array_map(fn (array $r) => [
            'id' => (int) $r['id'],
            'name' => $r['name'],
            'email' => $r['email'],
            'company' => $r['company'],
            'teamSize' => (int) $r['team_size'],
            'preferredStart' => $r['preferred_start'],
            'createdAt' => Time::iso($r['created_at']),
        ], $page['items']);

        return $page;
    }

    /**
     * Visitors per funnel step over the last days. A visitor is counted once per step and day.
     *
     * @return array{days: int, steps: array<string, int>, requests: int}
     */
    public function adminFunnel(int $days): array
    {
        $days = max(1, min($days, 365));
        $steps = array_fill_keys([...self::PAGE_EVENTS, 'pilot_request'], 0);
        $counts = $this->db->fetchAllKeyValue(
            'select event, count(*) from business_funnel_events where day > current_date - cast(:days as integer) group by event', ['days' => $days]);
        foreach ($counts as $event => $count) {
            $steps[$event] = (int) $count;
        }
        $requests = (int) $this->db->fetchOne('select count(*) from business_pilot_requests where created_at > now() - make_interval(days => cast(:days as integer))', ['days' => $days]);

        return ['days' => $days, 'steps' => $steps, 'requests' => $requests];
    }

    private function mustBeOpen(): void
    {
        if (!$this->enabled) {
            throw ApiException::notFound('Business page');
        }
    }

    /**
     * No cookie and no stored address: the visitor is a hash of address and browser that changes every day,
     * so steps can be compared within a day and nobody can be followed across days. Browsers that ask not
     * to be tracked are not counted, and neither are crawlers.
     */
    private function record(string $event, Request $http): void
    {
        $agent = (string) $http->headers->get('User-Agent');
        if ('1' === $http->headers->get('DNT') || '1' === $http->headers->get('Sec-GPC') || '' === $agent || preg_match('/bot|crawl|spider|slurp|preview/i', $agent)) {
            return;
        }
        $visitor = substr(hash('sha256', gmdate('Y-m-d').'|'.$http->getClientIp().'|'.$agent.'|'.$this->secret), 0, 32);
        $this->db->executeStatement('insert into business_funnel_events (event, visitor) values (?, ?) on conflict (day, event, visitor) do nothing', [$event, $visitor]);
    }
}
