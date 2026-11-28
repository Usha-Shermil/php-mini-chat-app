# Common Room

<img width="1127" height="816" alt="Screenshot From 2026-11-29 00-49-43" src="https://github.com/user-attachments/assets/649c8cc5-6427-41d3-9904-2c7d924d7ae5" />
<img width="1853" height="934" alt="Screenshot From 2026-11-29 00-50-31" src="https://github.com/user-attachments/assets/2579397a-529d-4e99-86da-b90c514cdd80" />
<img width="1165" height="629" alt="Screenshot From 2026-11-29 00-14-43" src="https://github.com/user-attachments/assets/c33f92f9-d98f-4762-a6b8-819271330e0e" />


Common Room is a small group chat for XAMPP. A new member registers with a name, email, and password. A returning member logs in. Both enter the same **General room**, where every signed-in member can read and send messages and see who is online.

## Run with XAMPP

1. Use XAMPP with PHP 8.0 or newer, PHP sessions, and the PDO SQLite driver. Copy the project into XAMPP’s `htdocs` folder as `Mini_project_IS`. Keep the HTML, CSS, JavaScript, and PHP files together. Common locations are `C:\xampp\htdocs\Mini_project_IS` on Windows and `/opt/lampp/htdocs/Mini_project_IS` on Linux.
2. Give Apache a writable data directory **outside** `htdocs`. The default is a folder named `commonroom-data` beside `htdocs`. PHP creates it if it has permission. On Windows, for example, use `C:\xampp\commonroom-data` and give the account running Apache permission to modify that folder. On Linux, if XAMPP’s Apache runs as `daemon` with group `daemon`, create it with the command below. Substitute the user and group from your Apache configuration if they differ.

   ```sh
   sudo install -d -m 700 -o daemon -g daemon /opt/lampp/commonroom-data
   ```

