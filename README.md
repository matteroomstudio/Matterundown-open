# Matterundown

> 📋 A lightweight shoot-day rundown & time management tool for photography studios.
>
> 專為攝影工作室設計的輕量化拍攝流程時間管理工具。

---

## ✨ Features

- **⏱ Time Engine** — Auto-calculates start/end times for every item based on durations
- **⚓ Anchor System** — Pin specific items to fixed times (e.g., lunch break at 12:00)
- **🏷 Tag System** — Categorize items with colored tags at both project and item levels
- **🔄 Real-time Sync** — Multi-user polling sync with conflict detection
- **🔒 Password Protection** — Internal network auto-bypass, external access requires password
- **🔗 Shareable Links** — Generate read-only preview pages for clients & crew
- **📸 Export as Image** — One-click export rundown as a shareable image
- **📱 Mobile Friendly** — Responsive design works on phones and tablets
- **💾 Offline Support** — Falls back to localStorage when server is unreachable

---

## 🖥 Screenshots

> *Deploy the app and open `index.html` in your browser to see it in action.*

---

## 🏗 Tech Stack

| Layer | Technology |
|-------|-----------|
| Frontend | Vue 3 (Composition API, CDN) + Tailwind CSS (CDN) |
| Backend | PHP (vanilla, no framework) |
| Storage | JSON files (no database required) |
| Sync | HTTP polling (3s interval) with version-based conflict detection |
| Deployment | Any PHP-capable web server (Apache, Nginx, Synology NAS Web Station) |

---

## 📁 Project Structure

```
matterundown/
├── app/
│   ├── index.html          # Main SPA (Vue 3)
│   ├── api.php             # RESTful API backend
│   ├── view.php            # Read-only share page
│   ├── config.example.php  # Configuration template
│   └── data/               # Runtime data (auto-created)
│       ├── projects.json   # Project data
│       ├── tags.json       # Tag pool
│       └── backups/        # Auto-backups
├── .gitignore
├── LICENSE
└── README.md
```

---

## 🚀 Quick Start

### Prerequisites
- PHP 7.4+ with JSON support
- A web server (Apache / Nginx / Synology Web Station)

### Installation

```bash
# 1. Clone the repo
git clone https://github.com/YOUR_USERNAME/matterundown.git

# 2. Copy config template
cd matterundown/app
cp config.example.php config.php

# 3. Edit your password
nano config.php  # Change 'your_password_here' to your actual password

# 4. Set permissions
chmod 755 data/
```

### Deploy to Synology NAS

1. Upload the `app/` folder to your NAS web directory (e.g., `/web/matterundown/`)
2. Open **Web Station** → Create a web service portal
3. Set the document root to `/web/matterundown/`
4. Access via `http://your-nas-ip:port/`

> 💡 Internal network users (192.168.x.x / 10.x.x.x) bypass password automatically.

---

## 🔌 API Endpoints

| Action | Method | Description |
|--------|--------|-------------|
| `checkAccess` | GET | Check auth status & network type |
| `login` | POST | Authenticate with password |
| `getData` | GET | Fetch all projects (with version check) |
| `saveData` | POST | Save all projects (with conflict detection) |
| `getProject` | GET | Get single project by ID |
| `saveProject` | POST | Create or update a project |
| `deleteProject` | POST | Delete a project |
| `health` | GET | Server health check |

---

## 🧠 Design Decisions

### Why JSON files instead of a database?
For a small team (2–5 people) managing dozens of projects, JSON files with file-locking (`LOCK_EX`) are more than sufficient. This keeps the deployment dead simple — no MySQL, no SQLite extensions needed.

### Why polling instead of WebSocket?
A 3-second polling interval is acceptable for our use case. It avoids the complexity of WebSocket configuration on NAS environments and works reliably behind reverse proxies.

### How is the sync loop prevented?
When loading data from the server, a flag `isLoadingFromServer` is set to `true`. The Vue `watch` handler checks this flag and skips triggering a save, breaking the potential infinite loop.

---

## 📝 License

[MIT](./LICENSE) © Matteroom Studio

---

## 🙏 Contributing

Issues and Pull Requests are welcome!

1. Fork this repo
2. Create a feature branch (`git checkout -b feature/amazing`)
3. Commit your changes
4. Push and open a PR
