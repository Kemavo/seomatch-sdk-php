# Security policy

## Supported versions

Security fixes go into the latest release of the SeoMatch SDK for PHP and into the `main` branch.

## Reporting a vulnerability

Please do not open a public issue for a security problem.

Report it privately through GitHub: open the repository's **Security** tab and choose
**Report a vulnerability** (GitHub private vulnerability reporting). Include:

- the SDK version or commit,
- what an attacker can do and under which conditions,
- the steps or a request that reproduces it.

We will acknowledge the report, keep you informed while we work on a fix, and credit you in the release notes
unless you prefer otherwise.

## Scope

In scope: the code in this repository, such as the API key check, request parsing and size limits, the image
type check and the examples.

The SeoMatch service itself is out of scope here, but you can still use the same form: we will pass the report on.

## Notes for integrators

- Keep the API key secret. Anyone with the key can create and change articles through your endpoint. Rotate it
  by accepting both keys for a while (`apiKey: [$newKey, $oldKey]`) and then removing the old one.
- Serve the endpoint over HTTPS only; SeoMatch refuses other addresses.
- Article HTML comes from your SeoMatch account and is passed to your handler as it arrives. Sanitise it before
  output if your site needs to.
- Never enable `debug` in production: it adds exception messages to 500 responses.
