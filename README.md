# Alloggiati Archive backend

Laravel API and PostgreSQL metadata service for structure profiles, job state, archive search, audit events and local sessions.

This repository currently contains the smallest contract-facing API scaffold for health, structure listing, receipt job creation/status, receipt search and safe RFC 9457-style problems. The optional
vector search route stays off unless `VECTOR_SEARCH_ENABLED` is true and the structure
opted in; it records result count and duration, never the query. PostgreSQL is authoritative for profiles and jobs. Credentials are represented only by a vault reference; portal SOAP retrieval remains out of scope.

## Contract pin

The scaffold consumes the master contract at commit `6d492d6`; the copied files are under `contracts/`.

## Local checks

```sh
php tests/ContractTest.php
php -l app/Support/ApiContract.php
```

Laravel dependencies are declared in `composer.json` but are not installed in this child repository. Full Laravel integration tests and database migrations are therefore blocked until the Laravel/PostgreSQL runtime is provisioned.
