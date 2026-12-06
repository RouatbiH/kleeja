# Security Policy

## Supported versions

Security fixes are released for the latest 4.0 release only. Update from the
control panel, or download the newest package from the
[releases page](https://github.com/kleeja/kleeja/releases).

| Version | Supported |
| ------- | --------- |
| 4.0.x   | Yes       |
| 3.x     | No        |
| < 3.0   | No        |

If you still run 3.x, update to 4.0. The control panel's updater moves a 3.2.7
site to 4.0 and keeps your files and settings.

## Reporting a vulnerability

Please don't report security issues in public issues, pull requests, or on
Discord.

Report them privately through GitHub:

1. Open the [Security tab](https://github.com/kleeja/kleeja/security) of this
   repository.
2. Click **Report a vulnerability**.
3. Fill in the form. Only the maintainers can see your report.

Include as much of the following as you can:

- The Kleeja version, PHP version, and database (MySQL, MariaDB or SQLite).
- The affected page, file, or parameter.
- Steps to reproduce, or a proof of concept.
- What an attacker can do with it, and which permissions they need (visitor,
  registered user, or admin).

## What happens next

- We confirm that we received your report within 7 days.
- We investigate, and tell you whether we accept the issue.
- We fix accepted issues in a new release, and publish a security advisory
  after the release is out. We credit you in the advisory unless you ask us not
  to.

Please give us a reasonable time to release a fix before you disclose the issue
publicly.

## Scope

This policy covers the code in this repository: the core, the control panel,
the installer, and the `default` and `bootstrap` styles.

Plugins and other styles live in their own repositories. Report issues in them
to that repository. If the plugin or style is installed from the Kleeja store
and its repository has no way to report privately, report it here.

These are not vulnerabilities in Kleeja:

- Issues that need admin access to the control panel, unless they let an admin
  run code on the server or read files outside Kleeja's folders.
- A site that runs with `DEV_STAGE` on, or with the `install/` folder still in
  place.
- Missing security headers or settings that belong to the web server
  configuration.
