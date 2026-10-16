package com.ecoquest.media;

import com.ecoquest.identity.IdentityEvents.UserDeleted;
import com.ecoquest.shared.ApiException;
import com.ecoquest.shared.security.AuthUser;
import java.io.IOException;
import java.io.InputStream;
import java.time.LocalDate;
import java.util.Collection;
import java.util.HashMap;
import java.util.List;
import java.util.Map;
import java.util.Set;
import java.util.UUID;
import org.slf4j.Logger;
import org.slf4j.LoggerFactory;
import org.springframework.beans.factory.annotation.Value;
import org.springframework.http.HttpStatus;
import org.springframework.jdbc.core.simple.JdbcClient;
import org.springframework.modulith.events.ApplicationModuleListener;
import org.springframework.scheduling.annotation.Scheduled;
import org.springframework.stereotype.Service;
import org.springframework.transaction.annotation.Transactional;

/** Public API of the media module. */
@Service
public class MediaService {

    private static final Logger log = LoggerFactory.getLogger(MediaService.class);

    public record MediaView(long id, String url, String thumbUrl, int width, int height) {}

    public record UploadIntent(long mediaId, String uploadUrl, String method, long maxBytes) {}

    record MediaRow(long id, long ownerId, String purpose, String visibility, String status, String storageKey,
                    String thumbKey, Integer width, Integer height) {}

    private final JdbcClient jdbc;
    private final MediaStorage storage;
    private final long maxBytes;
    private final int maxDimension;
    private final int thumbDimension;

    MediaService(JdbcClient jdbc, MediaStorage storage,
                 @Value("${ecoquest.media.max-upload-bytes}") long maxBytes,
                 @Value("${ecoquest.media.max-dimension}") int maxDimension,
                 @Value("${ecoquest.media.thumb-dimension}") int thumbDimension) {
        this.jdbc = jdbc;
        this.storage = storage;
        this.maxBytes = maxBytes;
        this.maxDimension = maxDimension;
        this.thumbDimension = thumbDimension;
    }

    @Transactional
    public UploadIntent createIntent(long ownerId, String purpose, String contentType, long size) {
        if (!"EVIDENCE".equals(purpose) && !"POST".equals(purpose)) {
            throw ApiException.badRequest("bad_purpose", "Purpose must be EVIDENCE or POST");
        }
        if (!"image/jpeg".equals(contentType) && !"image/png".equals(contentType)) {
            throw ApiException.unprocessable("unsupported_type", "Only JPEG and PNG photos are supported");
        }
        if (size <= 0 || size > maxBytes) {
            throw ApiException.unprocessable("too_large", "Photos must be under " + (maxBytes / 1024 / 1024) + " MB");
        }
        long pending = jdbc.sql("select count(*) from media where owner_id = ? and status in ('PENDING', 'UPLOADED')")
                .param(ownerId).query(Long.class).single();
        if (pending > 20) {
            throw new ApiException(HttpStatus.TOO_MANY_REQUESTS, "too_many_pending", "Finish your current uploads first");
        }
        long id = jdbc.sql("insert into media (owner_id, purpose, visibility) values (?, ?, ?) returning id")
                .params(ownerId, purpose, "EVIDENCE".equals(purpose) ? "PRIVATE" : "PUBLIC")
                .query(Long.class).single();
        return new UploadIntent(id, "/api/v1/media/" + id + "/content", "PUT", maxBytes);
    }

    @Transactional
    public void storeContent(long ownerId, long mediaId, InputStream body) throws IOException {
        var m = owned(ownerId, mediaId);
        if (!"PENDING".equals(m.status())) {
            throw ApiException.conflict("already_uploaded", "Content was already uploaded");
        }
        byte[] data = body.readNBytes((int) maxBytes + 1);
        if (data.length == 0 || data.length > maxBytes) {
            throw ApiException.unprocessable("too_large", "Photo is empty or too large");
        }
        if (ImageProcessor.sniff(data) == null) {
            throw ApiException.unprocessable("unsupported_type", "Only JPEG and PNG photos are supported");
        }
        storage.put("incoming/" + mediaId, data, "application/octet-stream");
        jdbc.sql("update media set status = 'UPLOADED', size_bytes = ? where id = ?").params(data.length, mediaId).update();
    }

    @Transactional
    public MediaView finalizeUpload(long ownerId, long mediaId) {
        var m = owned(ownerId, mediaId);
        if ("READY".equals(m.status())) {
            return view(m);
        }
        if (!"UPLOADED".equals(m.status())) {
            throw ApiException.conflict("not_uploaded", "Upload the photo before finalizing");
        }
        ImageProcessor.Processed p;
        try {
            p = ImageProcessor.process(storage.get("incoming/" + mediaId), maxDimension, thumbDimension);
        } catch (IOException | RuntimeException e) {
            jdbc.sql("update media set status = 'REJECTED' where id = ?").param(mediaId).update();
            storage.delete("incoming/" + mediaId);
            throw ApiException.unprocessable("bad_image", "That file could not be read as a photo");
        }
        String base = m.visibility().toLowerCase() + "/" + LocalDate.now().toString().substring(0, 7) + "/" + UUID.randomUUID();
        try {
            storage.put(base + ".jpg", p.full(), "image/jpeg");
            storage.put(base + "_t.jpg", p.thumb(), "image/jpeg");
        } catch (IOException e) {
            throw new IllegalStateException("Could not store media", e);
        }
        storage.delete("incoming/" + mediaId);
        jdbc.sql("""
                update media set status = 'READY', storage_key = ?, thumb_key = ?, mime_type = 'image/jpeg',
                  width = ?, height = ?, size_bytes = ? where id = ?""")
                .params(base + ".jpg", base + "_t.jpg", p.width(), p.height(), p.full().length, mediaId).update();
        return view(row(mediaId));
    }

