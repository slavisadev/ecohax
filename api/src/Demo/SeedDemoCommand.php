<?php

namespace App\Demo;

use App\Catalog\CatalogService;
use App\Character\CharacterService;
use App\Progression\Levels;
use App\Progression\ProgressionService;
use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Fills the database with a simulated community. Every player is simulated day by day through the real game
 * rules (level gates, prerequisites, streaks, weekly logs, project steps, XP curves, achievements and unlocks),
 * then shares posts, comments, reacts, follows and discusses. Demo accounts use the DOMAIN email domain,
 * cannot sign in, and are removed again with --purge.
 */
#[AsCommand('app:demo:seed', 'Seed (or --purge) a simulated community of demo players')]
final class SeedDemoCommand
{
    public const string DOMAIN = 'demo.ecoquest.invalid';
    private const array SEGMENTS = [
        // name => [share, active-day probability, habit completion probability, one-off probability, dailies, weeklies, churn probability, churn after days]
        'power' => [0.12, 0.85, 0.8, 0.18, [3, 5], [1, 3], 0.05, [30, 150]],
        'regular' => [0.33, 0.5, 0.65, 0.1, [1, 3], [0, 2], 0.25, [14, 90]],
        'casual' => [0.55, 0.3, 0.55, 0.06, [1, 2], [0, 1], 0.55, [1, 30]],
    ];
    private const array SEGMENT_WEIGHT = ['power' => 8, 'regular' => 3, 'casual' => 1];

    private int $now;
    /** @var array<int, array> challenge defs by id */
    private array $defs = [];
    private array $catSlug = [];
    private array $assetId = [];
    private array $assetSlot = [];
    private array $assetRarity = [];
    private array $levelRewards = [];
    private array $achievements = [];
    private array $users = [];
    private array $completions = [];
    private array $ucRows = [];
    private array $logRows = [];
    private array $stepRows = [];
    private array $ucPool = [];

