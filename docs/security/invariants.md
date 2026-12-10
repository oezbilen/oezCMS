# Security Invariants

Each entry below is written so that it can be shown false. "Uses OWASP guidance" cannot
be; "the Nth failed attempt within the window is refused" can.

The status column names either the test that holds an invariant or what it is waiting on.
A pending entry is a commitment rather than a wish: when the subsystem is built, the
invariant is built with it and the entry gets a test name. An entry is never removed
because it turned out to be inconvenient — it is satisfied, or it is changed with the
reason recorded.

Ids are numbered with gaps so a group can grow without renumbering the rest.

## Held today

| Id | Invariant | Held by |
|---|---|---|
| SEC-01 | A `DatabaseException` keeps the names of bound parameters, never their values: not as a property, and not among the call arguments that `Database` and the driver record in its trace or in that of the wrapped driver exception. | `DatabaseTest::testFailedQueryKeepsParameterValuesOutOfTheException`, `…testFailedProcedureCallKeepsParameterValuesOutOfTheException` |
| SEC-02 | A connection never executes more than one statement per call. | `MariaDbConnectionFactoryTest::testOptionsDisableMultiStatementExecution` |
| SEC-03 | Where a CA is configured the server certificate is verified, and that verification is not separately switchable. | `MariaDbConnectionFactoryTest::testAppliesTlsCertificateAuthority` |
| SEC-04 | Schema changes use a different database login from the runtime one. | `MariaDbConnectionFactoryTest::testUsesConfiguredMigrationCredentials`, [database-privileges.md](../deployment/database-privileges.md) |
| SEC-05 | Debug output cannot be enabled while the environment is production. | `KernelTest::testRejectsDebugInProduction` |
| SEC-06 | No identifier reaches SQL text without passing an allow-list. | `DatabaseTest::testCallProcedureRejectsInvalidProcedureName`, `…RejectsInvalidParameterName` |
| SEC-07 | The dependency set that is tested is the dependency set that ships. | `composer.lock` tracked, `composer validate --strict` in CI |
| SEC-08 | With separate migration credentials, the deploy log lives in a database the runtime account holds no privilege on. | `MariaDbConnectionFactoryTest::testRequiresAMigrationLogDatabaseWithSeparateMigrationCredentials`, `DbDeployIntegrationTest::testKeepsTheLogInTheConfiguredLogDatabase`, [database-privileges.md](../deployment/database-privileges.md) |
| SEC-09 | The integration tests drop objects only in databases named as test databases (lower case, ending in `_test` or `_test_log`) that `DB_NAME` and `DB_MIGRATION_LOG_DATABASE` do not name, and the wipe runs only on a connection that has that test database selected. | `TestDatabaseGuardTest`, `SchemaDeploymentTestCase::wipeDatabase`, [environment.md](../development/environment.md#tests) |
| SEC-50 | Every routine and view in the schema runs with its caller's rights (`SQL SECURITY INVOKER`), never with those of the account that created it. | `SqlSecurityIntegrationTest`, [ADR 0014](../adr/0014-run-routines-and-views-with-the-callers-rights.md) |
| SEC-51 | Every push, every pull request and a daily run audit `composer.lock`, and a locked version with a known security advisory fails that check. | `composer deps:audit` in `.github/workflows/dependency-audit.yml` |
| SEC-60 | A stored file's path is built from the SHA-256 of its content and nothing else; the database refuses a hash of any other shape. | `FileStoreTest::testCommitStoresTheFileUnderItsHash`, `…testPathOfRefusesAnythingButAHashInLowerCaseHex`, `MediaSchemaIntegrationTest::testRejectsAnUpperCaseHash`, `…testRejectsAHashOfTheWrongLength`, [ADR 0016](../adr/0016-store-media-files-under-their-content-hash.md) |
| SEC-63 | Stored bytes never change: an existing file is never written again, and a `media_files` row refuses every change. | `FileStoreTest::testNeverWritesAnExistingPathAgain`, `…testCommittingTheSameBytesAgainKeepsTheStoredFile`, `MediaSchemaIntegrationTest::testRefusesChangingAStoredFile`, [ADR 0016](../adr/0016-store-media-files-under-their-content-hash.md) |
| SEC-64 | A URL stored with a media entry's credits or with a media license uses the `http` or `https` scheme; the database refuses any other. | `MediaSchemaIntegrationTest::testRejectsAnEntryUrlThatIsNotHttp`, `…testRejectsALicenseUrlThatIsNotHttp`, [ADR 0020](../adr/0020-credit-media-entries-against-a-central-list-of-licenses.md) |
| SEC-65 | Media refuses a storage path that, after symbolic links are resolved, every user can write to, or that lies below a directory every user can write to without the sticky bit. | `StorageRootTest::testRefusesADirectoryEveryUserCanWriteTo`, `…testRefusesADirectoryBelowOneEveryUserCanWriteTo`, [ADR 0016](../adr/0016-store-media-files-under-their-content-hash.md) |

**SEC-01** used to say that an exception message never contains a parameter value. That
was not true: after a failed query the message ends with the server's error text, and
MariaDB quotes values in some of those (`Duplicate entry 'alice@example.com' for key …`).
Nor was it enough, since the exception kept every value for `getParameters()` and in the
call arguments of its trace. It now keeps names only and binds values one by one, so the
wrapped driver exception does not record them either. One case is left: a parameter name
with no placeholder fails while binding and records that value, which is a programming
error rather than a failure at run time.

Frames above `Database` belong to its callers and record their own arguments. A method that
receives a secret marks that parameter `#[SensitiveParameter]`, and production runs with
`zend.exception_ignore_args` on, as `php.ini-production` sets it. What messages can still
contain is why SEC-25 keeps them out of responses.

## Authentication — pending

| Id | Invariant | Waiting on |
|---|---|---|
| SEC-10 | Passwords are hashed with Argon2id using parameters pinned in this project, never with the language's defaults. | Auth |
| SEC-11 | A successful login re-hashes the password whenever the pinned parameters have changed since it was stored. | Auth |
| SEC-12 | Failed authentication attempts are counted per account and per source address, and refused past the configured threshold within the window. The count survives a process restart. | Auth |
| SEC-13 | The session identifier is replaced whenever the authenticated identity or its privilege level changes: login, completion of MFA, logout. | Sessions |
| SEC-14 | An unknown account and a wrong password are indistinguishable in both response and timing. | Auth |
| SEC-15 | MFA recovery codes are stored hashed and each is accepted at most once. | MFA |
| SEC-16 | A WebAuthn assertion whose sign counter went backwards is refused. | WebAuthn |

**SEC-10.** "Argon2id" alone is not a decision. PHP's defaults for memory, time and
threads change between versions, so a stored hash would silently reflect whichever
version created it. The parameters belong in this project's code, which is also what
makes SEC-11 meaningful.

**SEC-15.** Hashed, but not with Argon2id. Ten codes mean the check has to try all of
them, which would be ten deliberately expensive hashes per attempt. Argon2id buys
resistance against guessing weak, user-chosen secrets; a recovery code is 128 bits of
randomness, where a fast hash is the correct choice and the slow one is only a denial of
service against ourselves.

**SEC-16.** Two rules hide inside "handle the counter correctly". A counter of zero from
an authenticator that reports zero every time is not a regression and must be accepted —
several authenticators, including many platform ones, never implement the counter. A
counter that *decreases* is a signal that the credential may have been cloned, and that
assertion is refused rather than logged.

## HTTP — pending

| Id | Invariant | Waiting on |
|---|---|---|
| SEC-20 | Every state-changing request authenticated by a cookie carries a CSRF token that is verified. | HTTP |
| SEC-21 | Session cookies are set `Secure`, `HttpOnly` and `SameSite=Lax` or stricter. | HTTP |
| SEC-22 | The Content-Security-Policy contains neither `unsafe-inline` nor `unsafe-eval`. | HTTP |
| SEC-23 | Template output is escaped by default, and every `\|raw` carries a comment naming why that value is trusted. | Templating |
| SEC-24 | Uploaded files are stored outside the document root and delivered through the application. A stored path is never derived from a client-supplied name. | Media |
| SEC-25 | An error response never contains an exception message or a stack trace; both go to the log only. | HTTP |

**SEC-20** is scoped to cookie authentication on purpose. A request authenticated by a
bearer token needs no CSRF token — but only as long as that endpoint refuses cookie
authentication, because an endpoint accepting both is exactly as vulnerable as one
accepting only cookies.

**SEC-22** has a consequence that costs nothing now and a rewrite later: no inline
scripts, no inline styles, no `onclick` attributes in any template. Every script gets a
nonce or a hash. Deciding this after the templates exist means going back through all of
them.

**SEC-24** is the nearest of these. Phase 2 builds its storage half, made concrete by
SEC-60 and SEC-61; the delivery half follows with HTTP.

## Audit — pending

| Id | Invariant | Waiting on |
|---|---|---|
| SEC-30 | Every administrative action is recorded with actor, time, action and target. | Audit |
| SEC-31 | Audit rows are insert-only. No `UPDATE`, no `DELETE`. | Audit |

**SEC-31** is enforced by triggers rather than by convention, and it can be built before
anything writes to the table, because it is a property of the table and not of its
callers. The application account additionally receives no `UPDATE` or `DELETE` grant on
it, so the trigger is the second line rather than the only one.

## Plugins — pending

| Id | Invariant | Waiting on |
|---|---|---|
| SEC-40 | Plugin code is never loaded if the plugin directory, any file in it or any parent directory up to the project root is writable by the runtime process, or if it contains a symbolic link. | Plugin loader, [ADR 0013](../adr/0013-load-plugins-only-after-activation-and-verification.md) |
| SEC-41 | A plugin receives only the core services behind the capabilities it declared; asking for any other is refused. This limits the official API and is not a sandbox. | Plugin loader, [ADR 0013](../adr/0013-load-plugins-only-after-activation-and-verification.md) |
| SEC-42 | A plugin is loaded only while its directory matches the digest recorded at activation; only `plugin:upgrade` records a new one. | Plugin loader, [ADR 0013](../adr/0013-load-plugins-only-after-activation-and-verification.md) |
| SEC-43 | A plugin name matches `^[a-z][a-z0-9]{1,23}$`, equals its directory name and is not reserved, before it is used in a path, identifier or class name. | Plugin manifest, [ADR 0013](../adr/0013-load-plugins-only-after-activation-and-verification.md) |
| SEC-44 | A plugin is not enabled unless the running core and every plugin it depends on satisfy its declared constraints. | Plugin manager, [ADR 0013](../adr/0013-load-plugins-only-after-activation-and-verification.md) |
| SEC-45 | A plugin that is present but not enabled is never registered with an autoloader. | Plugin loader, [ADR 0013](../adr/0013-load-plugins-only-after-activation-and-verification.md) |
| SEC-46 | The activation registry is not writable by the runtime process and is only ever replaced atomically. | Plugin manager, [ADR 0013](../adr/0013-load-plugins-only-after-activation-and-verification.md) |
| SEC-47 | The deploy refuses a plugin file that creates, alters or drops an object outside the plugin's namespace, or contains `DEFINER`, `GRANT` or `REVOKE`. A guard against mistakes, not a security boundary. | Plugin deploy, [ADR 0013](../adr/0013-load-plugins-only-after-activation-and-verification.md) |
| SEC-48 | Once a plugin is recorded as disabled, none of its functions, procedures, views, triggers or events exist in the database. | Plugin manager, [ADR 0013](../adr/0013-load-plugins-only-after-activation-and-verification.md) |

## Media — pending

| Id | Invariant | Waiting on |
|---|---|---|
| SEC-61 | Media refuses a storage path that, after symbolic links are resolved, is the application directory, lies below it (`public/` included) or contains it. | The media module's wiring, which passes the project directory as the application directory; the check itself by `StorageRootTest`, [ADR 0016](../adr/0016-store-media-files-under-their-content-hash.md) |
| SEC-62 | A file is stored only if the type detected from its content is an active entry of `media_types` and its size is within that type's limit. Neither the file name nor a declared type is consulted. | Media library; the schema half by `MediaSchemaIntegrationTest::testRejectsAFileOfAnInactiveType`, `…testRejectsAFileAboveTheSizeLimitOfItsType`, [ADR 0017](../adr/0017-accept-media-types-by-content-from-an-allow-list.md) |

**SEC-62** names a format; it does not make a file harmless. A file that is valid in two
formats passes, which is why delivery in phase 6 sends the stored type with
`X-Content-Type-Options: nosniff` and never lets the browser guess.
