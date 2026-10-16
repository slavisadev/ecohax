package com.ecoquest.identity;

import jakarta.persistence.Column;
import jakarta.persistence.Entity;
import jakarta.persistence.GeneratedValue;
import jakarta.persistence.GenerationType;
import jakarta.persistence.Id;
import jakarta.persistence.Table;
import java.time.Instant;

@Entity
@Table(name = "users")
class User {

    @Id
    @GeneratedValue(strategy = GenerationType.IDENTITY)
    Long id;

    String email;
    String username;

    @Column(name = "password_hash")
    String passwordHash;

    String role = "USER";
    String status = "ACTIVE";
    Instant adultConfirmedAt;
    Instant createdAt = Instant.now();
    Instant deletedAt;

    protected User() {}

    User(String email, String username, String passwordHash, Instant adultConfirmedAt) {
        this.email = email;
        this.username = username;
        this.passwordHash = passwordHash;
        this.adultConfirmedAt = adultConfirmedAt;
    }

    boolean isActive() { return "ACTIVE".equals(status); }
}