    public function __construct(private readonly Connection $db, private readonly CatalogService $catalog)
    {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option('Number of demo players')] int $users = 3000,
        #[Option('Days of history to simulate')] int $days = 180,
        #[Option('Random seed, for repeatable data')] int $seed = 2026,
        #[Option('Remove all demo data instead of seeding')] bool $purge = false,
    ): int {
        ini_set('memory_limit', '1536M');
        if ($purge) {
            $this->db->transactional(fn () => $this->purge($io));

            return Command::SUCCESS;
        }
        if ($this->db->fetchOne('select count(*) from users where email like ?', ['%@'.self::DOMAIN])) {
            $io->error('Demo data already exists. Run with --purge first.');

            return Command::FAILURE;
        }
        mt_srand($seed);
        $this->now = time();
        $this->load();
        $started = microtime(true);
        $this->db->transactional(function () use ($io, $users, $days) {
            $io->writeln('Creating players…');
            $this->createUsers($users, $days);
            $io->writeln('Simulating quests…');
            $io->progressStart(\count($this->users));
            foreach ($this->users as $i => $u) {
                $this->simulate($i);
                $io->progressAdvance();
                if (0 === $i % 250) {
                    $this->flushQuestRows();
                }
            }
            $io->progressFinish();
            $this->flushQuestRows();
            $io->writeln('Writing completions and XP…');
            $this->writeCompletions();
            $io->writeln('Building the community…');
            $this->writeSocial();
            $io->writeln('Writing characters, badges and stats…');
            $this->writeProgress();
        });
        $io->success(\sprintf('Seeded %d demo players with %d completions in %.0fs.', \count($this->users), \count($this->completions), microtime(true) - $started));

        return Command::SUCCESS;
    }

    // ---- setup --------------------------------------------------------------------------------

    private function load(): void
    {
        foreach ($this->catalog->search(null, null, null, null, null, false) as $d) {
            $this->defs[$d['id']] = $d;
        }
        foreach ($this->catalog->categories(true) as $c) {
            $this->catSlug[$c['id']] = $c['slug'];
        }
        foreach ($this->db->fetchAllAssociative('select id, slot, asset_key, rarity, starter from avatar_assets') as $a) {
            $this->assetId[$a['asset_key']] = (int) $a['id'];
            $this->assetSlot[(int) $a['id']] = $a['slot'];
            $this->assetRarity[(int) $a['id']] = ['COMMON' => 0, 'RARE' => 1, 'EPIC' => 2, 'LEGENDARY' => 3][$a['rarity']];
        }
        foreach ($this->db->fetchAllAssociative('select level, reward_asset_id from level_definitions where reward_asset_id is not null') as $l) {
            $this->levelRewards[(int) $l['level']] = (int) $l['reward_asset_id'];
        }
        foreach ($this->db->fetchAllAssociative('select id, code, criteria, reward_asset_id, sort_order from achievements order by sort_order') as $a) {
            $this->achievements[] = ['id' => (int) $a['id'], 'criteria' => json_decode($a['criteria'], true),
                'reward' => null === $a['reward_asset_id'] ? null : (int) $a['reward_asset_id'], 'sort' => (int) $a['sort_order']];
        }
    }

    private function createUsers(int $n, int $days): void
    {
        $taken = array_flip(array_map('strtolower', $this->db->fetchFirstColumn('select username from users')));
        $ids = $this->reserve('users', $n);
        $countryWeights = array_map(fn ($c) => $c[0], DemoContent::COUNTRIES);
        $segmentWeights = array_map(fn ($s) => $s[0], self::SEGMENTS);
        $hash = password_hash(bin2hex(random_bytes(24)), \PASSWORD_BCRYPT);
        $categories = array_values($this->catSlug);
        $userRows = $profileRows = [];
        foreach ($ids as $i => $id) {
            $country = self::weighted($countryWeights);
            [, $zones, $lang] = DemoContent::COUNTRIES[$country];
            $first = self::pick(DemoContent::FIRST_NAMES[$lang] ?? DemoContent::FIRST_NAMES['en']);
            $last = self::pick(DemoContent::LAST_NAMES[$lang] ?? DemoContent::LAST_NAMES['en']);
            $username = $this->username($first, $last, $taken);
            $display = match (mt_rand(0, 3)) {
                0, 1 => "$first $last",
                2 => $first,
                default => $first.' '.mb_substr($last, 0, 1).'.',
            };
            $segment = self::weighted($segmentWeights);
            $seg = self::SEGMENTS[$segment];
            // More players joined recently: the age distribution leans towards today.
            $signup = $this->now - (int) ($days * 86400 * (1 - sqrt(self::rnd()))) - mt_rand(0, 3600);
            $lastActive = $this->now;
            if (self::rnd() < $seg[6]) {
                $lastActive = min($this->now, $signup + mt_rand($seg[7][0], $seg[7][1]) * 86400);
            }
            $starter = self::sample($categories, mt_rand(1, 3));
            $this->users[] = [
                'idx' => $i, 'id' => $id, 'username' => $username, 'display' => $display, 'first' => $first, 'tz' => self::pick($zones),
                'segment' => $segment, 'signup' => $signup, 'lastActive' => $lastActive, 'starter' => $starter,
                'xp' => 0, 'catXp' => [], 'catDone' => [], 'stats' => self::emptyStats(), 'earned' => [], 'unlocks' => [],
                'once' => [], 'level' => 1,
            ];
            $userRows[] = [$id, $username.'@'.self::DOMAIN, $username, $hash, 'USER', 'ACTIVE', self::ts($signup), self::ts($signup)];
            $profileRows[] = [$id, $display, self::rnd() < 0.55 ? self::pick(DemoContent::BIOS) : null, $country, 'en', $this->users[$i]['tz'],
                self::rnd() < 0.92 ? 'PUBLIC' : 'PRIVATE', json_encode(self::pick(DemoContent::LIFESTYLES)), implode(',', $starter),
                self::ts($signup + mt_rand(60, 900)), self::ts($signup + mt_rand(60, 900))];
        }
        $this->insert('users', ['id', 'email', 'username', 'password_hash', 'role', 'status', 'adult_confirmed_at', 'created_at'], $userRows, true);
        $this->insert('user_profiles', ['user_id', 'display_name', 'bio', 'country', 'locale', 'timezone', 'visibility', 'lifestyle',
            'starter_categories', 'onboarded_at', 'updated_at'], $profileRows);
    }

    private function username(string $first, string $last, array &$taken): string
    {
        $f = strtolower(self::ascii($first));
        $l = strtolower(str_replace(' ', '', self::ascii($last)));
        for ($try = 0; ; ++$try) {
            $candidate = match (mt_rand(0, 5)) {
                0 => $f.'_'.substr($l, 0, 1).mt_rand(1, 99),
                1 => self::pick(DemoContent::HANDLE_WORDS).'_'.$f,
                2 => $f.$l,
                3 => $f.mt_rand(10, 9999),
                4 => $f.'_'.$l,
                default => $f.'_'.self::pick(DemoContent::HANDLE_WORDS),
            };
            $candidate = substr(preg_replace('/[^a-z0-9_]/', '', $candidate), 0, 24);
            if ($try > 3) {
                $candidate = substr($candidate, 0, 19).mt_rand(100, 99999);
            }
            if (\strlen($candidate) >= 3 && !isset($taken[$candidate])) {
                $taken[$candidate] = true;

                return $candidate;
            }
        }
    }

    // ---- quest simulation ---------------------------------------------------------------------

    private function simulate(int $i): void
    {
        $u = &$this->users[$i];
        $seg = self::SEGMENTS[$u['segment']];
        $tz = new \DateTimeZone($u['tz']);
        $day = new \DateTimeImmutable('@'.$u['signup'])->setTimezone($tz)->setTime(0, 0);
        $end = min($u['lastActive'], $this->now);
        $dailies = $weeklies = $tracked = [];
        $lastDaily = [];
        $weekLogs = [];
        $weekDone = [];
        $ucs = [];
        $maxDailies = mt_rand(...$seg[4]);
        $maxWeeklies = mt_rand(...$seg[5]);
        $this->unlock($u, $this->starterAssets(), $u['signup'], 'STARTER', null);

        for (; $day->getTimestamp() <= $end; $day = $day->modify('+1 day')) {
            $first = $day->getTimestamp() <= $u['signup'];
            if (!$first && self::rnd() > $seg[1]) {
                continue;
            }
            $date = $day->format('Y-m-d');
            $week = $day->format('o-\WW');
            $clock = function () use ($day, $u, $end) {
                $from = max($day->getTimestamp(), $u['signup'] + 60);
                $t = $day->getTimestamp() + mt_rand(7 * 3600, 22 * 3600 + 3599);

                // Today is only partly over: activity lands in the part that has already happened.
                return $t >= $from && $t <= $end ? $t : mt_rand(min($from, $end), $end);
            };
            // Keep a handful of habits going, adding new ones as levels unlock them.
            while (\count($dailies) < $maxDailies && null !== ($ch = $this->choose($u, 'DAILY', $dailies))) {
                $dailies[] = $ch;
                $ucs[$ch] = $this->startQuest($u, $ch, $clock(), 'ACTIVE');
            }
            while (\count($weeklies) < $maxWeeklies && null !== ($ch = $this->choose($u, 'WEEKLY', $weeklies))) {
                $weeklies[] = $ch;
                $ucs[$ch] = $this->startQuest($u, $ch, $clock(), 'ACTIVE');
            }
            foreach ($dailies as $ch) {
                if (self::rnd() < $seg[2]) {
                    $yesterday = $day->modify('-1 day')->format('Y-m-d');
                    $streak = ($lastDaily[$ch][0] ?? null) === $yesterday ? $lastDaily[$ch][1] + 1 : 1;
                    $lastDaily[$ch] = [$date, $streak];
                    $this->complete($u, $ch, $ucs[$ch], $clock(), $date, $streak);
                }
            }
            foreach ($weeklies as $ch) {
                if (isset($weekDone[$ch][$week]) || self::rnd() > 0.75) {
                    continue;
                }
                $this->logRows[] = [$ucs[$ch], $date, 1, self::ts($clock())];
                $weekLogs[$ch][$week] = ($weekLogs[$ch][$week] ?? 0) + 1;
                if ($weekLogs[$ch][$week] >= $this->defs[$ch]['targetCount']) {
                    $prevWeek = $day->modify('-7 days')->format('o-\WW');
                    $streak = isset($weekDone[$ch][$prevWeek]) ? $weekDone[$ch][$prevWeek] + 1 : 1;
                    $weekDone[$ch][$week] = $streak;
                    $this->complete($u, $ch, $ucs[$ch], $clock(), $week, $streak);
                }
            }
            // Milestones and projects progress over several days.
            foreach ($tracked as $ch => &$t) {
                $def = $this->defs[$ch];
                if ('PROJECT' === $def['type']) {
                    if (self::rnd() < 0.5) {
                        $step = $def['steps'][$t['done']];
                        $this->stepRows[] = [$ucs[$ch], $step['id'], self::ts($clock())];
                        ++$t['done'];
                    }
                    $finished = $t['done'] >= \count($def['steps']);
                } else {
                    $weekly = 'weeks' === $def['unit'];
                    if (!$weekly || ($t['week'] ?? null) !== $week) {
                        $this->logRows[] = [$ucs[$ch], $date, 1, self::ts($clock())];
                        $t['week'] = $week;
                        ++$t['done'];
                    }
                    $finished = $t['done'] >= $def['targetCount'];
                }
                if ($finished) {
                    $this->complete($u, $ch, $ucs[$ch], $clock(), 'once', 0);
                    $this->ucRows[$ucs[$ch]][3] = 'COMPLETED';
                    unset($tracked[$ch]);
                }
            }
            unset($t);
            if (self::rnd() < $seg[3] && null !== ($ch = $this->choose($u, 'ONCE', array_keys($tracked)))) {
                $at = $clock();
                $ucs[$ch] = $this->startQuest($u, $ch, $at - mt_rand(600, 7200), 'ACTIVE');
                if (\in_array($this->defs[$ch]['type'], ['PROJECT', 'MILESTONE'], true)) {
                    $tracked[$ch] = ['done' => 0];
                } else {
                    $this->complete($u, $ch, $ucs[$ch], $at, 'once', 0);
                    $this->ucRows[$ucs[$ch]][3] = 'COMPLETED';
                }
            }
        }
        // Players who stopped coming left some habits behind.
        if ($u['lastActive'] < $this->now) {
            foreach ($dailies as $ch) {
                if (self::rnd() < 0.3) {
                    $this->ucRows[$ucs[$ch]][3] = 'ABANDONED';
                }
            }
        }
    }

    /** An eligible challenge of the kind, favouring the player's starter categories. */
    private function choose(array $u, string $kind, array $exclude): ?int
    {
        $options = [];
        foreach ($this->defs as $id => $d) {
            $once = !\in_array($d['type'], ['DAILY', 'WEEKLY'], true);
            if (('ONCE' === $kind ? !$once : $d['type'] !== $kind) || \in_array($id, $exclude, true) || isset($u['once'][$id])
                || $d['minLevel'] > $u['level'] || array_diff($d['prerequisiteIds'], array_keys($u['once']))) {
                continue;
            }
            $options[$id] = \in_array($d['categorySlug'], $u['starter'], true) ? 4 : 1;
        }

        return [] === $options ? null : self::weighted($options);
    }

    private function startQuest(array &$u, int $ch, int $at, string $status): int
    {
        $id = $this->nextUc();
        $this->ucRows[$id] = [$id, $u['id'], $ch, $status, self::ts(max($u['signup'] + 30, $at))];

        return $id;
    }

    private function complete(array &$u, int $ch, int $uc, int $at, string $period, int $streak): void
    {
        $def = $this->defs[$ch];
        $cat = $def['categoryId'];
        $before = Levels::levelFor($u['xp']);
        $u['xp'] += $def['xpReward'];
        $u['catXp'][$cat] = ($u['catXp'][$cat] ?? 0) + $def['xpReward'];
        $u['catDone'][$cat] = ($u['catDone'][$cat] ?? 0) + 1;
        ++$u['stats']['completionsTotal'];
        if ('DAILY' === $def['type']) {
            $u['stats']['bestDailyStreak'] = max($u['stats']['bestDailyStreak'], $streak);
        } elseif ('WEEKLY' === $def['type']) {
            $u['stats']['bestWeeklyStreak'] = max($u['stats']['bestWeeklyStreak'], $streak);
        } else {
            $u['once'][$ch] = true;
        }
        $u['level'] = Levels::levelFor($u['xp']);
        for ($l = $before + 1; $l <= $u['level']; ++$l) {
            if (isset($this->levelRewards[$l])) {
                $this->unlock($u, [$this->levelRewards[$l]], $at, 'LEVEL', $l);
            }
        }
        $this->completions[] = [$at, $u['idx'], $ch, $uc, $period, $streak];
        $this->award($u, $at, false);
    }

    /** Awards every achievement the player now qualifies for. */
    private function award(array &$u, int $at, bool $social): void
    {
        $byCategory = [];
        foreach ($u['catXp'] as $cat => $xp) {
            $byCategory[$this->catSlug[$cat]] = [Levels::categoryLevelFor($xp), $u['catDone'][$cat]];
        }
        foreach ($this->achievements as $a) {
            $type = $a['criteria']['type'];
            $isSocial = \in_array($type, ['posts_shared', 'comments_written', 'discussion_posts'], true);
            if (isset($u['earned'][$a['id']]) || $isSocial !== $social) {
                continue;
            }
            if (ProgressionService::met($a['criteria'], $u['stats'], $u['level'], $byCategory)) {
                $u['earned'][$a['id']] = $at;
                if (null !== $a['reward']) {
                    $this->unlock($u, [$a['reward']], $at, 'ACHIEVEMENT', $a['id']);
                }
            }
        }
    }

    private function unlock(array &$u, array $assets, int $at, string $source, ?int $sourceId): void
    {
        foreach ($assets as $asset) {
            $u['unlocks'][$asset] ??= [$at, $source, $sourceId];
        }
    }

    private function starterAssets(): array
    {
        static $starter;

        return $starter ??= array_map('intval', $this->db->fetchFirstColumn('select id from avatar_assets where starter'));
    }

    private function nextUc(): int
    {
        if ([] === $this->ucPool) {
            $this->ucPool = $this->reserve('user_challenges', 20000);
        }

        return array_shift($this->ucPool);
    }

    private function flushQuestRows(): void
    {
        $this->insert('user_challenges', ['id', 'user_id', 'challenge_id', 'status', 'started_at'], array_values($this->ucRows), true);
        $this->ucRows = [];
        $this->insert('user_habit_logs', ['user_challenge_id', 'activity_date', 'value', 'created_at'], $this->logRows);
        $this->logRows = [];
        $this->insert('user_step_progress', ['user_challenge_id', 'step_id', 'completed_at'], $this->stepRows);
        $this->stepRows = [];
    }

    private function writeCompletions(): void
    {
        usort($this->completions, fn ($a, $b) => $a[0] <=> $b[0]);
        $ids = $this->reserve('challenge_completions', \count($this->completions));
        $rows = $xp = [];
        foreach ($this->completions as $k => &$c) {
            [$at, $ui, $ch, $uc, $period, $streak] = $c;
            $def = $this->defs[$ch];
            $c[] = $ids[$k];
            $note = self::rnd() < 0.08 ? self::pick(['Felt good!', 'Easier than expected.', 'Finally.', 'Day by day.', 'Family helped.']) : null;
            $rows[] = [$ids[$k], $uc, $this->users[$ui]['id'], $ch, $def['version'], $period, 'APPROVED', $def['xpReward'], $note, max(1, $streak), self::ts($at), self::ts($at)];
            $xp[] = [$this->users[$ui]['id'], $def['categoryId'], $ids[$k], $def['xpReward'], 'COMPLETION', self::ts($at)];
        }
        unset($c);
        $this->insert('challenge_completions', ['id', 'user_challenge_id', 'user_id', 'challenge_id', 'challenge_version', 'period_key', 'status',
            'xp_reward', 'note', 'streak', 'submitted_at', 'approved_at'], $rows, true);
        $this->insert('xp_transactions', ['user_id', 'category_id', 'completion_id', 'amount', 'reason', 'created_at'], $xp);
    }

    // ---- community ----------------------------------------------------------------------------

    private function writeSocial(): void
    {
        $n = \count($this->users);
        $weight = array_map(fn ($u) => self::SEGMENT_WEIGHT[$u['segment']] * (0.5 + self::rnd()), $this->users);
        $bySignup = array_keys($this->users);
        usort($bySignup, fn ($a, $b) => $this->users[$a]['signup'] <=> $this->users[$b]['signup']);
        $socialTimes = array_fill(0, $n, ['posts' => [], 'comments' => [], 'topics' => []]);

        // Journals for some dedicated players.
        $journals = [];
        foreach ($this->users as $i => $u) {
            if ('casual' !== $u['segment'] && self::rnd() < 0.07) {
                $slug = self::pick($u['starter']);
                $journals[$i] = ['ui' => $i, 'title' => self::pick(['My %s diary', 'Learning %s, week by week', '%s experiments', 'Our family %s journey']),
                    'slug' => $slug, 'at' => $u['signup'] + mt_rand(3600, 10 * 86400)];
                $journals[$i]['title'] = \sprintf($journals[$i]['title'], ['waste' => 'zero-waste', 'water' => 'water-saving', 'energy' => 'energy',
                    'food' => 'plant-based kitchen', 'mobility' => 'car-free', 'consumption' => 'buy-nothing'][$slug]);
            }
        }
        uasort($journals, fn ($a, $b) => $a['at'] <=> $b['at']);
        $journalIds = $this->reserve('journals', \count($journals));
        $rows = [];
        $catBySlug = array_flip($this->catSlug);
        foreach (array_keys($journals) as $k => $ui) {
            $journals[$ui]['id'] = $journalIds[$k];
            $rows[] = [$journalIds[$k], $this->users[$ui]['id'], $catBySlug[$journals[$ui]['slug']], $journals[$ui]['title'], '', self::ts($this->cap($journals[$ui]['at'], $this->users[$ui]['signup']))];
        }
        $this->insert('journals', ['id', 'owner_id', 'category_id', 'title', 'description', 'created_at'], $rows, true);

        // Posts: shared completions plus free-form updates.
        $posts = [];
        $share = ['power' => 0.22, 'regular' => 0.14, 'casual' => 0.1];
        foreach ($this->completions as [$at, $ui, $ch, , , $streak, $cid]) {
            $def = $this->defs[$ch];
            $p = $share[$this->users[$ui]['segment']] * ('DAILY' === $def['type'] ? 0.6 : 2.2);
            if (self::rnd() >= $p) {
                continue;
            }
            $body = self::rnd() < 0.15 ? '' : str_replace('{title}', $def['title'], self::pick(DemoContent::POSTS[$def['categorySlug']]));
            if ('' !== $body && $streak > 2 && self::rnd() < 0.5) {
                $body .= ' Day '.$streak.' of the streak!';
            } elseif ('' !== $body && self::rnd() < 0.25) {
                $body .= ' '.self::pick(['🌱', '💚', '♻️', 'Small wins.', 'On to the next one.', 'Feels good.']);
            }
            $posts[] = ['ui' => $ui, 'at' => $this->cap($at + mt_rand(60, 3600), $at), 'completion' => $cid, 'challenge' => $ch,
                'category' => $def['categoryId'], 'xp' => $def['xpReward'], 'body' => $body];
        }
        foreach ($this->users as $i => $u) {
            $count = match ($u['segment']) { 'power' => mt_rand(2, 8), 'regular' => mt_rand(0, 3), default => self::rnd() < 0.15 ? 1 : 0 };
            for ($k = 0; $k < $count; ++$k) {
                $at = mt_rand($u['signup'] + 3600, max($u['signup'] + 3600, min($u['lastActive'], $this->now - 60)));
                $posts[] = ['ui' => $i, 'at' => $this->cap($at, $u['signup']), 'completion' => null, 'challenge' => null,
                    'category' => self::rnd() < 0.6 ? $catBySlug[self::pick($u['starter'])] : null, 'xp' => null,
                    'body' => str_replace('{n}', (string) max(1, intdiv($at - $u['signup'], 7 * 86400) + 1), self::pick(DemoContent::FREE_POSTS))];
            }
        }
        foreach ($posts as &$p) {
            $j = $journals[$p['ui']] ?? null;
            $p['journal'] = null !== $j && $p['at'] > $j['at'] && self::rnd() < 0.4 ? $j['id'] : null;
            $p['visibility'] = self::rnd() < 0.93 ? 'PUBLIC' : 'FOLLOWERS';
        }
        unset($p);
        usort($posts, fn ($a, $b) => $a['at'] <=> $b['at']);
        $postIds = $this->reserve('posts', \count($posts));

        // Follows lean towards active players.
        $follows = [];
        $followers = array_fill(0, $n, 0);
        foreach ($this->users as $i => $u) {
            $k = match ($u['segment']) { 'power' => mt_rand(15, 70), 'regular' => mt_rand(3, 25), default => mt_rand(0, 6) };
            for ($t = 0; $t < $k; ++$t) {
                $j = self::weighted($weight);
                if ($j === $i || isset($follows["$i:$j"])) {
                    continue;
                }
                $from = max($u['signup'], $this->users[$j]['signup']);
                $follows["$i:$j"] = [$this->users[$i]['id'], $this->users[$j]['id'], self::ts($this->cap($from + mt_rand(600, 30 * 86400), $from))];
                ++$followers[$j];
            }
        }
        $this->insert('follows', ['follower_id', 'followed_id', 'created_at'], array_values($follows));

        // Reactions and comments come from players who had joined by then.
        $postRows = $reactions = $comments = [];
        foreach ($posts as $k => $p) {
            $postId = $postIds[$k];
            $author = $p['ui'];
            $socialTimes[$author]['posts'][] = $p['at'];
            $joined = $this->joinedBefore($bySignup, $p['at']);
            $reactCount = $joined > 1 ? min($joined - 1, self::poisson(1.5 + 0.6 * $weight[$author] + 0.05 * $followers[$author])) : 0;
            $seen = [$author => true];
            $reactionCount = 0;
            for ($r = 0; $r < $reactCount; ++$r) {
                $who = $bySignup[mt_rand(0, $joined - 1)];
                if (isset($seen[$who])) {
                    continue;
                }
                $seen[$who] = true;
                $reactions[] = [$this->users[$who]['id'], 'POST', $postId, self::weighted(['LIKE' => 6, 'INSPIRED' => 2.5, 'CHEER' => 1.5]),
                    self::ts($this->cap($p['at'] + mt_rand(60, 2 * 86400), $p['at']))];
                ++$reactionCount;
            }
            $commentCount = $joined > 1 ? self::poisson(0.25 + 0.15 * $weight[$author]) : 0;
            $made = 0;
            for ($c = 0; $c < $commentCount; ++$c) {
                $who = $bySignup[mt_rand(0, $joined - 1)];
                if ($who === $author) {
                    continue;
                }
                $at = $this->cap($p['at'] + mt_rand(120, 86400), $p['at']);
                $key = \count($comments);
                $comments[] = ['post' => $postId, 'parent' => null, 'ui' => $who, 'body' => self::pick(DemoContent::COMMENTS), 'at' => $at];
                $socialTimes[$who]['comments'][] = $at;
                ++$made;
                if (self::rnd() < 0.25) {
                    $replyAt = $this->cap($at + mt_rand(300, 43200), $at);
                    $comments[] = ['post' => $postId, 'parent' => $key, 'ui' => $author, 'body' => self::pick(DemoContent::REPLIES), 'at' => $replyAt];
                    $socialTimes[$author]['comments'][] = $replyAt;
                    ++$made;
                }
            }
            $postRows[] = [$postId, $this->users[$author]['id'], $p['completion'], $p['challenge'], $p['category'], $p['journal'], $p['xp'],
                $p['body'], $p['visibility'], 'VISIBLE', $made, $reactionCount, self::ts($p['at'])];
        }
        $this->insert('posts', ['id', 'author_id', 'completion_id', 'challenge_id', 'category_id', 'journal_id', 'xp_earned', 'body', 'visibility',
            'status', 'comment_count', 'reaction_count', 'created_at'], $postRows, true);
        $this->insert('reactions', ['user_id', 'target_type', 'target_id', 'reaction_type', 'created_at'], $reactions);
        $this->writeThreaded('comments', 'post_id', $comments);

        // Discussion boards: each template is used at most twice, months apart.
        $topics = $replies = [];
        foreach (DemoContent::TOPICS as $slug => $list) {
            foreach ($list as [$kind, $title, $body]) {
                foreach ([0.15, 0.6] as $k => $when) {
                    if (1 === $k && self::rnd() < 0.4) {
                        continue;
                    }
                    $at = $this->now - (int) (self::rnd() * $when * 180 * 86400) - mt_rand(600, 86400);
                    $joined = $this->joinedBefore($bySignup, $at);
                    if ($joined < 2) {
                        continue;
                    }
                    $author = $bySignup[mt_rand(0, $joined - 1)];
                    $topics[] = ['ui' => $author, 'cat' => $catBySlug[$slug], 'kind' => $kind, 'title' => 1 === $k ? $title.' (again)' : $title,
                        'body' => $body, 'at' => $at];
                    $socialTimes[$author]['topics'][] = $at;
                }
            }
        }
        usort($topics, fn ($a, $b) => $a['at'] <=> $b['at']);
        $topicIds = $this->reserve('discussion_topics', \count($topics));
        $topicRows = [];
        foreach ($topics as $k => $t) {
            $count = self::poisson(4.5);
            $last = $t['at'];
            $made = 0;
            for ($r = 0; $r < $count; ++$r) {
                $at = $this->cap($t['at'] + mt_rand(600, 10 * 86400), $t['at']);
                $joined = $this->joinedBefore($bySignup, $at);
                $who = $bySignup[mt_rand(0, $joined - 1)];
                $replies[] = ['post' => $topicIds[$k], 'parent' => null, 'ui' => $who, 'body' => self::pick(DemoContent::TOPIC_REPLIES), 'at' => $at];
                $socialTimes[$who]['comments'][] = $at;
                $last = max($last, $at);
                ++$made;
            }
            $topicRows[] = [$topicIds[$k], $t['cat'], $this->users[$t['ui']]['id'], $t['kind'], $t['title'], $t['body'], 'VISIBLE', $made, self::ts($last), self::ts($t['at'])];
        }
        $this->insert('discussion_topics', ['id', 'category_id', 'author_id', 'kind', 'title', 'body', 'status', 'reply_count', 'last_activity_at', 'created_at'], $topicRows, true);
        $this->writeThreaded('discussion_replies', 'topic_id', $replies);

        // Social badges are earned when the Nth post, comment or topic happened.
        foreach ($socialTimes as $i => $times) {
            $u = &$this->users[$i];
            foreach (['posts' => 'postsShared', 'comments' => 'commentsWritten', 'topics' => 'discussionPosts'] as $kind => $stat) {
                sort($times[$kind]);
                $u['stats'][$stat] = \count($times[$kind]);
            }
            foreach ($this->achievements as $a) {
                $map = ['posts_shared' => 'posts', 'comments_written' => 'comments', 'discussion_posts' => 'topics'];
                $kind = $map[$a['criteria']['type']] ?? null;
                if (null !== $kind && !isset($u['earned'][$a['id']]) && \count($times[$kind]) >= $a['criteria']['count']) {
                    $at = $times[$kind][$a['criteria']['count'] - 1];
                    $u['earned'][$a['id']] = $at;
                    if (null !== $a['reward']) {
                        $this->unlock($u, [$a['reward']], $at, 'ACHIEVEMENT', $a['id']);
                    }
                }
            }
            unset($u);
        }
    }

    /** Inserts comments or replies in time order, so ids grow with time and parents precede replies. */
    private function writeThreaded(string $table, string $parentColumn, array $items): void
    {
        $order = array_keys($items);
        usort($order, fn ($a, $b) => $items[$a]['at'] <=> $items[$b]['at']);
        $ids = $this->reserve($table, \count($items));
        $idOf = [];
        foreach ($order as $k => $key) {
            $idOf[$key] = $ids[$k];
        }
        $rows = [];
        foreach ($order as $key) {
            $c = $items[$key];
            $rows[] = [$idOf[$key], $c['post'], null === $c['parent'] ? null : $idOf[$c['parent']], $this->users[$c['ui']]['id'], $c['body'], 'VISIBLE', self::ts($c['at'])];
        }
        $this->insert($table, ['id', $parentColumn, 'parent_id', 'author_id', 'body', 'status', 'created_at'], $rows, true);
    }

    private function joinedBefore(array $bySignup, int $at): int
    {
        $lo = 0;
        $hi = \count($bySignup);
        while ($lo < $hi) {
            $mid = intdiv($lo + $hi, 2);
            $this->users[$bySignup[$mid]]['signup'] <= $at ? $lo = $mid + 1 : $hi = $mid;
        }

        return $lo;
    }

    // ---- characters, progress, badges ---------------------------------------------------------

    private function writeProgress(): void
    {
        $archetypes = ['explorer', 'guardian', 'innovator', 'nurturer', 'pathfinder'];
        $characterIds = $this->reserve('characters', \count($this->users));
        $chars = $equip = $unlocks = $progress = $stats = $earned = [];
        foreach ($this->users as $i => $u) {
            $uid = $u['id'];
            $level = Levels::levelFor($u['xp']);
            $topCat = [] === $u['catXp'] ? null : array_search(max($u['catXp']), $u['catXp'], true);
            $chars[] = [$characterIds[$i], $uid, self::rnd() < 0.7 ? $u['first'] : $u['display'], $this->assetId[self::pick($archetypes)],
                self::rnd() < 0.35 ? $topCat : null, $level, $u['xp'], self::ts($u['signup']), self::ts($u['signup'])];
            $bySlot = [];
            foreach ($u['unlocks'] as $asset => [$at, $source, $sourceId]) {
                $unlocks[] = [$uid, $asset, self::ts($at), $source, $sourceId];
                $bySlot[$this->assetSlot[$asset]][] = $asset;
            }
            foreach (CharacterService::STARTER_EQUIPMENT as $slot => $default) {
                $owned = $bySlot[$slot] ?? [$this->assetId[$default]];
                usort($owned, fn ($a, $b) => $this->assetRarity[$b] <=> $this->assetRarity[$a]);
                $pickBest = match ($slot) { 'TITLE', 'FRAME' => 0.75, 'COMPANION' => 0.4, default => 0.5 };
                if ('COMPANION' === $slot && self::rnd() < 0.08) {
                    continue;
                }
                $equip[] = [$characterIds[$i], $slot, self::rnd() < $pickBest ? $owned[0] : self::pick($owned)];
            }
            foreach ($u['catXp'] as $cat => $xp) {
                $progress[] = [$uid, $cat, Levels::categoryLevelFor($xp), $xp, $u['catDone'][$cat]];
            }
            $s = $u['stats'];
            $stats[] = [$uid, $s['completionsTotal'], 0, $s['postsShared'], $s['commentsWritten'], $s['discussionPosts'], $s['bestDailyStreak'], $s['bestWeeklyStreak']];
            $showcase = 'casual' !== $u['segment'] && self::rnd() < 0.6 ? array_slice(array_keys($u['earned']), -3) : [];
            foreach ($u['earned'] as $achievement => $at) {
                $pos = array_search($achievement, $showcase, true);
                $earned[] = [$uid, $achievement, self::ts($at), false === $pos ? null : $pos + 1];
            }
        }
        $this->insert('characters', ['id', 'user_id', 'name', 'base_avatar_id', 'specialization_category_id', 'level', 'total_xp', 'created_at', 'updated_at'], $chars, true);
        $this->insert('character_equipment', ['character_id', 'slot', 'avatar_asset_id'], $equip);
        $this->insert('user_unlocks', ['user_id', 'asset_id', 'unlocked_at', 'source_type', 'source_id'], $unlocks);
        $this->insert('user_category_progress', ['user_id', 'category_id', 'level', 'total_xp', 'completions'], $progress);
        $this->insert('user_stats', ['user_id', 'completions_total', 'photo_completions', 'posts_shared', 'comments_written', 'discussion_posts',
            'best_daily_streak', 'best_weekly_streak'], $stats);
        $this->insert('user_achievements', ['user_id', 'achievement_id', 'awarded_at', 'showcase_position'], $earned);
    }

    // ---- purge --------------------------------------------------------------------------------

    private function purge(SymfonyStyle $io): void
    {
        $demo = "(select id from users where email like '%@".self::DOMAIN."')";
        $posts = "(select id from posts where author_id in $demo)";
        $topics = "(select id from discussion_topics where author_id in $demo)";
        $completions = "(select id from challenge_completions where user_id in $demo)";
        $count = (int) $this->db->fetchOne("select count(*) from $demo d");
        $statements = [
            "delete from notifications where user_id in $demo",
            "delete from reactions where user_id in $demo or (target_type = 'POST' and target_id in $posts)",
            "delete from comments where author_id in $demo or post_id in $posts",
            "delete from discussion_replies where author_id in $demo or topic_id in $topics",
            "delete from discussion_topics where author_id in $demo",
            "delete from reports where reporter_id in $demo",
            "delete from posts where author_id in $demo",
            "delete from journals where owner_id in $demo",
            'alter table xp_transactions disable trigger xp_transactions_no_update',
            "delete from xp_transactions where user_id in $demo",
            'alter table xp_transactions enable trigger xp_transactions_no_update',
            "delete from challenge_reviews where completion_id in $completions",
            "delete from challenge_completions where user_id in $demo",
            "delete from user_challenges where user_id in $demo",
            "delete from user_category_progress where user_id in $demo",
            "delete from user_stats where user_id in $demo",
            "delete from user_achievements where user_id in $demo",
            "delete from user_unlocks where user_id in $demo",
            "delete from characters where user_id in $demo",
            "delete from follows where follower_id in $demo or followed_id in $demo",
            "delete from user_blocks where blocker_id in $demo or blocked_id in $demo",
            "delete from media where owner_id in $demo",
            "delete from audit_events where actor_id in $demo",
            "delete from user_profiles where user_id in $demo",
            "delete from users where id in $demo",
        ];
        foreach ($statements as $sql) {
            $this->db->executeStatement($sql);
        }
        $io->success("Removed $count demo players and everything they created.");
    }

    // ---- helpers ------------------------------------------------------------------------------

    /** Reserves ids from a table's identity sequence so rows can be inserted in a chosen order. @return list<int> */
    private function reserve(string $table, int $n): array
    {
        if ($n <= 0) {
            return [];
        }
        $ids = array_map('intval', $this->db->fetchFirstColumn("select nextval(pg_get_serial_sequence('$table', 'id')) from generate_series(1, ?)", [$n]));
        sort($ids);

        return $ids;
    }

    private function insert(string $table, array $cols, array $rows, bool $explicitId = false): void
    {
        $width = \count($cols);
        $override = $explicitId ? ' overriding system value' : '';
        foreach (array_chunk($rows, max(1, min(2000, intdiv(60000, $width)))) as $chunk) {
            $placeholders = implode(',', array_fill(0, \count($chunk), '('.implode(',', array_fill(0, $width, '?')).')'));
            $params = [];
            foreach ($chunk as $row) {
                foreach ($row as $v) {
                    $params[] = \is_bool($v) ? ($v ? 't' : 'f') : $v;
                }
            }
            $this->db->executeStatement("insert into $table (".implode(', ', $cols).")$override values $placeholders", $params);
        }
    }

    /** Keeps a generated time in the past: one that would land in the future falls somewhere between $floor and now. */
    private function cap(int $t, int $floor): int
    {
        return $t < $this->now ? $t : mt_rand(min($floor + 1, $this->now - 1), $this->now - 1);
    }

    private static function emptyStats(): array
    {
        return ['completionsTotal' => 0, 'photoCompletions' => 0, 'postsShared' => 0, 'commentsWritten' => 0,
            'discussionPosts' => 0, 'bestDailyStreak' => 0, 'bestWeeklyStreak' => 0];
    }

    private static function ts(int $t): string
    {
        return gmdate('Y-m-d H:i:s', $t).'+00';
    }

    private static function rnd(): float
    {
        return mt_rand() / mt_getrandmax();
    }

    private static function pick(array $items): mixed
    {
        return $items[array_rand($items)];
    }

    private static function sample(array $items, int $n): array
    {
        $keys = (array) array_rand($items, min($n, \count($items)));

        return array_map(fn ($k) => $items[$k], $keys);
    }

    /** @param array<array-key, float|int> $weights */
    private static function weighted(array $weights): int|string
    {
        $r = self::rnd() * array_sum($weights);
        foreach ($weights as $key => $w) {
            if (($r -= $w) <= 0) {
                return $key;
            }
        }

        return array_key_last($weights);
    }

    private static function poisson(float $mean): int
    {
        $l = exp(-$mean);
        $k = 0;
        $p = 1.0;
        do {
            ++$k;
            $p *= self::rnd();
        } while ($p > $l);

        return $k - 1;
    }

    private static function ascii(string $s): string
    {
        return strtr($s, ['á' => 'a', 'à' => 'a', 'â' => 'a', 'ä' => 'a', 'ã' => 'a', 'å' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'í' => 'i', 'ï' => 'i', 'ó' => 'o', 'ö' => 'o', 'ô' => 'o', 'õ' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n', 'ç' => 'c',
            'č' => 'c', 'ć' => 'c', 'š' => 's', 'ž' => 'z', 'đ' => 'dj', 'Đ' => 'Dj', 'ś' => 's', 'ń' => 'n', 'ł' => 'l', 'ø' => 'o', 'æ' => 'ae', 'ß' => 'ss',
            'Č' => 'C', 'Ć' => 'C', 'Š' => 'S', 'Ž' => 'Z', 'Ł' => 'L', 'Ś' => 'S', 'Ö' => 'O', 'Ü' => 'U', 'Ä' => 'A', 'É' => 'E', 'Á' => 'A']);
    }
}
