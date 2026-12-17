<?php

namespace App\Media;

use App\Events\UserDeleted;
use App\Shared\ApiException;
use App\Shared\Security\AuthUser;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Uid\Uuid;

final class MediaService
{
    public function __construct(
        private readonly Connection $db,
        private readonly LocalMediaStorage $storage,
        private readonly int $maxUploadBytes,
        private readonly int $maxDimension,
        private readonly int $thumbDimension,
    ) {
    }

    public function createIntent(int $ownerId, string $purpose, string $contentType, int $size): array
    {
        if ('EVIDENCE' !== $purpose && 'POST' !== $purpose) {
            throw ApiException::badRequest('bad_purpose', 'Purpose must be EVIDENCE or POST');
        }
        if ('image/jpeg' !== $contentType && 'image/png' !== $contentType) {
            throw ApiException::unprocessable('unsupported_type', 'Only JPEG and PNG photos are supported');
        }
        if ($size <= 0 || $size > $this->maxUploadBytes) {
            throw ApiException::unprocessable('too_large', 'Photos must be under '.intdiv($this->maxUploadBytes, 1024 * 1024).' MB');
        }
        $pending = (int) $this->db->fetchOne("select count(*) from media where owner_id = ? and status in ('PENDING', 'UPLOADED')", [$ownerId]);
        if ($pending > 20) {
            throw new ApiException(429, 'too_many_pending', 'Finish your current uploads first');
        }
        $id = (int) $this->db->fetchOne('insert into media (owner_id, purpose, visibility) values (?, ?, ?) returning id',
            [$ownerId, $purpose, 'EVIDENCE' === $purpose ? 'PRIVATE' : 'PUBLIC']);

        return ['mediaId' => $id, 'uploadUrl' => '/api/v1/media/'.$id.'/content', 'method' => 'PUT', 'maxBytes' => $this->maxUploadBytes];
    }

    /** @param resource $body */
    public function storeContent(int $ownerId, int $mediaId, $body): void
    {
        $m = $this->owned($ownerId, $mediaId);
        if ('PENDING' !== $m['status']) {
            throw ApiException::conflict('already_uploaded', 'Content was already uploaded');
        }
        $data = stream_get_contents($body, $this->maxUploadBytes + 1);
        if (false === $data || '' === $data || \strlen($data) > $this->maxUploadBytes) {
            throw ApiException::unprocessable('too_large', 'Photo is empty or too large');
        }
        if (null === ImageProcessor::sniff($data)) {
            throw ApiException::unprocessable('unsupported_type', 'Only JPEG and PNG photos are supported');
        }
        $this->storage->put('incoming/'.$mediaId, $data);
        $this->db->executeStatement("update media set status = 'UPLOADED', size_bytes = ? where id = ?", [\strlen($data), $mediaId]);
    }

    public function finalizeUpload(int $ownerId, int $mediaId): array
    {
        $m = $this->owned($ownerId, $mediaId);
        if ('READY' === $m['status']) {
            return self::view($m);
        }
        if ('UPLOADED' !== $m['status']) {
            throw ApiException::conflict('not_uploaded', 'Upload the photo before finalizing');
        }
        try {
            $p = ImageProcessor::process($this->storage->get('incoming/'.$mediaId), $this->maxDimension, $this->thumbDimension);
        } catch (\Throwable) {
            // Committed even though the request fails, so the rejected upload is not retried.
            $this->db->executeStatement("update media set status = 'REJECTED' where id = ?", [$mediaId]);
            $this->storage->delete('incoming/'.$mediaId);
            if ($this->db->isTransactionActive()) {
                $this->db->commit();
                $this->db->beginTransaction();
            }
            throw ApiException::unprocessable('bad_image', 'That file could not be read as a photo');
        }
        $base = strtolower($m['visibility']).'/'.gmdate('Y-m').'/'.Uuid::v4();
        $this->storage->put($base.'.jpg', $p['full']);
        $this->storage->put($base.'_t.jpg', $p['thumb']);
        $this->storage->delete('incoming/'.$mediaId);
        $this->db->executeStatement(
            "update media set status = 'READY', storage_key = ?, thumb_key = ?, mime_type = 'image/jpeg', width = ?, height = ?, size_bytes = ? where id = ?",
            [$base.'.jpg', $base.'_t.jpg', $p['width'], $p['height'], \strlen($p['full']), $mediaId]);

        return self::view($this->row($mediaId));
    }

