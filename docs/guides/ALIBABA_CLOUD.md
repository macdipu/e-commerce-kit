# Install HelloSquare on Alibaba Cloud (step by step, for beginners)

This guide shows the whole path from an empty Alibaba Cloud account to a working shop with HTTPS.
No programming knowledge is needed. Every step was done on a real server while writing this guide.

**Time:** about 30 minutes (15 of them waiting for the installer).
**Cost:** an Alibaba Cloud *Simple Application Server* (2 vCPU, 1 GB RAM) costs a few dollars a month.

> Words used here
> - **Server / VPS**: a computer in a data centre that runs your shop 24/7.
> - **SSH**: a secure way to type commands on that server from your own computer.
> - **SSH key**: a pair of files used instead of a password. The *private key* stays on your computer
>   (never share it). The *public key* is the "lock" you put on the server. It is safe to share.

---

## Part 1 — Buy the right server

1. Sign in at <https://www.alibabacloud.com> and open the **console**.
2. Search for **Simple Application Server** and click **Create Server**.
3. Choose:

   | Setting | Choose | Why |
   |---|---|---|
   | Region | **Singapore** or **Indonesia (Jakarta)** | Close to Bangladesh. **Do not choose a mainland China region**: websites there need a government licence (ICP). |
   | Image | **OS image → Debian 12** | The HelloSquare installer supports Debian 12 and 13. |
   | Plan | **1 GB RAM** or more (2 GB is more comfortable) | HelloSquare is tuned for 1 GB. |

4. Pay. After a minute, the server shows **Running** in *Simple Application Server → Servers*.
   Write down its **Public IP address** (for example `203.0.113.10`).

> Already bought a server with another system (Ubuntu, Alibaba Cloud Linux)? Open the server,
> click **Server Resetting** next to "Image", and choose **Debian 12**. This erases the server, so
> only do it on a new, empty one.

## Part 2 — Open the firewall

Open your server → **Firewall** tab. Make sure these rules exist (click **Add Rule** for missing ones):

| Protocol | Port | Source | Used for |
|---|---|---|---|
| TCP | 22 | 0.0.0.0/0 | SSH (you, connecting to the server) |
| TCP | 80 | 0.0.0.0/0 | Website (http) and getting the free HTTPS certificate |
| TCP | 443 | 0.0.0.0/0 | Website (https) |

## Part 3 — Make an SSH key on your computer

Open **Terminal** (Windows: Start menu → "Terminal" or "PowerShell"; Mac: Applications → Terminal)
and run:

```sh
ssh-keygen -t ed25519 -f ~/.ssh/myshop_server -C "myshop-server"
```

Press Enter at the questions (or set a passphrase for extra safety). Then show the **public** key:

```sh
cat ~/.ssh/myshop_server.pub
```

Copy the whole line that starts with `ssh-ed25519`. That is your public key.

## Part 4 — Put the key on the server (no password needed)

Alibaba Cloud can run a command on your server from the browser, without logging in:

1. Open your server → **Command Assistant** tab → **Run Command**.
2. **Command Name**: `add-ssh-key`
3. **Command**: paste this, replacing the part in quotes with **your** public key line:

   ```sh
   mkdir -p /root/.ssh
   echo "ssh-ed25519 AAAA...your-key... myshop-server" >> /root/.ssh/authorized_keys
   chmod 700 /root/.ssh; chmod 600 /root/.ssh/authorized_keys
   head -2 /etc/os-release; free -m
   ```

4. Leave Username `root`, click **Confirm**. When the status is **Completed**, click
   **View Command Details**: you should see `Debian GNU/Linux 12` in the result.

> Alternative: click **Connect** on the server (browser terminal, "Workbench") and paste the same
> lines there.

## Part 5 — Connect with SSH

Back in Terminal on your computer (replace the IP with yours):

```sh
ssh -i ~/.ssh/myshop_server root@203.0.113.10
```

The first time it asks `Are you sure you want to continue connecting?` → type `yes`.
You are now typing commands **on the server** (the prompt changes to `root@...`).

> **"WARNING: REMOTE HOST IDENTIFICATION HAS CHANGED"?** This happens when you connected to the
> same IP before (for example before resetting the server). Check the server's real fingerprint in
> **Command Assistant** with `ssh-keygen -lf /etc/ssh/ssh_host_ed25519_key.pub`. If it matches the one
> in the warning, remove the old entry with `ssh-keygen -R 203.0.113.10` and connect again.

