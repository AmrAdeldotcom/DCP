(() => {
  'use strict';
  const context = document.modelContext || (typeof navigator !== 'undefined' ? navigator.modelContext : null);
  if (!context || typeof context.registerTool !== 'function') return;
  const tools = [
    {
      name: 'dcp_get_platform_overview',
      description: 'Get public information about DCP Cloud, its trust boundaries, and current integration status.',
      inputSchema: { type: 'object', properties: {}, additionalProperties: false },
      annotations: { readOnlyHint: true, consequentialHint: false },
      execute: async () => ({
        product: 'DCP — Device Connectivity Platform',
        cloudRole: 'Identity, device discovery, pairing, consent, presence and short-lived signaling',
        targetRole: 'Execution and final authorization remain on the target device',
        storage: 'MySQL identity/control plane plus private per-account SQLite operational stores',
        mcpTransport: 'Not enabled in this release',
        documentation: new URL('/docs', location.origin).href
      })
    },
    {
      name: 'dcp_get_public_documentation',
      description: 'Retrieve the public Markdown documentation for DCP Cloud.',
      inputSchema: { type: 'object', properties: {}, additionalProperties: false },
      annotations: { readOnlyHint: true, consequentialHint: false },
      execute: async ({}, { signal } = {}) => {
        const response = await fetch('/docs.md', { headers: { Accept: 'text/markdown' }, credentials: 'omit', signal });
        if (!response.ok) return { error: 'documentation_unavailable', status: response.status };
        return { contentType: response.headers.get('content-type'), markdown: await response.text() };
      }
    },
    {
      name: 'dcp_get_openapi_contract',
      description: 'Retrieve the public OpenAPI contract describing DCP device-to-cloud endpoints.',
      inputSchema: { type: 'object', properties: {}, additionalProperties: false },
      annotations: { readOnlyHint: true, consequentialHint: false },
      execute: async ({}, { signal } = {}) => {
        const response = await fetch('/assets/openapi.yaml', { credentials: 'omit', signal });
        if (!response.ok) return { error: 'openapi_unavailable', status: response.status };
        return { openapi: await response.text() };
      }
    }
  ];
  const registration = Promise.all(tools.map(tool => Promise.resolve(context.registerTool(tool)).catch(error => {
    console.warn('[DCP WebMCP] tool registration failed:', tool.name, error);
    return null;
  })));
  if (typeof context.waitForToolsUntil === 'function') context.waitForToolsUntil(registration);
})();
