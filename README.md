# ssit

A minimalist single-seater issue tracker (or ssit): one person, one password, and projects with tasks, categories, types, and status.

Bug reports are welcome. There is no promise of new features.

## Requirements

- PHP 8.5. The `.htaccess` in `public_html/ssit/` pins it on LiteSpeed hosting. On other hosts, delete that block and make sure PHP 8.5 runs the folder.
- MySQL or MariaDB, reached through PDO (`pdo_mysql`).
- HTTPS. The `.htaccess` redirects to it and the session cookie is secure.

## Folder layout

```
/home/youruser/
  ssit-private/            not served: config, code, templates, template engine
    config.example.php     copy to config.php and fill in
    app/                   main.php (request flow), db.php (setup and upgrade), auth.php,
                           actions.php, backup.php (export and import), view.php
    templates/             page.html, login.html
    tbs/                   TinyButStrong 3.15.3 with the html and navbar plugins 1.1.0
    sessions/              created on first run
    error.log              created when PHP logs an error
  public_html/
    ssit/                  served as domain.com/ssit
      .htaccess            PHP 8.5 pin, HTTPS, refuses hidden files and non-asset file types
	  index.php            the only PHP file here, it loads ssit-private
      assets/              app.css, app.js, tooltip.js, favicon.svg, favicon.png, codicons/
```

`index.php` finds the private folder two levels up from itself (`/home/youruser/ssit-private`). If you put it somewhere else, change the one line in `index.php` that defines `SSIT_PRIVATE`.

## Install

1. In cPanel, open MySQL Databases and create a database and a user, then add the user to the database with all privileges. Note the full names, which cPanel prefixes with your account name.
2. Upload `ssit-private/` to `/home/youruser/ssit-private/`.
3. Upload `public_html/ssit/` to `/home/youruser/public_html/ssit/`.
4. Rename `ssit-private/config.example.php` to `config.php` and fill in the database name, user and password. Leave `passwordHash` empty for now.
5. Open https://yourdomain.com/ssit/. The first request creates the tables and shows the password page.
6. Enter a password of at least 12 characters. The page shows its hash. Paste the hash into `config.php` as `passwordHash` and reload. From then on the page asks for that password.

## Upgrading from ssit v1.x

This applies only if you ran **ssit v1.x** and want to keep its database.

1. Keep a fresh JSON export from the old app as a backup.
2. Do the steps in the `Install` section above, pointing `config.php` at the old database. Replace the old `.htaccess`, and delete any PHP version check file you left in the folder.
3. Open the page. The first request upgrades the database, as described below.

### What the upgrade does

It runs once, on the first request that finds the old tables (a projects table without `archived`). Every step is safe to repeat, so if one fails it simply runs again on the next request. Task `modified` times are kept.

1. Converts every table to utf8mb4.
2. Repairs text the old app stored: quotes saved as `&#39;` and `&#34;`, a backslash before `_` and `%` in project, category and type names, and text double-encoded through the old latin1 connection (only where it really is double-encoded).
3. Removes tasks and categories whose project no longer exists.
4. Renames duplicate project names and renumbers duplicate task numbers, if any.
5. Adds unique keys and foreign keys (deleting a project deletes its tasks and categories).
6. Creates the loginAttempts table and makes sure the opened and closed status exist.
7. projects: `active` becomes `current`, `theme` goes, defaults are added, and `archived` (0) is added last.

An empty database gets all tables created instead, with the Feature and Bug types and the opened and closed statuses.

## Import and export

- Export (toolbar) downloads `ssit-YYYY-MM-DD.json` with the projects, tasks, categories, types and status tables.
- Import (toolbar) replaces all of that data with a backup, in one transaction. It reads both this format and the old **ssit** export, and cleans the old text the same way the upgrade does.

## Security in short

Login always on (password hash in config.php, lockout after 5 failures in 15 minutes, 8 hour idle timeout), session cookie limited to /ssit/ (HttpOnly, Secure, SameSite=Strict), CSRF token and origin check on every POST, prepared statements only, all output escaped, a strict Content-Security-Policy with no inline scripts, and nothing but `index.php` and the assets in the served folder.

## License

**ssit** is released under the [MIT License](LICENSE).

## Credits

**ssit** bundles **TinyButStrong** and **Codicons**. See [THIRD-PARTY.md](THIRD-PARTY.md) for their authors and licenses.
