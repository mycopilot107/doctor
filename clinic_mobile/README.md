# Clinic Mobile (Flutter, Android)

Doctor-facing Android client for the Clinic Management SaaS API (`/api/v1`).
Material 3, Riverpod, Sanctum token auth stored in the Android keystore.

## Features

- Login (email/mobile + password), forgot password, clinic picker for multi-clinic users
- Dashboard: today's appointments, total patients, waiting, completed, upcoming list, today's earnings (when permitted), pull-to-refresh
- Appointments: day list + status filter + calendar; detail with Confirm (when the API allows it) / Arrived / Start / Complete / Cancel / Reschedule
- Patients: search, tabs for Profile, Visits, History, Allergies, Prescriptions, Documents (metadata only)
- Prescriptions: list, create/edit draft, finalize, PDF download + share
- Profile: doctor/clinic info, fees, timings, edit profile, change password, notification inbox, logout
- Offline: dashboard, appointments (per day) and first page of patients are cached as JSON and shown with an "Offline — showing cached data" banner

## Run

```bash
cd /var/www/html/clinic_mobile
flutter pub get

# Android emulator -> Laravel on the host machine (default)
flutter run

# Physical device on the same Wi-Fi
flutter run --dart-define=API_BASE_URL=http://192.168.1.10:8000
```

Start the backend so the emulator can reach it (`10.0.2.2` is the emulator's alias for the host):

```bash
cd /var/www/html/myapp
php artisan serve --host=0.0.0.0 --port=8000
```

### Dart defines

| Define | Default | Purpose |
| --- | --- | --- |
| `API_BASE_URL` | `http://10.0.2.2:8000` | Backend origin (no trailing slash, no `/api/v1`) |
| `ENABLE_FIREBASE` | `false` | Turns on FCM push + device-token registration |

Cleartext `http://` is only permitted in **debug** builds. Release builds must use an `https://` `API_BASE_URL`.

### Build

```bash
flutter analyze lib
flutter test
flutter build apk --debug
flutter build apk --release --dart-define=API_BASE_URL=https://clinic.example.com
```

## Firebase (optional, off by default)

The project ships **without** `google-services.json` and without the Google Services Gradle plugin, so it builds and runs normally. With `ENABLE_FIREBASE=false` no Firebase code runs, the device token is not registered, and the notification screen is a local inbox only.

To enable push:

1. Add `android/app/google-services.json`.
2. Apply the Google Services plugin (`com.google.gms.google-services`) in `android/settings.gradle.kts` and `android/app/build.gradle.kts`.
3. Run/build with `--dart-define=ENABLE_FIREBASE=true`.

If `Firebase.initializeApp()` fails the app still starts and push is silently skipped.

## Security notes

- Sanctum token: `flutter_secure_storage` only. `shared_preferences` stores just the optional remembered email and preferred clinic id.
- On HTTP 401 the token and cache are cleared and the user is returned to the login screen.
- Tokens, passwords and patient data are never logged.
- The offline cache lives in app-private storage and is deleted on logout and clinic switch. Document binaries are never cached; prescription PDFs are written to the temp directory only to be shared.
- The app does not generate medical content; the prescription form shows a disclaimer and requires doctor confirmation before finalizing.

## Demo credentials

- Doctor: `doctor@demo.clinic` / `password`
- Reception: `reception@demo.clinic` / `password`

## Project layout

```
lib/
  main.dart, app.dart, config.dart
  core/        theme, network (ApiClient), storage (secure + cache), widgets, utils
  models/      user, clinic, membership, patient, appointment, prescription, dashboard_summary, doctor_profile
  providers/   Riverpod providers (auth, dashboard, appointments, patients, prescriptions, connectivity, notifications)
  services/    API wrappers (auth, dashboard, appointment, patient, prescription, profile, notification)
  features/    auth, shell, dashboard, appointments, patients, prescriptions, profile, notifications
```