## Part 6 — Get your copy of HelloSquare onto the server

First install git on the server:

```sh
apt-get update && apt-get install -y git
```

**If your copy of HelloSquare on GitHub is public:**

```sh
git clone https://github.com/YOUR-GITHUB-NAME/hellosquare.git /var/www/hellosquare
```

**If your copy is private** (recommended for a real shop), give the server a read-only key:

```sh
ssh-keygen -t ed25519 -N "" -f /root/.ssh/hellosquare_deploy -C "shop-server-deploy"
cat /root/.ssh/hellosquare_deploy.pub
```

On GitHub open your repository → **Settings → Deploy keys → Add deploy key**, paste that line,
leave **Allow write access** unticked, and save. Then on the server:

```sh
export GIT_SSH_COMMAND="ssh -i /root/.ssh/hellosquare_deploy -o IdentitiesOnly=yes"
git clone git@github.com:YOUR-GITHUB-NAME/hellosquare.git /var/www/hellosquare
cd /var/www/hellosquare && git config core.sshCommand "$GIT_SSH_COMMAND"
```

(The last line remembers the key. The installer later gives the shop's own user a copy, so
updates with `scripts/deploy.sh` can read your private repository too.)

## Part 7 — A domain name (or a free test address)

**With your own domain:** in your domain seller's panel or Cloudflare, add **A records** for
`myshop.com` and `www.myshop.com` pointing to the server IP. See [CLOUDFLARE.md](../CLOUDFLARE.md).

**No domain yet?** Use a free test address that already points to your IP: replace the dots in the IP
with dashes and add `.sslip.io`. For IP `203.0.113.10` it is:

```
203-0-113-10.sslip.io
```

It works with a real HTTPS certificate. Later, run the installer again with your real domain.

## Part 8 — Run the installer

```sh
cd /var/www/hellosquare
bash scripts/install.sh
```

Answer the questions:

| Question | Answer |
|---|---|
| Your shop's domain | `myshop.com` (or `203-0-113-10.sslip.io`) |
| HTTPS | `letsencrypt` (or `cloudflare` if you use Cloudflare's orange cloud) |
| Email for certificate notices | your email |
| Admin panel address | a word only you know, e.g. `office-7k` |
| Your name, email, password | your first **Super Admin** login |

It installs PHP, the database, the web server, HTTPS, the background worker, backups and the firewall,
and tunes them for a small server. It takes 10–15 minutes. At the end it prints your shop and admin
addresses. If anything fails it says what to do: fix it and run the same command again.

**Unattended install** (for scripts, or an AI agent working for you): give every answer as an
environment variable and nothing is asked:

```sh
export DOMAIN=myshop.com HTTPS_MODE=letsencrypt LETSENCRYPT_EMAIL=you@example.com \
       ADMIN_PATH=office-7k ADMIN_NAME="Your Name" ADMIN_EMAIL=you@example.com
read -rs -p "Admin password: " HELLOSQUARE_ADMIN_PASSWORD; export HELLOSQUARE_ADMIN_PASSWORD; echo
bash scripts/install.sh
```

(`read -s` keeps the password out of your screen and shell history.)

## Part 9 — Check and set up your shop

1. Open `https://myshop.com` — the shop. Open `https://myshop.com/office-7k` — the admin panel.
2. On the server, run the health check: `php artisan hellosquare:doctor`
3. In the admin panel, follow [INSTALLATION.md → Set up your shop](../INSTALLATION.md#4-set-up-your-shop-admin-panel):
   business details, delivery charges, products, and **your own** payment, courier, SMS and pixel
   accounts ([INTEGRATIONS.md](../INTEGRATIONS.md)).

## Keeping it running

- Updates: [DEPLOYMENT.md](../DEPLOYMENT.md) · Backups: [BACKUP.md](../BACKUP.md) ·
  Problems: [TROUBLESHOOTING.md](../TROUBLESHOOTING.md)
- Alibaba Cloud **Snapshots** tab: take a snapshot before big changes; it is a one-click restore of
  the whole server.
- Renew the server before it expires (*Servers → Renew*), or the shop goes offline.

## Security checklist

- Never share your **private** key (`~/.ssh/myshop_server` without `.pub`) or the server's `.env` file.
- To remove someone's SSH access, delete their line from `/root/.ssh/authorized_keys`.
- To remove a server's GitHub access, delete its key in GitHub → Settings → Deploy keys.
