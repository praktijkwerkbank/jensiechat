# If you see this, do this

Known problems during installation and use. If unsure, ask for a screenshot, without token, secret or password on it.

## Hosting and dashboard

| What you see | What it is | What to do |
|---|---|---|
| White page or "500 Internal Server Error" | Usually a PHP version that is too old, sometimes a file that was not uploaded | Open `keuring.php` (`plek.php` must be in the same folder). If PHP is red: choose PHP 8.1 or higher in the host's control panel. If PHP is green: upload the whole contents of `code/jensiechat/` again. |
| "Not ready yet" with "there is no settings file" | The settings file is missing and the setup screen `instellen.php` is not in the folder | Upload `instellen.php` again and open `https://<address>/`. Or by hand: copy `config.voorbeeld.php` to `jensiechat-config-<folder name>.php` next to the folder of your subdomain (if your web folder is called `public_html`: to `jensiechat-config.php` next to it), or to `config.php` in the Jensiechat folder, and fill it in. |
| "This screen is closed" | The setup screen only works in the first 24 hours after uploading | In the file manager, create an empty file `instellen.aan` in the Jensiechat folder and reload the page. |
| "Your host does not let Jensiechat write a file here..." | The host does not let the setup screen write a settings file | Press "Download config.php" and put that file in the Jensiechat folder as `config.php`, using the file manager. |
| "Jensiechat is already set up", while you did not go through the setup screen yourself | There is already another Jensiechat on this hosting (two under the same `public_html` share their settings and data), someone else filled in the screen, or an old settings file was still there | **First check whether there is another Jensiechat on this hosting:** another folder or domain with `jensiechat.js` in it, or a cron job for another `cron.php`. If there is, or if you are not sure, delete nothing: you would lose that installation too. Put the new one on a subdomain with its own folder next to `public_html`, or on its own hosting. If you are certain there is no other one: in the file manager, delete the settings file: look in both places (one folder above the web folder a file whose name starts with `jensiechat-config`, and `config.php` in the Jensiechat folder), and also the database `jensiechat.db` (next to the web folder in a folder whose name starts with `jensiechat-data`, or in `data/` in the Jensiechat folder): an existing database also keeps the screen closed. Then go through the setup screen again, with `instellen.aan` if needed. Choose a new password that you use nowhere else. |
| "There is a typo in ... around line ..." | A quote or comma too many or too few in the settings file | Check that line. Every line has the form `'naam' => 'text',` |
| "The adres ... must start with https://" | The address in the setup screen or `adres` in the settings file is http or empty | Fill in the full address with https://, without a / at the end. |
| "The dashboard_wachtwoord ... is too short" | Fewer than 12 characters | Choose a longer password in the settings file. |
| "This password is not correct" | Different password than in the settings file | Copy it from your password manager. Watch out for spaces. |
| "Too many wrong passwords" | 20 wrong attempts in fifteen minutes | Wait fifteen minutes. |
| "The PHP extension pdo_sqlite is switched off" | SQLite is off at the host | Tick it under PHP extensions in the control panel, or ask the host. |
| "Jensiechat cannot store data anywhere" | No write access | Create a folder outside the web folder where the server may write, for example `jensiechat-data` next to the web folder, and fill in its full path at `datamap`. |
| "Jensiechat cannot use the folder that is filled in at datamap in your settings file" | The path at `datamap` is wrong, the folder does not exist yet, or the server may not write there. Jensiechat stops and does not make a new database | In the file manager, look up where the folder with `jensiechat.db` is and copy that full path, starting with `/`. If the folder does not exist yet, create it. If the path is right, check the write permissions. If `datamap` has been like this for a while and everything worked, your database is probably in `data/` in the Jensiechat folder: empty `datamap` and Jensiechat finds it there. |
| Health: "Where your data is stored" red | The database can be downloaded over the internet | Switch nothing on. Pause the cron job, move the whole folder with `jensiechat.db` to a place outside the web folder and fill in that path at `datamap` in the settings file. Or ask the host why `.htaccess` does not work. |
| Health: "Where your data is stored" orange | The database is inside the web folder, but protected | Works, but outside the web folder is better. Pause the cron job, move the whole folder with `jensiechat.db` to a place outside the web folder and fill in that path at `datamap`. Changing only `datamap` is not enough: if that folder exists and is empty, Jensiechat starts with an empty database, and if it does not exist, Jensiechat stops with a message. |
| A short link gives "Not Found" | The server does not read `.htaccess` (often nginx) | Set `mooie_links` to `false` in the settings file. New messages then get links with `?s=`. |

