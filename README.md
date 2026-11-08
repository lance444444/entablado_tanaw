My system: EntabladoTanaw - Theater Rehearsal Scheduler

Developer: Nacaytuna Orlando Lance (BSIT-3C)-

The problem in my own words

Theater groups need a better way to organize their rehearsals. Managing rehearsal schedules manually can cause confusion, conflicts, and missed practice sessions. EntabladoTanaw will help organize rehearsal schedules and make it easier for members to know when and where to practice.

Roles

Role| What they can do
Administrator| Manage user accounts, theater information, and system records.
Theater Member| View rehearsal schedules and check their assigned practice sessions.

Resources (my database tables)

Resource| Fields
users| id, name, email, password, role
rehearsals| id, title, rehearsal_date, start_time, end_time, location
theater_groups| id, group_name, description

Key feature

The system will organize rehearsal schedules and help prevent scheduling conflicts. PHP must check schedule conflicts on the server to make sure that users cannot save overlapping rehearsal schedules, even if someone bypasses the React interface.

Rules (who can do what)

- Administrators can manage user accounts and system records.
- Theater members can view their assigned rehearsal schedules.
- Only authorized users can create, update, or delete rehearsal schedules.
- The system must prevent conflicting rehearsal schedules from being saved.