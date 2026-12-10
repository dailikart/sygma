# Sygma Field (Android app for field staff)

A small Android app: log in once, **Start my day**, **End my day**. While the day is on it records the
route also with the screen off (Android foreground service, "Sygma Field – on route" notification).
Points stay on the phone without signal and are sent later. Server side: `erp/app/Controllers/FieldApp.php`
(`/api/field/*`), stops and legs in `erp/app/Libraries/FieldTrack.php`.

Not on the Play Store: staff install it from the company's own site, page `/field-app`
(the APK is served from `erp/downloads/sygma-field.apk`).

Built with free tools: Capacitor 7 and `@capacitor-community/background-geolocation` (MIT).

## Build the APK

Needs Node 18+, JDK 21 and the Android SDK (platform 35, build-tools 34/35).

```bash
npm install
npx cap sync android
echo "sdk.dir=/path/to/android-sdk" > android/local.properties
cd android && ./gradlew assembleRelease
cp app/build/outputs/apk/release/app-release.apk ../../../erp/downloads/sygma-field.apk
```

For an update, raise `versionCode` / `versionName` in `android/app/build.gradle` first.

## Signing key (important)

Release builds are signed with the owner's key `sygma-field-release.jks` (kept by the owner, **not in git**).
Put it next to this README's `android/` folder and create `android/keystore.properties` (also not in git):

```
storeFile=/full/path/sygma-field-release.jks
storePassword=...
keyAlias=sygmafield
keyPassword=...
```

Every later version must be signed with the same key, or phones refuse the update (they would have to
uninstall the old app first).
