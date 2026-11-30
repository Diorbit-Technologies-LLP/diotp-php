# Security policy

## Reporting a vulnerability

Please report security issues by email to **otp-support@diorbit.com**.

Do not open a public GitHub issue, pull request or discussion for a vulnerability. Include the
version you use, what you found, and the steps to reproduce it. We will acknowledge your report,
keep you updated while we fix it, and credit you in the release notes if you wish.

## Supported versions

| Version | Supported |
|---------|-----------|
| 1.x     | Yes       |

## Handling API keys

Keep your DiOTP API key on your server, in an environment variable such as `DIOTP_API_KEY`. Never
ship it in a mobile app or browser code. The SDK never prints the key: `var_dump()`, `print_r()` and
string conversion show it masked as `dio_...` followed by its last four characters. If a key leaks,
revoke it in the dashboard and create a new one.
