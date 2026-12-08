<div align="center">

<img src="https://capsule-render.vercel.app/api?type=waving&color=0:2563EB,100:0F172A&height=150&section=header&text=GitPulse&fontSize=44&fontColor=ffffff&fontAlignY=38" width="100%" alt="GitPulse" />

<h3>Private, Self-Hosted Localhost GitHub Analytics Dashboard</h3>
<p>
  Track <strong>Views, Unique Visitors, Clones, Release Downloads, Referrers, Popular Pages, Stargazers, Forks &amp; Unfollowers</strong> across all your Public &amp; Private repositories &mdash; with <strong>zero database</strong> and <strong>permanent local history</strong>.
</p>

<p>
  <img src="https://img.shields.io/badge/PHP-8.0%2B-777BB4?style=for-the-badge&logo=php&logoColor=white" alt="PHP 8.0+" />
  <img src="https://img.shields.io/badge/Database-None_(JSON)-22C55E?style=for-the-badge" alt="Zero Database" />
  <img src="https://img.shields.io/badge/Privacy-100%25_Localhost-2563EB?style=for-the-badge" alt="100% Localhost" />
  <img src="https://img.shields.io/badge/License-MIT-F59E0B?style=for-the-badge" alt="MIT License" />
</p>

</div>

---

## UI Preview

<p align="center">
  <img src="docs/demo/01-overview-charts.png" alt="GitPulse — KPI Overview & Traffic Charts" width="100%" />
</p>

<details open>
  <summary><strong>More Screenshots (Traffic Intelligence, Community &amp; All Repositories Table)</strong></summary>
  <br />
  <p align="center">
    <img src="docs/demo/02-traffic-community.png" alt="GitPulse — Top Performers, Traffic Sources, Popular Pages, Stargazers & Activity" width="100%" />
  </p>
  <p align="center">
    <img src="docs/demo/03-repositories-table.png" alt="GitPulse — Searchable & Sortable Repositories Table" width="100%" />
  </p>
</details>

---

## Why GitPulse?

GitHub only keeps repository traffic (views, unique visitors, clones, referrers, popular paths) for **14 days**, and makes you click into every single repository one by one to check stats.

**GitPulse** pulls every metric across **all your repositories in ~2 seconds** using parallel `curl_multi` requests, displays interactive Dark & Light charts, and saves daily snapshots locally so your analytics history never expires.

---

## Key Features

- **6 Live KPI Overview Cards:** Total Stars, Release Downloads, 14-Day Views & Unique Visitors, 14-Day Clones & Unique Cloners, Public + Private Repo Count, Followers.
- **Interactive Charts (Chart.js):**
  - 14-Day Combined Views, Unique Visitors & Clones Trend Line
  - Top Repositories Bar Chart (switchable between Views, Downloads, Stars & Clones)
  - **All-Time Local History Growth Chart** (persists daily snapshots beyond GitHub's 14-day limit)
  - Language Breakdown Donut Chart & Total Disk Size
- **Traffic Intelligence:** Top Referrers (where visitors come from) & Top Popular Pages/Files across all repos.
- **Community & Activity:** Recent Stargazers with exact timestamps, Forks tracker, Follower diff (`NEW` & `Unfollowed` detection), Open Issues/PRs & Recent Activity feed.
- **Searchable, Sortable Repo Table + Detail Modal:** Click any repo to inspect per-release ZIP/APK download counts, popular paths, referrers & stargazers.
- **1-Click CSV Export** & **Dark / Light Mode**.

---

## Quick Start (30 Seconds)

GitPulse runs in **Hybrid Dual-Mode** — deploy it statically on **Vercel / GitHub Pages / Netlify** (100% client-side in your browser) **OR** run it locally with **PHP / XAMPP** (saves history to local JSON files on disk)!

### Option 1: Static Hosting (Vercel / GitHub Pages / Netlify)
Deploy this repo directly to **Vercel**, **Netlify**, or **GitHub Pages** — zero build step, zero server config!
- Each visitor's token & history stays strictly inside **their own browser `localStorage`** and talks directly to `api.github.com`.

### Option 2: Built-in PHP Server (Windows / macOS / Linux)
```bash
git clone https://github.com/profess0r-null/gitpulse.git
cd gitpulse
php -S localhost:8080
```
Open **http://localhost:8080** in your browser.

### Option 3: XAMPP / Laragon / MAMP
1. Download or clone this repository into `htdocs/gitpulse` (or `www/gitpulse`).
2. Start Apache.
3. Open **http://localhost/gitpulse/**.

---

## Connecting Your GitHub Account

1. Open GitPulse in your browser and click **Connect GitHub Account**.
2. Generate a **Classic Personal Access Token** at [github.com/settings/tokens/new](https://github.com/settings/tokens/new?description=GitPulse+Local+Analytics&scopes=repo) with the `repo` scope checked.
3. Paste your token (`ghp_...`) and click **Save & Sync**.

> [!NOTE]
> **Public Mode** (username only, no token) is also supported for basic Stars, Forks & Release Downloads — however GitHub requires a `repo`-scoped token to access Traffic (Views, Clones, Referrers, Popular Paths) and Private Repositories.

---

## Security & Privacy

- **Localhost-Only Guard:** `api.php` rejects any request not coming from `127.0.0.1` / `::1`.
- **Zero Cloud / Zero Tracking:** Your token is stored strictly on your own computer in `data/config.local.json` (protected by `data/.htaccess` and excluded via `.gitignore`).
- Never deploy GitPulse to a public web server.

---

## Author

Built by **[Sakibul Hasan Talukder (profess0r.null)](https://www.profess0r-null.xyz/)**

- GitHub: [@profess0r-null](https://github.com/profess0r-null)
- Portfolio: [profess0r-null.xyz](https://www.profess0r-null.xyz/)

Licensed under the [MIT License](LICENSE).
