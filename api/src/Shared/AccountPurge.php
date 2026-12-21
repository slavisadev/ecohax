<?php

namespace App\Shared;

use Doctrine\DBAL\Connection;

/**
 * Hard removal of generated accounts (demo players, preview guests) and everything they created.
 * Real players are never removed this way: their accounts are anonymised instead (see IdentityService).
 */
final class AccountPurge
{
    public function __construct(private readonly Connection $db)
    {
    }

    /**
     * @param string $where trusted SQL condition on the users table that selects the accounts; never player input
     *
     * @return int the number of accounts removed
     */
    public function purge(string $where, array $params = []): int
    {
        return $this->db->transactional(function () use ($where, $params): int {
            $this->db->executeStatement('create temporary table purge_ids on commit drop as select id from users where '.$where, $params);
            $who = '(select id from purge_ids)';
            $posts = "(select id from posts where author_id in $who)";
            $topics = "(select id from discussion_topics where author_id in $who)";
            $completions = "(select id from challenge_completions where user_id in $who)";
            $count = (int) $this->db->fetchOne('select count(*) from purge_ids');
            $statements = [
                "delete from notifications where user_id in $who",
                "delete from reactions where user_id in $who or (target_type = 'POST' and target_id in $posts)",
                // A reply by somebody else to a removed comment or reply stays, as a top-level one.
                "update comments set parent_id = null where parent_id in (select id from comments where author_id in $who)
                   and author_id not in $who and post_id not in $posts",
                "update discussion_replies set parent_id = null where parent_id in (select id from discussion_replies where author_id in $who)
                   and author_id not in $who and topic_id not in $topics",
                "delete from comments where author_id in $who or post_id in $posts",
                "delete from discussion_replies where author_id in $who or topic_id in $topics",
                "delete from discussion_topics where author_id in $who",
                "delete from reports where reporter_id in $who",
                "delete from posts where author_id in $who",
                "delete from journals where owner_id in $who",
                'alter table xp_transactions disable trigger xp_transactions_no_update',
                "delete from xp_transactions where user_id in $who",
                'alter table xp_transactions enable trigger xp_transactions_no_update',
                "delete from challenge_reviews where completion_id in $completions",
                "delete from challenge_completions where user_id in $who",
                "delete from user_challenges where user_id in $who",
                "delete from user_category_progress where user_id in $who",
                "delete from user_stats where user_id in $who",
                "delete from user_achievements where user_id in $who",
                "delete from user_unlocks where user_id in $who",
                "delete from characters where user_id in $who",
                "delete from follows where follower_id in $who or followed_id in $who",
                "delete from user_blocks where blocker_id in $who or blocked_id in $who",
                "delete from media where owner_id in $who",
                "delete from audit_events where actor_id in $who",
                "delete from user_profiles where user_id in $who",
                "delete from users where id in $who",
            ];
            foreach (0 === $count ? [] : $statements as $sql) {
                $this->db->executeStatement($sql);
            }
            $this->db->executeStatement('drop table purge_ids');

            return $count;
        });
    }
}
