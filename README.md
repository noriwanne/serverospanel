# Community Panel

An unofficial fork of the [ServerOS panel](https://github.com/serveroshq/panel), for managing Linux servers you already own. It uses the upstream open-source [serverosd](https://github.com/serveroshq/daemon) to connect machines. The fork isn't affiliated with ServerOS Cloud Ltd and does not include its commercial `panel-ee` package.

## Install on your server

Use a Linux server with ports 80, 443 and 8443 open. If you have a domain for the panel, point its A record at the server first.

```sh
curl -fsSL https://github.com/noriwanne/serverospanel/releases/latest/download/install.sh | sudo bash
```

This downloads the installer from the latest stable [release of this fork](https://github.com/noriwanne/serverospanel/releases) and installs its matching image from `ghcr.io/noriwanne/community-panel`. To review it first, download and read `install.sh` from that release. The published installer needs a stable release and a public package before the command works.

The host command is still called `serveros-panel` for compatibility. The installer asks for a domain and email, installs Docker if needed, and prints a setup code. Open the panel and enter that code to create your account. To pass values in one command, append `-s -- --domain=panel.example.com --email=you@example.com` after `sudo bash`. Without a domain, the installer uses a name based on the server's IP. Use `serveros-panel setup-code` to see the code again.

Connect machines under **Machines → Connect machine**. For a build from source, backup steps or a tunnel setup, see [Self-hosting](docs/self-hosting.md).

## Public status page

In a self-hosted workspace, open **Settings → Status page**. Choose which public machine status pages to include, set a title and address, and publish. The combined page shows each selected machine's publicly visible services, uptime and incidents. Turning off or unpublishing a source removes it from the combined page. Nothing from a private page is published.

The built-in address works without extra DNS. On a direct install, you can also add a dedicated subdomain under **Custom domain**. Create the CNAME and ownership TXT records shown there, then choose **Check DNS**. Keep the CNAME DNS-only during setup. The bundled HTTPS server can issue a certificate after verification. Use the built-in address if the panel is behind Cloudflare Tunnel.

## Updates

The panel checks this fork's [releases](https://github.com/noriwanne/serverospanel/releases), not upstream releases. In **Settings → General**, select **Update** to let the server back up and install the new image. On the host, `sudo serveros-panel upgrade` does the same.

For unattended updates on a Linux host with cron, add `--auto-update` to the install command, or put `SERVEROS_AUTO_UPDATE=true` in `/opt/serveros/.env` and run `sudo serveros-panel schedule`. An upgrade briefly restarts the panel; leave this off if you want to choose when that happens.

## Maintaining the fork

Keep `main` as the branch you release. To bring in upstream changes without replacing this fork's work:

```sh
# Once per clone:
git remote add upstream https://github.com/serveroshq/panel.git

git fetch origin
git fetch upstream main
git switch -c sync/upstream-YYYY-MM-DD origin/main
git merge upstream/main
# If needed, resolve conflicts and commit the merge. Then run the checks below.
git push -u origin sync/upstream-YYYY-MM-DD
```

Open a PR **in this fork**, from the sync branch into `main`. Review install and release workflow changes before merging. The PR and merge don't publish anything. If your clone already has an `upstream` remote, skip the first command.

When ready to ship:

1. Enable GitHub Actions on this fork if they're disabled. Make sure CI on `main` is green.
2. On the fork's **Actions → Publish fork release**, select `main` and enter an unused, increasing stable version, such as `1.0.0`.
3. The workflow builds the community image for Linux AMD64 and ARM64, pushes it and publishes a release with its matching `install.sh`. No enterprise package credential is needed.
4. On the first run, make the [GHCR package](https://github.com/users/noriwanne/packages/container/package/community-panel) public in its package settings so servers can pull it without logging in. If the package already exists, grant this repository Actions access under the package settings. Check the release and test on a spare server before enabling unattended updates on anything important.

## Development

Use PHP 8.4, Composer, Node 22 and npm. SQLite works out of the box.

```sh
composer setup
composer dev
php artisan test --compact
composer lint:check
composer types:check
npm run types:check
```

For the local dashboard, set `APP_URL=http://serveros.localhost:8000`, `APP_DOMAIN=serveros.localhost` and `SESSION_DOMAIN=.serveros.localhost`. See [the development guide](.github/CONTRIBUTING.md) and [Docker dev setup](docker/dev/README.md).

## License

[GNU Affero General Public License v3.0](LICENSE). Original panel copyright © 2026 ServerOS Cloud Ltd. See upstream's [licensing notes](.github/LICENSING.md) and [trademark policy](.github/TRADEMARKS.md).
