# Changelog

All notable changes to Jensiechat are listed here. The version number lives in one place in the code (`JC_VERSIE` in `code/jensiechat/lib.php`) and in the metadata of `SKILL.md`.

## 1.2.4 (2026-12-22)

You do not have to do anything for an existing installation. A Jensiechat in a folder of your website, such as `yourpractice.com/chat`, keeps working and does not have to move. The database and your settings file do not change.

- Its own subdomain, such as `chat.yourpractice.com`, is now the standard route in all guides and in all three languages. Before, the rules said this and the steps offered a folder in your website.
- The installation steps now explain how to create a subdomain at your host, where its folder is, and where Jensiechat puts your settings file and data.
- A folder inside your website is still possible if you cannot create a subdomain. It is the second choice, because it has the same address as your site, so a leak in the site also affects the chat.
- In your hosting panel you now always click yourself and Claude says what to look for. Claude no longer opens the file manager or the cron job page.
- Four messages on screen now match this. They use a subdomain as the example address, give the right name for a settings file next to a subdomain's folder, and say that you fill in the path at `datamap` when you create a data folder yourself.

## 1.2.3 (2026-12-22)

Updating is safe for an existing installation: your settings file and database stay where they are and are found there, and the database gets three new columns by itself. Upload the hidden `.htaccess` files as well, and look at Health afterwards.

Where your data is stored
- In a folder such as `public_html/web/chat`, the database could end up inside the public web folder while everything was green. Jensiechat now looks at the outermost web folder and at what the server itself reports.
- On a subdomain with its own folder (such as `chat.yourpractice.com`), the settings file and the database now go next to that folder, with the folder name added, instead of inside it.
- Health now asks for the real database over the internet whenever it is inside the web folder, says what to do, and shows where the data folder and the settings file are.
- The hosting check only says "Works" after a clear refusal by your own server, and it follows the language of your browser.

Messages
- An automation for one post now also works on an older post, and "All posts" looks at your 50 newest posts and reels instead of 12.
- During an outage at Meta, or with a broken token, messages keep waiting and go out later by themselves, up to 7 days after the comment. Before, they failed for good within seconds.
- Switching an automation off, deleting it or putting it in test mode now also stops messages that were still waiting.
- If one person cannot receive a message, other people still get theirs with buttons.
- With hundreds of new comments at once, all of them are read; what does not fit in one round follows in the next.
- An automation in test mode no longer blocks another one with the same keyword for ordinary followers.
- One message per person per 24 hours now also holds when Meta sends no account number.

Dashboard
- After pasting a token of another Instagram account, Jensiechat looks up the right account again. A hyphen in the Instagram ID field clears it.
- "Try a comment" shows the automation that would really respond, "Check now" always fetches new posts, and buttons and switches go back to the right position when something fails.

Safety and privacy
- The brake on guessing the dashboard password now also counts attempts from many addresses.
- "Erase someone's data" also erases what is stored under an older name of the same account, and the list of comments already seen no longer holds Instagram's own comment numbers.
- Keys are removed from error messages before they are stored or shown.
- Clicks on short links are counted with a limit per minute, and old clicks are merged into daily totals. The link itself always works.
- Error messages no longer show folder names of your server, requests above 1 MB are refused, the protective headers are sent without `.htaccess` too, and copies of the settings file are blocked.
- The privacy text now says that your web host keeps a technical log with IP addresses for a while.
- The privacy text and the README files now also name the labels you give someone.
- The update steps now tell you to delete the backup once everything works, because it holds your keys and people's names.
- `SECURITY.md` says where the settings file really is.

Checked again on the same day (22 December 2026)
- To test your hosting first, upload `keuring.php` and `plek.php` together. All guides say so now, and with only `keuring.php` you get a clear message instead of an empty page.
- A public reply that could not be posted for six hours is now shown as failed, with the button "Post reply again". Before, it said "Reply follows" for good.
- Two installations under the same `public_html` share their settings and data. The setup screen and the guides now say so, and tell you to check for another Jensiechat before you delete anything.
- The Spanish guides use the same word as the dashboard for an automation ("regla"), and all files point to the Spanish guide too.
- Choosing another post for an automation that is already on now counts from that moment. "The next post or reel" really waits for your next post, and people who commented on the other post earlier no longer get a message after all.
- If the automation has attached itself to your new post while the edit screen was open, saving that screen no longer undoes it.
- If you delete an automation and make it again with the same short link, Jensiechat now says why that link is taken and suggests a free one.
- If the folder at `datamap` in the settings file does not exist, is not a full path or cannot be written to, Jensiechat now stops with a clear message. Before, it silently started with an empty database, sometimes inside the web folder. The folder is no longer created for you. If you get this message after updating, see "If you see this, do this".
- The troubleshooting lists again quote the message about a missing settings file, and two others, as they appear on the screen.
- Jensiechat now also works on hosting that has disabled PHP functions such as `ini_set`, `set_time_limit`, `link` or `chmod`. Before, a single disabled function could stop messages or the setup screen. The hosting check now has a line about this.
- If saving the settings goes wrong, the temporary file with your password and keys is always removed. Leftovers from an older version are cleaned up the next time you save.
- You can now choose every post Jensiechat knows, not only the 30 newest. The screen and the troubleshooting lists say that an older post that is not in the list cannot be chosen.
- If you erase someone's data while a message to that person is on its way, the name no longer comes back in the log, and nothing more is sent afterwards.
- Two automations with the same keyword, one with and one without an accent (guía and guia), now give a warning when you save. Before, the second one never responded.
- Messages about the address and the password now name your real settings file, and the guides no longer call it only `config.php`.

