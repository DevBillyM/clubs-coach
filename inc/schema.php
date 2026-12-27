<?php
// Runs once on a new database, and again after an update. Safe to repeat.
try { $pdo->exec('USE `' . DB_NAME . '`'); } // web hosts make the database for you and won't let us
catch (PDOException) { $pdo->exec('CREATE DATABASE `' . DB_NAME . '` CHARACTER SET utf8mb4'); $pdo->exec('USE `' . DB_NAME . '`'); }
$pdo->exec("CREATE TABLE IF NOT EXISTS reviews (
    id INT AUTO_INCREMENT PRIMARY KEY, token CHAR(32) NOT NULL UNIQUE, parent_id INT NULL,
    title VARCHAR(120) NOT NULL, kit VARCHAR(60) NOT NULL DEFAULT '', email VARCHAR(1000) NOT NULL DEFAULT '',
    video VARCHAR(80) NOT NULL DEFAULT '', source VARCHAR(1000) NOT NULL DEFAULT '', link VARCHAR(300) NOT NULL DEFAULT '', duration FLOAT NOT NULL DEFAULT 0,
    status VARCHAR(10) NOT NULL DEFAULT 'queued', step VARCHAR(160) NOT NULL DEFAULT '', progress INT NOT NULL DEFAULT 0,
    error VARCHAR(500) NOT NULL DEFAULT '', team_json LONGTEXT NULL, emails_sent INT NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL) ENGINE=InnoDB");
$pdo->exec("CREATE TABLE IF NOT EXISTS players (
    id INT AUTO_INCREMENT PRIMARY KEY, review_id INT NOT NULL, name VARCHAR(60) NOT NULL, position VARCHAR(5) NOT NULL,
    kit_no VARCHAR(3) NOT NULL DEFAULT '', arrow VARCHAR(12) NOT NULL DEFAULT '', report_json LONGTEXT NULL,
    KEY (review_id)) ENGINE=InnoDB");
$pdo->exec("CREATE TABLE IF NOT EXISTS moments (
    id INT AUTO_INCREMENT PRIMARY KEY, review_id INT NOT NULL, player_id INT NOT NULL, kind VARCHAR(5) NOT NULL,
    at_seconds FLOAT NOT NULL, data_json LONGTEXT NOT NULL, disputed TINYINT NOT NULL DEFAULT 0,
    KEY (review_id), KEY (player_id)) ENGINE=InnoDB");
foreach (['squad_id INT NULL', 'live_id INT NULL', "formation VARCHAR(12) NOT NULL DEFAULT ''", 'goals_for INT NULL', 'goals_against INT NULL'] as $c) $pdo->exec("ALTER TABLE reviews ADD COLUMN IF NOT EXISTS $c");
$pdo->exec('ALTER TABLE reviews ADD INDEX IF NOT EXISTS squad_id (squad_id)');
$pdo->exec('ALTER TABLE players ADD COLUMN IF NOT EXISTS squad_player_id INT NULL');
$pdo->exec('ALTER TABLE players ADD INDEX IF NOT EXISTS squad_player_id (squad_player_id)');
$pdo->exec("CREATE TABLE IF NOT EXISTS squads (
    id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(60) NOT NULL, invite CHAR(32) NOT NULL UNIQUE, kit VARCHAR(60) NOT NULL DEFAULT '',
    emails VARCHAR(1000) NOT NULL DEFAULT '', created_at DATETIME NOT NULL) ENGINE=InnoDB");
$pdo->exec("CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY, email VARCHAR(190) NOT NULL UNIQUE, pass VARCHAR(255) NOT NULL, squad_id INT NOT NULL,
    fails INT NOT NULL DEFAULT 0, locked_until DATETIME NULL, reset_hash CHAR(64) NULL, reset_until DATETIME NULL, created_at DATETIME NOT NULL, KEY (squad_id)) ENGINE=InnoDB");
$pdo->exec("CREATE TABLE IF NOT EXISTS squad_players (
    id INT AUTO_INCREMENT PRIMARY KEY, squad_id INT NOT NULL, name VARCHAR(60) NOT NULL, position VARCHAR(5) NOT NULL, kit_no VARCHAR(3) NOT NULL DEFAULT '',
    arrow VARCHAR(12) NOT NULL DEFAULT '', user_id INT NULL UNIQUE, hidden TINYINT NOT NULL DEFAULT 0, KEY (squad_id)) ENGINE=InnoDB");
