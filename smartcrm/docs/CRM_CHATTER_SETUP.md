# CRM Chatter Integration — Server Setup

This document explains where to configure the SmartCRM / Accounting System / Laboratory Management System integration, how to run the Laboratory Management System publisher from CLI, and whether HTTPS is required.

## 1. How the integration works

There are two different delivery paths:

1. **Accounting System → SmartCRM:** both applications use the shared ERP/CRM database. Accounting writes Chatter events directly to `crm_chatter_messages`. It does not need `CRM_WEBHOOK_URL` or an HTTP request.
2. **Laboratory Management System → SmartCRM:** Laboratory Management System writes events to its own `crm_event_outbox` table. A scheduled PHP CLI worker reads pending events and sends signed HTTPS POST requests to the SmartCRM webhook.

The webhook is:

`https://YOUR-CRM-HOST/CRMChatterWebhook.php`

Use the actual public URL for the deployed SmartCRM installation. If SmartCRM is installed in a subdirectory, include that directory in the URL.

## 2. Where each setting belongs

| Setting | SmartCRM web/PHP runtime | Accounting System | Laboratory Management System web runtime | Laboratory Management System CLI/cron |
|---|---:|---:|---:|---:|
| `CRM_INTEGRATION_SECRET` | Yes | No | No | Yes |
| `CRM_WEBHOOK_URL` | No | No | No | Yes |

The secret must be identical in the SmartCRM web runtime and the Laboratory Management System CLI runtime. Generate a long random value (at least 32 characters). Do not commit it to Git, put it in a public PHP file, or print it in logs.

The SmartCRM webhook reads `CRM_INTEGRATION_SECRET` using PHP `getenv()`. The Laboratory Management System configuration file at `<LABORATORY_APP_ROOT>/include/crm_integration_config.php` reads both values using `getenv()`.

## 3. Configure environment variables on the server

Configure variables in the server/PHP runtime, not in the browser and not in a JavaScript file.

### SmartCRM web server

Set this variable for the PHP runtime that serves SmartCRM:

```text
CRM_INTEGRATION_SECRET=<the-same-random-secret>
```

On a managed host, use the hosting control panel's PHP application/environment-variable facility if it exposes variables to PHP. On a VPS, set it in the Apache/PHP-FPM pool or service environment used by the SmartCRM virtual host, then reload the relevant service.

**Important:** a shell variable exported in SSH or a cron command is not automatically available to PHP-FPM/Apache. Likewise, a PHP-FPM variable is not automatically available to cron. Configure both execution environments separately.

Do not assume that adding `SetEnv` to `.htaccess` works on every host: it depends on the Apache/PHP handler and whether the variable is passed through to PHP.

### Laboratory Management System CLI/cron environment

The worker reads:

- `CRM_WEBHOOK_URL`
- `CRM_INTEGRATION_SECRET`

For a Linux cron entry, you can define them directly in the crontab for the same account that runs the PHP worker:

```cron
CRM_WEBHOOK_URL=https://YOUR-CRM-HOST/CRMChatterWebhook.php
CRM_INTEGRATION_SECRET=REPLACE_WITH_THE_SAME_RANDOM_SECRET
* * * * * /usr/bin/php /ABSOLUTE/PATH/TO/LABORATORY_APP/cron/publish_crm_events.php >> /ABSOLUTE/PATH/TO/logs/crm-event-publisher.log 2>&1
```

Replace the URL, PHP executable path, repository path and log path with the real values on your server. Protect the crontab and log file because the crontab contains the shared secret. Do not use this example with the placeholder values.

If the hosting provider's cron interface does not support environment assignments, create a shell wrapper outside the public web directory, restrict its file permissions to the deployment account, and have it export the two variables before executing PHP. Do not put the secret in a file under `public_html`.

Example wrapper (save outside the web root and replace all paths and values):

```sh
#!/bin/sh
export CRM_WEBHOOK_URL='https://YOUR-CRM-HOST/CRMChatterWebhook.php'
export CRM_INTEGRATION_SECRET='REPLACE_WITH_THE_SAME_RANDOM_SECRET'
exec /usr/bin/php /ABSOLUTE/PATH/TO/LIMS//cron/publish_crm_events.php
```

Restrict access to the wrapper, for example with owner-only read/execute permissions. The wrapper is an alternative to putting the environment assignments directly in crontab; do not maintain two competing configurations.

## 4. Can this run using CLI, or must it use HTTPS?

**The Laboratory Management System sender runs using CLI.** That is the intended design. It is not a browser page and should be scheduled using Linux cron or the hosting provider's scheduled-task facility.

**The receiving SmartCRM webhook is an HTTP endpoint.** The CLI worker sends it an HTTP POST request. Therefore, CLI does not replace the webhook URL: the sender still needs a network-reachable URL for the receiver.

