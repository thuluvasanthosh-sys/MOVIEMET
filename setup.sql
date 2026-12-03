-- ============================================================
-- setup.sql - Moviemet Database Schema
-- Run this file once to initialize the database
-- ============================================================

CREATE DATABASE IF NOT EXISTS moviemet CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE moviemet;

-- ── Users Table ───────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS users (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    username    VARCHAR(50)  NOT NULL UNIQUE,
    email       VARCHAR(100) NOT NULL UNIQUE,
    password    VARCHAR(255) NOT NULL,
    role        ENUM('user','admin') DEFAULT 'user',
    avatar      VARCHAR(255) DEFAULT NULL,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ── Movies Table ──────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS movies (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    title       VARCHAR(200) NOT NULL,
    description TEXT,
    category    VARCHAR(50)  NOT NULL,
    year        YEAR         DEFAULT NULL,
    rating      DECIMAL(3,1) DEFAULT 0.0,
    duration    VARCHAR(20)  DEFAULT NULL,
    video_path  VARCHAR(500) DEFAULT NULL,
    thumbnail   VARCHAR(500) DEFAULT NULL,
    featured    TINYINT(1)   DEFAULT 0,
    views       INT          DEFAULT 0,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ── Watchlist Table ───────────────────────────────────────────
CREATE TABLE IF NOT EXISTS watchlist (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    user_id     INT NOT NULL,
    movie_id    INT NOT NULL,
    added_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unique_watchlist (user_id, movie_id),
    FOREIGN KEY (user_id)  REFERENCES users(id)  ON DELETE CASCADE,
    FOREIGN KEY (movie_id) REFERENCES movies(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ── Ratings Table (Optional enhancement) ─────────────────────
CREATE TABLE IF NOT EXISTS ratings (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    user_id     INT NOT NULL,
    movie_id    INT NOT NULL,
    score       TINYINT NOT NULL CHECK (score BETWEEN 1 AND 5),
    rated_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unique_rating (user_id, movie_id),
    FOREIGN KEY (user_id)  REFERENCES users(id)  ON DELETE CASCADE,
    FOREIGN KEY (movie_id) REFERENCES movies(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ── Seed Admin User ───────────────────────────────────────────
-- Password: admin123 (bcrypt hashed)
INSERT IGNORE INTO users (username, email, password, role) VALUES
('admin', 'admin@moviemet.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin');

-- ── Seed Sample Movies ────────────────────────────────────────
INSERT IGNORE INTO movies (title, description, category, year, rating, duration, featured) VALUES
('Inception', 'A thief who steals corporate secrets through the use of dream-sharing technology is given the inverse task of planting an idea into the mind of a C.E.O.', 'Sci-Fi', 2010, 8.8, '2h 28m', 1),
('The Dark Knight', 'When the menace known as the Joker wreaks havoc and chaos on the people of Gotham, Batman must accept one of the greatest psychological and physical tests.', 'Action', 2008, 9.0, '2h 32m', 1),
('Interstellar', 'A team of explorers travel through a wormhole in space in an attempt to ensure humanity\'s survival.', 'Sci-Fi', 2014, 8.6, '2h 49m', 1),
('The Shawshank Redemption', 'Two imprisoned men bond over a number of years, finding solace and eventual redemption through acts of common decency.', 'Drama', 1994, 9.3, '2h 22m', 0),
('Forrest Gump', 'The presidencies of Kennedy and Johnson, the events of Vietnam, Watergate, and other historical events unfold through the perspective of an Alabama man.', 'Drama', 1994, 8.8, '2h 22m', 0),
('The Matrix', 'A computer hacker learns from mysterious rebels about the true nature of his reality and his role in the war against its controllers.', 'Action', 1999, 8.7, '2h 16m', 1),
('Avengers: Endgame', 'After the devastating events of Infinity War, the Avengers assemble once more in order to reverse Thanos\' actions and restore balance to the universe.', 'Action', 2019, 8.4, '3h 2m', 0),
('The Lion King', 'Lion prince Simba and his father are targeted by his bitter uncle, who wants to ascend the throne himself.', 'Animation', 1994, 8.5, '1h 28m', 0),
('Parasite', 'Greed and class discrimination threaten the newly formed symbiotic relationship between the wealthy Park family and the destitute Kim clan.', 'Thriller', 2019, 8.5, '2h 12m', 0),
('Joker', 'A mentally troubled standup comedian embarks on a downward spiral that leads to the creation of an iconic villain.', 'Drama', 2019, 8.4, '2h 2m', 1),
('Get Out', 'A young African-American visits his white girlfriend\'s parents for the weekend, where his concern about their reception grows ever more ominous.', 'Horror', 2017, 7.7, '1h 44m', 0),
('Everything Everywhere All at Once', 'An aging Chinese immigrant is swept up in an insane adventure in which she alone can save existence by exploring other universes.', 'Comedy', 2022, 8.0, '2h 19m', 1);