$pdo->exec("CREATE TABLE IF NOT EXISTS lives (
    id INT AUTO_INCREMENT PRIMARY KEY, squad_id INT NOT NULL, source VARCHAR(200) NOT NULL, emails VARCHAR(1000) NOT NULL DEFAULT '', kit VARCHAR(60) NOT NULL DEFAULT '',
    formation VARCHAR(12) NOT NULL DEFAULT '', link VARCHAR(300) NOT NULL DEFAULT '', players_json TEXT NOT NULL, status VARCHAR(10) NOT NULL DEFAULT 'queued', step VARCHAR(160) NOT NULL DEFAULT '',
    error VARCHAR(500) NOT NULL DEFAULT '', created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, KEY (squad_id)) ENGINE=InnoDB");
$pdo->exec("CREATE TABLE IF NOT EXISTS live_feed (
    id INT AUTO_INCREMENT PRIMARY KEY, live_id INT NOT NULL, kind VARCHAR(5) NOT NULL, player VARCHAR(60) NOT NULL DEFAULT '', body VARCHAR(400) NOT NULL,
    created_at DATETIME NOT NULL, KEY (live_id)) ENGINE=InnoDB");
$pdo->exec("CREATE TABLE IF NOT EXISTS events (
    id INT AUTO_INCREMENT PRIMARY KEY, review_id INT NOT NULL, squad_player_id INT NULL, player VARCHAR(60) NOT NULL, t FLOAT NOT NULL, type VARCHAR(16) NOT NULL, outcome VARCHAR(12) NOT NULL,
    rating VARCHAR(5) NOT NULL, direction VARCHAR(9) NOT NULL, close TINYINT NOT NULL DEFAULT 0, fx FLOAT NULL, fy FLOAT NULL, tx FLOAT NULL, ty FLOAT NULL, to_player VARCHAR(60) NULL, called_by VARCHAR(60) NULL,
    missed TINYINT NOT NULL DEFAULT 0, dived TINYINT NOT NULL DEFAULT 0, cost VARCHAR(6) NOT NULL DEFAULT 'none', confidence FLOAT NOT NULL DEFAULT 0, KEY (review_id), KEY (squad_player_id)) ENGINE=InnoDB");
$pdo->exec('CREATE TABLE IF NOT EXISTS insights (squad_id INT PRIMARY KEY, data LONGTEXT NOT NULL, updated_at DATETIME NOT NULL) ENGINE=InnoDB');
$pdo->exec('CREATE TABLE IF NOT EXISTS answers (
    user_id INT NOT NULL, moment_id INT NOT NULL, box TINYINT NOT NULL DEFAULT 0, due DATE NOT NULL, first_right TINYINT NOT NULL, tries INT NOT NULL DEFAULT 1, ms INT NOT NULL DEFAULT 0,
    answered_at DATETIME NOT NULL, first_at DATETIME NOT NULL, PRIMARY KEY (user_id, moment_id), KEY (moment_id)) ENGINE=InnoDB');
$pdo->exec("CREATE TABLE IF NOT EXISTS builds (
    id INT AUTO_INCREMENT PRIMARY KEY, token CHAR(32) NOT NULL UNIQUE, squad_id INT NOT NULL, squad_player_id INT NULL, user_id INT NOT NULL, name VARCHAR(80) NOT NULL, data TEXT NOT NULL,
    created_at DATETIME NOT NULL, KEY (squad_id)) ENGINE=InnoDB");
$pdo->exec("CREATE TABLE IF NOT EXISTS ea_matches (
    id INT AUTO_INCREMENT PRIMARY KEY, squad_id INT NOT NULL, match_id VARCHAR(30) NOT NULL, played_at DATETIME NOT NULL, opponent VARCHAR(80) NOT NULL, goals_for INT NOT NULL, goals_against INT NOT NULL,
    players_json TEXT NOT NULL, review_id INT NULL, UNIQUE KEY (squad_id, match_id), KEY (review_id)) ENGINE=InnoDB");
$pdo->exec("ALTER TABLE squads ADD COLUMN IF NOT EXISTS ea_club VARCHAR(20) NOT NULL DEFAULT ''");
$pdo->exec('CREATE TABLE IF NOT EXISTS schema_version (v INT NOT NULL) ENGINE=InnoDB');
$pdo->exec('DELETE FROM schema_version');
$pdo->exec('INSERT INTO schema_version VALUES (' . SCHEMA . ')');
