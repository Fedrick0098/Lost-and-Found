# RUCU Lost & Found — Android client

This is the native Android client foundation for the existing RUCU Lost-and-Found platform. It uses the same PHP session-based API and database as the web application. Matching, authorization, claims and case-management rules remain on the server.

## Current scope

- Native Android Activity (not a WebView and not the PWA).
- Configurable API base URL.
- Session-cookie handling and CSRF token flow compatible with the PHP backend.
- Student/Admin login.
- Role-aware report and possible-match lists.
- Kiswahili/English login labels.
- Android 8.0+ (API 26+) baseline.

Report creation, claims, group feeds, notifications, attachments, full bilingual coverage and richer Admin workflows are planned increments; they are not claimed as complete in this foundation.

## Build

Open the android directory in Android Studio (JDK 17 and Android SDK Platform 35), or run:

    gradle assembleDebug

The debug APK is generated at app/build/outputs/apk/debug/app-debug.apk.

## API URL

Enter the deployed HTTPS application origin in the app, for example https://lostfound.example.edu (do not include /api).

For Android Emulator testing against a PHP server running on the development computer, use http://10.0.2.2:8000. Debug builds permit this local HTTP route; release builds require HTTPS. A physical phone must use the computer's reachable LAN address and a properly configured HTTPS endpoint for release testing.

The API URL is saved locally on the device. No passwords or API secrets are written to source code.
