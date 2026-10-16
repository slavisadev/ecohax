package com.ecoquest.community;

import com.ecoquest.catalog.CatalogModels.ChallengeBrief;
import com.ecoquest.character.CharacterModels.CharacterView;
import com.ecoquest.media.MediaService.MediaView;
import com.ecoquest.progression.ProgressionModels.AchievementView;
import com.ecoquest.progression.ProgressionModels.ProgressionView;
import java.time.Instant;
import java.util.List;

public final class CommunityModels {

    private CommunityModels() {}

    /** How another player appears next to their content. */
    public record AuthorView(long id, String username, String displayName, CharacterView character) {}

    public record CategoryRef(long id, String slug, String name, String icon, String color) {}

    public record JournalRef(long id, String title) {}

    public record PostView(long id, AuthorView author, String body, String visibility, String status,
                           CategoryRef category, ChallengeBrief challenge, Integer xpEarned, JournalRef journal,
                           List<MediaView> media, int commentCount, int reactionCount, String myReaction,
                           Instant createdAt, boolean mine) {}

    public record CommentView(long id, long postId, Long parentId, AuthorView author, String body, Instant createdAt,
                              boolean mine) {}

    public record JournalView(long id, AuthorView owner, String title, String description, CategoryRef category,
                              Instant createdAt, int postCount) {}

    public record ProfileView(AuthorView user, String bio, boolean restricted, ProgressionView progression,
                              List<AchievementView> showcase, int followers, int following, int posts,
                              boolean isFollowing, boolean blockedByMe, boolean isMe) {}

    public static final class Events {
        private Events() {}

        public record PostPublished(long postId, long authorId) {}

        public record CommentCreated(long commentId, long postId, long postAuthorId, long commenterId, Long parentAuthorId) {}

        public record Followed(long followerId, long followedId) {}

        public record Reacted(long postId, long postAuthorId, long userId, String type) {}
    }
}
