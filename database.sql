
-- Sample logins (password for all of them: password123)
--   director@entabladotanaw.test  (director)
--   maria@entabladotanaw.test     (cast member)
--   juan@entabladotanaw.test      (cast member)
--   ana@entabladotanaw.test       (cast member)

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS attendance;
DROP TABLE IF EXISTS unavailability;
DROP TABLE IF EXISTS rehearsals;
DROP TABLE IF EXISTS scene_cast;
DROP TABLE IF EXISTS scenes;
DROP TABLE IF EXISTS cast_assignments;
DROP TABLE IF EXISTS productions;
DROP TABLE IF EXISTS theater_groups;   -- old table from the first design
DROP TABLE IF EXISTS users;
SET FOREIGN_KEY_CHECKS = 1;

-- password stores a HASH made with PHP password_hash(), never plain text
CREATE TABLE users (
  id        INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name      VARCHAR(100) NOT NULL,
  email     VARCHAR(150) NOT NULL UNIQUE,
  password  VARCHAR(255) NOT NULL,
  role      ENUM('director','cast') NOT NULL DEFAULT 'cast',
  status    ENUM('active','inactive') NOT NULL DEFAULT 'active'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE productions (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  title       VARCHAR(150) NOT NULL,
  description TEXT NULL,
  status      ENUM('planning','in_rehearsal','showing','finished') NOT NULL DEFAULT 'planning',
  created_by  INT UNSIGNED NULL,
  CONSTRAINT fk_production_creator FOREIGN KEY (created_by)
    REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE scenes (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  production_id INT UNSIGNED NOT NULL,
  scene_number  INT UNSIGNED NOT NULL,
  title         VARCHAR(150) NOT NULL,
  description   TEXT NULL,
  UNIQUE KEY uq_scene_number (production_id, scene_number),
  CONSTRAINT fk_scene_production FOREIGN KEY (production_id)
    REFERENCES productions (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Casting: which actor (user) plays which role in which production
CREATE TABLE cast_assignments (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  production_id INT UNSIGNED NOT NULL,
  user_id       INT UNSIGNED NOT NULL,
  role_name     VARCHAR(100) NOT NULL,
  UNIQUE KEY uq_role_per_production (production_id, role_name),
  CONSTRAINT fk_cast_production FOREIGN KEY (production_id)
    REFERENCES productions (id) ON DELETE CASCADE,
  CONSTRAINT fk_cast_user FOREIGN KEY (user_id)
    REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Which roles (actors) are needed in which scene
CREATE TABLE scene_cast (
  scene_id           INT UNSIGNED NOT NULL,
  cast_assignment_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (scene_id, cast_assignment_id),
  CONSTRAINT fk_scenecast_scene FOREIGN KEY (scene_id)
    REFERENCES scenes (id) ON DELETE CASCADE,
  CONSTRAINT fk_scenecast_cast FOREIGN KEY (cast_assignment_id)
    REFERENCES cast_assignments (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE rehearsals (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  scene_id        INT UNSIGNED NOT NULL,
  rehearsal_date  DATE NOT NULL,
  start_time      TIME NOT NULL,
  end_time        TIME NOT NULL,
  location        VARCHAR(100) NOT NULL,
  status          ENUM('scheduled','completed','cancelled') NOT NULL DEFAULT 'scheduled',
  created_by      INT UNSIGNED NULL,
  -- Rule: a rehearsal must end after it starts
  CONSTRAINT chk_rehearsal_time CHECK (end_time > start_time),
  CONSTRAINT fk_rehearsal_scene FOREIGN KEY (scene_id)
    REFERENCES scenes (id) ON DELETE CASCADE,
  CONSTRAINT fk_rehearsal_creator FOREIGN KEY (created_by)
    REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Times an actor cannot rehearse (entered by the cast member)
CREATE TABLE unavailability (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id          INT UNSIGNED NOT NULL,
  unavailable_date DATE NOT NULL,
  start_time       TIME NOT NULL,
  end_time         TIME NOT NULL,
  reason           VARCHAR(200) NULL,
  CONSTRAINT chk_unavailable_time CHECK (end_time > start_time),
  CONSTRAINT fk_unavailable_user FOREIGN KEY (user_id)
    REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Attendance per rehearsal (one record per actor per rehearsal)
CREATE TABLE attendance (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  rehearsal_id INT UNSIGNED NOT NULL,
  user_id      INT UNSIGNED NOT NULL,
  status       ENUM('present','late','absent','excused') NOT NULL,
  UNIQUE KEY uq_attendance (rehearsal_id, user_id),
  CONSTRAINT fk_attendance_rehearsal FOREIGN KEY (rehearsal_id)
    REFERENCES rehearsals (id) ON DELETE CASCADE,
  CONSTRAINT fk_attendance_user FOREIGN KEY (user_id)
    REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------- SAMPLE DATA ----------------

INSERT INTO users (id, name, email, password, role, status) VALUES
  (1, 'Direk LANCE',    'Admin@entabladotanaw.test', '$2y$12$NBqoIAb8JH3cVoMjfLBLk.y3ud7wKkUfYh5YYgdhuHCujWN05PsBq', 'director', 'active'),
  (2, 'Maria Santos',   'maria@entabladotanaw.test',    '$2y$12$NBqoIAb8JH3cVoMjfLBLk.y3ud7wKkUfYh5YYgdhuHCujWN05PsBq', 'cast',     'active'),
  (3, 'Juan Dela Cruz', 'juan@entabladotanaw.test',     '$2y$12$NBqoIAb8JH3cVoMjfLBLk.y3ud7wKkUfYh5YYgdhuHCujWN05PsBq', 'cast',     'active'),
  (4, 'Ana Villanueva', 'ana@entabladotanaw.test',      '$2y$12$NBqoIAb8JH3cVoMjfLBLk.y3ud7wKkUfYh5YYgdhuHCujWN05PsBq', 'cast',     'active');

INSERT INTO productions (id, title, description, status, created_by) VALUES
  (1, 'Noli Me Tangere', 'Stage adaptation for the school foundation week', 'in_rehearsal', 1),
  (2, 'El Filibusterismo', 'A stage adaptation of Rizal''s novel about Simoun''s return.', 'planning', 1),
  (3, 'Florante at Laura', 'A classic Filipino metrical romance adapted for the stage.', 'planning', 1),
  (4, 'Ibong Adarna', 'A Filipino epic adventure featuring the enchanted bird.', 'planning', 1),
  (5, 'Walang Sugat', 'A Filipino zarzuela about love and courage during the revolution.', 'planning', 1),
  (6, 'Orosman at Zafira', 'A classic Filipino moro-moro by Francisco Balagtas.', 'planning', 1);

INSERT INTO scenes (id, production_id, scene_number, title, description) VALUES
  (1, 1, 1, 'Homecoming Dinner', 'Ibarra returns and meets Maria Clara'),
  (2, 1, 2, 'The Confrontation', 'Maria Clara and Padre Damaso at the church'),
  (3, 2, 1, 'Simoun Returns', 'Simoun arrives in Manila under a new identity.'),
  (4, 2, 2, 'The Students'' Petition', 'Basilio and Isagani debate the students'' campaign.'),
  (5, 3, 1, 'The Forest', 'Florante is bound in the forest and remembers Laura.'),
  (6, 3, 2, 'Aladin''s Rescue', 'Aladin saves Florante and shares his own story.'),
  (7, 4, 1, 'The Search Begins', 'Don Juan sets out to find the enchanted Adarna.'),
  (8, 4, 2, 'The Singing Bird', 'The princes encounter the magical bird.'),
  (9, 5, 1, 'A Promise of Love', 'Tenyong and Julia make plans despite the conflict.'),
  (10, 5, 2, 'The Return', 'Tenyong returns and the families face a difficult choice.'),
  (11, 6, 1, 'The Sultan''s Court', 'Orosman and Zafira meet amid a tense court.'),
  (12, 6, 2, 'A Test of Loyalty', 'The rivals confront the cost of loyalty and power.');

INSERT INTO cast_assignments (id, production_id, user_id, role_name) VALUES
  (1, 1, 3, 'Crisostomo Ibarra'),
  (2, 1, 2, 'Maria Clara'),
  (3, 1, 4, 'Padre Damaso'),
  (4, 2, 3, 'Simoun'),
  (5, 2, 2, 'Basilio'),
  (6, 2, 4, 'Isagani'),
  (7, 3, 3, 'Florante'),
  (8, 3, 2, 'Laura'),
  (9, 3, 4, 'Aladin'),  
  (10, 4, 3, 'Don Juan'),
  (11, 4, 2, 'Donya Maria'),
  (12, 4, 4, 'Haring Fernando'),
  (13, 5, 3, 'Tenyong'),
  (14, 5, 2, 'Julia'),
  (15, 5, 4, 'Tinyente Miguel'),
  (16, 6, 3, 'Orosman'),
  (17, 6, 2, 'Zafira'),
  (18, 6, 4, 'Sultan Ali-Adab');

-- Actors needed: scene 1 = Ibarra (Juan) + Maria Clara (Maria); scene 2 = Maria Clara (Maria) + Padre Damaso (Ana)
INSERT INTO scene_cast (scene_id, cast_assignment_id) VALUES
  (1, 1), (1, 2),
  (2, 2), (2, 3),
  (3, 4), (3, 5),
  (4, 5), (4, 6),
  (5, 7), (5, 8),
  (6, 7), (6, 9),
  (7, 10), (7, 11),
  (8, 10), (8, 12),
  (9, 13), (9, 14),
  (10, 13), (10, 15),
  (11, 16), (11, 17),
  (12, 16), (12, 18);

-- Times the actors marked as unavailable
INSERT INTO unavailability (id, user_id, unavailable_date, start_time, end_time, reason) VALUES
  (1, 3, '2026-12-01', '13:00:00', '17:00:00', 'Afternoon classes'),
  (2, 2, '2026-12-02', '08:00:00', '09:30:00', 'Dentist appointment'),
  (3, 4, '2026-12-03', '10:00:00', '12:00:00', 'Quiz');

-- These PASS the availability rule (every actor needed is free):
--  * Rehearsal 1: scene 1 on Dec 1, 09:00-11:00 (Juan is only busy from 13:00)
--  * Rehearsal 2: scene 2 on Dec 2, 10:00-12:00 (Maria is only busy until 09:30)
INSERT INTO rehearsals (id, scene_id, rehearsal_date, start_time, end_time, location, status, created_by) VALUES
  (1, 1, '2026-12-01', '09:00:00', '11:00:00', 'Main Hall',   'scheduled', 1),
  (2, 2, '2026-12-02', '10:00:00', '12:00:00', 'Studio Room', 'scheduled', 1),
  (3, 1, '2026-11-20', '15:00:00', '17:00:00', 'Main Hall',   'completed', 1);

-- Attendance for the completed rehearsal
INSERT INTO attendance (rehearsal_id, user_id, status) VALUES
  (3, 3, 'present'),
  (3, 2, 'late');
