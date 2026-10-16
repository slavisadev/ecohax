package com.ecoquest.identity;

import org.springframework.session.FindByIndexNameSessionRepository;
import org.springframework.session.Session;
import org.springframework.stereotype.Component;

/** Signs a user out everywhere, e.g. after suspension, role change or account deletion. */
@Component
class SessionTerminator {

    @SuppressWarnings("rawtypes")
    private final FindByIndexNameSessionRepository sessions;

    @SuppressWarnings("rawtypes")
    SessionTerminator(FindByIndexNameSessionRepository sessions) {
        this.sessions = sessions;
    }

    void terminateAll(String username) {
        @SuppressWarnings("unchecked")
        java.util.Map<String, ? extends Session> found = sessions.findByPrincipalName(username);
        found.keySet().forEach(sessions::deleteById);
    }
}
