package com.ecoquest.notifications;

import com.ecoquest.notifications.NotificationService.NotificationView;
import com.ecoquest.shared.CursorPage;
import com.ecoquest.shared.security.AuthUser;
import java.util.List;
import java.util.Map;
import org.springframework.http.HttpStatus;
import org.springframework.security.core.annotation.AuthenticationPrincipal;
import org.springframework.web.bind.annotation.GetMapping;
import org.springframework.web.bind.annotation.PostMapping;
import org.springframework.web.bind.annotation.RequestBody;
import org.springframework.web.bind.annotation.RequestParam;
import org.springframework.web.bind.annotation.ResponseStatus;
import org.springframework.web.bind.annotation.RestController;

@RestController
class NotificationController {

    record ReadRequest(List<Long> ids) {}

    private final NotificationService notifications;

    NotificationController(NotificationService notifications) {
        this.notifications = notifications;
    }

    @GetMapping("/api/v1/notifications")
    CursorPage<NotificationView> list(@AuthenticationPrincipal AuthUser me, @RequestParam(required = false) Long before,
                                      @RequestParam(required = false) Integer limit) {
        return notifications.list(me.id(), before, CursorPage.clampLimit(limit));
    }

    @GetMapping("/api/v1/notifications/unread-count")
    Map<String, Integer> unread(@AuthenticationPrincipal AuthUser me) {
        return Map.of("count", notifications.unread(me.id()));
    }

    @PostMapping("/api/v1/notifications/read")
    @ResponseStatus(HttpStatus.NO_CONTENT)
    void read(@AuthenticationPrincipal AuthUser me, @RequestBody(required = false) ReadRequest r) {
        notifications.markRead(me.id(), r == null ? null : r.ids());
    }
}
