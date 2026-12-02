# Contract errors

API errors use `application/problem+json` with a stable `code` and a request identifier. `detail` is safe for operators and must not contain credentials, cookies, tokens, raw SOAP, guest data or filesystem paths.

| Code | HTTP | Meaning |
|---|---:|---|
| `validation_error` | 422 | Request shape or date range is invalid. |
| `outside_receipt_window` | 422 | The requested date is outside the documented 30-day window. |
| `duplicate_job` | 202 | An idempotent request matched an existing job. |
| `structure_not_found` | 404 | The local structure profile does not exist. |
| `job_not_found` | 404 | The requested job does not exist. |
| `portal_authentication_failed` | 502 | The official service rejected authentication. |
| `portal_transient_failure` | 503 | The official service failed transiently; bounded retry may occur. |
| `portal_permanent_failure` | 502 | The official service returned a non-retryable failure. |
| `archive_integrity_failed` | 500 | The stored artifact failed hash or manifest verification. |
| `dependency_unavailable` | 503 | PostgreSQL, Redis or another required local dependency is unavailable. |

The `type` URI is stable per code, for example `urn:alloggiati:error:outside_receipt_window`. The `request_id` is safe to show to an operator and safe to log.
