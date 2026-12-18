<?php

namespace App\Tests\Grove;

use App\Grove\GroveService;
use App\Identity\IdentityService;
use App\Quests\QuestService;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/** Runs against the test database, inside a transaction that is rolled back after each test. */
final class GroveServiceTest extends KernelTestCase
{
    private Connection $db;
    private GroveService $grove;
    private QuestService $quests;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->db = self::getContainer()->get(Connection::class);
        self::assertStringEndsWith('_test', (string) $this->db->fetchOne('select current_database()'), 'These tests write rows: they need the test database');
        $this->db->beginTransaction();
        $this->grove = self::getContainer()->get(GroveService::class);
        $this->quests = self::getContainer()->get(QuestService::class);
    }

    protected function tearDown(): void
    {
        $this->db->rollBack();
        parent::tearDown();
    }

    public function testNewPlayerHasSixOpenHabitsEachLinkedToAQuest(): void
    {
        $view = $this->grove->view($this->player());

        self::assertSame(0, $view['count']);
        self::assertSame(array_keys(GroveService::HABITS), array_column($view['habits'], 'key'));
        foreach ($view['habits'] as $habit) {
            self::assertFalse($habit['done']);
            self::assertSame($this->challengeId(GroveService::HABITS[$habit['key']][0]), $habit['challengeId']);
        }
    }

    public function testApprovedCompletionMarksItsHabit(): void
    {
        $player = $this->player();
        $this->complete($player, 'lights-off');

        $view = $this->grove->view($player);
        self::assertSame(1, $view['count']);
        self::assertSame(['grove-light'], $this->doneKeys($view));
    }

    public function testRetriedSubmissionAndRepeatsOnOtherDaysCountOnce(): void
    {
        $player = $this->player();
        $id = $this->challengeId('lights-off');
        $this->quests->start($player, $id);
        $first = $this->quests->submit($player, $id, null, null, null, 'same-key');
        $replay = $this->quests->submit($player, $id, null, null, null, 'same-key');
        self::assertSame($first['id'], $replay['id']);
        // The same habit, approved on an earlier day as well.
        $this->db->executeStatement(
            "insert into challenge_completions (user_challenge_id, user_id, challenge_id, challenge_version, period_key, status, xp_reward)
             select user_challenge_id, user_id, challenge_id, challenge_version, '2026-01-01', 'APPROVED', xp_reward
             from challenge_completions where id = ?", [$first['id']]);

        self::assertSame(1, $this->grove->view($player)['count']);
    }

    public function testTwoQuestsOfOneHabitCountOnce(): void
    {
        $player = $this->player();
        $this->complete($player, 'walk-short-trip');
        $this->complete($player, 'transit-day');

        $view = $this->grove->view($player);
        self::assertSame(1, $view['count']);
        self::assertSame(['grove-bike'], $this->doneKeys($view));
    }

    public function testOnlyApprovedCompletionsCount(): void
    {
        $player = $this->player();
        $completion = $this->complete($player, 'leftovers');

        foreach (['PENDING_REVIEW' => 0, 'REJECTED' => 0, 'APPROVED' => 1, 'REVERSED' => 0] as $status => $expected) {
            $this->db->executeStatement('update challenge_completions set status = ? where id = ?', [$status, $completion]);
            self::assertSame($expected, $this->grove->view($player)['count'], $status);
        }
    }

    public function testPlayersDoNotShareProgress(): void
    {
        $first = $this->player();
        $second = $this->player();
        $this->complete($first, 'lights-off');
        $this->complete($first, 'no-disposable-bottle');
        $this->complete($second, 'water-plants-evening');

        self::assertSame(['grove-water', 'grove-light'], $this->doneKeys($this->grove->view($first)));
        self::assertSame(['grove-plant'], $this->doneKeys($this->grove->view($second)));
    }

    public function testOtherQuestsDoNotCount(): void
    {
        $player = $this->player();
        $this->complete($player, 'tap-off-brushing');

        self::assertSame(0, $this->grove->view($player)['count']);
    }

    public function testHabitLinksToItsNextPublishedQuest(): void
    {
        $player = $this->player();
        $this->complete($player, 'walk-short-trip');
        $this->db->executeStatement("update challenges set status = 'ARCHIVED' where slug in ('walk-short-trip', 'lights-off')");

        $habits = array_column($this->grove->view($player)['habits'], null, 'key');
        self::assertTrue($habits['grove-bike']['done'], 'A habit stays done after its quest is retired');
        self::assertSame($this->challengeId('transit-day'), $habits['grove-bike']['challengeId']);
        self::assertNull($habits['grove-light']['challengeId']);
    }

    private function player(): int
    {
        $name = 'grove'.bin2hex(random_bytes(6));

        return self::getContainer()->get(IdentityService::class)->register($name.'@example.invalid', $name, 'not-a-real-password', null, 'UTC')->id;
    }

    /** Starts and completes a quest through the real rules. Returns the completion id. */
    private function complete(int $player, string $slug): int
    {
        $id = $this->challengeId($slug);
        $this->quests->start($player, $id);
        $completion = $this->quests->submit($player, $id, null, null, null, null);
        self::assertSame('APPROVED', $completion['status']);

        return $completion['id'];
    }

    private function challengeId(string $slug): int
    {
        return (int) $this->db->fetchOne('select id from challenges where slug = ?', [$slug]);
    }

    /** @return list<string> */
    private function doneKeys(array $view): array
    {
        return array_column(array_filter($view['habits'], fn ($h) => $h['done']), 'key');
    }
}
