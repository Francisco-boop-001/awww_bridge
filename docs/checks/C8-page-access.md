# C8. Settings page access

**Source outcome.** Use the existing Mind Poisoning dashboard's direct loopback or web-authenticated access policy for the settings page.

- Clone Apache source. The listener on port 8081 has the default document root /var/www/html and the /var/www/ directory configuration grants access. The inspected site configuration does not authenticate all CHIM extension pages.
- The installed Mind Poisoning dashboard performs the access check itself at ext/mind_poisoning/dashboard.php lines 25–64 and returns 403 otherwise. Its local route requires a direct loopback client, a loopback Host and an absence of forwarded address headers. The other route requires web-server-authenticated REMOTE_USER. Match that policy in the bridge page before bootstrapping CHIM or handling a form.
- The new page will also verify a session CSRF token and include only the enabled and wording switches and the memory deletion button. Runtime page and database checks are pending Task 11.
