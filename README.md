# NovaPanel module for WHMCS

Sell hosting from WHMCS: a paid order creates the account on your NovaPanel server, with its website, DNS, FTP
login and SSL certificate.

| In WHMCS | On the server |
| --- | --- |
| Create | Account, website, DNS zone, FTP login, SSL |
| Suspend / Unsuspend | The websites, mail, FTP and cron jobs stop / come back |
| Terminate | The account and everything in it is deleted. Backups are kept if the product says so |
| Change Password | Panel and FTP password |
| Upgrade / Downgrade | Moves the account to the other package |
| Log in to NovaPanel | Opens the customer panel, already signed in (single-use link) |
| Daily usage update | Disk space and this month's traffic, used and allowed |

The customer sees the account state, a login button, shortcuts that open a page of the panel already signed in, live
usage and a traffic graph on the service page. Staff see the account's live state on the service
page in the admin area.

## You need

- NovaPanel 2.4.7 or newer with a Pro or Developer licence (API access is not part of Community)
- A panel hostname that opens over https without a browser warning
- Port 2087 of the panel reachable from the WHMCS server
- WHMCS 8 or newer

## Set up

1. Unpack the zip in the WHMCS folder, so that `modules/servers/novapanel/novapanel.php` exists.
2. In NovaPanel, open **API Keys** and create a key that is limited to hosting accounts. Copy it; it is shown once.
3. In WHMCS, **System Settings > Servers > Add New Server**:
   - Module: **NovaPanel**
   - Hostname: the panel's hostname, not its IP address
   - Password: the API key. Leave the username and Access Hash empty
   - Port: 2087 (choose *Override with Custom Port* if it differs)
   - **Test Connection**, then **Save Changes** (the test does not save the key).
   - Back on the Servers page, **Create New Group** and move the server into it. Products choose a group, not a server.
4. In WHMCS, **System Settings > Products/Services**: create a product of type *Shared Hosting*, turn on
   **Require Domain**, and on the **Module Settings** tab choose *NovaPanel*, the server group and the package. Make one
   product per package.

## Accounts that already exist on the server

**System Settings > Servers > Sync Accounts** compares the server with WHMCS. Tick the
accounts to import. WHMCS puts each one under the client with the same email address, or makes a new client.
First create a product for each package, or WHMCS makes one itself.

- A new client is called "Name Placeholder": NovaPanel does not know the customer's name.
- The service starts as Free with a price of 0.00. Set the billing cycle, price and next due date, or it is never invoiced.
- The password WHMCS shows is one it made up. The customer's real password has not changed and the login button works;
  Change Password sets a new one in both places.

Read the list before you continue: a service that is in WHMCS but not on the server is marked as terminated when it is ticked.

## Good to know

- The customer's page follows the language they use in WHMCS: Dutch, English, French, German, Italian, Polish,
  Portuguese, Romanian, Russian, Spanish or Turkish, and English for any other.

- In NovaPanel an email address belongs to one account. A client's second hosting service gets `admin@<its domain>`
  as its email; the username and the login button work the same.
- If the username WHMCS picked is taken on the server, the panel picks another and WHMCS stores it.
- On NovaPanel 2.4.6 the basic functions work too, but there is no traffic, the shortcuts open the home page, and Sync
  Accounts has no domain names. On the day a server is updated, traffic is filled in from the logs it still has (14 days by default).
- Changing a service's domain or username in WHMCS does not change it on the server.
- Something wrong? Turn on **System Logs > Module Log**, repeat the action and read the entry. Keys, passwords and login
  links are removed from it.

## Tests

`tests/live.php` runs every action against a real test server. See the top of the file.

Full guide: https://novapanel.dev/docs/howto/whmcs

Licence: Apache-2.0