    /** Validates that every id is a READY photo owned by the user; returns them in the given order. */
    public List<Long> requireReadyOwned(long ownerId, List<Long> ids) {
        if (ids == null || ids.isEmpty()) return List.of();
        if (ids.size() > 6) throw ApiException.badRequest("too_many_photos", "Up to six photos");
        var rows = rows(ids);
        for (Long id : ids) {
            var r = rows.get(id);
            if (r == null || r.ownerId() != ownerId || !"READY".equals(r.status())) {
                throw ApiException.badRequest("bad_media", "One of the photos is not ready or not yours");
            }
        }
        return List.copyOf(ids);
    }

    /** Makes a public copy of a photo (e.g. private evidence the owner chose to share). Public photos are reused. */
    @Transactional
    public long publicCopy(long ownerId, long mediaId) {
        var m = owned(ownerId, mediaId);
        if ("PUBLIC".equals(m.visibility())) return mediaId;
        String base = "public/" + LocalDate.now().toString().substring(0, 7) + "/" + UUID.randomUUID();
        try {
            storage.put(base + ".jpg", storage.get(m.storageKey()), "image/jpeg");
            storage.put(base + "_t.jpg", storage.get(m.thumbKey()), "image/jpeg");
        } catch (IOException e) {
            throw new IllegalStateException("Could not copy media", e);
        }
        return jdbc.sql("""
                insert into media (owner_id, purpose, visibility, status, storage_key, thumb_key, mime_type, width, height)
                values (?, 'POST', 'PUBLIC', 'READY', ?, ?, 'image/jpeg', ?, ?) returning id""")
                .params(ownerId, base + ".jpg", base + "_t.jpg", m.width(), m.height()).query(Long.class).single();
    }

    public Map<Long, MediaView> views(Collection<Long> ids) {
        Map<Long, MediaView> out = new HashMap<>();
        rows(ids).values().stream().filter(r -> "READY".equals(r.status())).forEach(r -> out.put(r.id(), view(r)));
        return out;
    }

    public record Content(byte[] data, boolean isPublic) {}

    /** Returns photo bytes if the viewer may see them: public photos for anyone, private ones for owner and moderators. */
    public Content content(long mediaId, boolean thumb, AuthUser viewer) {
        var m = row(mediaId);
        if (!"READY".equals(m.status())) throw ApiException.notFound("Photo");
        boolean isPublic = "PUBLIC".equals(m.visibility());
        if (!isPublic && (viewer == null || (viewer.id() != m.ownerId() && !viewer.isModerator()))) {
            throw ApiException.notFound("Photo");
        }
        try {
            return new Content(storage.get(thumb ? m.thumbKey() : m.storageKey()), isPublic);
        } catch (IOException e) {
            throw ApiException.notFound("Photo");
        }
    }

    /** Used by moderation when removing content. */
    @Transactional
    public void remove(long mediaId) {
        var m = row(mediaId);
        jdbc.sql("update media set status = 'DELETED' where id = ?").param(mediaId).update();
        if (m.storageKey() != null) storage.delete(m.storageKey());
        if (m.thumbKey() != null) storage.delete(m.thumbKey());
    }

    @ApplicationModuleListener
    void onUserDeleted(UserDeleted e) {
        jdbc.sql("select id from media where owner_id = ? and status <> 'DELETED'").param(e.userId())
                .query(Long.class).list().forEach(this::remove);
    }

    /** Drops uploads that were never finalized. */
    @Scheduled(fixedDelay = 3_600_000, initialDelay = 300_000)
    @Transactional
    public void cleanupAbandoned() {
        var stale = jdbc.sql("select id from media where status in ('PENDING', 'UPLOADED') and created_at < now() - interval '1 day'")
                .query(Long.class).list();
        for (Long id : stale) {
            storage.delete("incoming/" + id);
            jdbc.sql("update media set status = 'DELETED' where id = ?").param(id).update();
        }
        if (!stale.isEmpty()) log.info("Removed {} abandoned uploads", stale.size());
    }

    private MediaRow owned(long ownerId, long mediaId) {
        var m = row(mediaId);
        if (m.ownerId() != ownerId) throw ApiException.notFound("Photo");
        return m;
    }

    private MediaRow row(long id) {
        var r = rows(List.of(id)).get(id);
        if (r == null) throw ApiException.notFound("Photo");
        return r;
    }

    private Map<Long, MediaRow> rows(Collection<Long> ids) {
        Map<Long, MediaRow> out = new HashMap<>();
        if (ids.isEmpty()) return out;
        jdbc.sql("select id, owner_id, purpose, visibility, status, storage_key, thumb_key, width, height from media where id in (:ids)")
                .param("ids", Set.copyOf(ids)).query(MediaRow.class).list().forEach(r -> out.put(r.id(), r));
        return out;
    }

    private static MediaView view(MediaRow r) {
        return new MediaView(r.id(), "/api/v1/media/" + r.id(), "/api/v1/media/" + r.id() + "/thumb",
                r.width() == null ? 0 : r.width(), r.height() == null ? 0 : r.height());
    }
}
