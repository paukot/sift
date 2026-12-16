# Deploying Sift to a laptop

Sift runs on a second Linux laptop with Docker Compose. You deploy it from your development machine with one command, and reach it over your [Tailscale](https://tailscale.com) network.

```
development machine                     laptop
  ./deploy.sh  ── SSH (git push) ──▶  git checkout ──▶ docker compose
                                        app (nginx + PHP)  127.0.0.1:8090
  browser ── HTTPS over Tailscale ──▶  tailscale serve ──▶ app
                                        horizon · scheduler · postgres · redis
```

No GitHub, registry or certificates are involved: the script pushes your branch straight to the laptop, and the image is built there. **Only committed code is deployed.**

## One-time setup

### On the laptop

1. Install Docker with the Compose plugin, `git`, `openssl`, `curl`, `flock` (part of util-linux), an SSH server and Tailscale.

2. Start Docker and SSH at boot, and let your user run Docker (log out and in afterwards):

   ```bash
   sudo systemctl enable --now docker sshd tailscaled
   sudo usermod -aG docker "$USER"
   ```

   On Debian and Ubuntu the SSH service is called `ssh`.

3. Sign in to Tailscale with `sudo tailscale up`. In the Tailscale admin console, under **DNS**, enable **MagicDNS** and **HTTPS certificates**.

4. Keep the laptop awake with the lid closed. Create `/etc/systemd/logind.conf.d/lid.conf`, then reboot:

   ```ini
   [Login]
   HandleLidSwitch=ignore
   HandleLidSwitchExternalPower=ignore
   HandleLidSwitchDocked=ignore
   ```

   Also turn off automatic suspend in your desktop's power settings.

### On the development machine

1. Set up key login, so the script doesn't ask for a password at every step:

   ```bash
   ssh-copy-id <user>@<laptop>
   ```

2. Create your settings file:

   ```bash
   cp .deploy.env.example .deploy.env
   ```

| Setting | Meaning |
| --- | --- |
| `DEPLOY_HOST` | The laptop: Tailscale name, Tailscale IP or LAN address |
| `DEPLOY_APP_URL` | The address you will open, `https://<laptop>.<tailnet>.ts.net:8444`. Used on the first deploy |
| `DEPLOY_USER` | Your user on the laptop, if it differs from your user here |
| `DEPLOY_SSH_PORT`, `DEPLOY_SSH_KEY` | Only if SSH needs them |
| `DEPLOY_PATH` | Folder on the laptop, default `sift` in your home folder there |
| `DEPLOY_BRANCH` | Branch to deploy, default the one checked out here |

`.deploy.env` is git-ignored. Environment variables win over it.

## First deploy

```bash
./deploy.sh
```

The first build downloads the base images and takes several minutes. It creates the laptop's `.env` with a fresh `APP_KEY`, database password, admin password and backup key, starts everything, and then prints the sign-in:

```
Sign in with admin@example.com / <generated password>
```

Then, **on the laptop**, put HTTPS in front of the app. You only do this once; it survives reboots:

```bash
sudo tailscale serve --bg --https=8444 http://127.0.0.1:8090
```

Sift uses ports 8444 and 8090 so that it can share a laptop with Nextcloud or another web server, which usually hold 80, 443, 8080 and 8443. Do not serve Sift on `--https=443` there: it would take that address over on your tailnet.

**Never use `tailscale funnel`** or forward a port on your router: Sift is meant for your tailnet only.

Open `https://<laptop>.<tailnet>.ts.net:8444`, sign in, and change the password on **Account**. Sign-in only works over HTTPS, because the session cookie is marked secure.

Finally, copy `SIFT_BACKUP_KEY` from the laptop's `.env` somewhere safe that is not the laptop. Without it, no backup can be restored.

## Day to day

| Task | Command (on the development machine) |
| --- | --- |
| Deploy your latest commit | `./deploy.sh` |
| See what the deploy would run | `./deploy.sh --dry-run` |
| Show the containers | `./deploy.sh status` |
| Follow the logs | `./deploy.sh logs` |
| Back up now | `./deploy.sh backup` |
| Copy backups to `./backups/` | `./deploy.sh pull-backups` |
| Restore a backup | `./deploy.sh restore sift-<date>-<time>-<id>.dump.enc` |

A deploy backs up the database, builds the new image while the old one keeps serving, restarts (the `app` container runs the migrations), updates the taxonomy and source policies, and runs `ops:preflight`. It never touches the data volumes.

Every source starts **disabled**. Switch boards on under **Sources health** when you want the laptop to collect from them. If your development copy also has boards and notification rules enabled, both will poll the same boards and you will get alerts twice.

## Changing configuration

Gemini, Discord, search terms and the collection window are set on the **Settings** page in the app.

Everything else is in `.env` on the laptop (see [`.env.docker.example`](.env.docker.example)). Edit it there, then run `./deploy.sh` here: the containers are recreated with the new values.

## Accounts

Add people on the **People** page, or on the laptop:

```bash
docker compose exec app php artisan users:create friend@example.com --name="Friend" --member
```

Lost the admin password? This resets the `ADMIN_EMAIL` account to `ADMIN_PASSWORD` from `.env`. Run it on the laptop, in the Sift folder:

```bash
docker compose exec app php artisan db:seed --class=AdminSeeder --force
```

To let someone outside your tailnet in, see [runbook 12](documentation/runbooks.md#12-reach-sift-over-tailscale-and-let-a-friend-in), steps d to f.

## Backups and restore

The scheduler writes an encrypted backup every day at 12:30, if the laptop is on, and every deploy writes one too. They live in a Docker volume on the laptop, so copy them off now and then with `./deploy.sh pull-backups`.

`./deploy.sh restore <file>` takes a file that exists on the laptop. It loads it into a new database, marks alerts that were still pending as failed so they are not sent twice, takes a safety backup, and swaps the databases. The previous one is kept as `sift_before_<date>_<time>`.

Afterwards:

- Turn your notification rules off until each source has been polled once, or vacancies found since the backup alert again.
- Repeat any source revocation made since the backup, then run `php artisan retention:purge` in the `app` container.
- When you are happy, drop the old database, on the laptop:

  ```bash
  docker compose exec postgres dropdb -U sift sift_before_<date>_<time>
  ```

## Going back to an earlier version

Make a branch at the good commit and deploy it:

```bash
git branch rollback <commit>
```

```bash
DEPLOY_BRANCH=rollback ./deploy.sh
```

Migrations are not reversed. If the newer version changed the database, restore the backup that its deploy took first.

## Troubleshooting

| Symptom | What to check |
| --- | --- |
| `cannot reach` or `Could not resolve hostname` | Use the Tailscale IP (`tailscale ip -4` on the laptop) as `DEPLOY_HOST` |
| `permission denied` from Docker | Your user is in the `docker` group, and you logged in again after adding it |
| Port 8090 or 8444 is taken | For 8090, set another `APP_PORT` in the laptop's `.env` and point `tailscale serve` at it. For 8444, pick another `--https` port and put it in `APP_URL` there. Then deploy again |
| Sign-in returns to the login page | Use the `https://` address. Check `APP_URL` in the laptop's `.env` |
| The stack does not become healthy | `./deploy.sh logs` |

Never run `docker compose down -v` or `docker volume rm` on the laptop: that deletes the database and the backups.
