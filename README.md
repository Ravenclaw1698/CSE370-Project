# NGO-Microfinance & Skill-Based Employment Portal (CSE370 Project)

## Database Setup (XAMPP / phpMyAdmin)

1. Start **Apache** and **MySQL** in XAMPP Control Panel.
2. Open **phpMyAdmin** at `http://localhost/phpmyadmin`.
3. Click **Import** (top menu), choose `schema.sql`, and click **Import / Go**.
   - This automatically creates the `microfinance_system` database (if it doesn't exist) and cleanly creates all 20 tables.
4. Whenever `schema.sql` is updated on GitHub, run `git pull` and re-import `schema.sql` in phpMyAdmin.
