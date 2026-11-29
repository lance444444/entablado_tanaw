## My system: EntabladoTanaw - Theater Rehearsal Scheduler

**Developer:** Nacaytuna Orlando Lance (BSIT-3C)

### The problem in my own words
The TCC theater guild plans its rehearsals in a group chat, so nothing is tracked properly. Directors often call a scene and only then find out that an actor has class at that time, and nobody records who really showed up to rehearsal. EntabladoTanaw will check if the actors needed for a scene are free before a rehearsal is set, and it will keep the attendance of every rehearsal.

### Roles
| Role | What they can do |
| --- | --- |
| Director | Manage productions and their scenes, assign actors to roles (casting), choose which actors are needed in each scene, schedule rehearsals, record attendance, and manage user accounts. |
| Cast member | Enter and manage their own unavailable times, and see only the rehearsals they are called for (including their own attendance). |

### Resources (my database tables)
| Resource | Fields |
| --- | --- |
| users | id, name, email, password, role (director or cast), status (active or inactive) |
| productions | id, title, description, status (planning, in_rehearsal, showing, finished), created_by |
| scenes | id, production_id, scene_number, title, description |
| cast_assignments | id, production_id, user_id, role_name |
| scene_cast | scene_id, cast_assignment_id (which roles are needed in which scene) |
| rehearsals | id, scene_id, rehearsal_date, start_time, end_time, location, status (scheduled, completed, cancelled), created_by |
| unavailability | id, user_id, unavailable_date, start_time, end_time, reason |
| attendance | id, rehearsal_id, user_id, status (present, late, absent, excused) |

### Key feature
When a director schedules a rehearsal for a scene, the system lists the actors needed and refuses the time if any of them marked that time as unavailable. After the rehearsal, the director records attendance for each actor. This is checked in PHP, not only in React, because someone could skip the React page and send the request directly to the API.

### Rules (who can do what)
- Only directors can create, update, or delete productions, scenes, cast assignments, and rehearsals.
- A rehearsal cannot be saved if any actor needed for its scene is unavailable at that date and time (the API answers 409 and names the actor).
- A rehearsal must end after it starts.
- Cast members can only add, edit, and delete their own unavailable times, and can only see the rehearsals they are called for.
- Only directors can record attendance, and only for actors called for that rehearsal.
- Passwords are stored as hashes (password_hash), never as plain text.
- Only active users can log in, and every API file checks the user's role on the server.