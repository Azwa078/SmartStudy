# SmartStudy – setup (Firebase email verification)

1. **Copy files**: put this folder over `C:\xampp\htdocs\SmartStudy` (keep your own `uploads/` folder).
2. **Database**: run `database_update.sql` once in phpMyAdmin (skip if already done).
3. **Firebase console** (https://console.firebase.google.com → project `smartstudy-18dd4`):
   - Build → Authentication → Sign-in method → turn ON **Email/Password**.
   - Authentication → Settings → Authorized domains: `localhost` must be listed (it is by default).
4. Start **Apache** and **MySQL** in XAMPP and open `http://localhost/SmartStudy/register.php`.

No PHPMailer, Gmail password or SMTP is needed – Firebase sends the verification email.
The Firebase keys are in `config/app_config.php`.

## How it works
- **Register**: choose Student or Teacher/Admin → Firebase creates the account and emails a verification link
  → open the link → log in.
- **Login**: Firebase checks email + password and that the email is verified → PHP double-checks the token
  with Google → PHP session starts.
  - role **student** → `dashboard.php`
  - role **admin** (teacher) → `teacher_dashboard.php`
  (the role is read from the MySQL `users` table, never from the browser)
- **Teacher/Admin accounts**: choose "Teacher / Admin" on the register page and enter the invite code from
  `config/app_config.php` (`ADMIN_SIGNUP_CODE` – change it!). Or in phpMyAdmin:
  `UPDATE users SET role='admin' WHERE email='you@example.com';`
  An email that already exists in MySQL keeps its current role.
- Old Firebase-only accounts that are not in MySQL are added automatically as students on first login.

## Troubleshooting
- Nothing happens / red message: open `logs/app_error.log`.
- "SSL certificate problem" in that log: set `FIREBASE_VERIFY_SSL` to `false` in `config/app_config.php` (development only).
- "Email/Password sign-in is not enabled": do step 3 above.
- No verification email: check Spam; use "Resend verification email" on the login page.

## Group button
`groups.php`, `group_action.php`, `group_view.php` use the `groups` table. Create / Join / Leave / Delete work,
the creator is added automatically, duplicate joins are blocked, and only members can open the chat.
