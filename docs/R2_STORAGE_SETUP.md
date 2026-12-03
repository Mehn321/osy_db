# Cloudflare R2 Upload Storage

The app can store profile photos, government ID images, youth and provider documents, and notification attachments in a private Cloudflare R2 bucket. Local storage remains the default for development; set Render's `UPLOAD_STORAGE` environment variable to `r2`.

## Cloudflare setup

1. Keep the bucket private. Do not enable public access or an `r2.dev` URL.
2. Create an R2 API token restricted to this bucket with **Object Read & Write** permissions.
3. Keep the account ID, access key ID, and secret access key private.

## Render environment

Set these variables for the Render web service:

| Variable | Value |
| --- | --- |
| `UPLOAD_STORAGE` | `r2` |
| `R2_ACCOUNT_ID` | Cloudflare account ID |
| `R2_ACCESS_KEY_ID` | R2 API token access key ID |
| `R2_SECRET_ACCESS_KEY` | R2 API token secret access key |
| `R2_BUCKET` | Exact bucket name |

Add credentials through Render’s environment-variable settings, not to source files or Git. `render.yaml` declares these settings so they can be configured there.

The PHP app continues storing logical keys such as `uploads/profiles/...` in MySQL. Authorized PHP endpoints retrieve objects from R2; the bucket itself is not public. Direct HTTP access to `/uploads/` is denied by the Apache configuration and `.htaccess`. Profile thumbnails are restricted to profile-image keys, while government IDs, supporting documents, provider documents, and attachments use their authorization-checked document endpoints.

## Migrating files that still exist locally

From the repository root, set the same R2 environment variables in your local process, then run:

```powershell
php scripts\migrate_uploads_to_r2.php
php scripts\migrate_uploads_to_r2.php --execute
```

The first command reports the number and total size without uploading. The second uploads files under the local `uploads\` directory using keys that match the existing database paths. Check the Cloudflare dashboard to ensure the total stays within the current free allowance before executing.

If Composer cannot update the existing Windows `vendor\` folder because a file is locked, install to a temporary directory instead by setting `COMPOSER_VENDOR_DIR` before running `composer install`. Keep that variable set when running the migration script so it can load the SDK from the same directory.

This cannot recover files already missing from the Render container. Restore those from a backup or ask users to upload them again.

Cloudflare’s [R2 pricing and free-tier limits](https://developers.cloudflare.com/r2/pricing/) can change. Monitor usage; amounts beyond the included Standard storage and operations may be billed.
