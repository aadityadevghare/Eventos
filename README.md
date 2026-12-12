# Drishya EventOS — Event Management, Hackathon Evaluation & Automation Platform

Built for **Drishya Solutions** using **PHP 8.x**, **CodeIgniter 4**, **MySQL**, **Bootstrap 5**, **Chart.js**, **Three.js**, **Dompdf**, and **chillerlan/php-qrcode**.

---

## Core Modules & Features

### 1. Registration, Gmail OTP Verification & Role-Based Access Control
- **Full Profile Self-Registration (`/register`)**: Stores complete user & profile records (`users`, `user_roles`, `participant_profiles`, `colleges`) directly in MySQL with zero hardcoded demo accounts.
- **Gmail 6-Digit OTP Verification (`/verify-email`) & Google Sign-In (`/auth/google-verify`)**: Verifies new registrations via 6-digit OTP sent through Gmail SMTP (PHPMailer) or Google Identity token verification.
- **Forgot Password via Gmail OTP (`/forgot-password`, `/reset-password`)**: Dispatches a time-limited 6-digit OTP to the user's registered Gmail to reset their password securely.
- **Role-Based Dashboards**: Super Admin, College President, Teacher/Coordinator, Judge (Strict Anonymous Mode), Student/Participant, and Event Pass Verifier.

### 2. Event, Evaluation & Automation Features
1. **Integrated Floating Chatbot**: Role-aware PHP + MySQL FAQ assistant with admin CRUD (`/chatbot/manage`).
2. **Anonymous Project Evaluation**: Blind `ANON-XXXXXX` IDs and anonymized file downloads.
3. **Duplicate Submission Detection**: Checks normalized repo URLs, title/description similarity, and uploaded file SHA-256 hashes.
4. **Automated Marks Calculation Engine**: Backend weighted/average/cumulative scoring across configurable rounds with tie-breakers.
5. **Standardized Scoring Rubrics**: Reusable rubric templates and round-specific criteria.
6. **Result Manipulation Prevention**: Evaluation locks upon submission, authorized reopenings with mandatory reasons, and immutable `result_change_logs`.
7. **AI 3D Laboratory Allocation (`/laboratories`)**: Analyzes uploaded lab photos/floor plans for workstation visibility (rejecting dark/blurry/blank images with resubmission prompts), builds the grid, and places Teams, Participants, Judges, and Core Committee in an optimized Three.js 3D view + 2D blueprint fallback.
8. **Post-Deadline Version Change Detection**: Version snapshots, commit hash verification via GitHub API or manual check.
9. **Automated Notifications**: In-app notification center + optional Gmail SMTP email dispatch.
10. **Digital Certificates & Public QR Verification (`/verify-certificate`)**: Landscape Dompdf PDFs with QR verification and revocation support.
11. **Event Pass PDF & Gate Check-In (`/passes/scanner`)**: QR passes with camera scanner, manual fallback, and duplicate-entry blocking.

---

## Quick XAMPP Setup

1. Start **MySQL** (and optionally **Apache**) in XAMPP Manager.
2. Run setup (creates `drishya_events`, runs all 8 migrations, and seeds system roles/categories/FAQs):
   ```bash
   /Applications/XAMPP/xamppfiles/bin/php spark app:setup
   ```
3. Configure Gmail SMTP & optional AI keys in `.env` (for live Gmail OTP delivery & Gemini Vision lab analysis):
   ```ini
   app.smtpEnabled = true
   email.SMTPHost = 'smtp.gmail.com'
   email.SMTPUser = 'yourname@gmail.com'
   email.SMTPPass = 'your-16-char-gmail-app-password'
   email.SMTPPort = 587
   email.SMTPCrypto = 'tls'
   email.fromEmail = 'yourname@gmail.com'
   # Optional:
   # app.googleClientId = 'your-google-oauth-client-id.apps.googleusercontent.com'
   # app.geminiApiKey = 'your-gemini-api-key'
   ```
4. Launch on Laptop & Phone (Wi-Fi LAN):
   ```bash
   /Applications/XAMPP/xamppfiles/bin/php spark serve --host 0.0.0.0 --port 8080
   ```
   Open `http://localhost:8080/register` on your laptop (or `http://<your-mac-ip>:8080/register` on your phone) to create your first **Super Admin** account and subsequent role accounts.
