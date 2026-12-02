# Alloggiati Archive backend

Laravel API and PostgreSQL metadata service for structure profiles, job state, archive search, audit events and local sessions.

The backend does not automate the portal or store raw credentials. It consumes the shared contracts from the master repository and communicates with the worker through versioned API/job boundaries.

Planned stack: Laravel 12, PHP 8.4, PostgreSQL and Redis. See the master specification in `../docs/wayfinder/alloggiati-archive/spec.md` when this repository is checked out as a submodule.
