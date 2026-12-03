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

## Exact 26-check audit matrix

Use this matrix when reproducing the Hostinger-style 100-point audit. The point weights below total 100. Mark a check Not checked when it does not apply or the scanner cannot determine it; do not invent evidence to force a score.

| # | Category | Audit check | Weight | Acceptance evidence |
|---:|---|---|---:|---|
| 1 | Crawl permission | robots.txt is present and parseable | 4 | HTTP 200, UTF-8 plain text, valid user-agent and rule syntax |
| 2 | Crawl permission | AI crawlers are not blocked | 7 | Review rules for the intended AI crawlers; no accidental blanket disallow |
| 3 | Crawl permission | Not blocked by bot detection | 6 | Test crawler-like requests through WAF, CDN, hosting bot protection and rate limits |
| 4 | Crawl permission | Content Signals are declared | 3 | Publish the publisher's explicit search, AI-input and AI-training policy |
| 5 | Findability | Sitemap exists and lists URLs | 5 | XML sitemap contains canonical, indexable URLs only |
| 6 | Findability | Sitemap is declared in robots.txt | 3 | robots.txt contains the absolute sitemap URL |
| 7 | Findability | Sitemap carries recent lastmod dates | 3 | lastmod reflects actual content modification, not deployment or scan time |
| 8 | Findability | Missing pages return a real 404 | 3 | Random nonexistent path returns HTTP 404, not a soft-404 page with status 200 |
| 9 | Findability | Homepage resolves cleanly over HTTPS | 2 | Canonical HTTPS URL resolves without redirect loops or unnecessary chains |
| 10 | Readability | Content is readable without JavaScript | 8 | Main page meaning, headings and links are present in server-rendered HTML |
| 11 | Readability | Page fits a reasonable token budget | 3 | Focused page content; avoid duplicated navigation, hidden catalogs and excessive boilerplate |
| 12 | Readability | Title, meta description and canonical are present | 4 | Unique, accurate title/description and one canonical URL per indexable page |
| 13 | Readability | Page has a clear heading hierarchy | 3 | One descriptive H1 followed by logical H2/H3 sections |
| 14 | Structured meaning | JSON-LD structured data is present | 6 | Valid JSON-LD parses and matches the visible page |
| 15 | Structured meaning | Organization or LocalBusiness schema is complete | 4 | Use the applicable entity type; include only verified name, URL, logo, address and contact fields |
| 16 | Structured meaning | Entity is linked to external profiles via sameAs | 2 | sameAs contains only official profiles controlled by the publisher |
| 17 | Structured meaning | Structured data covers several schema types | 2 | Add applicable Organization, WebSite, WebPage, SoftwareApplication, Product, Article or LocalBusiness types without padding |
| 18 | Commercial legibility | About, contact and legal pages are linked | 4 | Public navigation/footer links to relevant About, Contact, Privacy and Terms pages |
| 19 | Commercial legibility | Contact details are machine-readable | 4 | Verified publisher email/telephone and applicable postal details in visible HTML and structured data |
| 20 | Commercial legibility | Prices are reachable without JavaScript or login | 4 | For paid products/services, expose accurate price, currency, billing interval and terms in crawlable HTML; otherwise mark Not checked |
| 21 | Agent-native content | llms.txt is served | 4 | Public /llms.txt returns a text response |
| 22 | Agent-native content | llms.txt is well-formed | 3 | Concise Markdown with site identity, canonical URLs, important pages and developer resources |
| 23 | Agent-native content | Markdown is served when an agent asks for it | 2 | Accept: text/markdown returns a Markdown representation with the correct content type |
| 24 | Agent-native content | Homepage advertises resources via Link headers | 1 | HTTP Link headers advertise canonical docs, llms and OpenAPI resources |
| 25 | Agent interaction | Site exposes WebMCP tools to in-browser agents | 6 | Feature-detected tools have descriptions, schemas, bounded scopes and safe read-only defaults |
| 26 | Agent interaction | MCP Server Card is published | 4 | Card validates against the current schema and describes a real endpoint, transport and authentication; a card without remotes is discovery metadata only |

### Audit recording template

For every website release, record:
- Date, canonical origin and scanner/version used.
- Overall score and all seven category scores.
- Each check as Passed, Partly passed, Failed or Not checked.
- Exact URL/header/schema evidence for every changed check.
- Before/after score after the production scan.

Do not treat the checklist as an SEO ranking guarantee. A passing technical audit does not guarantee indexing, citations, recommendations, agent access or marketplace approval.
