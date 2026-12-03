# DCP Cloud Official Portal

This is the canonical source tree for the DCP Official Platform website deployed at https://dcp.digipl.com/.

## Architecture

- PHP 8+ application with server-rendered public pages and authenticated account portal.
- MySQL is the shared identity and connection-control plane.
- Each account has one private SQLite file under the project data directory; runtime cache, monthly usage snapshots and operation history share that file.
- Device execution and final authorization remain on DCP Local.
- The public map is rendered locally from the DCP logo and static world geometry. Only explicitly consented, coarse target-device locations are eligible for device pins.
- The public AI discovery surface includes robots.txt Content Signals, sitemap.xml, llms.txt, llms.md, OpenAPI, JSON-LD, WebMCP read-only tools and discovery-only MCP Server Card metadata.

## Secrets and runtime data

Never commit environment secrets, account SQLite files, runtime caches, logs, backups or legacy-private archives. The project data directory is denied by web-server rules. Production secrets are provisioned separately on the Hostinger account.

## Tests

Run the Cloud portal contract suite with bash tests/run-contracts.sh. It covers file rate limiting, account SQLite isolation and aggregation, shared PDO reuse, AI discovery metadata and front-controller performance contracts, then runs PHP and JavaScript syntax checks.

## Deployment

The deployment harness and backup/restore scripts are maintained in the local DCP-Cloud-Official operations workspace. The local workspace path is a symlink to this tracked directory so the deploy harness and GitHub source use the same files.

See the adjacent platform docs for the deployment record and reusable AI website readiness checklist.