For production, use **HTTPS**. The shared secret is used to sign the request body, but HTTPS also protects the event payload and metadata in transit and authenticates the server certificate.

Technically, HTTP can work for a private, isolated development network or loopback-only test, but it should not be used over the public internet. The current worker uses PHP cURL and does not implement a direct CLI-to-CLI transport.

If both applications are on the same server, you may use a private/internal HTTPS hostname if its certificate validates correctly. Do not disable TLS certificate verification to make a connection work.

## 5. Database migrations

Apply these migrations before enabling event delivery:

1. **Shared SmartCRM/Accounting System database:** `smartcrm/sql/migrations/20261215_create_crm_chatter.sql`
2. **SmartCRM customer mapping:** `smartcrm/sql/migrations/20261215_link_crm_customers_to_debtors.sql` (only if not already applied).
3. **Laboratory Management System database:** `<LABORATORY_APP_ROOT>/sql/migrations/20261215_create_crm_event_outbox.sql`, followed by `<LABORATORY_APP_ROOT>/sql/migrations/20261216_harden_crm_event_outbox.sql`

The Laboratory Management System migration must be applied to the database selected by `<LABORATORY_APP_ROOT>/include/config.php` (`DB_NAME`), not automatically to the ERP database.

## 6. PHP requirements

On the Laboratory Management System server, the PHP CLI binary used by cron must have:

- PHP mysqli extension enabled.
- PHP cURL extension enabled.
- Access to the configured Laboratory Management System database.
- Outbound network access to the SmartCRM HTTPS hostname.

The SmartCRM web PHP runtime must have mysqli and access to the shared CRM/ERP database.

The PHP CLI version used for Laboratory Management System should be compatible with the deployed application. Confirm the cron PHP binary explicitly; SSH's interactive `php` command may point to a different version.

## 7. Verify the configuration without exposing the secret

Run this as the same operating-system account and with the same PHP binary used by cron:

```sh
CRM_WEBHOOK_URL='https://YOUR-CRM-HOST/CRMChatterWebhook.php' \
CRM_INTEGRATION_SECRET='REPLACE_WITH_THE_SAME_RANDOM_SECRET' \
/usr/bin/php -r '$c=include "/ABSOLUTE/PATH/TO/LABORATORY_APP/include/crm_integration_config.php"; echo "URL configured: ".(!empty($c["webhook_url"])?"yes":"no").PHP_EOL; echo "Secret configured: ".(strlen($c["shared_secret"])>=32?"yes":"no").PHP_EOL;'
```

This prints only whether the settings are present; it does not print the secret. Run it from the repository root or adjust the relative include path.

Then test the receiver from the Laboratory Management System server by running the scheduled worker after the outbox migration has been applied and at least one event is pending. Check the worker log and confirm that the event appears in the correct customer's CRM Chatter. Do not manually send an unsigned request; the webhook requires a valid timestamp and HMAC signature.

A successful HTTP response from the webhook means the event was accepted by CRM. It does not prove every event source hook is firing; test each lifecycle operation separately.

## 8. Deployment checklist

- [ ] Apply the CRM Chatter migration to the shared ERP/CRM database.
- [ ] Apply the customer-to-debtor mapping migration if it has not already been applied.
- [ ] Apply the event outbox migration to the Laboratory Management System database.
- [ ] Configure `CRM_INTEGRATION_SECRET` for the SmartCRM PHP web runtime.
- [ ] Configure the same `CRM_INTEGRATION_SECRET` for the Laboratory Management System CLI runtime.
- [ ] Configure `CRM_WEBHOOK_URL` for the Laboratory Management System CLI runtime.
- [ ] Confirm the webhook is reachable over HTTPS from the Laboratory Management System server.
- [ ] Confirm the cron PHP binary has mysqli and cURL enabled.
- [ ] Schedule `<LABORATORY_APP_ROOT>/cron/publish_crm_events.php` every minute.
- [ ] Verify a test event appears once in the correct CRM customer Chatter.
- [ ] Confirm failed deliveries remain pending and are retried.

## 9. Hosting note: environment variables are not currently stored in the repository

The Laboratory Management System's `<LABORATORY_APP_ROOT>/include/crm_integration_config.php` deliberately reads values from the process environment. It does not contain the secret or a hard-coded production URL. The SmartCRM webhook also reads its secret from the PHP process environment.

If the hosting plan does not let you define environment variables for PHP web requests, do not paste the secret into a tracked file. The deployment must instead be extended to load a private configuration file stored outside the document root, with restrictive filesystem permissions. That requires a small code/configuration change and should be done deliberately for the actual hosting layout.
