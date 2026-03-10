# Super SQLite Editor

**Super SQLite Editor** is a lightweight, single-file PHP 8.x tool for managing SQLite databases. Perform CRUD operations, edit tables, and manage indexes with ease. Includes built-in HTTP Basic Auth and multi-database support. Perfect for fast, secure, and minimalist database management directly from your browser.

### 📋 Tech Stack & Compatibility

* 🌐 **Language:** PHP 8.x
* 🗄️ **Database:** SQLite3
* 🖥️ **Compatibility:** Browser-based (Responsive UI)
* 🔐 **Security:** HTTP Basic Auth + `config.php`
* ⚡ **Architecture:** Single-file logic

---

## Core Features

* **Minimalist:** Single-file design for rapid deployment and portability.
* **Full CRUD:** Create, read, update, and delete records seamlessly.
* **Schema Control:** Create/drop tables, add columns, and manage unique/standard indexes.
* **Multi-DB:** Manage multiple database files across your directory in one intuitive interface.
* **Secure:** Dedicated configuration file and built-in authentication layer.

## Quick Start

1. **Clone/Download:** Place the files in your web directory.
2. **Configure:** Edit `config.php` to set your credentials and the relative path to your database folder.
3. **Protect:** Ensure your `config.php` contains `if (!defined('IN_EDITOR')) { die('Access denied'); }`.
4. **Access:** Open the URL in your browser and log in.

## Extending the Tool

You can easily extend the tool by adding custom logic within the POST handler in index.php. To add a custom query tool:

1.    Add a new <form> in the UI.
2.    Create a new if (isset($_POST['your_action'])) block in the PHP section.
3.    Use PDO's $conn->prepare() to ensure your queries are safe from injection.

## Security Warning

⚠️ **Important:** This tool performs high-risk operations (including `DROP TABLE` and `ALTER`).

* Always ensure your `db/` folder has restricted permissions.
* Use this tool within a private network or behind a VPN/IP whitelist.
* Never expose this tool on a public network without secondary server-level authentication (e.g., `.htaccess` or Nginx auth).

## License

MIT License. Feel free to use, modify, and improve.

