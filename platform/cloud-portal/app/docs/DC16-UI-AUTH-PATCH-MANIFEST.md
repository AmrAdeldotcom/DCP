# DCP DC16 — Prepared UI and Authentication Patch Manifest

Date: 2026-12-03
Status: locally prepared and tested; NOT deployed
Target: https://dcp.digipl.com

## Why this patch exists

The read-only production hash comparison showed that the live snapshot/public staging is behind the reviewed workspace revision:

- The live theme CSS points to a non-existent `assets/static/fonts/cairo` location. The prepared CSS points to the existing `assets/fonts/cairo` directory.
- The live landing CSS is missing the latest DC16 hero kicker, map legend, feature-grid and local-first boundary refinements.
- The live homepage template is behind the workspace version containing the completed marketing sections and ocean/map labels.
- Cache-busting query versions are added to the public, dashboard and authentication layouts.
- Unexpected login/registration exceptions were previously rendered directly to the user. The prepared patch keeps validation/domain messages visible but logs unexpected failures by exception class only and displays a generic response.

## Public asset files

| File | SHA-256 |
|---|---|
| `assets/js/world-map.js` | `91ecbe137836f5d04647f73d71f2727db33b243516c9f32486bedf8882fef6ed` |
| `assets/css/cloud.css` | `dfe95143e42ccfddbb75017e5e83588dbf2d92d063fd1191595557f0f04a1349` |
| `assets/css/digipl-theme.css` | `c719428d4702b93aff074a9048490fe36b6e28e3c55d76d571e44717bc78b10f` |

The font files already exist in the production public root at `assets/fonts/cairo/`; this patch does not upload or replace font binaries.

## Private application files

| File | SHA-256 |
|---|---|
| `app/views/public/home.php` | `0616a3f3a6e31d7907a0931bd3a5464789a2b9e4208f0cee7a386f45522e13b7` |
| `app/views/layouts/public.php` | `30929235872c03332537338c3f7853422f8251c3b50ab3cb01cfad68113ea9f8` |
| `app/views/layouts/main.php` | `ea141592bb42f110ca691a3dcb81aa471b240a4f1cd25c3d9d4c7a011c25896e` |
| `app/views/layouts/auth.php` | `cbbd82f5395bb4775754f011e78a1299bb1b16a1d2d54f7282b3845c2d7dd0e6` |
| `app/app/Http/Controllers/AuthController.php` | `10243e9f934016422d6b63f192b0974d0f2cb9b295c26362a356aad7e88cb5f8` |
| `app/app/Application/Services/AuthService.php` | `31154ea739c336c07ae99c5fd865d55a967251311b8ce78c08bed73b63649837` |

## Added static contract tests

| Test | SHA-256 |
|---|---|
| `app/tests/test-auth-error-handling.php` | `ff50f7d235febc830a12d0a4d069ccfb550aad7451432ca9b8de62bc999b0000` |
| `app/tests/test-public-asset-contract.php` | `eb7a5d9cf7f3097d6fb3b9059b9fedbb529144b9f2944bdb1953990399722e25` |

## Verification evidence

- All private workspace PHP files linted without syntax errors before the new tests were added; changed controllers/services and both new tests lint clean afterward.
- Authentication error-handling assertions: 5/5 PASS.
- Public asset/map/privacy assertions: 7/7 PASS.
- PIN/session-retention assertions: 6/6 PASS.
- `node --check assets/js/world-map.js`: PASS.
- No database migrations, DB writes, secrets, device records or production files were changed by preparing this patch.

## Deployment gate

Before deploying, create a fresh private code + database backup if Hostinger's MySQL connection quota has recovered. Then upload only the listed files, verify SHA-256 after transfer, and smoke-test the homepage, login/register redirects, dashboard auth redirects, existing device heartbeat, map endpoint and private-path blocking. If the database quota remains exhausted, do not run repeated probes or claim production verification; keep the patch staged and wait for Hostinger quota recovery/support.


## Additional DB-connection and browser-poll patch

The current public front controller bootstraps a PDO connection for usage logging and then includes the legacy API, whose `db()` factory opened a second PDO connection for the same HTTP request. The staged patch passes the bootstrap PDO through `$GLOBALS['DCP_SHARED_PDO']`; the legacy factory reuses it and retains its own fallback for standalone use. This preserves the existing API contract while reducing duplicate MySQL connection creation per API request.

The browser gateway also polled its session and results every four seconds, including in hidden tabs. The staged portal now polls every 30 seconds only while visible. This reduces shared-hosting DB request pressure without changing permissions, cryptography, payload format or the 24-hour/1-hour session policy.

| File | SHA-256 |
|---|---|
| `index.php` | `f647ed335215d6d4627457cd4053637fa9fee35c3c559481e83b8175d7f26787` |
| `app/public/index.php` | `f647ed335215d6d4627457cd4053637fa9fee35c3c559481e83b8175d7f26787` |
| `legacy/index.php` | `34e6f3341903c9a4ec3419fc0c95a9a4ba23dc9d277f53ef3aec29cf39c3fe40` |
| `legacy/external-agent-portal.php` | `eb97d42fa477f07de319452f17a95fc684ae5b2c312fa9a0cff8cc8d19dc92a1` |
| `app/tests/test-single-db-connection-contract.php` | `be8368facb2506baba2018af952cbf02b3734659dea58c91e7ddcc1935d8eda3` |

Additional verification: shared PDO contract 3/3 PASS; all three private legacy PHP files linted before patch; the modified legacy index and portal lint clean after patch. The files are staged outside the public document root and their remote hashes match exactly.


## Owner-approved pairing invitation lifetime correction

A direct source comparison found the production private legacy API still created one-time pairing codes with a 10-minute expiry, contradicting the owner-approved DCP Remote Connection & PIN Policy and the current DCP Local UI wording (24 hours). The local regression test correctly failed once the live private legacy source was restored into the canonical workspace.

Corrected `legacy/index.php` to:
- Pairing invitation code: 24 hours (`expires_in: 86400`).
- Pairing approval request: remains separately bounded to 10 minutes.
- Rotating target PIN: remains 30 seconds.
- Standard signaling connection request: remains 90 seconds.
- Explicit terminal connection request: remains 1 hour.
- External-agent session: remains 24-hour retention with 1-hour genuine-idle reauthentication.

The corrected legacy file was re-uploaded to private Hostinger staging and server-side PHP lint passed.

Updated SHA-256 for `legacy/index.php`: `afa60e9121aa2615d658ae004537a8ae4e5a9d9aa090899ed9e4bffd76d75fb2`.

PIN/session-retention assertions now pass 6/6, including the 24-hour unused invitation and separate 10-minute pairing request expiry.
