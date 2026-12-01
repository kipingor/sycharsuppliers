# 💧 SycharSuppliers Mobile Application

A cross-platform mobile application companion for the **Sychar Water Billing & Utility Management System**. Designed for estate field officers, utility managers, accountants, and residential customers.

---

## 📱 Key Mobile Capabilities

### 1. 👷‍♂️ Field Meter Reading
- **Field Walk Mode**: Designed for estate water utility officers walking across courts, blocks, and plot boundaries.
- **Offline Outbox**: Readings are saved on-device when offline and remain queued until the API accepts them.
- **Smart Monotonic Validation**: Live real-time consumption ($m^3$) calculation as the field officer types. Immediate validation alarms if the current reading is lower than previous reading (preventing typos and detecting rollovers) or abnormally high.
- **Bulk Route Reading**: Sequential route entry table allowing high-speed recording with automatic keyboard jump.
- **Outbox Sync Manager**: Visual sync status, retry for failed submissions, and manual batch upload.

### 2. 💰 M-Pesa STK Push & Reconciliation
- Requests an M-Pesa Express prompt through the Laravel API.
- Payments stay pending until the server receives and validates Safaricom's callback; receipts appear only after server confirmation.

### 3. 🧾 Water Statements & Asset Management
- **Itemized Statements**: Displays bill line items and meter readings returned by the web API, along with current balance and due date.
- **Meter Asset Registry**: Inspect status (`Active`, `Faulty`, `Replaced`), serial numbers, linked resident, location tag, and historical consumption trends.

### 4. 👥 Staff & Resident Sign-In
- Staff sign in with their existing web-app email and password.
- Residents request a one-time code by phone number and verify it using the email registered to their account.
- The app enforces separate staff and resident API access; account switching requires signing out.

---

## 🚀 Running the Mobile App

### 1. Start the Mobile Dev Server
From the root or inside the `mobile/` directory:

```bash
cd mobile
npm run dev
```

The mobile app will launch at:
```
http://localhost:5174
```

> **Tip**: Open Chrome DevTools (`F12`), press `Ctrl+Shift+M` (or `Cmd+Shift+M`) to switch to a mobile device view (e.g. **iPhone 15 Pro** or **Pixel 7**).

### 2. Connect to the Laravel API
Production builds use `https://sycharsuppliers.com` by default. During Vite development, requests use the `/api` proxy to `http://127.0.0.1:8000`.

Start the backend and mobile app in separate terminals:

```bash
# In the root repository directory
php artisan migrate
php artisan serve --host 0.0.0.0
```

```bash
cd mobile
npm install
npm run dev -- --host 0.0.0.0
```

For development on a physical device, open the Vite URL using the development computer's LAN IP. The app's **Settings → Laravel Backend API URL** field can override the API origin; leave it blank to restore the configured default. Native Capacitor builds call the production domain directly, so the deployed API must allow the Capacitor origin through CORS.

Customer OTP delivery requires working Laravel mail configuration. The mobile app does not create resident accounts; the phone number must belong to an active resident with a registered email.

### 3. M-Pesa Deployment Setup
Set the following server environment variables before enabling live payments:

```dotenv
MPESA_ENVIRONMENT=sandbox
MPESA_CONSUMER_KEY=
MPESA_CONSUMER_SECRET=
MPESA_PASSKEY=
MPESA_SHORTCODE=
MPESA_CALLBACK_URL=https://sycharsuppliers.com/api/webhooks/mpesa
```

Apply migrations on the deployed database and configure a publicly reachable HTTPS callback URL in Safaricom Daraja. Keep the environment in `sandbox` until STK prompts and callbacks have been tested end-to-end. No Daraja credentials are included in this repository.

### 4. Mobile API Endpoints
- `POST /api/v1/auth/login` — staff login
- `POST /api/v1/auth/customer-login` — request/verify resident email OTP
- `GET /api/v1/dashboard/summary`, `/meters`, `/meter-readings`, `/billings`, `/payments`, `/residents` — staff data
- `GET /api/v1/customer/dashboard`, `/meters`, `/billings`, `/payments` — resident-scoped data
- `POST /api/v1/meter-readings/bulk` — offline reading synchronization
- `POST /api/v1/payments/stk-push` and `/api/v1/customer/payments/stk-push` — initiate STK payment
- `POST /api/webhooks/mpesa` — Safaricom callback

---

## 📦 Building Native Android & iOS Apps

This is a React/Vite web application. Capacitor packaging requires installing the Capacitor CLI, core, and platform packages first.

### Android APK Build (via Capacitor)
```bash
cd mobile
npm run build
npx tsc --noEmit
npx cap add android
npx cap copy android
npx cap open android
```
*In Android Studio, click **Build → Build APK** to generate your installable `.apk` file.*

### iOS IPA Build (via Capacitor)
```bash
cd mobile
npm run build
npx cap add ios
npx cap copy ios
npx cap open ios
```
*In Xcode, choose your target simulator or iPhone and press **Run**.*

---

## 📂 Project Structure

```
mobile/
├── package.json               # Scripts & dependencies
├── vite.config.ts             # Vite dev server & API proxy
├── tsconfig.json              # TypeScript path aliases
├── index.html                 # Mobile viewport & PWA meta tags
├── capacitor.config.json      # Native build configuration
├── src/
│   ├── types/                 # Shared TypeScript domain models
│   ├── services/
│   │   ├── api.ts             # Laravel API client with bearer auth
│   │   └── storage.ts         # LocalStorage offline queue and scoped meter caches
│   ├── context/
│   │   ├── AuthContext.tsx    # Staff and resident authentication
│   │   └── SyncContext.tsx    # Network monitor & offline outbox sync engine
│   ├── components/
│   │   ├── Header.tsx         # Top bar with sync badge & network indicator
│   │   ├── BottomNav.tsx      # Native-style bottom tab bar
│   │   ├── Badge.tsx          # Status indicators (Active, Overdue, Paid)
│   │   ├── OfflineBanner.tsx  # Outbox banner with 1-click sync
│   │   ├── MpesaModal.tsx     # Interactive M-Pesa STK push modal
│   │   ├── ReceiptModal.tsx   # Shareable payment receipt
│   │   ├── StatementModal.tsx # Itemized water billing breakdown
│   │   └── QuickRoleSwitcher.tsx # Signed-in account controls
│   ├── screens/
│   │   ├── DashboardScreen.tsx    # Operational metrics & water balance
│   │   ├── MetersScreen.tsx       # Searchable estate meter directory
│   │   ├── MeterDetailScreen.tsx  # Consumption trend & resident contact
│   │   ├── RecordReadingScreen.tsx # Meter selection, reading entry, and validation
│   │   ├── BulkReadingScreen.tsx  # Route walk high-speed entry
│   │   ├── BillsScreen.tsx        # Statements & M-Pesa pay buttons
│   │   ├── PaymentsScreen.tsx     # Collections & receipt generator
│   │   ├── ResidentsScreen.tsx    # Resident directory with 1-tap WhatsApp
│   │   ├── SyncScreen.tsx         # Outbox manager & audit logs
│   │   ├── CommunicationsScreen.tsx # API availability notice
│   │   ├── SettingsScreen.tsx     # Backend API URL & cache reset
│   │   └── AuthScreen.tsx         # Staff login and resident email OTP
│   ├── App.tsx                # Main screen coordinator
│   └── main.tsx               # App root
```