3. Start **Apache** in XAMPP. The application creates its SQLite database and tables on first use. Apache is the only XAMPP service it needs.
4. Open [Common Room login](http://localhost/Mini_project_IS/login.html). Choose **Create an account**, fill in the form, and send your first message. If Apache uses a custom port, include it in the address.

For a custom data location, set the Apache environment variable `CHAT_DATA_DIR` to an absolute directory outside the document root and restart Apache. For example, add `SetEnv CHAT_DATA_DIR "/srv/commonroom-data"` to the app’s Apache configuration and grant the Apache user write access there. Each installation that needs its own room should use its own directory.

## Run with the PHP development server

From the project directory, with PHP CLI and PDO SQLite installed, run the following on Linux or macOS. The data directory persists between runs.

```sh
CHAT_DATA_DIR="$HOME/.local/share/commonroom" php -S 127.0.0.1:8000
```

Open [the local login page](http://127.0.0.1:8000/login.html). Keep the terminal open while chatting. Press Ctrl+C to stop the server.

### Test on Ubuntu and Android over Wi-Fi

1. Connect the Ubuntu PC and Android phone to the same Wi-Fi network. On Ubuntu, install PHP CLI and SQLite support if needed:

   ```sh
   sudo apt install php-cli php-sqlite3
   ```

2. Find the PC’s Wi-Fi IPv4 address:

   ```sh
   ip -brief -4 address show up
   ```

   In our test, the Wi-Fi interface was `wlp0s20f3` and its address was `192.168.8.100/24`. Use the address before the slash. It can change when the PC reconnects.

3. Open a terminal in the project folder that contains `index.html` and `api.php`. Set `LAN_IP` to the address from step 2 and start the server:

   ```sh
   LAN_IP=192.168.8.100
   CHAT_DATA_DIR="$HOME/.local/share/commonroom" php -S "$LAN_IP:8000"
   ```

4. On **both devices**, open `http://<LAN_IP>:8000/index.html` in a browser. For the example above, use `http://192.168.8.100:8000/index.html`. Register a different account on each device, send a message from the PC, and reply from the phone. Returning users can open `/login.html` on the same server.
5. Press **Ctrl+C** in the Ubuntu terminal when finished. Accounts and messages stay in `$HOME/.local/share/commonroom` for the next run.

### Test on Windows and Android over Wi-Fi

1. Connect the Windows PC and phone to the same Wi-Fi. Open PowerShell in the project folder containing `index.html` and `api.php`. The example uses PHP from XAMPP. Adjust the path if you installed XAMPP elsewhere, or use `$php = 'php'` if PHP CLI is on your PATH.

   ```powershell
   $php = 'C:\xampp\php\php.exe'
   & $php -m | Select-String '^pdo_sqlite$'
   ```

   If the check prints nothing, run `& $php --ini` to find the loaded `php.ini`, enable the `extension=pdo_sqlite` line there, and repeat the check.

2. Run `ipconfig` and find **IPv4 Address** under the active Wi-Fi adapter. Replace the example IP below with that address, then start the server in the same PowerShell window. [Microsoft ipconfig reference](https://learn.microsoft.com/en-us/windows-server/administration/windows-commands/ipconfig)

   ```powershell
   $lanIp = '192.168.8.100'
   $env:CHAT_DATA_DIR = Join-Path $env:LOCALAPPDATA 'CommonRoom'
   & $php -S "${lanIp}:8000"
   ```

3. If Windows Firewall prompts for access, allow PHP on your trusted private network. Open `http://<Windows-PC-IP>:8000/index.html` on both devices. Register a different account on each device and exchange a message.
4. Press **Ctrl+C** in PowerShell to stop the server. Accounts and messages persist in `%LOCALAPPDATA%\CommonRoom`.

## Check the flow with two users

1. Register the first account in a regular browser window. Open the login page in a private window or a different browser and register a second account. Two ordinary tabs in one browser profile share the same login.
2. Send a message from each window. Both conversations should show both messages without a manual refresh.
3. Open **Members** and search for the other account by name. On small screens the Members tab gives access to the online list.
4. Log the second account out. Its name should disappear from the first account’s online list on the next refresh. Log back in to see the recent conversation again.

## How the project works

```mermaid
flowchart LR
    Users[Users] --> Login[Log in]
    Login <--> Register[Register]
    Login --> Room[General room]
    Register --> Room
    Room <--> Members[Online members]
    Login <--> PHP[PHP on XAMPP]
    Register <--> PHP
    Room <--> PHP
    Members <--> PHP
    PHP <--> DB[(SQLite)]
```

| File | Role |
| --- | --- |
| `login.html` and `index.html` | Login and registration forms. A new account can include an optional profile photo. |
| `chat.html` | Shared message history, message composer, and desktop online list. |
| `users.html` | Searchable online member directory. |
| `app.js` and `style.css` | Browser interactions, polling, and responsive layout. |
| `api.php` | Session, registration, login, logout, messages, photos, and member-list endpoints. |
| `server.php` | Database initialization, input validation, and presence tracking. |
| `.htaccess` | Selects the login page as Apache’s directory index when overrides are enabled. |

The browser loads the latest 50 messages when someone enters the room. It then checks for new messages approximately every 2.5 seconds, using the last received message ID to catch up in order. Accounts, profile photos, and messages persist in `commonroom.sqlite`. A member is online while any of their sessions has contacted the room or member list within the past 60 seconds. Closing the browser lets this status expire.

PHP hashes passwords, authenticates requests using an HTTP-only session cookie, and checks a per-session token on POST requests. The server takes the sender’s identity from the session. Chat messages are plain text and can contain up to 2,000 characters.

## Troubleshooting

- **A form asks you to open the app through PHP.** Visit the HTTP login URL above. Opening the HTML file directly or using a static-only preview bypasses the backend.
- **The chat server reports that it is unavailable.** Check Apache’s error log. For a missing SQLite driver, enable `pdo_sqlite` in the PHP configuration loaded by Apache and restart Apache. For a directory or read-only database error, check the location and permissions of the data folder and database file. [PHP PDO SQLite documentation](https://www.php.net/manual/en/ref.pdo-sqlite.php)
- **Apache uses another port or document root.** Update the browser URL or project location to match your XAMPP configuration. [XAMPP Windows FAQ](https://www.apachefriends.org/faq_windows.html)
