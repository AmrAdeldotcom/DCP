# DiGiPL AI Website Readiness Standard

Reusable release checklist for every DiGiPL website. This is an engineering baseline, not a promise that any crawler or marketplace will index, rank, or accept a site.

## Crawl permission
- Serve a valid UTF-8 robots.txt with the intended crawler policy.
- Explicitly declare publisher Content Signals: search, ai-input, and ai-train.
- Confirm important AI/search crawlers are not unintentionally blocked by robots rules, WAF, authentication, or bot challenges.
- Keep private account, admin, authentication and API mutation routes out of public indexing.

## Findability
- Publish an XML sitemap containing only canonical, indexable URLs.
- Include truthful lastmod values based on actual page changes; never refresh dates without content changes.
- Declare the sitemap in robots.txt.
- Return a real HTTP 404 for unknown public routes.
- Serve all public canonical URLs over HTTPS and avoid redirect chains.

## Readability
- Make the main content available in server-rendered HTML without requiring JavaScript.
- Give each indexable page a unique title, meta description, canonical URL and a single clear H1 hierarchy.
- Keep pages focused and within a reasonable token budget.
- Provide meaningful internal links and descriptive anchor text.

## Structured meaning
- Add valid JSON-LD matching visible page content.
- Use only applicable Schema.org types, such as Organization, WebSite, WebPage, SoftwareApplication, Product, Article or LocalBusiness.
- Include accurate publisher/organization identity, contact information and logo where verified.
- Add sameAs only for official profiles controlled by the publisher.
- Use multiple schema types only when each type truthfully describes the page.

## Commercial legibility
- Link About, Contact, Privacy and Terms pages from public navigation or footer.
- Publish machine-readable contact details where the publisher has verified them.
- If the site sells products/services, make prices, currency, availability and terms available in crawlable HTML without login or client-side rendering.
- Never invent pricing, legal identity, addresses, phone numbers or business claims to satisfy a validator.

## Agent-native content
- Publish a well-formed llms.txt with concise site identity, canonical URLs and developer resources.
- Offer a Markdown representation such as /llms.md or content negotiation with Accept: text/markdown.
- Advertise documentation and OpenAPI links with HTTP Link response headers.
- Keep OpenAPI schemas accurate and versioned.
- Publish an MCP Server Card only when its metadata truthfully describes the actual server. A discovery-only card with no remote transport is metadata, not a connectable MCP server. Do not advertise a disabled transport as active.

## Agent interaction
- Add WebMCP progressively where it provides useful, scoped tools. Use feature detection and preserve the normal human interface.
- Default public-page tools to read-only. Require authentication, tenant checks, confirmation and server-side authorization for private or consequential actions.
- Publish MCP Server Card metadata for an actually implemented MCP server; ensure the advertised endpoint, transport and authentication work. The current Server Card extension is experimental, so pin and validate against its current schema before marketplace submission.
- Validate MCP initialize, tools/list, tool calls, error handling, tenant isolation and revocation before marketplace submission.

## Release acceptance
- Test robots, sitemap, llms, Markdown negotiation, Link headers, JSON-LD parsing, canonical URLs and unknown-route 404s.
- Test with JavaScript disabled and with a crawler-like user agent.
- Verify no secrets, account pages, raw IPs or private API data are exposed.
- Re-run the same external AI-readiness audit after deployment and record before/after scores and evidence.

## Protocol references
- MCP Server Card extension: https://github.com/modelcontextprotocol/ext-server-card
- SEP-2127 Server Cards: https://github.com/modelcontextprotocol/modelcontextprotocol/blob/main/seps/2127-mcp-server-cards.md
