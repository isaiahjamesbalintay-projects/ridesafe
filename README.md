Tricycle Booking System – Auth Fixes and STI Migration

Changes applied 2025-11-20

Key fixes
- Unified login at public/login.php: posts to self, validates CSRF, uses password_verify, redirects by role (admin/driver/passenger). Drivers with must_reset_password=1 go to driver/reset_password.php.
- CSRF: Added csrf_field() to login and driver registration; passenger registration already had it. verify_csrf() tightened and returns 400 on failure.
- Paths: Removed wrong action path driver_login_process.php; form posts to same page.
- Sessions: Added start_secure_session() helper. logout.php can flash a message safely.
- Driver registration: Implemented public/driver_register_process.php using STI to users table with server-side validation, file handling to public/uploads/drivers, and pending approval flow. Ensures unique email and optionally phone/plate.
- Admin dashboard unaffected but compatible with STI users table.
- STI migration: migrations/20251120_add_sti_to_users.sql adds all needed nullable columns safely without breaking existing rows. Adds helpful indexes.

How I tested
1) Database
- Ran migrations/001_create_users.sql to ensure users table exists (or used existing table). 
- Applied migrations/20251120_add_sti_to_users.sql in MySQL:
  mysql -u root -p tbs_rbac < migrations/20251120_add_sti_to_users.sql

2) Passenger registration
- Visit /public/passenger_register.php
- Submit valid form -> user row created with role=passenger, auto-login -> /public/passenger/dashboard.php
- Invalid CSRF token -> 400 Invalid CSRF token

3) Driver registration
- Visit /public/driver_register.php
- Submit with required files -> user row created in users with role=driver and is_approved=0, files stored under public/uploads/drivers.
- Redirected to login with success flash noting pending approval.
- After setting is_approved=1 in DB and logging in, redirected to /public/driver/dashboard.php.

4) Login
- Visit /public/login.php
- Admin: verify seeded admin can login -> redirected to /public/admin/dashboard.php
- Passenger: login -> /public/passenger/dashboard.php
- Driver (is_approved=1): login -> /public/driver/dashboard.php; if must_reset_password=1 -> /public/driver/reset_password.php
- Invalid credentials show error and rate limit kicks in after 5 attempts within 10 minutes.

Manual test checklist
- Register passenger -> auto-login -> /passenger/dashboard.php
- Register driver -> success message -> login; if approved, lands on /driver/dashboard.php
- Login as admin/driver/passenger -> correct dashboard
- Invalid login -> shows inline error, rate limit increments
- CSRF tokens present on POST forms; tampering returns 400 Invalid CSRF token

Notes
- Ensure includes/config.php base_url points to http://localhost/online_tbs_bot/public
- Ensure uploads directory public/uploads/drivers is writable by the webserver.
- If using existing separate drivers table, it is now unused; data should be migrated into users and the old table can be archived.
