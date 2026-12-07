# Paglaum Android app

This Kotlin Android Studio app opens the existing Paglaum applicant portal in an Android Custom Tab. On app startup, it also signs in to Firebase anonymously and writes sample documents to Cloud Firestore collections: `users`, `applications`, `transactions`, and `reports`. It does not duplicate the Laravel system or its database. The phone needs an internet connection.

The portal opens in the user's browser context rather than an embedded WebView. This is important for the existing Google OAuth sign-in flow.

## Firebase setup and write diagnostics

The Android package configured for Firebase is `ph.paglaum.portal`. Keep the matching Firebase Android app configuration in `app/google-services.json`. In Firebase Console, enable **Authentication > Sign-in method > Anonymous** and create the Firestore database. Firestore Security Rules must permit an authenticated user to write their own profile and the intended sample documents; do not make the database publicly writable.

The app waits for each Firestore write and reports the result in a toast and Android Studio Logcat under the `PaglaumFirestore` tag. A `PERMISSION_DENIED` error means the Firestore rules do not allow that write; an authentication error may mean Anonymous sign-in is not enabled. The sample writes use stable document IDs and merge, so restarting the app updates the same test documents instead of creating duplicates.

## Open in Android Studio

1. Open Android Studio and choose **Open**.
2. Select this `android-app` folder.
3. Allow Gradle sync to finish and install the Android SDK Platform 35 if prompted.
4. Run the `app` configuration on an emulator or connected Android phone.
5. To create an installable debug APK, choose **Build > Build Bundle(s) / APK(s) > Build APK(s)**. Android Studio will show the APK location when the build completes.

The project uses Android Gradle Plugin 9.3 and Gradle 9.5, with built-in Kotlin support. Android Studio needs JDK 17 or newer and Android SDK Platform 35. Install Platform 35 from SDK Manager if it is missing.

The portal itself still opens as the existing website in a browser tab; Firebase writes run separately in the Android app. This does not connect the Laravel site's login or MySQL database to Firebase.