    /** Checks that every id is a READY photo owned by the user; returns them in the given order. @return list<int> */
    public function requireReadyOwned(int $ownerId, ?array $ids): array
    {
        if (null === $ids || [] === $ids) {
            return [];
        }
        if (\count($ids) > 6) {
            throw ApiException::badRequest('too_many_photos', 'Up to six photos');
        }
        $ids = array_map('intval', array_values($ids));
        $rows = $this->rows($ids);
        foreach ($ids as $id) {
            $r = $rows[$id] ?? null;
            if (null === $r || (int) $r['owner_id'] !== $ownerId || 'READY' !== $r['status']) {
                throw ApiException::badRequest('bad_media', 'One of the photos is not ready or not yours');
            }
        }

        return $ids;
    }

    /** Makes a public copy of a photo (private evidence the owner chose to share). Public photos are reused. */
    public function publicCopy(int $ownerId, int $mediaId): int
    {
        $m = $this->owned($ownerId, $mediaId);
        if ('PUBLIC' === $m['visibility']) {
            return $mediaId;
        }
        $base = 'public/'.gmdate('Y-m').'/'.Uuid::v4();
        $this->storage->put($base.'.jpg', $this->storage->get($m['storage_key']));
        $this->storage->put($base.'_t.jpg', $this->storage->get($m['thumb_key']));

        return (int) $this->db->fetchOne(
            "insert into media (owner_id, purpose, visibility, status, storage_key, thumb_key, mime_type, width, height)
             values (?, 'POST', 'PUBLIC', 'READY', ?, ?, 'image/jpeg', ?, ?) returning id",
            [$ownerId, $base.'.jpg', $base.'_t.jpg', $m['width'], $m['height']]);
    }

    /** @return array<int, array> */
    public function views(array $ids): array
    {
        $out = [];
        foreach ($this->rows($ids) as $id => $r) {
            if ('READY' === $r['status']) {
                $out[$id] = self::view($r);
            }
        }

        return $out;
    }

    /** Photo bytes if the viewer may see them: public photos for anyone, private ones for the owner and moderators. */
    public function content(int $mediaId, bool $thumb, ?AuthUser $viewer): array
    {
        $m = $this->row($mediaId);
        if ('READY' !== $m['status']) {
            throw ApiException::notFound('Photo');
        }
        $public = 'PUBLIC' === $m['visibility'];
        if (!$public && (null === $viewer || ($viewer->id !== (int) $m['owner_id'] && !$viewer->isModerator()))) {
            throw ApiException::notFound('Photo');
        }
        try {
            return ['data' => $this->storage->get($thumb ? $m['thumb_key'] : $m['storage_key']), 'public' => $public];
        } catch (\RuntimeException) {
            throw ApiException::notFound('Photo');
        }
    }

    /** Used by moderation when removing content. */
    public function remove(int $mediaId): void
    {
        $m = $this->row($mediaId);
        $this->db->executeStatement("update media set status = 'DELETED' where id = ?", [$mediaId]);
        foreach ([$m['storage_key'], $m['thumb_key']] as $key) {
            if (null !== $key) {
                $this->storage->delete($key);
            }
        }
    }

    #[AsEventListener]
    public function onUserDeleted(UserDeleted $e): void
    {
        foreach ($this->db->fetchFirstColumn("select id from media where owner_id = ? and status <> 'DELETED'", [$e->userId]) as $id) {
            $this->remove((int) $id);
        }
    }

    /** Drops uploads that were never finalized. Returns how many. */
    public function cleanupAbandoned(): int
    {
        $stale = $this->db->fetchFirstColumn("select id from media where status in ('PENDING', 'UPLOADED') and created_at < now() - interval '1 day'");
        foreach ($stale as $id) {
            $this->storage->delete('incoming/'.$id);
            $this->db->executeStatement("update media set status = 'DELETED' where id = ?", [$id]);
        }

        return \count($stale);
    }

    private function owned(int $ownerId, int $mediaId): array
    {
        $m = $this->row($mediaId);

        return (int) $m['owner_id'] === $ownerId ? $m : throw ApiException::notFound('Photo');
    }

    private function row(int $id): array
    {
        return $this->rows([$id])[$id] ?? throw ApiException::notFound('Photo');
    }

    /** @return array<int, array> */
    private function rows(array $ids): array
    {
        if ([] === $ids) {
            return [];
        }
        $out = [];
        foreach ($this->db->fetchAllAssociative(
            'select id, owner_id, purpose, visibility, status, storage_key, thumb_key, width, height from media where id in (?)',
            [array_values(array_unique(array_map('intval', $ids)))], [ArrayParameterType::INTEGER]) as $r) {
            $out[(int) $r['id']] = $r;
        }

        return $out;
    }

    private static function view(array $r): array
    {
        return ['id' => (int) $r['id'], 'url' => '/api/v1/media/'.$r['id'], 'thumbUrl' => '/api/v1/media/'.$r['id'].'/thumb',
            'width' => (int) ($r['width'] ?? 0), 'height' => (int) ($r['height'] ?? 0)];
    }
}
