# DCP Remote MCP Readiness — DC17

**Checkpoint:** 2026-12-03
**Branch:** `dc17-ai-readiness-storage-20261203`
**Status:** Read-only Cloud connector implemented in a private deployment workspace; not yet production-enabled.

## Architecture boundary

DCP is a local-first device connectivity platform. DCP Cloud coordinates account identity, device presence, pairing metadata, resource discovery and authorization. DCP Local remains the execution authority and retains the owner's local permissions and approval policy.

The local DCP MCP host is already capable of exposing the local tool registry, including terminal and filesystem tools, through the local MCP runtime. Those tools are not automatically exposed to an external AI client.

The intended external-agent path is the encrypted External Agent Gateway. It uses owner approval, short-lived sessions, encrypted request/result payloads, device-side validation and local execution policy. The external Cloud connector must not bypass that gateway or treat a Cloud pairing as blanket permission to execute.

## Current remote connector milestone

The private Cloud deployment workspace contains an OAuth 2.1 authorization-code + PKCE implementation and a Streamable HTTP MCP endpoint. Its first tool surface is intentionally read-only:

- registered device inventory and presence
- pairing overview
- published resource discovery
- team membership
- owner resource-grant inventory

The private connector package has been updated to version 0.2.0 and uses OAuth dynamic client registration. It advertises read-only capabilities only. The package has not been connected to ChatGPT, and the Cloud implementation has not been deployed.

Local file access, process control, terminal execution and service management remain disabled in the external connector until the encrypted gateway and owner-approval flow pass a real-device end-to-end test.

## Device presence and pairing

DCP Local sends a lightweight authenticated heartbeat independently of the larger device snapshot. Cloud presence is a freshness signal, not proof of a live tunnel. The current status contract uses a 90-second recent-activity window.

The target DCP device generates its rotating 30-second pairing PIN locally from protected device state. Cloud stores only a short-lived verifier/hash and enforces single-use pairing. The Cloud snapshot remains a separate read-only account view.

## Operations and usage

Account-level monthly usage is aggregated across linked devices in tenant-local SQLite storage. Operation history is durable and request-id idempotent. The design avoids using the Hostinger MySQL hourly connection quota as a high-frequency rate-limit or cleanup counter.

## Verification completed in this checkpoint

- Cloud Portal PHP lint: 68 PHP files passed.
- Cloud contract suite: passed, including tenant isolation, mail/contact, AI visibility, usage aggregation, device heartbeat, MCP/OAuth contracts and admin consent revocation.
- OAuth service contract: PKCE S256, exact redirect/resource validation, single-use codes, hashed bearer storage, refresh rotation and token-family reuse detection passed.
- MCP HTTP harness: metadata discovery, DCR, initialize, tools/list, OAuth security metadata, unauthenticated tools/call challenge and Origin rejection passed.
- DCP Local full test suite: passed, including local MCP, terminal approval, External Agent Gateway encryption, device heartbeat, pairing PIN and usage contracts.

## Production and independence gates

1. Apply the reviewed Cloud database migrations only after a fresh full backup and Hostinger quota recovery.
2. Deploy the private Cloud OAuth/MCP implementation and verify it against the production database.
3. Connect the private ChatGPT connector from an eligible ChatGPT workspace and confirm the OAuth consent/revocation lifecycle.
4. Extend the encrypted External Agent Gateway only after target-device approval, encrypted payload delivery, signed result return and real-device tests pass.
5. Run the complete DCP Independence Test with Desktop Commander stopped.

Until all gates pass, Desktop Commander remains a recovery tool. Do not announce that DCP has replaced it or that ChatGPT can execute local commands through the Cloud connector.
