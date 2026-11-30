# Where PHP comes from

**Done 30 Nov 2026.** The droplet's PHP now comes from `packages.sury.org`, with an apt
pin limiting that source to PHP packages. The frozen `ppa:ondrej/php` is removed.

## Why it changed

The droplet's PHP originally came from Launchpad's `ppa:ondrej/php`. In late November
2026 its label changed to "PPA for PHP (deprecated)", and its description said it was
**frozen and no longer receives updates**. The same maintainer, Ondřej Surý, now
publishes the Ubuntu PHP packages at `packages.sury.org/php/`. Until the switch, PHP
security fixes had stopped reaching the server.

## What was chosen, and what was not

**Chosen: follow the maintainer to packages.sury.org.** It meant the same builder and the
same packages, with no version change and no settings touched.

**Not chosen: Ubuntu's own `php8.3`** (`8.3.6-0ubuntu0.24.04.x`). Canonical backports
security fixes into it, but it would have been a downgrade from 8.3.37 that dropped about
thirty upstream bug-fix releases, while the code is developed on 8.3.33. Revisit it if
you want no outside sources at all. The natural moment is the move to PHP 8.4, which gets
a full retest anyway.

## The pin, and why it matters

Unpinned, sury.org also offered its own `libpcre2-8-0`. That library is shared by nginx,
git, glib and SELinux, and apt would have taken sury's copy because its version is
higher. PHP only needs `>= 10.32`, and Ubuntu ships 10.42. So
`/etc/apt/preferences.d/sury-php-only` keeps everything except PHP on Ubuntu:

```
Package: *
Pin: origin packages.sury.org
Pin-Priority: 100

Package: php* libgd3 debsuryorg-*
Pin: origin packages.sury.org
Pin-Priority: 500
```

If you add a PHP extension whose package isn't named `php*` and that needs a library only
sury carries, apt will refuse to install it. Add that package name to the second
`Package:` line.

## What the server has now

| | |
|---|---|
| PHP | 8.3.37 (`-3+debsuryorg24.04.1+1`), CLI and FPM, same extensions as before |
| From sury.org | `php-common`, `libgd3`, `php8.3-` `bcmath cli common curl fpm gd intl mbstring mysql opcache readline xml zip`, and the two `debsuryorg-*` setup packages |
| Apt source | `/etc/apt/sources.list.d/php.sources`, written by `debsuryorg-repository-php` |
| Custom settings | `/etc/php/8.3/fpm/php.ini`: `max_execution_time 120`, `memory_limit 256M`, `post_max_size 40M`, `upload_max_filesize 32M`, all kept through the switch |
| Before-switch backup | `/root/php-apt-before-sury-2026-11-30.tgz` (`/etc/php` and the apt sources) |

`php-common`'s version reads `2:108~exp1`. It is a small helper package (session cleanup,
config directories), and it is the only build sury publishes for Noble.

## How it was done

These steps ran as root and are kept for reference, for example to repeat on another server.

```bash
tar czf /root/php-apt-before-sury-$(date +%F).tgz /etc/php /etc/apt/sources.list.d
apt-get update --allow-releaseinfo-change-label
apt-get install -y debsuryorg-repository-php
add-apt-repository -y --remove ppa:ondrej/php
# write /etc/apt/preferences.d/sury-php-only (above), then:
apt-get update
apt-get -s upgrade            # check: only php*, php-common, libgd3
DEBIAN_FRONTEND=noninteractive apt-get upgrade -y -o Dpkg::Options::=--force-confold
systemctl restart php8.3-fpm
```

A new droplet gets the same setup from `deploy/provision.sh`. It uses sury's own
README method, a keyring `.deb` plus `/etc/apt/sources.list.d/php.list`, and the same pin.
