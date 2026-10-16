package com.ecoquest.identity;

import jakarta.persistence.Entity;
import jakarta.persistence.Id;
import jakarta.persistence.Table;
import java.time.Instant;

@Entity
@Table(name = "user_profiles")
class UserProfile {

    @Id
    Long userId;

    String displayName;
    String bio;
    String country;
    String locale = "en";
    String timezone = "UTC";
    String visibility = "PUBLIC";
    String lifestyle = "{}";
    String starterCategories = "";
    Instant onboardedAt;
    Instant updatedAt = Instant.now();

    protected UserProfile() {}

    UserProfile(Long userId, String displayName, String timezone) {
        this.userId = userId;
        this.displayName = displayName;
        this.timezone = timezone;
    }
}
