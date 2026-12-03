# DCP Engineering Issue Log — Session 055 (2026-12-04)

This file is append-only session evidence for problems discovered or deliberately left open. It is not a substitute for the canonical MemoryVault handoff.

## DCP-ISSUE-055-001 — Whole-worktree whitespace check warning

- **Observed:** `git diff --check` reports an extra blank line at `platform/cloud/.env.example:16`.
- **Scope:** This file was already dirty before Session 055 and is unrelated to the Trial SQLite slice.
- **Action:** Did not edit or stage it. Scoped `git diff --check` over the five Trial SQLite files passed.
- **Status:** Open; inspect and fix in the owning platform/configuration task, not as collateral in this commit.

## DCP-ISSUE-055-002 — Trial SQLite exists, but account promotion is not end-to-end

- **Observed:** Trial SQLite persistence, configured-cap enforcement, snapshot export, and idempotent account SQLite import are implemented and contract-tested.
- **Missing:** Anonymous identity issuance, provisioning route, MySQL trial-device identity/ownership association, and signup-time transfer of `devices.user_id`.
- **Risk:** Importing the snapshot alone does not transfer the canonical device identity or prove that the new account owns the device.
- **Action:** Inspect the live schema and local-owned registration flow; implement an explicit retry-safe promotion state machine spanning account SQLite import and MySQL device ownership transfer. Preserve source trial DB until verification.
- **Status:** Open; production trial provisioning remains disabled.

## DCP-ISSUE-055-003 — Trial device cap is intentionally unset

- **Observed:** The owner has not supplied a numeric trial device limit.
- **Action:** Store requires a positive cap as a constructor argument; no numeric default was invented. Configuration binding and production enablement remain pending.
- **Status:** Awaiting product value; do not guess.

## DCP-ISSUE-055-004 — Fresh production rollback backup unavailable

- **Observed:** Session 054's fresh backup attempt failed because mysqldump received no password. The incomplete backup directory was removed. The older verified rollback set predates migrations 004/005.
- **Action:** No further production schema changes or deployment. Obtain a fresh verified project+database backup through secure credential handling first.
- **Status:** Open; deployment gate.

## DCP-ISSUE-055-005 — Custom ChatGPT MCP plan gate is separate from marketplace publication

- **Observed:** Current OpenAI Help Center says custom remote MCP/full MCP is available to Business and Enterprise/Edu; Pro custom MCP is read/fetch only; Go is not listed as eligible.
- **Implication:** Making an app private or skipping public marketplace listing does not bypass the account-plan feature gate. The separate ChatGPT Desktop local-plugin path has distinct eligibility that is not established for Go.
- **Source:** https://help.openai.com/en/articles/12584461-connecting-custom-mcp-servers-in-chatgpt
- **Status:** Documented; test supported clients independently. Keep DCP's MCP/OAuth interface portable.
