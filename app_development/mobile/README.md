# Example Logistics app (Android / iOS)

A Capacitor shell that opens the live CRM. Every screen and permission rule lives in the Laravel site (`crm/`); the app
adds the native parts (offline page, and later: fingerprint sign-in, downloads, push). Design and plan:
[../2026-11-28-mobile-app-design.md](../2026-11-28-mobile-app-design.md), [../2026-11-28-mobile-app-plan.md](../2026-11-28-mobile-app-plan.md).

## What you need

- Node 22+ (`npm ci` in this folder)
- Android Studio (it brings the Android SDK and Java 21). Builds use Android Studio's Java:
  `JAVA_HOME="C:\Program Files\Android\Android Studio\jbr"`

## Which server the app opens

Set at build time, then run `npx cap sync android`:

| Build | `SIAM_SERVER_URL` |
|---|---|
| Production (default) | not set → `https://operation.siamglobal.in` |
| Staging | the staging address, e.g. `https://staging.siamglobal.in` |
| Local XAMPP on the emulator | `http://10.0.2.2/operation_siam/crm/public` (plain HTTP is allowed only for an `http://` address) |

`SIAM_STAGING_URL` (optional) lets the "Try the demo" link on the first screen open staging inside the app.

The app opens `<server>/app/start` and adds `SiamApp/<version> (android)` to its User-Agent, which is how the server
knows it is inside the app. The version comes from `package.json` (`0.1.0` → versionName `0.1.0`, versionCode `100`).

## Test APK (debug-signed, for installing on your own phone)

```
npx cap sync android
cd android
set JAVA_HOME=C:\Program Files\Android\Android Studio\jbr
gradlew.bat assembleDebug
```

Output: `android/app/build/outputs/apk/debug/app-debug.apk`. Install it by USB (`adb install -r app-debug.apk`) or copy
it to the phone and open it (allow "Install unknown apps" for the app you open it from).

A debug APK cannot go to the Play Store. The store build (signed AAB) is Task 11 of the plan.

## Never commit

The upload keystore (`*.jks` / `*.keystore`), `keystore.properties`, `android/app/google-services.json`,
`ios/App/App/GoogleService-Info.plist`, any `.env`. They are in `.gitignore`.

## Icons

`assets/logo.png` (1024×1024) is made from `crm/public/images/logo.png` on a white square. Replace it with a proper
square icon before the store release, then run
`npx @capacitor/assets generate --android --iconBackgroundColor "#ffffff" --splashBackgroundColor "#ffffff"`.
