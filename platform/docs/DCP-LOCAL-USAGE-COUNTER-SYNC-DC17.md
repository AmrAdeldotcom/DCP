# DCP DC17 — Local Operations Counter Synchronization

**Status:** Local implementation and mock-provider runtime verification pass. Production Cloud reconciliation and real-device acceptance remain pending.

## Data ownership

DCP Local remains the source of truth for its monthly DCP Operations request count. The local application reads the current month from the local api_usage_monthly table. Cloud stores an account/device monthly snapshot for dashboard aggregation; it does not replace the local counter.

## Synchronization flow

1. The local usage endpoint reads the current month and request_count for the dcp-local service.
2. The endpoint returns the local count to the DCP UI and calls CloudService::syncUsageSnapshot when an account is linked.
3. The UI refreshes the snapshot at startup, after Cloud linking, and every ten visible minutes.
4. The usage endpoint excludes its own request from the counted total to avoid a self-counting loop.
5. CloudService sends POST /api/v1/devices/usage only when the month changes or the local count increases.
6. Unchanged or lower counts are skipped. A changed count is throttled for ten minutes after a successful sync.
7. Cloud stores the device/month snapshot idempotently and the account dashboard aggregates the registered devices' monthly totals.

## Runtime and contract verification

The local mock-provider test verifies:
- First linked monthly snapshot is sent.
- Repeating the same count returns unchanged without another Cloud write.
- An increased count inside the ten-minute window returns throttled.
- The increased count is sent after the throttle window elapses.

The usage-counter contract verifies the local API route, CloudService endpoint, UI startup/link/ten-minute refresh, and self-count exclusion. The Cloud contract suite verifies the authenticated device usage route and account-level aggregation behavior.

## Remaining acceptance

- Confirm the local counter increments during real DCP operations on the installed Mac.
- Confirm the same month/count reaches production Cloud after the quota and backup gates are cleared.
- Compare device totals with the account aggregate after a second physical device is paired.
- Reconcile any legacy historical counters without double-counting.

Do not manually reset local counters or treat the Cloud aggregate as the device's local source of truth.
