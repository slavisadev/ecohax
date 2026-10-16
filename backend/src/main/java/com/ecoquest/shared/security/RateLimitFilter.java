package com.ecoquest.shared.security;

import jakarta.servlet.FilterChain;
import jakarta.servlet.ServletException;
import jakarta.servlet.http.HttpServletRequest;
import jakarta.servlet.http.HttpServletResponse;
import java.io.IOException;
import java.time.Duration;
import java.util.List;
import java.util.concurrent.ConcurrentHashMap;
import org.springframework.beans.factory.annotation.Value;
import org.springframework.scheduling.annotation.Scheduled;
import org.springframework.stereotype.Component;
import org.springframework.web.filter.OncePerRequestFilter;

/**
 * In-memory token buckets for abuse-prone endpoints. Keyed by user id when signed in, otherwise by client IP.
 * A single-instance deployment makes this sufficient for the MVP.
 */
@Component
class RateLimitFilter extends OncePerRequestFilter {

    private record Rule(String method, String pathPrefix, String pathContains, int capacity, Duration window) {
        boolean matches(HttpServletRequest r) {
            String p = r.getRequestURI();
            return method.equals(r.getMethod()) && p.startsWith(pathPrefix) && (pathContains == null || p.contains(pathContains));
        }
    }

    private static final List<Rule> RULES = List.of(
            new Rule("POST", "/api/v1/auth/login", null, 10, Duration.ofMinutes(5)),
            new Rule("POST", "/api/v1/auth/register", null, 5, Duration.ofHours(1)),
            new Rule("POST", "/api/v1/me/challenges", "/completions", 30, Duration.ofMinutes(10)),
            new Rule("POST", "/api/v1/media/upload-intents", null, 30, Duration.ofHours(1)),
            new Rule("POST", "/api/v1/posts", null, 40, Duration.ofHours(1)),
            new Rule("POST", "/api/v1/discussions", null, 40, Duration.ofHours(1)),
            new Rule("POST", "/api/v1/reports", null, 20, Duration.ofHours(1)));

    private static final class Bucket {
        double tokens;
        long lastNanos;
    }

    private final ConcurrentHashMap<String, Bucket> buckets = new ConcurrentHashMap<>();
    private final boolean enabled;

    RateLimitFilter(@Value("${ecoquest.rate-limit.enabled:true}") boolean enabled) {
        this.enabled = enabled;
    }

    @Override
    protected void doFilterInternal(HttpServletRequest req, HttpServletResponse res, FilterChain chain)
            throws ServletException, IOException {
        if (enabled) {
            for (int i = 0; i < RULES.size(); i++) {
                Rule rule = RULES.get(i);
                if (rule.matches(req) && !tryConsume(i + ":" + clientKey(req), rule)) {
                    res.setStatus(429);
                    res.setContentType("application/problem+json");
                    res.setHeader("Retry-After", "60");
                    res.getWriter().write("{\"status\":429,\"code\":\"rate_limited\",\"detail\":\"Too many requests, slow down a little\"}");
                    return;
                }
            }
        }
        chain.doFilter(req, res);
    }

    private static String clientKey(HttpServletRequest req) {
        Long id = CurrentUser.idOrNull();
        return id != null ? "u" + id : "ip" + req.getRemoteAddr();
    }

    private boolean tryConsume(String key, Rule rule) {
        double refillPerNano = (double) rule.capacity() / rule.window().toNanos();
        long now = System.nanoTime();
        var bucket = buckets.computeIfAbsent(key, k -> {
            var b = new Bucket();
            b.tokens = rule.capacity();
            b.lastNanos = now;
            return b;
        });
        synchronized (bucket) {
            bucket.tokens = Math.min(rule.capacity(), bucket.tokens + (now - bucket.lastNanos) * refillPerNano);
            bucket.lastNanos = now;
            if (bucket.tokens < 1) {
                return false;
            }
            bucket.tokens -= 1;
            return true;
        }
    }

    @Scheduled(fixedDelay = 600_000)
    void evictIdle() {
        long cutoff = System.nanoTime() - Duration.ofHours(2).toNanos();
        buckets.entrySet().removeIf(e -> e.getValue().lastNanos < cutoff);
    }
}
