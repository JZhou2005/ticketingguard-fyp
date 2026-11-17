# Identity-aware security evaluation

Run load experiments against a local MySQL copy of this FYP, not the Railway
production site. Keep the test database separate from any demonstration data.
The existing `railway-login-check.js` is only a low-volume smoke check; one
virtual user and a few requests do not prove flood resistance.

## What to compare

Use the same local dataset and workload twice: once on the previous IP-only
version as a baseline, then on this identity-aware version. Do not turn off
security controls on a public deployment. Record the application commit,
settings, MySQL version, virtual users, request rate, and test duration.

| Scenario | Expected observation | Evidence to capture |
| --- | --- | --- |
| One browser repeatedly fails login | Device is blocked for one hour; other browsers on the same IP can log in | HTTP 429 and `Retry-After`, device block detail, successful innocent login |
| Several abusive browsers share one IP | IP escalation is short; an earlier trusted browser still works | Block rule and expiry, devices/accounts table, successful trusted request |
| Authenticated checkout burst | Requests are throttled; no 5xx responses | HTTP 429 count, p95 latency, admin audit events |
| Two buyers compete for one remaining ticket | Exactly one completed order and no negative stock | Order rows, ticket count, final item/category stock |
| Administrator reviews a false positive | Note is mandatory and action is attributable | Audit event with admin, timestamp, reason; restored access |

For each run, record total requests, successful responses, 429 responses,
unexpected 403/5xx responses, p95 latency, and any legitimate requests denied.
False-positive rate is *legitimate requests denied / legitimate requests sent*;
do not count a deliberately abusive request as a false positive. Count admin
reversals separately and explain each one.

Use two distinct k6 cookie jars/virtual users to model attacker and innocent
browser on one local IP. Test checkout with authenticated, preloaded carts and
demo-only payment. A 302 is not proof of a completed purchase: inspect the
redirect destination and database outcome. For the one-ticket race, use a real
MySQL database and simultaneous requests from two accounts; SQLite unit tests
do not prove MySQL row-lock behavior.

Before any run, remove old test blocks in the disposable database or wait for
their expiry. Otherwise the first request can already return 429 and the run
will measure a previous block, not the new scenario. Do not use real passwords
in a script or exported summary.

## Presentation limits

The module reduces application-layer abuse from a limited number of sources;
it cannot stop large network-level DDoS. Clearing cookies can replace a device
ID, which is why coordinated abuse can still trigger the IP layer. Browser/OS
labels are coarse and device cookies identify a browser installation, not a
person or physical device. An admin hint is supporting evidence, not an
automatic verdict.
