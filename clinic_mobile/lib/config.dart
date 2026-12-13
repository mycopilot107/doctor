import 'package:flutter/foundation.dart';

class AppConfig {
  /// Development default is the Android emulator's view of `php artisan serve`.
  /// Release builds get the production URL from env/production.json:
  /// `flutter build appbundle --dart-define-from-file=env/production.json`
  /// (tool/build_release.sh does this).
  static const apiBaseUrl = String.fromEnvironment(
    'API_BASE_URL',
    defaultValue: 'http://10.0.2.2:8000',
  );

  static const apiPrefix = '/api/v1';

  /// Remote push via Firebase Cloud Messaging. Build with
  /// `ENABLE_FIREBASE=true` once android/app/google-services.json is added
  /// (the Google Services Gradle plugin is applied automatically when that
  /// file exists); otherwise the app runs without push.
  static const enableFirebase = bool.fromEnvironment(
    'ENABLE_FIREBASE',
    defaultValue: false,
  );

  /// Set by tool/build_release.sh from the pubspec version.
  static const appVersion = String.fromEnvironment(
    'APP_VERSION',
    defaultValue: 'dev',
  );

  /// Public legal pages (also required on the Google Play listing).
  static String get privacyPolicyUrl => '$apiBaseUrl/privacy-policy';

  static String get termsUrl => '$apiBaseUrl/terms';

  /// Release builds must talk to the production server over HTTPS; this
  /// catches a build made without the production dart-defines.
  static String? get releaseConfigError {
    if (!kReleaseMode) {
      return null;
    }

    final uri = Uri.tryParse(apiBaseUrl);

    if (uri == null || uri.scheme != 'https' || uri.host.isEmpty) {
      return 'This build has no production server configured (API_BASE_URL must be an https:// address).';
    }

    return null;
  }
}
