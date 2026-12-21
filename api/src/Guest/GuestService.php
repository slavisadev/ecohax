<?php

namespace App\Guest;

use App\Identity\IdentityService;
use App\Media\MediaService;
use App\Quests\QuestService;
use App\Shared\AccountPurge;
use App\Shared\ApiException;
use App\Shared\Json;
use App\Shared\Security\AuthUser;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * The guest preview: a visitor of /guest-welcome gets a throwaway account without a password, so designers and
 * testers can walk through the game without signing up. Off unless GUEST_ACCESS=1.
 * A guest is an ordinary player (role USER). Guest accounts use the IdentityService::GUEST_DOMAIN email domain
 * and are removed with app:guests:purge.
 */
final class GuestService
{
    /** Most guest accounts created within a day, over all visitors. */
    private const int DAILY_CAP = 300;
    private const array FOCUS = ['waste', 'energy', 'mobility'];
    /** What a played-in guest has behind them: quests done today, quests only started, and trips logged on a weekly quest. */
    private const array DONE = ['no-disposable-bottle', 'lights-off', 'walk-short-trip', 'transit-day'];
    private const array STARTED = ['leftovers', 'water-plants-evening'];
    private const string LOGGED = 'reusable-bags';

    public function __construct(
        private readonly Connection $db,
        private readonly IdentityService $identity,
        private readonly QuestService $quests,
        private readonly MediaService $media,
        private readonly AccountPurge $accounts,
        #[Autowire('%env(bool:GUEST_ACCESS)%')] private readonly bool $enabled,
    ) {
    }

    public function enabled(): bool
    {
        return $this->enabled;
    }

    /** Creates a guest. A played-in guest skips onboarding and starts with a few quests done through the real rules. */
    public function enter(bool $played, ?string $timezone): AuthUser
    {
        if (!$this->enabled) {
            throw ApiException::notFound('Guest preview');
        }
        if ((int) $this->db->fetchOne("select count(*) from users where email like ? and created_at > now() - interval '1 day'", [self::pattern()]) >= self::DAILY_CAP) {
            throw new ApiException(429, 'guest_full', 'The guest preview is busy. Please try again tomorrow');
        }
        $user = $this->identity->registerGuest($timezone);
        if ($played) {
            $this->playIn($user->id);
        }

        return $user;
    }

    /** Removes guest accounts and everything they created. Returns how many. */
    public function purge(?int $olderThanDays): int
    {
        // An account that holds a subscription is not a throwaway any more.
        $where = 'email like ? and not exists (select 1 from billing_subscriptions s where s.user_id = users.id)';
        $params = [self::pattern()];
        if (null !== $olderThanDays) {
            $where .= ' and created_at < now() - make_interval(days => ?)';
            $params[] = $olderThanDays;
        }
        foreach ($this->db->fetchFirstColumn("select id from media where status <> 'DELETED' and owner_id in (select id from users where $where)", $params) as $id) {
            $this->media->remove((int) $id);
        }

        return $this->accounts->purge($where, $params);
    }

    private function playIn(int $userId): void
    {
        $this->db->executeStatement(
            'update user_profiles set lifestyle = ?, starter_categories = ?, onboarded_at = now(), updated_at = now() where user_id = ?',
            [Json::encode(['home' => 'apartment', 'commute' => 'bike', 'time' => '15']), implode(',', self::FOCUS), $userId],
        );
        $ids = $this->db->fetchAllKeyValue(
            "select slug, id from challenges where status = 'PUBLISHED' and slug in (?)",
            [[...self::DONE, ...self::STARTED, self::LOGGED]], [ArrayParameterType::STRING]);
        foreach ([...self::DONE, ...self::STARTED, self::LOGGED] as $slug) {
            if (!isset($ids[$slug])) {
                continue;
            }
            // The catalog can be edited by an admin, so a quest that no longer fits is left out.
            try {
                $this->quests->start($userId, (int) $ids[$slug]);
                if (\in_array($slug, self::DONE, true)) {
                    $this->quests->submit($userId, (int) $ids[$slug], null, null, null, null);
                } elseif (self::LOGGED === $slug) {
                    $this->quests->log($userId, (int) $ids[$slug], null, 2);
                }
            } catch (ApiException) {
            }
        }
    }

    private static function pattern(): string
    {
        return '%@'.IdentityService::GUEST_DOMAIN;
    }
}
