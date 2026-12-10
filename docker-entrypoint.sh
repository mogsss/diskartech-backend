#!/bin/bash
set -e

# Ensure storage directories exist and have proper permissions
mkdir -p /var/www/html/storage/app/public/student/profile_pictures \
         /var/www/html/storage/app/public/student/school_id \
         /var/www/html/storage/app/public/student/coe \
         /var/www/html/storage/app/public/student/resume \
         /var/www/html/storage/app/public/employers/avatar \
         /var/www/html/storage/app/public/household/avatar || true

chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache || true
chmod -R 775 /var/www/html/storage /var/www/html/bootstrap/cache || true

# Generate app storage symlink if not already created
php artisan storage:link || true

# Job posting requires this column; fail startup if its migration cannot complete.
php artisan migrate --path=database/migrations/2026_10_10_120000_add_salary_type_to_available_jobs_table.php --force --no-interaction

# Run database migrations automatically on deployment
php artisan migrate --force || true

# Online interview scheduling/closure depends on this field; fail startup if unavailable.
php artisan migrate --path=database/migrations/2026_10_10_160000_add_interview_ended_at_to_job_applications.php --force --no-interaction

# Admin login ownership must be available before accepting sign-in requests.
php artisan migrate --path=database/migrations/2026_10_11_180000_add_active_session_to_admins_table.php --force --no-interaction

# Persistent browser sessions must survive deploys and backend instance changes.
php artisan migrate --path=database/migrations/2026_10_11_190000_create_sessions_table.php --force --no-interaction

# Password-change visibility requires the registration method before requests are served.
php artisan migrate --path=database/migrations/2026_10_12_120000_add_registered_with_google_to_users_table.php --force --no-interaction

# Mobile password recovery needs persistent, single-use reset challenges.
php artisan migrate --path=database/migrations/2026_10_12_140000_create_mobile_password_resets_table.php --force --no-interaction

# Chat uploads require attachment ownership records before requests are served.
php artisan migrate --path=database/migrations/2026_10_12_160000_create_chat_attachments_table.php --force --no-interaction

# Cache Laravel configurations, routes, and views for maximum performance
# Payment ownership and fulfillment must be available before checkout requests.
php artisan migrate --path=database/migrations/2026_10_13_120000_create_subscription_payments_table.php --force --no-interaction

# Account deletion needs persistent, single-use email challenges and file cleanup records.
php artisan migrate --path=database/migrations/2026_10_16_120000_create_account_deletion_tables.php --force --no-interaction

# Admin account deletion must keep its audit record in the deletion transaction.
php artisan migrate --path=database/migrations/2026_10_20_120000_create_admin_user_deletions_table.php --force --no-interaction

# Exact weekly hours and contract snapshots must exist before schedule writes/hiring.
php artisan migrate --path=database/migrations/2026_10_20_180000_create_weekly_schedule_slots.php --force --no-interaction

php artisan migrate --path=database/migrations/2026_12_10_120000_create_announcements_and_push_devices.php --force --no-interaction

php artisan config:cache || true
php artisan route:cache || true
php artisan view:cache || true

# Start background queue worker loop for automated background tasks and AI analysis
(while true; do php artisan queue:work --sleep=3 --tries=3 --max-time=3600; sleep 5; done) &

# Announcement delivery uses a durable queue independently of AI processing.
(while true; do php artisan queue:work database --queue=announcements --sleep=3 --tries=3 --max-time=3600; sleep 5; done) &

# Retry profile-file removal independently of the mobile request and provider outages.
(while true; do php artisan accounts:cleanup-files --limit=25; sleep 300; done) &

# Keep the local WebSocket process alive independently of Apache and queue workers.
# Laravel configuration retains the flag so delivery can be disabled with a Render env override.
if [ "${REVERB_START_LOCAL:-false}" = "true" ]; then
  (while true; do php artisan reverb:start --host=127.0.0.1 --port=8080 --no-interaction; sleep 5; done) &
fi

# Start Apache in the foreground
exec apache2-foreground