## Meta

| What you see | What it is | What to do |
|---|---|---|
| At "Connection with Meta": "A key contains a space or an odd character. Copy it again." | A space, line break or other character came along when copying | Copy the key again from your password manager and paste it, without a space before or after it. |
| At "Connection with Meta": "Your host does not let Jensiechat change the settings file..." | The host does not let Jensiechat change the settings file | Put the keys into the settings file yourself using the file manager: `meta_token`, `meta_app_id` and `meta_app_geheim`, between the quotes. Claude says which line; you paste. |
| Meta asks for an identity check and gets stuck | Unfamiliar browser or embedded window | Use your own, trusted browser in which you are already logged in to Facebook. |
| At "Create app" your portfolio is missing or grey | Not admin of the portfolio, or connecting fails from this screen | Check in Business settings that you are admin. Try the other way round: Business settings, Accounts, Apps, add app with the app ID. |
| Only "Instagram login" can be chosen, no Facebook login | Different screen or order | Look in the use case or settings for "API setup with Facebook login". Send a screenshot. |
| The tester invite stays "pending" | Accepted on another account, or looked for in the phone app | Log in on instagram.com as your practice account: Settings, Apps and websites, Tester invites. |
| The token does not work (Health red, code 190) | Pasted wrongly, expired or revoked | Copy it again from your password manager without spaces and paste it at Health, "Connection with Meta"; otherwise create a new token for the system user. |
| Token green, but "Instagram account not found" | The system user has no access to the Instagram account | Assign the Instagram account to the system user in Business settings, then create a new token. |
| Webhook notification with a wrong signature refused | The saved app secret is wrong | Copy the app secret again (App settings, Basic, Show) and paste it at Health, "Connection with Meta". |
| Meta says the webhook address cannot be verified | Wrong verify word, or no valid certificate | Copy the word again from the settings file, without a space. Open the address in the browser: you should see "nee", not an error page. |
| "No notification received yet" at the webhook | Normal without App Review | Do nothing. The own check picks up all comments. |
| Permission error when sending (code 10, 200 or 3) | Token lacks a permission, or the message switch is off | Check the three permissions of the token; in Instagram switch on "Allow access to messages". |
| "(#4) Application request limit reached" or "Meta limit" | The app's hourly budget is used up | Wait. Messages stay in the queue and go out by themselves. |

## Testing and use

| What you see | What it is | What to do |
|---|---|---|
| Comment posted, nothing happens | Keyword does not match, automation is off, or you comment with your practice account | Use "Try a comment" in the dashboard; comment with your second account. |
| Activity: "Test mode: this account is not on the test list" | The account is not on the test list | Add your second account at Test accounts, spelled correctly. |
| Activity: "Already received this message in the last 24 hours" | Same person, same automation | Intended. Test with another automation or wait a day. |
| Message arrives after about a minute | The own check picked it up | Normal without App Review. |
| Message arrives as text with the link below, without a button | Meta refused the button form | Works. Health says at "Buttons" what happened. |
| Activity: "Meta does not allow this message" | Comment older than 7 days, or already answered by another tool | Answer by hand. Switch off another tool on the same post first. |
| Health: "Own check" red | The cron job is not running | Check the cron job in the host's control panel; the command is in Health. Some hosts show the task's output in the panel. |
| Health: "Queue" keeps growing | Limit or outage at Meta, or the token does not work | Check "Token" and the log. If the token is broken, paste a new one. Messages keep waiting and then go out by themselves, as long as the comment is younger than 7 days. |
| Activity: "Reply failed" with "it did not work for 6 hours" | The private message arrived, but the public reply could not be posted because of a limit or outage | Press "Post reply again". If that does not work, check "Token" and the log in Health. |
| "This automation was switched off" at a message in Activity | The automation was switched off while the message was still waiting | Intended: after switching off, nothing more goes out. |
| An automation on "All posts" does nothing on an old post | For "All posts", Jensiechat follows your 50 newest posts and reels | Create a separate automation and choose that post, if it is still in the list. Such an automation keeps reading, also when the post later drops out of the 50 newest (then every few minutes). If the post is not in the list, Jensiechat cannot follow it: reply there by hand, or publish a new post. |