Texts
- `SKILL.md` and `BOUWPAKKET.md` have four rules that keep your website intact: its own subdomain and folder, access to that folder only, a backup first, and only the one DNS record for the subdomain.
- Updating starts with a backup, and removing now also names the settings file and revoking the token.
- Spanish is named wherever the languages are listed, and small language errors were corrected.

## 1.2.2 (2026-12-13)

- New file `BOUWPAKKET.md` (English, Nederlands, Español): what Jensiechat is (a Claude skill with example code that you build, host and own), that it comes as is, and who is responsible for what.
- Before a new installation, Claude first summarises that file and asks you to confirm it. The date and version of your confirmation go into your own `voortgang.md`.
- No change to how Jensiechat works.

## 1.2.1 (2026-11-22)

- Health now points to the right place: messages about a missing or broken token or app secret say "paste it below at Connection with Meta" instead of "put it in config.php".
- After you save a new token, Jensiechat looks up your Instagram account right away, also when an earlier lookup failed a moment before.
- An unexpected error before setup no longer creates an empty database (which kept the setup screen closed).
- Quieter on hosts with `open_basedir`: no warnings when Jensiechat looks for the settings file above the web folder.

## 1.2.0 (2026-11-21)

- Setup screen: open the address of your Jensiechat folder and a short form asks for the language, a name, a colour and a dashboard password, then writes the settings file for you. No more editing `config.php` by hand (that still works too). For safety the screen only opens while nothing is set up yet and only in the first 24 hours after uploading (an empty file `instellen.aan` opens it again), and it closes for good after saving. Fill it in right after uploading. The dashboard password uses plain characters only (é or € do not work in the login), and "Make one for me" makes a strong one.
- The keys from Meta go into the dashboard: Health, "Connection with Meta". They are saved in the settings file on your own server and never shown again. A settings file you wrote by hand with code in it (such as `getenv()`) is left alone; then you add the keys yourself. The open setup screen never asks for them.
- Every automation now shows its flow: a block for the comment with the keyword, the private message with its buttons, the public reply and the clicks, joined by lines. Click a block to edit that part. On a phone the blocks stack.
- If the settings file goes missing while the data is still there (for example after moving hosts), the setup screen stays closed and says what to put back, instead of starting over.
- Note for hosts where PHP runs as a different user than your account (rare; not Hostinger or cPanel): the settings file is written readable for the web server only. If the cron job then cannot read it, make the settings file by hand instead (copy `config.voorbeeld.php`), or ask your host.
- Fixed: the first letter of the name in the logo showed as small grey text, and the logo was hidden on a phone.

## 1.1.0 (2026-11-21)

- Spanish: the dashboard, the hosting check, the privacy text template, the README and the installation guides are now also in Spanish (set `taal` to `es` in `config.php`). Missing Spanish texts fall back to English. The Spanish was made with AI help and has not yet been reviewed by a native speaker.
- New look: on a laptop the dashboard has a sidebar with icons; on a phone the bottom bar shows icons, and the open section shows its name, so long words fit in every language. Everything still follows your own accent colour.
- Placeholder text in fields has more contrast. Explanations on the hosting check have a comfortable line length.
- Keywords match with or without accents (GUIA and GUÍA) also on hosting without the PHP intl extension.
- The description in the `SKILL.md` frontmatter is now quoted; it contained a colon that some skill loaders could not read.
- Installation for non-technical users: the skill asks how comfortable you are with technical steps and adapts its pace, and can help in the browser (open the right pages and fill in plain fields while you watch). Logging in, codes, keys, verification and accepting terms always stay with you.

## 1.0.2 (2026-11-21)

- Fixed occasional "database is locked" errors. A database statement that read one row stayed open; when the second cron job or the webhook wrote in the meantime, the next write failed immediately. Statements now close right after reading one row or value. Found and fixed in the maker's own installation on 21 November 2026.

## 1.0.1 (2026-11-18)

- Accounts on the test list of an automation are no longer held to the rule "the same person gets the same message at most once per 24 hours", so you can test your own keyword again right after an earlier test. The rule still applies to everyone else.

## 1.0.0 (2026-11-18)

First public release, the basic version.

- A keyword in a comment under an Instagram post or reel gets a private reply (with up to two buttons, or as plain text if Meta refuses buttons) and a public reply under the comment.
- Own check through a cron job as the main route, Meta's webhook as an extra.
- Short links that count clicks without IP address or cookie.
- Dashboard in Dutch and English: Overview, Automations, People, Activity, Health.
- Data is anonymised after 90 days; "Erase someone's data" for requests.
- Claude skill that guides the installation step by step, in Dutch and English.

Tested by the maker on his own hosting and locally against a simulated Meta API. Other hosts have not been tested yet.
