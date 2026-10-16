package com.ecoquest.media;

import com.ecoquest.media.MediaService.MediaView;
import com.ecoquest.media.MediaService.UploadIntent;
import com.ecoquest.shared.security.AuthUser;
import jakarta.servlet.http.HttpServletRequest;
import jakarta.validation.Valid;
import jakarta.validation.constraints.NotBlank;
import jakarta.validation.constraints.Positive;
import java.io.IOException;
import java.time.Duration;
import org.springframework.http.CacheControl;
import org.springframework.http.HttpStatus;
import org.springframework.http.MediaType;
import org.springframework.http.ResponseEntity;
import org.springframework.security.core.annotation.AuthenticationPrincipal;
import org.springframework.web.bind.annotation.GetMapping;
import org.springframework.web.bind.annotation.PathVariable;
import org.springframework.web.bind.annotation.PostMapping;
import org.springframework.web.bind.annotation.PutMapping;
import org.springframework.web.bind.annotation.RequestBody;
import org.springframework.web.bind.annotation.ResponseStatus;
import org.springframework.web.bind.annotation.RestController;

@RestController
class MediaController {

    record IntentRequest(@NotBlank String purpose, @NotBlank String contentType, @Positive long size) {}

    private final MediaService media;

    MediaController(MediaService media) {
        this.media = media;
    }

    @PostMapping("/api/v1/media/upload-intents")
    @ResponseStatus(HttpStatus.CREATED)
    UploadIntent intent(@AuthenticationPrincipal AuthUser me, @Valid @RequestBody IntentRequest r) {
        return media.createIntent(me.id(), r.purpose(), r.contentType(), r.size());
    }

    @PutMapping("/api/v1/media/{id}/content")
    @ResponseStatus(HttpStatus.NO_CONTENT)
    void content(@AuthenticationPrincipal AuthUser me, @PathVariable long id, HttpServletRequest req) throws IOException {
        media.storeContent(me.id(), id, req.getInputStream());
    }

    @PostMapping("/api/v1/media/{id}/finalize")
    MediaView finalizeUpload(@AuthenticationPrincipal AuthUser me, @PathVariable long id) {
        return media.finalizeUpload(me.id(), id);
    }

    @GetMapping("/api/v1/media/{id}")
    ResponseEntity<byte[]> full(@PathVariable long id, @AuthenticationPrincipal AuthUser me) {
        return serve(media.content(id, false, me));
    }

    @GetMapping("/api/v1/media/{id}/thumb")
    ResponseEntity<byte[]> thumb(@PathVariable long id, @AuthenticationPrincipal AuthUser me) {
        return serve(media.content(id, true, me));
    }

    private static ResponseEntity<byte[]> serve(MediaService.Content c) {
        var cache = c.isPublic() ? CacheControl.maxAge(Duration.ofDays(30)).cachePublic() : CacheControl.noStore();
        return ResponseEntity.ok().contentType(MediaType.IMAGE_JPEG).cacheControl(cache)
                .header("X-Content-Type-Options", "nosniff").body(c.data());
    }
}
