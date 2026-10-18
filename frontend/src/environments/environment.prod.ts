export const environment = {
  production: true,
  // Same-origin API by default (e.g. app.indawo.com/api/v1 proxied to the CodeIgniter backend).
  apiUrl: '/api/v1',
  // Hosts that serve the platform itself (e.g. 'app.indawo.com'); any other host is looked up as an
  // organisation's custom domain. Leave empty to look up every host once per visit.
  platformHosts: [] as string[],
};
