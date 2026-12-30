# sehaTI

A PHP and MySQL student social-networking web application, built as a first-semester group project in the Information Technology undergraduate program at Universitas Sumatera Utara.

![sehaTI logo](assets/gambar/brand_sehaTI.png)

## About

Our 2026 cohort was still getting to know one another. We built sehaTI to give classmates a shared place to communicate, share course information and learn together. This repository is a separate, privacy-conscious portfolio edition of that academic project.

## Features

**Student area**
- Registration and login with administrator approval
- Feed: posts, threads, comments, likes and reports
- Friend requests, private messaging and notifications
- Study rooms with discussion topics, replies, and reactions
- Announcements, feedback, account and notification settings

**Administrator area**
- Dashboard and registration review
- Student account management and account support
- Feed moderation and reporting
- Announcement and feedback management

## Technology

| Layer | Technology |
| --- | --- |
| Interface | HTML, CSS, JavaScript, Bootstrap 5.3.6 |
| Server | PHP 8.1+ and PDO |
| Data | MariaDB / compatible MySQL, InnoDB, utf8mb4 |
| Local environment | Apache via XAMPP |
| Icons | Lucide (license in assets/ikon/) |

The database schema retains 19 tables and 12 notification triggers. PHP handles server-side input validation, authentication, session state and application operations. The original project's Indonesian comments and interface are retained.

## Run locally

1. Install XAMPP with PHP 8.1 or newer and PDO MySQL; start Apache and MariaDB. A MariaDB 10.11-compatible installation is recommended.
2. Clone or download this repository to your XAMPP document root, such as `C:\xampp\htdocs\sehaTI`.
3. Open phpMyAdmin. Create a **new empty** database named `db_sehati` (utf8mb4_unicode_ci). Select that database and import `database/db_sehati.sql`. Do not overwrite an existing project database.
4. Copy `config/koneksi-lokal.contoh.php` to `config/koneksi-lokal.php`. Fill in your local database username, password and port. For testing, configure an account with appropriate privileges to the new database. Never commit this file.
5. From the project directory, check the connection and create your own local administrator:

   ```powershell
   C:\xampp\php\php.exe config\koneksi.php
   C:\xampp\php\php.exe database\buat-admin.php
   ```

   The second command generates a random password; keep it private.
6. Open [the student page](http://localhost/sehaTI/) or [the admin page](http://localhost/sehaTI/admin/admin_login.php). Adjust the URL if you installed into a different folder or port.
7. Register fictional student accounts (e.g. Demo A, NIM `990000001`; Demo B, NIM `990000002`), using a password chosen for your local test. Choose a KOM, then approve the accounts through the admin panel.

This edition starts with an empty database; it includes no pre-existing student or administrator accounts, messages or other private records. The demo registration range is 990000001–990000149, separate from actual student numbers. Do not use real student information or contact numbers when testing. Bootstrap loads from a CDN, so internet access may be necessary for the full visual layout.

## Repository layout

```text
admin/       Administrator screens and actions
akun/        Authentication and account recovery
assets/      Stylesheets, scripts, imagery and icons
config/      Database connection, sessions and backend functions
database/    Schema and administrator creation utility
mahasiswa/   Student screens and actions
index.php    Application entry point
```

## My contribution

I worked on the backend as part of the group. The project gave me practical experience with PHP, PDO prepared statements, authentication and sessions, database-backed CRUD operations, and debugging. It also taught me how to collaborate on a shared codebase and explain application flows to others.

## Scope and privacy

This is an educational group project, not a production service. It is shared as a portfolio copy with permission from the group; the original submission and its history are kept separate. No original database records or local credentials are included. The application includes password hashing, prepared statements, CSRF checks and basic request limits; it has not undergone a comprehensive security audit. The public-code edition is intended for local demonstrations with fictional data.


### Interface language

The default interface is Indonesian (Bahasa Indonesia). In **Pengaturan / Settings**, choose **Bahasa Indonesia** or **English**, then select **Simpan bahasa / Save language**. The page reloads and the browser remembers the selection for subsequent sehaTI pages. Administrators can use the same setting in their own Settings page. No database migration is required. Posts, messages, names and other user-created content keep their original language. Older or uncommon system text may retain its original Indonesian wording.

To smoke-test the locale helpers without connecting to MySQL, run `php tests/language.php` from the repository root.
