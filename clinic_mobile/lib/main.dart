import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import 'app.dart';
import 'config.dart';
import 'core/theme/app_theme.dart';
import 'services/crash_reporter.dart';
import 'services/notification_service.dart';

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();

  final configError = AppConfig.releaseConfigError;

  if (configError != null) {
    runApp(_ConfigErrorApp(configError));
    return;
  }

  CrashReporter.install();

  // Local notifications always; Firebase only when ENABLE_FIREBASE is set.
  // Never throws.
  await NotificationService.initialize();

  runApp(
    ProviderScope(
      // Failed requests surface their error immediately instead of silently
      // retrying; screens offer a "Try again" button.
      retry: (retryCount, error) => null,
      child: const ClinicApp(),
    ),
  );
}

/// Shown instead of the app when a release build lacks production settings.
class _ConfigErrorApp extends StatelessWidget {
  const _ConfigErrorApp(this.message);

  final String message;

  @override
  Widget build(BuildContext context) {
    return MaterialApp(
      debugShowCheckedModeBanner: false,
      theme: AppTheme.light(),
      home: Scaffold(
        body: SafeArea(
          child: Center(
            child: Padding(
              padding: const EdgeInsets.all(24),
              child: Text(message, textAlign: TextAlign.center),
            ),
          ),
        ),
      ),
    );
  }
}
