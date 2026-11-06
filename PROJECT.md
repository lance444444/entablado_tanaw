# EntabladoTanaw: Theater Rehearsal Scheduler

**Developer:** Orlando Lance Nacaytuna (BSIT-3C) · **Users:** Director, Cast member  
**Final pull request deadline:** Friday, December 4

---

## Problem statement

The TCC theater guild schedules rehearsals in a group chat. Directors call scenes only to find key actors have classes
at that time, and rehearsal attendance is never recorded.

## General objective

To develop a scheduler that checks cast availability before setting a rehearsal.

## Core modules (deliver all of them)

- Login for each role (Director, Cast member), with pages and API checks per role
- Productions (with scenes): full CRUD
- Cast assignments (actor per role): full CRUD
- Rehearsals: full CRUD
- Key feature: when scheduling a scene, the system lists the actors needed and refuses the time if any of them marked it unavailable, then records attendance per rehearsal
- Search or filter on the main list, with pagination once records pass 20

**Main CRUD resources (minimum):** Productions, Cast assignments, Rehearsals  
**Key feature beyond CRUD:** When scheduling a scene, the system lists the actors needed and refuses the time if any of them marked it unavailable, then records attendance per rehearsal

## Who can do what

Directors manage productions, casting and rehearsals. Cast members enter their own unavailable times and see only
rehearsals they're called for.

---

## Requirements for every IT304 system

| Area | Requirement |
| --- | --- |
| Stack | React (Vite) frontend + PHP API in `api/` + MySQL in `database.sql`, on the IT304 template |
| Login and roles | Login with hashed passwords; every PHP endpoint checks the user's role on the server |
| CRUD | Full create, read, update, delete on at least 3 resources |
| Key feature | The feature above works and is enforced in PHP, not only in React |
| Security | Prepared statements only (`?` placeholders), no passwords in the code |
| Data | `database.sql` creates all tables and sample data, and can be imported twice. Your live site is public: sample data only |
| Design | Works on a phone and a laptop |
| Workflow | Work on `dev`; every release goes through a pull request to `main` |

## How to build it: **P**roblems **R**equire **D**ata, **A**PIs, **F**rontends, **T**ests

| Step | Do this | By |
| --- | --- | --- |
| 1. Problem | List the pain points above and what your system must guarantee | Nov 11 |
| 2. Requirements | Write your roles, resources and rules (who can do what) in your README | Nov 11 |
| 3. Database | `database.sql`: one table per resource, foreign keys, sample data | Nov 18 |
| 4. API | `api/*.php`: login, roles, CRUD, the key feature | Nov 25 |
| 5. Frontend | React pages, one per task, phone-friendly | Nov 25 |
| 6. Test and deploy | Try to break each rule, build, push to `dev`, open a pull request | Dec 4 |

## How you'll be graded (100 points)

Graded on your **live site**, released from `main`, against this file. Full rubric: ask your instructor for the IT304 Final Project Rubric.

| Criterion | Points |
| --- | --- |
| Core modules: every module above works | 25 |
| Key feature: works and is enforced in PHP | 20 |
| Login and roles: hashed passwords, roles checked in PHP | 15 |
| Database: `database.sql` with tables, foreign keys, sample data | 10 |
| Security: prepared statements, no secrets in the code | 10 |
| Design: usable on a phone and a laptop | 10 |
| Workflow: steady commits, pull request by Dec 4 | 10 |

AI tools are allowed, but you must be able to explain any part of your code during the demo.
