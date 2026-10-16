package com.ecoquest.identity;

import java.util.Optional;
import org.springframework.data.jpa.repository.JpaRepository;
import org.springframework.data.jpa.repository.Query;

interface UserRepository extends JpaRepository<User, Long> {

    @Query("select u from User u where lower(u.email) = lower(?1) or lower(u.username) = lower(?1)")
    Optional<User> findByLogin(String emailOrUsername);

    @Query("select u from User u where lower(u.username) = lower(?1)")
    Optional<User> findByUsernameIgnoreCase(String username);

    @Query("select count(u) > 0 from User u where lower(u.email) = lower(?1)")
    boolean emailTaken(String email);

    @Query("select count(u) > 0 from User u where lower(u.username) = lower(?1)")
    boolean usernameTaken(String username);
}

interface UserProfileRepository extends JpaRepository<UserProfile, Long> {
}
