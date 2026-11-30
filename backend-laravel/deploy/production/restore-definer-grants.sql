-- LOCAL disposable Docker restoration only. Never execute in iWinds.
-- Preserve the real dump DEFINER without substituting root/schema identities.
SET @restore_guard = IF(
    @@hostname = 'ensenada-shared-restore-disposable' AND BINARY DATABASE() = 'ensenada_web'
    AND SUBSTRING_INDEX(CURRENT_USER(), '@', 1) = 'root',
    'SELECT 1 AS isolated_definer_setup',
    'SELECT * FROM information_schema.ERROR_SOLO_RESTAURACION_LOCAL_DESCARTABLE'
);
PREPARE restore_guard FROM @restore_guard;
EXECUTE restore_guard;
DEALLOCATE PREPARE restore_guard;
GRANT TRIGGER, SELECT ON ensenada_web.usuarios TO 'ensenada'@'localhost';
GRANT UPDATE(token_version) ON ensenada_web.usuarios TO 'ensenada'@'localhost';
GRANT SELECT, DELETE ON ensenada_web.auth_sessions TO 'ensenada'@'localhost';
-- The application actor cannot manage triggers, accounts, grants or schema.
GRANT SELECT, UPDATE ON ensenada_web.usuarios TO 'ensenada_web_app'@'127.0.0.1';
GRANT SELECT, INSERT, DELETE ON ensenada_web.auth_sessions TO 'ensenada_web_app'@'127.0.0.1';
