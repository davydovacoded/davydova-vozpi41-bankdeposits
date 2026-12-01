CREATE TABLE AuthToken (
    selector CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    id_user INT UNSIGNED NOT NULL,
    validator_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    expires_at BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (selector),
    KEY ix_authtoken_user (id_user),
    KEY ix_authtoken_expiry (expires_at),
    CONSTRAINT fk_authtoken_user FOREIGN KEY (id_user)
        REFERENCES AppUser (id_user) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
