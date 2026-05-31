# Deploy to Render

This is a plain PHP/MySQL app. Render should run it as a Docker web service.

## 1. Prepare a MySQL database

The app uses MySQL-specific SQL and `pdo_mysql`, so use an external MySQL provider or your own reachable MySQL server. Render Blueprints create Postgres databases, not MySQL databases.

Export your local database from phpMyAdmin or MySQL:

```powershell
C:\xampp\mysql\bin\mysqldump.exe -u root rim_event_booking > rim_event_booking.sql
```

Import `rim_event_booking.sql` into your hosted MySQL database.

## 2. Push this project to GitHub

Render deploys from a Git repository. Do not commit `.env`, `.venv`, or local session files.

## 3. Create the Render service

In Render, create a new Blueprint from this repo, or create a new Web Service manually.

Manual settings:

- Runtime: Docker
- Dockerfile path: `./Dockerfile`
- Instance type: Starter or higher if you want persistent uploads
- Health check path: `/health.php`
- Port: `10000`

## 4. Set environment variables

Use either `DATABASE_URL`:

```text
mysql://USER:PASSWORD@HOST:3306/rim_event_booking
```

Or set these separately:

```text
DB_HOST=your-mysql-host
DB_PORT=3306
DB_NAME=rim_event_booking
DB_USER=your-user
DB_PASS=your-password
```

Optional mail settings:

```text
MAIL_DRIVER=smtp
MAIL_HOST=smtp.example.com
MAIL_PORT=587
MAIL_ENCRYPTION=tls
MAIL_USERNAME=...
MAIL_PASSWORD=...
MAIL_FROM_ADDRESS=no-reply@example.com
MAIL_FROM_NAME=RIM Event Booking
```

## 5. Persistent uploads

The included `render.yaml` attaches a disk at `/var/www/html/uploads` so uploaded hall images, event images, avatars, and payment screenshots survive redeploys. Render persistent disks require a paid web service. If you deploy on the free instance type, remove the `disk` block from `render.yaml`; uploads will be lost on redeploys/restarts.

After deployment, your app will be available at the Render URL, for example:

```text
https://rim-event-booking.onrender.com/
```
