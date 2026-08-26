# grocy-railway

[Grocy](https://grocy.info) — "ERP beyond your fridge" — packaged for
[Railway](https://railway.com).

This image is `lscr.io/linuxserver/grocy:latest` plus the boot-time work Railway needs.
Nothing about Grocy itself is forked: the base image keeps tracking upstream releases, so
`latest` here stays current.

## What this image adds

| Gap in the stock image | What happens here |
|---|---|
| Grocy seeds the login `admin` / `admin` and waits for a human to change it | An s6 init step runs Grocy's own migration runner at boot with `GROCY_HTTP_USER`/`GROCY_HTTP_PASSWORD` defined from your variables, so the default password never exists. A hash of the pair is stamped on the volume, so a password you later change in Grocy's UI is not reverted by the next deploy. |
| nginx listens on a fixed port 80 | The server block is generated from `site.conf.template` on every boot with `$PORT` substituted. |
| `worker_processes` is written once from `nproc` — 48 on a Railway host, against an 8-core quota | Rewritten on every boot from `GROCY_NGINX_WORKER_PROCESSES` (default 2). |
| Every route worth probing needs a session | `/healthz` opens Grocy's SQLite database and reads through the migrated schema, anonymously. |
| Access logs record Railway's edge as the client | The leftmost `X-Forwarded-For` entry is used, which Railway's edge overwrites and so can be trusted without a proxy trust list. |
| The session cookie carries no `HttpOnly`, `Secure` or `SameSite`, in an app with no CSRF tokens | A guarded build-time patch adds all three. |
| No backups of the single SQLite file that is the whole install | A nightly cron job writes a consistent `VACUUM INTO` copy to `/config/backups`, keeping `GROCY_BACKUP_KEEP` (default 7). |

## Variables

Everything has a working default; nothing is required.

| Variable | Default | Purpose |
|---|---|---|
| `GROCY_ADMIN_USERNAME` | `admin` | Username of the first user. |
| `GROCY_ADMIN_PASSWORD` | generated | Password for that user. If unset, a strong one is generated and written to `/config/initial-admin-password.txt` on the volume — the login `admin`/`admin` is never created. |
| `PORT` | `80` | Port nginx listens on. |
| `TZ` | `Etc/UTC` | Container and PHP timezone. |
| `GROCY_CURRENCY` | `USD` | ISO 4217 code used to format money. |
| `GROCY_DEFAULT_LOCALE` | `en` | Fallback language. |
| `GROCY_ENERGY_UNIT` | `kcal` | Unit for energy values. |
| `GROCY_ENTRY_PAGE` | `stock` | Page Grocy opens on. |
| `GROCY_NGINX_WORKER_PROCESSES` | `2` | nginx worker count. |
| `GROCY_BACKUP_KEEP` | `7` | Nightly backups retained in `/config/backups`. |

Any other `GROCY_<SETTING>` from Grocy's [`config-dist.php`](https://github.com/grocy/grocy/blob/master/config-dist.php)
also works — Grocy reads every setting from an environment variable of that name. Do not
set `GROCY_MODE` to anything but `production`: the other modes disable authentication.

## Layout

```
Dockerfile
railway.json                       health check, replica count, restart policy
root/app/railway/bootstrap.php     schema migration + first admin, run as the app user
root/app/railway/backup.php        nightly VACUUM INTO with retention
root/app/railway/site.conf.template  nginx server block, __PORT__ substituted at boot
root/app/www/public/healthz.php    anonymous dependency-checking probe
root/etc/nginx/http.d/00-railway.conf  real-client-IP map and log format
root/etc/crontabs/abc              backup schedule
root/etc/s6-overlay/...            init-railway, ordered after config, before services
```

## Notes

- The volume must be mounted at `/config`; Grocy's data directory is a symlink into it.
- One replica only. Grocy is SQLite-only and a Railway volume is 1:1 with a service.
- `/config/nginx/site-confs/default.conf` and `/config/nginx/worker_processes.conf` are
  rewritten from the image on every boot. Edit the template in this repo, not the volume.
