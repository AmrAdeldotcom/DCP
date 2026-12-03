# DCP Platform Guide

## What DCP does
DCP connects a user's own computers. Cloud coordinates identity, device discovery, pairing, permission grants, presence and short-lived connection signaling. The target device remains responsible for execution and final authorization.

## Device pairing
1. Sign in to the same DCP account on the devices.
2. Generate an invitation from the owner device.
3. The target device generates its own short-lived PIN.
4. The requester submits the invitation and target-published PIN.
5. The owner reviews and approves the requested permission scopes.

A PIN proves the target's current pairing intent; it does not grant permissions by itself.

## Storage and privacy
MySQL stores account identity and control-plane records. Each account has a separate private SQLite database for operational usage snapshots and account operation history. The cloud does not store command payloads, local files or terminal output as part of the usage counter.

Public map visibility is off by default. If enabled by the device owner, only coarse rounded location data is shown. Raw IP addresses and device identifiers are not public.

## Developer documentation
- [OpenAPI 3.1 reference](https://dcp.digipl.com/assets/openapi.yaml)
- [Security model](https://dcp.digipl.com/security)
- [Developer page](https://dcp.digipl.com/developers)
- [Source repository](https://github.com/AmrAdeldotcom/DCP)

## Support
Contact [DiGiPL support](https://digipl.com/en/contact/) or email support@digipl.com.
