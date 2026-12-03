# DCP Local pairing PIN — local generation and active-invitation rotation

**Session:** DC17 / 2026-12-03  
**Status:** implementation and test suite PASS; production PIN publication smoke test PASS.

## Ownership and identity

The local DCP app is the authority for its pairing PIN. Cloud does not generate the PIN.

- The local app creates and persists the stable device UUID before Cloud registration.
- The local app derives the six-digit PIN from its protected local key and the stable device ID:
  HMAC-SHA256(device_id | 30-second-slot, deriveKey("device-pairing-pin-v1")).
- The PIN rotates at each 30-second slot boundary.
- Cloud receives the current PIN only over the authenticated device connection and stores a hash plus expiry in its pairing PIN cache. The raw PIN is not stored in the Cloud database/cache.
- The one-time DCP invitation code remains a separate Cloud-issued value. Pairing checks the stable owner device ID, the invitation code and the currently published local PIN.

## Failure found and fixed

The UI previously refreshed the locally generated PIN every 30 seconds, but Cloud only received a PIN during initial invitation creation. The displayed PIN therefore rotated while Cloud retained the previous slot's hash. A user could copy the new local PIN even though Cloud could not verify it.

The pairing-code creation path also ignored a failed PIN publication and could return a usable-looking invitation even though its PIN was not registered.

## New behavior

1. Creating an invitation publishes the current locally generated PIN first. If Cloud does not acknowledge registration, the operation fails closed and no invitation code is created.
2. After a successful invitation, the local app stores its expiry in local settings.
3. While that invitation remains active, every PIN refresh automatically publishes the current local 30-second slot to Cloud.
4. The local app stores the last successfully published slot and avoids duplicate Cloud calls within the same slot. The Cloud rate limit remains 120 registrations/hour; the normal active-invite cadence is one registration per 30-second slot.
5. When the invitation expires, the local active-invite state is cleared and the PIN returns to local-only mode.
6. The UI schedules refresh just after the exact PIN slot boundary rather than relying on a fixed 30-second timer. It distinguishes ready, local-only, sync-error and unavailable states.
7. The PIN cannot be copied for pairing unless an invitation is active and the current slot is confirmed synchronized with Cloud. Creating an invitation refreshes the header immediately.
8. Foreground, focus, page-show and online events refresh the current PIN. Failed Cloud sync uses bounded retry backoff.

## Production and automated verification

- Production unauthenticated POST to /api/v1/pairing-pin returned HTTP 401, confirming the route is present and protected.
- A real local DCP CloudService call using the local device credential returned cloud_registered=true, generated_by=dcp-local, and the expected stable device ID. The raw PIN was not printed. This was a temporary 30-second PIN registration only; no pairing invitation was created.
- platform/tests/run.php: PASS, exit 0. Includes local PIN derivation, invitation publication failure guard, active-invitation auto-sync, current-slot deduplication, next-slot publication and expiry cleanup.
- platform/tests/device-priority-ui-contract.php: PASS, 20/20. Includes local generation, active-invite sync state, slot-boundary refresh, copy gating and responsive UI.
- PHP lint: PASS for CloudService.php, cloud/index.php, run.php and device-priority-ui-contract.php.

## Operational behavior

Keep DCP Local running and online while an invitation is active. If the device is offline, its PIN remains locally generated but cannot be synchronized; the UI marks the invitation as sync-error and prevents copying an unverified PIN. Create a fresh invitation if the previous invitation expires.
